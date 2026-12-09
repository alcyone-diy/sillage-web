<?php
namespace App\Utils;

use PDO;
use PDOException;

class Database {
    /**
     * Must match the highest numbered migration in db/migrations/
     * (enforced by tests/run.php).
     */
    public const SCHEMA_VERSION = 18;

    private static ?PDO $instance = null;

    /**
     * Returns the PDO instance (Singleton)
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            try {
                self::$instance = new PDO('sqlite:' . DB_PATH);
                self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$instance->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                // Configure SQLite concurrency & integrity pragmas
                self::$instance->exec('PRAGMA busy_timeout = 5000;');
                self::$instance->exec('PRAGMA foreign_keys = ON;');
                self::$instance->exec('PRAGMA journal_mode = WAL;');
                self::$instance->exec('PRAGMA synchronous = NORMAL;');
            } catch (PDOException $e) {
                // The PDO message can reveal the database path: keep it out of HTTP responses
                if (PHP_SAPI === 'cli') {
                    fwrite(STDERR, 'Database connection error: ' . $e->getMessage() . "\n");
                    exit(1);
                }
                error_log('Database connection error: ' . $e->getMessage());
                http_response_code(500);
                header('Content-Type: text/plain; charset=UTF-8');
                // Translator is not initialized yet at this point, hence the static bilingual text
                exit("Service temporairement indisponible. / Service temporarily unavailable.\n");
            }
        }
        return self::$instance;
    }

    /**
     * Checks if the database is initialized (has core tables)
     */
    public static function isDatabaseInitialized(): bool {
        if (!file_exists(DB_PATH)) {
            return false;
        }
        $pdo = self::getConnection();
        $stmt = $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='trips'");
        return ((int)$stmt->fetchColumn()) > 0;
    }

    /**
     * Initializes the database if it's empty and runs pending migrations.
     * Uses SQLite PRAGMA user_version as a zero-write fast path once up to date.
     */
    public static function initIfNeeded(): void {
        $pdo = self::getConnection();

        $currentVersion = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($currentVersion === self::SCHEMA_VERSION) {
            return;
        }

        if (!self::isDatabaseInitialized() && file_exists(SCHEMA_PATH)) {
            $schema = file_get_contents(SCHEMA_PATH);
            $pdo->exec($schema);
            self::markAllMigrationsAsApplied();
        } else {
            self::ensureLegacyColumns();
            self::runMigrations();
        }

        $pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
    }

    /**
     * Idempotently ensures columns from removed pre-001 legacy migrations exist
     * on older SQLite databases (where ALTER TABLE ADD COLUMN cannot use IF NOT EXISTS).
     */
    public static function ensureLegacyColumns(): void {
        $pdo = self::getConnection();
        $checks = [
            'api_tokens' => [
                'last_used_at' => 'DATETIME DEFAULT NULL',
            ],
            'user_passkeys' => [
                'last_used_at' => 'DATETIME DEFAULT NULL',
            ],
            'users' => [
                'last_login_at' => 'DATETIME DEFAULT NULL',
            ],
            'trips' => [
                'is_skipper' => 'BOOLEAN DEFAULT 1',
            ],
        ];

        foreach ($checks as $table => $columns) {
            $tblStmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name");
            $tblStmt->execute(['name' => $table]);
            if (!$tblStmt->fetchColumn()) {
                continue;
            }

            $existing = [];
            foreach ($pdo->query("PRAGMA table_info({$table})")->fetchAll() as $col) {
                $existing[(string)$col['name']] = true;
            }

            foreach ($columns as $colName => $definition) {
                if (!isset($existing[$colName])) {
                    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$colName} {$definition}");
                }
            }
        }
    }

    /**
     * Marks all existing migration files as applied (used when initial schema already includes them)
     */
    public static function markAllMigrationsAsApplied(): void {
        $pdo = self::getConnection();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            migration VARCHAR(255) NOT NULL UNIQUE,
            applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )');

        $migrationsDir = defined('MIGRATIONS_PATH') ? MIGRATIONS_PATH : dirname(__DIR__, 2) . '/db/migrations';
        if (!is_dir($migrationsDir)) {
            return;
        }

        $files = glob($migrationsDir . '/*.sql');
        if (empty($files)) {
            return;
        }

        $stmt = $pdo->prepare('INSERT OR IGNORE INTO migrations (migration) VALUES (:migration)');
        foreach ($files as $file) {
            $stmt->execute(['migration' => basename($file)]);
        }
    }

    /**
     * Runs any pending migrations
     * 
     * @param callable|null $logger Optional callback for logging messages
     * @return array List of newly applied migration file names
     */
    public static function runMigrations(?callable $logger = null): array {
        $pdo = self::getConnection();

        // Ensure migrations table exists
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            migration VARCHAR(255) NOT NULL UNIQUE,
            applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )');

        $applied = [];
        $stmt = $pdo->query('SELECT migration FROM migrations');
        $executedMigrations = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $migrationsDir = defined('MIGRATIONS_PATH') ? MIGRATIONS_PATH : dirname(__DIR__, 2) . '/db/migrations';
        if (!is_dir($migrationsDir)) {
            return $applied;
        }

        $files = glob($migrationsDir . '/*.sql') ?: [];
        sort($files);

        foreach ($files as $file) {
            $filename = basename($file);
            if (in_array($filename, $executedMigrations, true)) {
                continue;
            }

            if ($logger) {
                $logger("Applying migration: {$filename}...");
            }

            $sql = file_get_contents($file);

            // Disable foreign_keys outside the transaction so SQLite table-rebuild
            // migrations (CREATE/COPY/DROP/RENAME) do not trigger ON DELETE CASCADE.
            $pdo->exec('PRAGMA foreign_keys = OFF;');
            try {
                $pdo->beginTransaction();

                if (!empty(trim($sql))) {
                    $pdo->exec($sql);
                }

                $insertStmt = $pdo->prepare('INSERT OR IGNORE INTO migrations (migration) VALUES (:migration)');
                $insertStmt->execute(['migration' => $filename]);

                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            } finally {
                $pdo->exec('PRAGMA foreign_keys = ON;');
            }

            $applied[] = $filename;

            if ($logger) {
                $logger("Applied: {$filename}");
            }
        }

        $pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);

        return $applied;
    }
}
