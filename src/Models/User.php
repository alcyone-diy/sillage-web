<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class User {
    public int $id;
    public string $username;
    public string $email;
    public string $password_hash;
    public bool $is_admin = false;
    public int $session_version = 1;
    public ?string $last_login_at = null;
    public string $created_at;

    public function isAdmin(): bool {
        return (bool)$this->is_admin;
    }

    public static function findByUsername(string $username): ?User {
        $username = trim($username);
        if ($username === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = LOWER(:username) LIMIT 1');
        $stmt->execute(['username' => $username]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $user = $stmt->fetch();
        return $user ?: null;
    }
    public static function findByEmail(string $email): ?User {
        $email = trim($email);
        if ($email === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $stmt->execute(['email' => $email]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * Resolves an identifier unambiguously: anything containing '@' is matched
     * against emails only, everything else against usernames only. This prevents
     * an account whose username mimics another user's email from being returned.
     */
    public static function findByUsernameOrEmail(string $identifier): ?User {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }
        return str_contains($identifier, '@')
            ? self::findByEmail($identifier)
            : self::findByUsername($identifier);
    }

    public static function findById(int $id): ?User {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function create(string $username, string $email, string $password): ?User {
        $username = trim($username);
        $email = strtolower(trim($email));
        if ($username === '' || $email === '' || $password === '') {
            return null;
        }
        // Prevent case-only email or username duplicates (SQLite UNIQUE is case-sensitive by default)
        if (self::findByEmail($email) !== null || self::findByUsername($username) !== null) {
            return null;
        }

        $pdo = Database::getConnection();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare('INSERT INTO users (username, email, password_hash, last_login_at) VALUES (:username, :email, :password_hash, CURRENT_TIMESTAMP)');
        try {
            $stmt->execute([
                'username' => $username,
                'email' => $email,
                'password_hash' => $hash
            ]);
            return self::findById((int)$pdo->lastInsertId());
        } catch (\PDOException $e) {
            // Probably unique constraint violation
            return null;
        }
    }

    public static function updateLastLogin(int $userId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id');
        try {
            return $stmt->execute(['id' => $userId]);
        } catch (\PDOException $e) {
            return false;
        }
    }

    /**
     * Signs the user out everywhere: bumps session_version (invalidating every
     * existing web session) and deletes all API tokens, atomically.
     */
    public function revokeAllSessions(): bool {
        $pdo = Database::getConnection();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = :id')
                ->execute(['id' => $this->id]);
            $pdo->prepare('DELETE FROM api_tokens WHERE user_id = :id')
                ->execute(['id' => $this->id]);
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return false;
        }

        // Re-read rather than assuming +1: a concurrent revocation may have bumped it too
        $stmt = $pdo->prepare('SELECT session_version FROM users WHERE id = :id');
        $stmt->execute(['id' => $this->id]);
        $this->session_version = (int)$stmt->fetchColumn();
        return true;
    }

    public function update(string $username, string $passwordHash): bool {
        $username = trim($username);
        if ($username === '') {
            return false;
        }
        $existing = self::findByUsername($username);
        if ($existing !== null && $existing->id !== $this->id) {
            return false;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET username = :username, password_hash = :password_hash WHERE id = :id');
        try {
            $ok = $stmt->execute([
                'username' => $username,
                'password_hash' => $passwordHash,
                'id' => $this->id
            ]);
            if ($ok) {
                $this->username = $username;
                $this->password_hash = $passwordHash;
            }
            return $ok;
        } catch (\PDOException $e) {
            return false;
        }
    }
}
