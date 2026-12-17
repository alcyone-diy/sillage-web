<?php
/**
 * Zero-dependency CLI test suite for Sillage Web.
 * Usage: php tests/run.php
 *
 * Uses an isolated temporary SQLite database and GPX directory; never touches db/journal.sqlite.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

error_reporting(E_ALL);
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

$tmpDir = sys_get_temp_dir() . '/sillage_tests_' . uniqid('', true);
mkdir($tmpDir, 0755, true);

register_shutdown_function(function () use ($tmpDir): void {
    if (!is_dir($tmpDir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($tmpDir);
});

define('BASE_PATH', dirname(__DIR__));
define('SRC_PATH', BASE_PATH . '/src');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('BASE_URL', '');
define('DATA_PATH', $tmpDir . '/data');
define('GPX_PATH', DATA_PATH . '/trips');
define('DB_PATH', $tmpDir . '/test.sqlite');
define('SCHEMA_PATH', BASE_PATH . '/db/schema.sql');
define('MIGRATIONS_PATH', BASE_PATH . '/db/migrations');
define('STATS_CALC_INTERVAL', 300);
define('MAP_POINT_INTERVAL', 60);
define('TURNSTILE_SITE_KEY', '');
define('TURNSTILE_SECRET_KEY', '');
define('RATE_LIMIT_SECRET', bin2hex(random_bytes(32)));

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = SRC_PATH . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

function __(string $key): string {
    return \App\Utils\Translator::get($key);
}

$passed = 0;
$failed = 0;
$skipped = 0;

function assertTrue(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
        );
    }
}

function test(string $name, callable $fn): void {
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  [PASS] {$name}\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "  [FAIL] {$name}: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    }
}

function skipTest(string $name, string $reason): void {
    global $skipped;
    $skipped++;
    echo "  [SKIP] {$name} ({$reason})\n";
}

echo "Running Sillage Web test suite...\n\n";

// Bootstrap DB & Translator
\App\Utils\Database::initIfNeeded();
\App\Utils\Translator::init();
$_SESSION = [];

$pdo = \App\Utils\Database::getConnection();
$pdo->exec("INSERT INTO users (username, email, password_hash) VALUES ('Éric', 'eric@example.com', 'h1')");
$ericId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO users (username, email, password_hash) VALUES ('élise', 'elise@example.com', 'h2')");
$eliseId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO users (username, email, password_hash) VALUES ('charlie', 'charlie@example.com', 'h3')");
$charlieId = (int)$pdo->lastInsertId();

// --- 1. Database & Migrations ---
test('Database init & migrations are idempotent', function () use ($pdo): void {
    \App\Utils\Database::initIfNeeded();
    $migs = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(in_array('001_add_boats.sql', $migs, true), '001_add_boats.sql missing');
    assertTrue(in_array('002_add_boat_coowners.sql', $migs, true), '002_add_boat_coowners.sql missing');
    assertTrue(in_array('003_add_user_is_admin.sql', $migs, true), '003_add_user_is_admin.sql missing');
    assertTrue(in_array('004_add_boat_equipment.sql', $migs, true), '004_add_boat_equipment.sql missing');
    assertTrue(in_array('005_drop_boat_equipment_location.sql', $migs, true), '005_drop_boat_equipment_location.sql missing');

    // Verify SQLite WAL, busy_timeout, and user_version fast-path
    assertSame('wal', strtolower((string)$pdo->query('PRAGMA journal_mode')->fetchColumn()), 'SQLite should use WAL journal mode');
    assertSame(5000, (int)$pdo->query('PRAGMA busy_timeout')->fetchColumn(), 'SQLite busy_timeout should be 5000ms');
    assertSame(\App\Utils\Database::SCHEMA_VERSION, (int)$pdo->query('PRAGMA user_version')->fetchColumn(), 'PRAGMA user_version should match SCHEMA_VERSION');

    // Ensure SCHEMA_VERSION is always >= highest numbered migration in db/migrations/
    $maxMigNum = 0;
    foreach (glob(MIGRATIONS_PATH . '/*.sql') ?: [] as $file) {
        if (preg_match('/^(\d+)_/', basename($file), $m)) {
            $maxMigNum = max($maxMigNum, (int)$m[1]);
        }
    }
    assertSame($maxMigNum, \App\Utils\Database::SCHEMA_VERSION, 'Database::SCHEMA_VERSION must match latest migration number (' . $maxMigNum . ')');
});

test('User is_admin flag controls Auth::isAdmin()', function () use ($pdo, $ericId, $eliseId): void {
    assertTrue(!\App\Core\Auth::isAdmin($ericId), 'New user should not be admin by default');
    assertTrue(!\App\Core\Auth::isAdmin($eliseId), 'Second user should not be admin by default');

    $pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$eliseId]);
    assertTrue(\App\Core\Auth::isAdmin($eliseId), 'Promoted user should be admin');
    assertTrue(!\App\Core\Auth::isAdmin($ericId), 'Unpromoted user id 1 should not be admin');

    $pdo->prepare('UPDATE users SET is_admin = 0 WHERE id = ?')->execute([$eliseId]);
    assertTrue(!\App\Core\Auth::isAdmin($eliseId), 'Demoted user should no longer be admin');
});

// --- 2. Core: Router, Auth, Csrf ---
test('Router dispatches GET/POST/HEAD and supports middleware short-circuiting', function (): void {
    $router = new \App\Core\Router();
    $hits = [];
    $router->addMiddleware(fn(string $path, string $method): bool => $path !== 'blocked');
    $router->get('ping', function () use (&$hits): void { $hits[] = 'get:ping'; });
    $router->post('ping', function () use (&$hits): void { $hits[] = 'post:ping'; });
    $router->get('blocked', function () use (&$hits): void { $hits[] = 'blocked'; });

    $router->dispatch('ping', 'GET');
    $router->dispatch('ping', 'HEAD');
    $router->dispatch('ping', 'POST');
    $router->dispatch('blocked', 'GET');

    assertSame(['get:ping', 'get:ping', 'post:ping'], $hits, 'Router dispatch sequence mismatch');
});

test('Auth URL & redirect sanitizers block unsafe inputs', function (): void {
    assertSame('?route=dashboard', \App\Core\Auth::sanitizeLocalRedirect('https://evil.com/phish'), 'External redirect not blocked');
    assertSame('?route=dashboard', \App\Core\Auth::sanitizeLocalRedirect('//evil.com'), 'Protocol-relative redirect not blocked');
    assertSame('?route=dashboard', \App\Core\Auth::sanitizeLocalRedirect('/\\evil.com'), 'Backslash redirect not blocked');
    assertSame('?route=dashboard', \App\Core\Auth::sanitizeLocalRedirect("/about\x00evil"), 'Control-char redirect not blocked');
    assertSame('?route=trip&id=4', \App\Core\Auth::sanitizeLocalRedirect('?route=trip&id=4'), 'Local query redirect rejected');
    assertSame('/about', \App\Core\Auth::sanitizeLocalRedirect('/about'), 'Local path redirect rejected');
    assertSame(
        '?route=login&redirect=' . rawurlencode('?route=boat&id=1&tab=provisions'),
        \App\Core\Auth::buildLoginRedirectUrl('GET', 'route=boat&id=1&tab=provisions'),
        'GET boat provisions URL should be preserved across login redirect'
    );
    assertSame('?route=login', \App\Core\Auth::buildLoginRedirectUrl('POST', 'route=boat_provision_delete'), 'POST requests must not be preserved as post-login redirect');
    assertSame('?route=login', \App\Core\Auth::buildLoginRedirectUrl('GET', 'route=login'), 'Login route must not loop in redirect');
    assertSame('?route=login', \App\Core\Auth::buildLoginRedirectUrl('GET', ''), 'Empty query string falls back to plain login');

    assertSame(null, \App\Core\Auth::sanitizeExternalUrl('javascript:alert(1)'), 'javascript: URL not blocked');
    assertSame(null, \App\Core\Auth::sanitizeExternalUrl('ftp://example.com'), 'Non-http URL not blocked');
    assertSame('https://example.com/photos', \App\Core\Auth::sanitizeExternalUrl('https://example.com/photos'), 'Valid https URL rejected');

    assertTrue(\App\Core\Auth::isAllowedOAuthRedirectUri('sillage://auth/callback'), 'sillage://auth/callback should be allowed');
    assertTrue(!\App\Core\Auth::isAllowedOAuthRedirectUri('sillage://evil/steal'), 'Arbitrary sillage:// host/path must be rejected');
    assertTrue(!\App\Core\Auth::isAllowedOAuthRedirectUri('sillage://auth/callback#frag'), 'Fragment in redirect_uri must be rejected');
    assertTrue(!\App\Core\Auth::isAllowedOAuthRedirectUri('sillage://auth/callback?extra=1'), 'Query string in redirect_uri must be rejected');
    assertTrue(!\App\Core\Auth::isAllowedOAuthRedirectUri('https://evil.com/steal'), 'https:// OAuth redirect must be rejected');
});

test('Csrf generates, verifies, and renders hidden input field', function (): void {
    $token = \App\Core\Csrf::token();
    assertTrue(strlen($token) === 64, 'CSRF token should be 64 hex chars');
    assertTrue(\App\Core\Csrf::verify($token), 'Valid CSRF token rejected');
    assertTrue(!\App\Core\Csrf::verify('invalid'), 'Invalid CSRF token accepted');
    assertTrue(str_contains(\App\Core\Csrf::field(), 'name="_csrf"'), 'CSRF hidden input missing');
});

test('ApiToken stores SHA-256 hashes and seamlessly upgrades legacy plaintext tokens', function () use ($pdo, $ericId): void {
    $plain = \App\Models\ApiToken::create($ericId, 'iPhone');
    assertTrue(is_string($plain) && strlen($plain) === 64, 'Plain token should be 64 hex chars');

    $stored = (string)$pdo->query("SELECT token FROM api_tokens WHERE device_name = 'iPhone'")->fetchColumn();
    assertTrue(str_starts_with($stored, 'sha256:'), 'Stored token must be SHA-256 prefixed');
    assertTrue($stored !== $plain, 'Stored token must not be plaintext');
    assertSame($ericId, (int)\App\Models\ApiToken::findByPlainToken($plain)->user_id, 'Hashed token lookup failed');
    assertSame(null, \App\Models\ApiToken::findByPlainToken($stored), 'Passing raw stored hash must not authenticate');

    // Legacy plaintext token auto-upgrades on first lookup
    $legacyPlain = 'legacy_plain_token_abc123';
    $pdo->prepare('INSERT INTO api_tokens (user_id, token, device_name) VALUES (?, ?, ?)')->execute([$ericId, $legacyPlain, 'OldScript']);
    assertSame($ericId, (int)\App\Models\ApiToken::findByPlainToken($legacyPlain)->user_id, 'Legacy token lookup failed');
    $upgraded = (string)$pdo->query("SELECT token FROM api_tokens WHERE device_name = 'OldScript'")->fetchColumn();
    assertSame(\App\Models\ApiToken::hash($legacyPlain), $upgraded, 'Legacy token was not upgraded in place');

    // Batch migration helper
    $pdo->prepare('INSERT INTO api_tokens (user_id, token, device_name) VALUES (?, ?, ?)')->execute([$ericId, 'another_legacy', 'OldScript2']);
    assertSame(1, \App\Models\ApiToken::hashAllLegacyTokens(), 'Batch legacy token hashing count mismatch');
    assertSame(0, \App\Models\ApiToken::hashAllLegacyTokens(), 'Batch legacy token hashing should be idempotent');
});

// --- 3. Boats, Co-owners & Trips ---
test('Boat creation normalizes comma decimals and year bounds', function () use ($ericId): void {
    $boat = \App\Models\Boat::create($ericId, [
        'name' => 'Étoile',
        'boat_type' => 'sailboat',
        'builder' => 'Pogo',
        'model' => '30',
        'year' => '9999',
        'length_m' => '9,14',
        'draft_m' => '1,95',
    ]);
    assertTrue($boat !== null, 'Boat creation failed');
    assertSame(null, $boat->year, 'Out-of-range year should become null');
    assertSame(9.14, $boat->length_m, 'Comma decimal length_m mismatch');
    assertSame(1.95, $boat->draft_m, 'Comma decimal draft_m mismatch');
    $boat->delete();
});

test('Boats, co-owners, UTF-8 trip linking, JOIN resolution, and history preservation', function () use ($ericId, $eliseId, $charlieId, $pdo): void {
    // Pre-existing unlinked trips with accented names + a borrowed boat trip
    $old1 = \App\Models\Trip::create($ericId, 'Old 1', '2025-07-01', '2025-07-02', 'étoile', null, 'private', true, null);
    $old2 = \App\Models\Trip::create($ericId, 'Old 2', '2025-08-01', '2025-08-01', '  ÉTOILE  ', null, 'private', false, null);
    $borrowed = \App\Models\Trip::create($ericId, 'Borrowed', '2025-09-01', '2025-09-03', 'Dufour 360', null, 'private', true, null);

    $boat = \App\Models\Boat::create($ericId, ['name' => 'Étoile', 'boat_type' => 'sailboat', 'year' => '2018']);
    assertSame(2, \App\Models\Trip::countUnlinkedByBoatName($ericId, $boat->name), 'UTF-8 unlinked count mismatch');
    assertSame(2, \App\Models\Trip::linkUnlinkedByBoatName($ericId, $boat->id, $boat->name), 'UTF-8 link count mismatch');
    assertSame(null, \App\Models\Trip::findById($borrowed->id)->boat_id, 'Borrowed trip must stay unlinked');

    // Filtered dashboard stats
    $globalStats = \App\Models\Trip::getUserStats($ericId);
    $boatStats = \App\Models\Trip::getUserStats($ericId, $boat->id);
    assertSame(3, $globalStats['total_trips'], 'Global trips count mismatch');
    assertSame(2, $boatStats['total_trips'], 'Filtered boat trips count mismatch');
    assertSame(1, $boatStats['skipper_trips'], 'Filtered skipper count mismatch');
    assertSame(1, $boatStats['crew_trips'], 'Filtered crew count mismatch');

    // Co-owner permissions & privacy
    assertTrue(!$boat->addCoowner($ericId), 'Existing member cannot be added twice');
    assertTrue($boat->addCoowner($eliseId), 'Adding co-owner failed');
    assertTrue(!$boat->addCoowner($eliseId), 'Duplicate co-owner should fail');
    assertTrue($boat->hasAccess($eliseId), 'Co-owner access check failed');
    assertTrue(!$boat->hasAccess($charlieId), 'Non-member should not have access');
    $members = $boat->getMembers();
    assertSame(2, count($members), 'Members count mismatch (Eric + élise)');
    assertTrue(!array_key_exists('email', $members[0]), 'Member email should not be exposed');

    $eliseTrip = \App\Models\Trip::create($eliseId, 'Elise Nav', '2026-05-01', '2026-05-02', $boat->name, null, 'private', true, $boat->id);
    assertSame(2, count(\App\Models\Trip::findByBoatId($boat->id, $ericId)), 'Owner trip isolation failed');
    assertSame(1, count(\App\Models\Trip::findByBoatId($boat->id, $eliseId)), 'Co-owner trip isolation failed');

    // Rename syncs trips.boat_name AND JOIN resolves boats.name
    $boat->updateFromArray(['name' => 'Étoile II', 'boat_type' => 'sailboat', 'year' => '2018']);
    assertSame('Étoile II', $pdo->query('SELECT boat_name FROM trips WHERE id = ' . $old1->id)->fetchColumn(), 'trips.boat_name sync failed');
    assertSame('Étoile II', \App\Models\Trip::findById($eliseTrip->id)->boat_name, 'Co-owner trip name not updated');
    assertSame('Dufour 360', \App\Models\Trip::findById($borrowed->id)->boat_name, 'Borrowed trip should be untouched');

    // Leaving co-ownership preserves boat_name and unlinks trip
    assertSame(true, $boat->leaveCoownership($eliseId), 'Co-owner should be able to leave');
    $eliseAfter = \App\Models\Trip::findById($eliseTrip->id);
    assertSame(null, $eliseAfter->boat_id, 'Leaving member trip should be unlinked');
    assertSame('Étoile II', $eliseAfter->boat_name, 'Leaving member trip should preserve boat_name');

    // Creator leaving a shared boat transfers ownership to remaining co-owner
    $boat->addCoowner($eliseId);
    assertSame(2, $boat->getMemberCount(), 'Boat should have 2 equal members');
    assertSame(true, $boat->hasCoowners(), 'Boat should report hasCoowners=true');
    assertSame(false, $boat->canDelete($ericId), 'Neither member can delete while shared');
    assertSame(false, $boat->canDelete($eliseId), 'Neither member can delete while shared');
    assertSame(true, $boat->leaveCoownership($ericId), 'Creator should be able to leave when co-owner exists');
    $transferred = \App\Models\Boat::findById($boat->id);
    assertSame(1, $transferred->getMemberCount(), '1 member remaining after leave');
    assertSame(false, $transferred->hasAccess($ericId), 'Leaving member no longer has access');
    assertSame(true, $transferred->canDelete($eliseId), 'Last remaining member can delete boat');
    assertSame(false, $transferred->hasCoowners(), 'No remaining co-owners after leave');
    assertSame(false, $transferred->leaveCoownership($eliseId), 'Sole owner cannot leave without deleting');
    $boat = $transferred;

    // Deleting boat preserves boat_name on owner trips
    $boat->delete();
    $old1After = \App\Models\Trip::findById($old1->id);
    assertSame(null, $old1After->boat_id, 'Deleted boat trip should be unlinked');
    assertSame('Étoile II', $old1After->boat_name, 'Deleted boat trip should preserve boat_name');
});

test('BoatEquipment CRUD, URL sanitization, date alerts, summary, and cascade delete', function () use ($ericId): void {
    $boat = \App\Models\Boat::create($ericId, ['name' => 'Alcyone Eq']);

    $eq1 = \App\Models\BoatEquipment::create($boat->id, [
        'name' => 'Fusées de détresse',
        'category' => 'safety',
        'quantity' => '3',
        'status' => 'good',
        'purchase_price' => '25,50',
        'warranty_end_date' => '2027-06-01',
        'expiry_date' => '2026-11-01',
        'next_service_date' => '2026-12-20',
        'manual_url' => 'javascript:alert(1)',
    ]);
    assertTrue($eq1 !== null, 'Equipment creation failed');
    assertSame(3, $eq1->quantity, 'Quantity mismatch');
    assertSame(25.5, $eq1->purchase_price, 'Comma price mismatch');
    assertSame(null, $eq1->manual_url, 'javascript: manual_url must be rejected');
    assertSame('expired', $eq1->getExpiryAlert('2026-12-05'), 'Expired alert expected');
    assertSame('soon', $eq1->getServiceAlert('2026-12-05'), 'Service soon alert expected');
    assertTrue($eq1->isUnderWarranty('2026-12-05'), 'Warranty should be active');

    $eq2 = \App\Models\BoatEquipment::create($boat->id, [
        'name' => 'VHF Fixe',
        'category' => 'electronics',
        'quantity' => '1',
        'status' => 'good',
        'purchase_price' => '300',
        'manual_url' => 'https://example.com/vhf.pdf',
    ]);
    assertSame('https://example.com/vhf.pdf', $eq2->manual_url, 'Valid manual URL rejected');

    $list = \App\Models\BoatEquipment::findAllByBoat($boat->id);
    $summary = \App\Models\BoatEquipment::summarize($list, '2026-12-05');
    assertSame(2, $summary['total_items'], 'Equipment total_items mismatch');
    assertSame(1, $summary['alerts_count'], 'Equipment alerts_count mismatch');
    assertSame(376.5, $summary['total_value'], 'Equipment total_value mismatch (3*25.5 + 300)');

    // Cascade delete when boat is deleted
    $boat->delete();
    assertSame(0, count(\App\Models\BoatEquipment::findAllByBoat($boat->id)), 'Equipment should cascade delete with boat');
});

// --- 4. GpxTrackService ---
test('GpxTrackService cleans invalid uploads and recalculates dates on delete', function () use ($ericId, $tmpDir): void {
    $trip = \App\Models\Trip::create($ericId, 'GPX Test', null, null, 'Alcyone', null, 'private', true, null);

    $emptyFile = $tmpDir . '/empty.gpx';
    file_put_contents($emptyFile, '   ');
    $res = \App\Services\GpxTrackService::attachUploadedFile($trip, $emptyFile, 'empty.gpx');
    assertSame('invalid_gpx', $res['status'], 'Empty file should be rejected');
    assertTrue(!is_dir(GPX_PATH . '/' . $ericId . '/' . $trip->id), 'Empty dir should be cleaned');

    $tripDir = GPX_PATH . '/' . $ericId . '/' . $trip->id;
    mkdir($tripDir, 0755, true);
    $s1 = \App\Models\TripStep::create($trip->id, 'Day 1', 0);
    $s2 = \App\Models\TripStep::create($trip->id, 'Day 5', 1);
    file_put_contents($tripDir . '/a.gpx', 'g1');
    file_put_contents($tripDir . '/track_' . $s1->id . '.json', '{}');
    file_put_contents($tripDir . '/b.gpx', 'g2');
    file_put_contents($tripDir . '/track_' . $s2->id . '.json', '{}');

    \App\Models\GpxTrack::create($s1->id, $ericId . '/' . $trip->id . '/a.gpx', [
        'file_hash' => 'hash_a', 'track_uuid' => null,
        'start_time' => '2026-07-01 10:00:00', 'end_time' => '2026-07-01 15:00:00',
        'distance_meters' => 10000, 'duration_seconds' => 18000, 'avg_speed_knots' => 5.0, 'max_speed_knots' => 7.0,
    ]);
    \App\Models\GpxTrack::create($s2->id, $ericId . '/' . $trip->id . '/b.gpx', [
        'file_hash' => 'hash_b', 'track_uuid' => null,
        'start_time' => '2026-07-05 09:00:00', 'end_time' => '2026-07-05 14:00:00',
        'distance_meters' => 12000, 'duration_seconds' => 18000, 'avg_speed_knots' => 5.5, 'max_speed_knots' => 8.0,
    ]);

    \App\Services\GpxTrackService::recalculateTripDates($trip);
    $trip = \App\Models\Trip::findById($trip->id);
    assertSame('2026-07-01', $trip->start_date, 'Start date after 2 tracks mismatch');
    assertSame('2026-07-05', $trip->end_date, 'End date after 2 tracks mismatch');

    \App\Services\GpxTrackService::deleteStep($trip, $s2->id);
    $trip = \App\Models\Trip::findById($trip->id);
    assertSame('2026-07-01', $trip->end_date, 'End date should shrink after deleting step 2');

    \App\Services\GpxTrackService::deleteStep($trip, $s1->id);
    $trip = \App\Models\Trip::findById($trip->id);
    assertSame(null, $trip->start_date, 'Start date should reset to null');
    assertSame(null, $trip->end_date, 'End date should reset to null');
    assertTrue(!is_dir($tripDir), 'Trip directory should be removed when empty');
});

if (function_exists('simplexml_load_string')) {
    test('GpxParser parses valid GPX and ignores corrupted XML/timestamps safely', function () use ($tmpDir, $ericId): void {
        $badXml = $tmpDir . '/bad.gpx';
        file_put_contents($badXml, '<gpx><broken');
        assertSame(null, \App\Utils\GpxParser::parse($badXml), 'Malformed XML should return null');

        $validGpx = $tmpDir . '/ok.gpx';
        file_put_contents($validGpx, '<?xml version="1.0"?><gpx><trk><trkseg>'
            . '<trkpt lat="46.15" lon="-1.15"><time>2026-07-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.16" lon="-1.16"><time>NOT_A_DATE</time></trkpt>'
            . '<trkpt lat="46.17" lon="-1.17"><time>2026-07-01T10:10:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        $parsed = \App\Utils\GpxParser::parse($validGpx);
        assertTrue($parsed !== null && $parsed['distance_meters'] > 0, 'Valid GPX should parse cleanly');

        // DTD / XXE / entity expansion payloads must be rejected upfront
        $dtdGpx = $tmpDir . '/xxe.gpx';
        file_put_contents($dtdGpx, '<?xml version="1.0"?><!DOCTYPE gpx [<!ENTITY lol "lol">]><gpx><trk><trkseg>'
            . '<trkpt lat="46.15" lon="-1.15"><time>2026-07-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.16" lon="-1.16"><time>2026-07-01T10:10:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        assertSame(null, \App\Utils\GpxParser::parse($dtdGpx), 'GPX with DOCTYPE/ENTITY must be rejected');

        // Size limit enforcement in GpxParser and GpxTrackService
        assertSame(null, \App\Utils\GpxParser::parse($validGpx, 50), 'Oversized GPX must be rejected by GpxParser');
        $sizeTrip = \App\Models\Trip::create($ericId, 'Size Limit Test', null, null, 'Alcyone', null, 'private', true, null);
        $tooBig = \App\Services\GpxTrackService::attachUploadedFile($sizeTrip, $validGpx, 'big.gpx', null, 50);
        assertSame('file_too_large', $tooBig['status'], 'Oversized upload must return file_too_large');
        assertTrue(!is_dir(\App\Services\GpxTrackService::getTripStorageDir($sizeTrip->id)), 'Oversized upload must not create trip dir');

        // Out-of-bounds coordinates must be ignored
        $oobGpx = $tmpDir . '/oob.gpx';
        file_put_contents($oobGpx, '<?xml version="1.0"?><gpx><trk><trkseg>'
            . '<trkpt lat="999.0" lon="-1.15"><time>2026-07-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.16" lon="-250.0"><time>2026-07-01T10:10:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        assertSame(null, \App\Utils\GpxParser::parse($oobGpx), 'GPX with only out-of-range coordinates must return null');

        // Upload filename hardening: always store as .gpx and strip dots/unsafe chars from stem
        $extTrip = \App\Models\Trip::create($ericId, 'Ext Hardening', null, null, 'Alcyone', null, 'private', true, null);
        $polyglot = $tmpDir . '/evil.php';
        file_put_contents($polyglot, '<?xml version="1.0"?><gpx><trk><trkseg>'
            . '<trkpt lat="46.20" lon="-1.20"><time>2026-07-02T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.21" lon="-1.21"><time>2026-07-02T10:15:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        $up1 = \App\Services\GpxTrackService::attachUploadedFile($extTrip, $polyglot, 'evil.php');
        assertSame('ok', $up1['status'], 'Valid GPX named .php should still parse and attach');
        $tracks1 = \App\Models\GpxTrack::findByTripStepId($up1['step']->id);
        assertSame(1, count($tracks1), 'Track row should exist');
        assertTrue(str_ends_with($tracks1[0]->file_path, '_evil.gpx'), 'Stored file must have forced .gpx extension');
        assertTrue(!str_contains($tracks1[0]->file_path, '.php'), 'Stored file path must never contain .php');

        $doubleExt = $tmpDir . '/shell.php.gpx';
        file_put_contents($doubleExt, '<?xml version="1.0"?><gpx><trk><trkseg>'
            . '<trkpt lat="46.22" lon="-1.22"><time>2026-07-03T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.23" lon="-1.23"><time>2026-07-03T10:15:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        $up2 = \App\Services\GpxTrackService::attachUploadedFile($extTrip, $doubleExt, 'shell.php.gpx');
        assertSame('ok', $up2['status'], 'Valid GPX with double extension should attach');
        $tracks2 = \App\Models\GpxTrack::findByTripStepId($up2['step']->id);
        assertTrue(str_ends_with($tracks2[0]->file_path, '_shell_php.gpx'), 'Dots in stem must be sanitized');
        assertTrue(!str_contains($tracks2[0]->file_path, '.php'), 'Double extension .php must be neutralized');

        // Defense-in-depth .htaccess files must exist in sensitive directories
        foreach (['db/.htaccess', 'src/.htaccess', 'data/.htaccess'] as $relHtaccess) {
            $htPath = BASE_PATH . '/' . $relHtaccess;
            assertTrue(is_file($htPath), "$relHtaccess must exist");
            assertTrue(str_contains((string)file_get_contents($htPath), 'Require all denied'), "$relHtaccess must deny access");
        }
    });
} else {
    skipTest('GpxParser XML parsing', 'php-xml / simplexml not installed in this CLI environment');
}

// --- 5. View rendering in isolated scopes (FR & EN) ---
test('Core views render cleanly in isolated scopes (FR & EN, zero warnings)', function () use ($ericId, $eliseId): void {
    $boat = \App\Models\Boat::create($ericId, ['name' => 'Alcyone', 'boat_type' => 'sailboat']);
    $boat->addCoowner($eliseId);
    $trip = \App\Models\Trip::create($ericId, 'Croisière', '2026-07-01', '2026-07-02', $boat->name, 'Top', 'private', true, $boat->id);

    $render = function (string $viewFile, array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/' . $viewFile;
        return (string)ob_get_clean();
    };

    $_SESSION['user_id'] = $ericId;
    $_SESSION['username'] = 'Éric';

    foreach (['fr', 'en'] as $lang) {
        $_SESSION['lang'] = $lang;
        \App\Utils\Translator::init();

        // Create boat view (strictly without $boat defined!)
        $createBoatHtml = $render('boat_form.php', ['isBoatOwner' => true]);
        assertTrue(str_contains($createBoatHtml, 'name="_csrf"'), "boat_form create missing CSRF ($lang)");

        // Edit boat view
        $editBoatHtml = $render('boat_form.php', ['boat' => $boat, 'isBoatOwner' => true]);
        assertTrue(str_contains($editBoatHtml, 'Alcyone'), "boat_form edit missing boat name ($lang)");

        // Boat detail view across all tabs (overview, trips, equipment, provisions)
        $eqItem = \App\Models\BoatEquipment::create($boat->id, [
            'name' => 'Radeau 6p',
            'category' => 'safety',
            'purchase_price' => '1200',
            'expiry_date' => '2026-11-01',
        ]);
        $provItem = \App\Models\BoatProvision::create($boat->id, [
            'name' => 'Pâtes Penne',
            'brand' => 'Barilla',
            'barcode' => '8076809513753',
            'category' => 'dry',
            'quantity' => '2',
            'unit' => '500 g',
            'expiry_date' => '2026-12-15',
        ]);
        $eqList = \App\Models\BoatEquipment::findAllByBoat($boat->id);
        $provList = \App\Models\BoatProvision::findAllByBoat($boat->id);

        $commonBoatVars = [
            'boat' => $boat,
            'boatMembers' => $boat->getMembers(),
            'hasCoowners' => $boat->hasCoowners(),
            'stats' => $boat->getStats($ericId),
            'trips' => \App\Models\Trip::findByBoatId($boat->id, $ericId),
            'unlinkedMatchingTripsCount' => 0,
            'equipmentList' => $eqList,
            'equipmentSummary' => \App\Models\BoatEquipment::summarize($eqList),
            'provisionsList' => $provList,
            'provisionsSummary' => \App\Models\BoatProvision::summarize($provList),
        ];

        $overviewHtml = $render('boat_view.php', array_merge($commonBoatVars, ['activeTab' => 'overview']));
        assertSame(2, substr_count($overviewHtml, '>É</div>'), "UTF-8 avatar initials broken ($lang)");
        assertTrue(str_contains($overviewHtml, 'boat-tabs-nav'), "boat_view missing tabs nav ($lang)");

        $tripsTabHtml = $render('boat_view.php', array_merge($commonBoatVars, ['activeTab' => 'trips']));
        assertTrue(str_contains($tripsTabHtml, 'Croisière'), "boat_view trips tab missing trip ($lang)");

        $eqTabHtml = $render('boat_view.php', array_merge($commonBoatVars, ['activeTab' => 'equipment']));
        assertTrue(str_contains($eqTabHtml, 'Radeau 6p'), "boat_view equipment tab missing item ($lang)");

        $provTabHtml = $render('boat_view.php', array_merge($commonBoatVars, ['activeTab' => 'provisions']));
        assertTrue(str_contains($provTabHtml, 'Pâtes Penne'), "boat_view provisions tab missing item ($lang)");
        assertTrue(str_contains($provTabHtml, 'scannerPanel'), "boat_view provisions tab missing scanner panel ($lang)");
        assertTrue(str_contains($provTabHtml, 'scanner-fullscreen'), "boat_view provisions tab missing fullscreen scanner class ($lang)");
        assertTrue(str_contains($provTabHtml, 'scannerDlcPanel'), "boat_view provisions tab missing post-scan DLC panel ($lang)");
        assertTrue(str_contains($provTabHtml, 'dlcWheelPicker'), "boat_view provisions tab missing 3-wheel date picker ($lang)");
        assertTrue(str_contains($provTabHtml, 'provisionRemoveModal'), "boat_view provisions tab missing remove lot dialog ($lang)");
        assertTrue(str_contains($provTabHtml, 'scannerNoBarcodePanel'), "boat_view provisions tab missing non-barcode panel ($lang)");
        assertTrue(preg_match('/<script id="provisionsConfig" type="application\/json">(.*?)<\/script>/s', $provTabHtml, $cfgMatch) === 1, "provisionsConfig script missing ($lang)");
        $decodedCfg = json_decode($cfgMatch[1], true);
        assertTrue(is_array($decodedCfg) && !empty($decodedCfg['bulkPresets']) && count($decodedCfg['initialItems'] ?? []) === 1, "provisionsConfig JSON invalid or missing initialItems/bulkPresets ($lang)");

        $eqCreateHtml = $render('boat_equipment_form.php', ['boat' => $boat]);
        assertTrue(str_contains($eqCreateHtml, 'name="_csrf"'), "boat_equipment_form create missing CSRF ($lang)");
        $eqEditHtml = $render('boat_equipment_form.php', ['boat' => $boat, 'equipment' => $eqItem]);
        assertTrue(str_contains($eqEditHtml, 'Radeau 6p'), "boat_equipment_form edit missing item name ($lang)");

        $provCreateHtml = $render('boat_provision_form.php', ['boat' => $boat]);
        assertTrue(str_contains($provCreateHtml, 'name="_csrf"'), "boat_provision_form create missing CSRF ($lang)");
        $provEditHtml = $render('boat_provision_form.php', ['boat' => $boat, 'provision' => $provItem]);
        assertTrue(str_contains($provEditHtml, 'Pâtes Penne'), "boat_provision_form edit missing item name ($lang)");

        $eqItem->delete();
        $provItem->delete();

        // Dashboard + Trip form + Trip view
        $dashHtml = $render('dashboard.php', [
            'trips' => \App\Models\Trip::findAllByUser($ericId),
            'stats' => \App\Models\Trip::getUserStats($ericId),
            'userBoats' => \App\Models\Boat::findAllByUser($ericId),
            'selectedBoat' => null,
        ]);
        assertTrue(str_contains($dashHtml, 'Croisière'), "dashboard missing trip ($lang)");
        assertTrue(str_contains($dashHtml, '?route=boat&id=' . $boat->id), "dashboard missing boat link for known boat ($lang)");

        $tripFormHtml = $render('trip_form.php', [
            'userBoats' => \App\Models\Boat::findAllByUser($ericId),
            'previousBoatNames' => [],
        ]);
        assertTrue(str_contains($tripFormHtml, 'name="_csrf"'), "trip_form missing CSRF ($lang)");

        $tripViewHtml = $render('trip_view.php', [
            'trip' => $trip,
            'links' => [],
            'tracksData' => [],
            'linkedBoat' => $boat,
        ]);
        assertTrue(str_contains($tripViewHtml, 'Alcyone'), "trip_view missing linked boat ($lang)");
    }
});

test('BoatProvision CRUD, barcode FIFO, auto-delete at zero, alerts & OFF category mapping', function () use ($ericId): void {
    $boat = \App\Models\Boat::create($ericId, ['name' => 'GalleyBoat', 'boat_type' => 'sailboat']);

    // Empty name rejected
    assertSame(null, \App\Models\BoatProvision::create($boat->id, ['name' => '   ']), 'Empty provision name should fail');

    // Barcode sanitization
    assertSame('3017620422003', \App\Models\BoatProvision::sanitizeBarcode(' 3017 6204 22003 '), 'Whitespace should be stripped from barcode');
    assertSame('3017620422003', \App\Models\BoatProvision::sanitizeBarcode('3017620422003!@#'), 'Invalid chars should be stripped from barcode');

    // Create two lots with same barcode and different expiry dates
    $laterLot = \App\Models\BoatProvision::create($boat->id, [
        'name' => 'Thon au naturel',
        'brand' => 'Petit Navire',
        'barcode' => '3019081234567',
        'category' => 'canned',
        'quantity' => '2',
        'unit' => '160 g',
        'expiry_date' => '2027-06-01',
    ]);
    $earlierLot = \App\Models\BoatProvision::create($boat->id, [
        'name' => 'Thon au naturel',
        'brand' => 'Petit Navire',
        'barcode' => '3019081234567',
        'category' => 'canned',
        'quantity' => '1',
        'unit' => '160 g',
        'expiry_date' => '2026-12-20',
    ]);
    $expiredItem = \App\Models\BoatProvision::create($boat->id, [
        'name' => 'Yaourt',
        'category' => 'fresh',
        'quantity' => '3',
        'expiry_date' => '2026-11-01',
    ]);

    assertTrue($laterLot !== null && $earlierLot !== null && $expiredItem !== null, 'Provisions should be created');

    // Expiry alerts relative to 2026-12-05
    assertSame(null, $laterLot->getExpiryAlert('2026-12-05'), 'Far expiry should have no alert');
    assertSame('soon', $earlierLot->getExpiryAlert('2026-12-05'), '15-day expiry should be soon');
    assertSame('expired', $expiredItem->getExpiryAlert('2026-12-05'), 'Past expiry should be expired');

    // Summary (both PHP summarize and SQL getSummaryForBoat must agree)
    $all = \App\Models\BoatProvision::findAllByBoat($boat->id);
    $summary = \App\Models\BoatProvision::summarize($all, '2026-12-05');
    $sqlSummary = \App\Models\BoatProvision::getSummaryForBoat($boat->id, '2026-12-05');
    assertSame(3, $summary['total_items'], 'Total items should be 3');
    assertSame(6, $summary['total_units'], 'Total units should be 6');
    assertSame(2, $summary['alerts_count'], 'Alerts count should be 2');
    assertSame($summary, $sqlSummary, 'SQL provision summary must match PHP summarize');

    // SQL equipment summary check as well
    $eqCheck = \App\Models\BoatEquipment::create($boat->id, [
        'name' => 'Fusées',
        'category' => 'safety',
        'quantity' => '2',
        'purchase_price' => '45.5',
        'expiry_date' => '2026-12-20',
    ]);
    $eqAll = \App\Models\BoatEquipment::findAllByBoat($boat->id);
    assertSame(
        \App\Models\BoatEquipment::summarize($eqAll, '2026-12-05'),
        \App\Models\BoatEquipment::getSummaryForBoat($boat->id, '2026-12-05'),
        'SQL equipment summary must match PHP summarize'
    );
    $eqCheck->delete();

    // FIFO lookup by barcode: earlierLot must come first
    $matches = \App\Models\BoatProvision::findByBoatAndBarcode($boat->id, '3019081234567');
    assertSame(2, count($matches), 'Should find 2 lots for barcode');
    assertSame($earlierLot->id, $matches[0]->id, 'FIFO should return earliest expiring lot first');

    // Decrementing quantity 1 -> 0 deletes row automatically and returns snapshot
    $resDel = $earlierLot->adjustQuantity(-1);
    assertSame(true, $resDel['deleted'], 'Quantity reaching 0 should delete provision');
    assertSame(null, $resDel['provision'], 'Deleted provision should be null');
    assertSame('Thon au naturel', $resDel['snapshot']['name'], 'Snapshot should preserve name for undo');
    assertSame(null, \App\Models\BoatProvision::findById($earlierLot->id), 'Deleted row must not exist in DB');

    // Incrementing quantity works
    $resInc = $laterLot->adjustQuantity(2);
    assertSame(false, $resInc['deleted'], 'Increment should not delete');
    assertSame(4, $resInc['provision']->quantity, 'Quantity should be 4');

    // toggleOpened() splits 1 opened unit out of a multi-unit lot
    $split = $laterLot->toggleOpened();
    assertSame(true, $split['split'], 'Opening a lot with qty > 1 should split');
    assertSame(1, $split['opened']->quantity, 'Opened lot should have qty 1');
    assertSame(true, $split['opened']->isOpened(), 'Split lot should be marked opened');
    assertSame(3, $split['remaining']->quantity, 'Remaining unopened lot should have qty 3');
    assertSame(false, $split['remaining']->isOpened(), 'Remaining lot should stay unopened');

    // FIFO with opened priority: opened lot comes first
    $afterSplit = \App\Models\BoatProvision::findByBoatAndBarcode($boat->id, '3019081234567');
    assertSame(2, count($afterSplit), 'Should have 2 lots after split');
    assertSame($split['opened']->id, $afterSplit[0]->id, 'Opened lot must come first in FIFO');

    // Grouping by product merges both lots under one card
    $groups = \App\Models\BoatProvision::groupByProduct(\App\Models\BoatProvision::findAllByBoat($boat->id));
    $tunaGroup = null;
    foreach ($groups as $g) {
        if ($g['key'] === 'bc:3019081234567') {
            $tunaGroup = $g;
        }
    }
    assertTrue($tunaGroup !== null, 'Tuna group should exist');
    assertSame(2, count($tunaGroup['lots']), 'Tuna group should contain 2 lots');
    assertSame(4, $tunaGroup['total_quantity'], 'Tuna group total should be 4');

    // Toggling opened back off on single-unit lot works in-place
    $unopened = $split['opened']->toggleOpened();
    assertSame(false, $unopened['split'], 'Toggling single lot should not split');
    assertSame(false, $unopened['opened']->isOpened(), 'Lot should be back to unopened');
    assertSame(100, $unopened['opened']->getRemainingPct(), 'Unopened lot should be back to 100%');

    // Fill-level (remaining_pct: 100/75/50/25) sanitization, splitting, FIFO priority & grouping
    assertSame(100, \App\Models\BoatProvision::sanitizeRemainingPct(100), '100% stays 100%');
    assertSame(75, \App\Models\BoatProvision::sanitizeRemainingPct(75), '75% stays 75%');
    assertSame(50, \App\Models\BoatProvision::sanitizeRemainingPct(50), '50% stays 50%');
    assertSame(25, \App\Models\BoatProvision::sanitizeRemainingPct(25), '25% stays 25%');
    assertSame(25, \App\Models\BoatProvision::sanitizeRemainingPct(10), 'Low value snaps to 25%');
    assertSame(50, \App\Models\BoatProvision::sanitizeRemainingPct(null, true), 'Opened fallback defaults to 50%');
    assertSame(100, \App\Models\BoatProvision::sanitizeRemainingPct(null, false), 'Sealed fallback defaults to 100%');

    $packLot = \App\Models\BoatProvision::create($boat->id, [
        'name' => 'Pom\'Potes 12x90g',
        'barcode' => '3021762412464',
        'category' => 'snacks',
        'quantity' => 3,
    ]);
    assertSame(100, $packLot->getRemainingPct(), 'New provision defaults to 100%');
    assertSame(100, $packLot->toArray()['remaining_pct'], 'toArray exposes remaining_pct');

    // Setting 75% on a sealed multi-unit lot splits 1 unit out at 75%
    $split75 = $packLot->setRemainingPct(75);
    assertSame(true, $split75['split'], 'Setting <100% on sealed lot with qty > 1 should split');
    assertSame(75, $split75['provision']->getRemainingPct(), 'Split unit should be at 75%');
    assertSame(true, $split75['provision']->isOpened(), 'Split unit at 75% should be marked opened');
    assertSame(2, $split75['remaining']->quantity, 'Remaining sealed lot should have qty 2');
    assertSame(100, $split75['remaining']->getRemainingPct(), 'Remaining lot should stay at 100%');

    // Split a second unit directly at 25% and verify FIFO orders 25% before 75% before 100%
    $split25 = $split75['remaining']->setRemainingPct(25);
    assertSame(true, $split25['split'], 'Second split should detach another unit');
    assertSame(25, $split25['provision']->getRemainingPct(), 'Second split unit should be at 25%');

    $fifoPacks = \App\Models\BoatProvision::findByBoatAndBarcode($boat->id, '3021762412464');
    assertSame(3, count($fifoPacks), 'Should have 3 lots (25%, 75%, 100%)');
    assertSame(25, $fifoPacks[0]->getRemainingPct(), 'FIFO must prioritize 25% first');
    assertSame(75, $fifoPacks[1]->getRemainingPct(), 'FIFO must place 75% second');
    assertSame(100, $fifoPacks[2]->getRemainingPct(), 'FIFO must place 100% last');

    // groupByProduct reports min_opened_pct = 25 and opened_count = 2
    $packGroups = \App\Models\BoatProvision::groupByProduct($fifoPacks);
    assertSame(1, count($packGroups), 'All 3 lots belong to one group');
    assertSame(2, $packGroups[0]['opened_count'], 'Group should report 2 opened lots');
    assertSame(25, $packGroups[0]['min_opened_pct'], 'Group should report lowest opened level (25%)');

    // Updating a single opened lot in-place to 50% and back to 100%
    $upd50 = $split25['provision']->setRemainingPct(50);
    assertSame(false, $upd50['split'], 'Updating single lot should not split');
    assertSame(50, \App\Models\BoatProvision::findById($split25['provision']->id)->getRemainingPct(), 'DB should store 50%');
    $upd100 = $split25['provision']->setRemainingPct(100);
    assertSame(false, $upd100['provision']->isOpened(), 'Setting 100% should clear is_opened');
    assertSame(100, \App\Models\BoatProvision::findById($split25['provision']->id)->getRemainingPct(), 'DB should store 100%');

    // Legacy create with is_opened=1 and no remaining_pct defaults remaining_pct to 50%
    $legacyOpened = \App\Models\BoatProvision::create($boat->id, [
        'name' => 'Huile d\'olive',
        'category' => 'condiments',
        'is_opened' => 1,
    ]);
    assertSame(true, $legacyOpened->isOpened(), 'Legacy opened item should be opened');
    assertSame(50, $legacyOpened->getRemainingPct(), 'Legacy opened item should default to 50%');

    // Group-level edit updates shared product fields across all lots while preserving per-lot DLC & remaining_pct
    $groupLots = \App\Models\BoatProvision::createUnits($boat->id, [
        'name' => 'Coca Zero',
        'brand' => 'Coca',
        'barcode' => '5000112549829',
        'category' => 'other',
        'quantity' => 2,
    ]);
    $groupLots[0]->setExpiryDate('2027-01-10');
    $groupLots[0]->setRemainingPct(75);
    $groupLots[1]->setExpiryDate('2027-06-20');
    assertSame(2, count($groupLots[0]->findGroupMembers()), 'findGroupMembers should find both barcoded lots');
    $updatedRows = $groupLots[0]->updateGroupProductInfo([
        'name' => 'Pack 12 Coca-Cola Zéro',
        'brand' => 'Coca-Cola',
        'barcode' => '5000112549829',
        'category' => 'drinks',
        'unit' => '12 x 33 cl',
        'notes' => 'Coffre bâbord',
    ]);
    assertSame(2, $updatedRows, 'updateGroupProductInfo should update both lots');
    $reloaded0 = \App\Models\BoatProvision::findById($groupLots[0]->id);
    $reloaded1 = \App\Models\BoatProvision::findById($groupLots[1]->id);
    assertSame('Pack 12 Coca-Cola Zéro', $reloaded0->name, 'Lot 0 name updated');
    assertSame('Pack 12 Coca-Cola Zéro', $reloaded1->name, 'Lot 1 name updated');
    assertSame('drinks', $reloaded1->category, 'Lot 1 category updated');
    assertSame('12 x 33 cl', $reloaded1->unit, 'Lot 1 unit updated');
    assertSame('2027-01-10', $reloaded0->expiry_date, 'Lot 0 expiry preserved');
    assertSame(75, $reloaded0->getRemainingPct(), 'Lot 0 remaining_pct preserved');
    assertSame('2027-06-20', $reloaded1->expiry_date, 'Lot 1 expiry preserved');
    assertSame(100, $reloaded1->getRemainingPct(), 'Lot 1 remaining_pct preserved');
    $deletedGroup = $reloaded0->deleteGroup();
    assertSame(2, $deletedGroup, 'deleteGroup should delete all lots in the group');
    assertSame([], \App\Models\BoatProvision::findByBoatAndBarcode($boat->id, '5000112549829'), 'Group barcode should be empty after deleteGroup');

    // createUnits creates individual rows that can each receive a distinct expiry date
    $sauces = \App\Models\BoatProvision::createUnits($boat->id, [
        'name' => 'Sauce Panzani',
        'barcode' => '3038359001111',
        'category' => 'condiments',
        'quantity' => 2,
    ]);
    assertSame(2, count($sauces), 'createUnits(quantity=2) should create 2 individual rows');
    $sauces[0]->setExpiryDate('2027-05-01');
    $sauces[1]->setExpiryDate('2027-09-15');
    assertSame('2027-05-01', \App\Models\BoatProvision::findById($sauces[0]->id)->expiry_date, 'First unit expiry');
    assertSame('2027-09-15', \App\Models\BoatProvision::findById($sauces[1]->id)->expiry_date, 'Second unit expiry');

    // Non-barcode produce/bulk items group UTF-8 case-insensitively (e.g. Œufs / œufs)
    $eggs1 = \App\Models\BoatProvision::createUnits($boat->id, [
        'name' => 'Œufs',
        'category' => 'fresh',
        'quantity' => 6,
        'expiry_date' => '2026-12-28',
    ]);
    $eggs2 = \App\Models\BoatProvision::createUnits($boat->id, [
        'name' => '  œufs ',
        'category' => 'fresh',
        'quantity' => 4,
    ]);
    assertSame(6, count($eggs1), 'Should create 6 egg units');
    assertSame(4, count($eggs2), 'Should create 4 more egg units');
    assertSame($eggs1[0]->getGroupKey(), $eggs2[0]->getGroupKey(), 'UTF-8 non-barcode group keys should match');
    $groupsAfterBulk = \App\Models\BoatProvision::groupByProduct(\App\Models\BoatProvision::findAllByBoat($boat->id));
    $eggGroup = null;
    foreach ($groupsAfterBulk as $g) {
        if ($g['key'] === $eggs1[0]->getGroupKey()) {
            $eggGroup = $g;
        }
    }
    assertTrue($eggGroup !== null && $eggGroup['total_quantity'] === 10, 'UTF-8 non-barcode items must group together with total 10');

    // Language files FR/EN key parity check
    $frKeys = array_keys(require SRC_PATH . '/Lang/fr.php');
    $enKeys = array_keys(require SRC_PATH . '/Lang/en.php');
    assertSame([], array_values(array_diff($frKeys, $enKeys)), 'Keys in fr.php missing from en.php');
    assertSame([], array_values(array_diff($enKeys, $frKeys)), 'Keys in en.php missing from fr.php');

    // Static category icon helper
    assertSame('🥗', \App\Models\BoatProvision::categoryIcon('fresh'), 'Static fresh category icon');
    assertSame('📦', \App\Models\BoatProvision::categoryIcon('unknown'), 'Static fallback category icon');

    // OFF category mapping heuristic
    assertSame('drinks', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['en:plant-based-foods-and-beverages', 'en:beverages', 'en:waters']), 'Drinks mapping');
    assertSame('canned', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['en:plant-based-foods-and-beverages', 'fr:conserves-de-poissons']), 'Canned mapping');
    assertSame('dry', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['en:plant-based-foods-and-beverages', 'en:pastas']), 'Dry mapping');
    assertSame('condiments', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['en:plant-based-foods-and-beverages', 'en:groceries', 'en:sauces', 'en:pasta-sauces', 'fr:sauces-aux-morceaux']), 'Pasta sauce must map to condiments, not drinks');
    assertSame('snacks', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['en:plant-based-foods-and-beverages', 'en:snacks', 'en:chocolates', 'en:milk-chocolates']), 'Milk chocolate must map to snacks, not drinks');
    assertSame('hygiene', \App\Services\OpenFoodFactsService::guessCategoryFromTags(['fr:dentifrices']), 'Hygiene mapping');
    assertSame('other', \App\Services\OpenFoodFactsService::guessCategoryFromTags([]), 'Empty tags fallback');

    $boat->delete();
    assertSame(0, count(\App\Models\BoatProvision::findAllByBoat($boat->id)), 'Cascade delete should clear provisions');
});

test('TripCrew links Sillage users & free-text names and shares trips/stats to member logbooks', function () use ($ericId, $eliseId): void {
    $boat = \App\Models\Boat::create($ericId, ['name' => 'CrewBoat', 'boat_type' => 'sailboat']);
    $boat->addCoowner($eliseId);

    // Suggested coowners for Eric should include élise (with id + username)
    $suggested = \App\Models\TripCrew::getSuggestedCoownersForUser($ericId);
    $suggestedIds = array_column($suggested, 'id');
    $suggestedNames = array_column($suggested, 'username');
    assertTrue(in_array($eliseId, $suggestedIds, true), 'Co-owner élise id should be suggested');
    assertTrue(in_array('élise', $suggestedNames, true), 'Co-owner élise username should be suggested');

    // Create a stranger Sillage user named "sophie" to verify guest collision safety
    $pdo = \App\Utils\Database::getConnection();
    $sophieEmail = 'sophie_' . bin2hex(random_bytes(3)) . '@example.test';
    $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)')->execute([
        'sophie',
        $sophieEmail,
        password_hash('Password123!', PASSWORD_BCRYPT),
    ]);
    $sophieId = (int)$pdo->lastInsertId();

    // Eric logs a private trip as crew, naming élise as skipper (via co-owner user_id) + guest "sophie"
    $trip = \App\Models\Trip::create($ericId, 'Sortie Partagée', '2026-08-01', '2026-08-03', $boat->name, 'Super vent', 'private', false, $boat->id);
    $step = \App\Models\TripStep::create($trip->id, 'Leg 1', 0);
    \App\Models\GpxTrack::create($step->id, $ericId . '/' . $trip->id . '/leg1.gpx', [
        'file_hash' => 'crew_hash_1',
        'track_uuid' => null,
        'start_time' => '2026-08-01 09:00:00',
        'end_time' => '2026-08-01 13:00:00',
        'distance_meters' => 18520.0, // 10 NM
        'duration_seconds' => 14400,
        'avg_speed_knots' => 5.0,
        'max_speed_knots' => 7.0,
    ]);

    $syncRes = \App\Models\TripCrew::syncForTrip($trip->id, $ericId, 'crew', [
        ['type' => 'sillage', 'user_id' => $ericId, 'role' => 'skipper'],    // acting user ignored in extra entries
        ['type' => 'sillage', 'user_id' => $eliseId, 'role' => 'skipper'],   // authorized co-owner by ID
        ['type' => 'sillage', 'user_id' => $eliseId, 'role' => 'crew'],      // duplicate Sillage user ignored
        ['type' => 'sillage', 'user_id' => $sophieId, 'role' => 'crew'],     // forged stranger ID MUST be rejected
        ['type' => 'sillage', 'identifier' => 'missing@example.test', 'role' => 'crew'], // unknown email reported in not_found
        ['type' => 'guest', 'identifier' => 'sophie', 'role' => 'crew'],     // guest named "sophie" MUST NOT link Sillage user "sophie"
    ]);
    assertSame(['missing@example.test'], $syncRes['not_found'], 'Unknown Sillage email should be reported in not_found');
    assertSame(false, $trip->hasAccess($sophieId), 'Guest named sophie and forged stranger user_id must NEVER grant access to stranger Sillage account');

    // élise is not added directly: she is invited, and joins the crew only once she accepts
    assertSame(['élise'], $syncRes['invited'], 'Co-owner élise is invited, not added');
    assertSame(false, $trip->hasAccess($eliseId), 'Invited élise has no access before accepting');
    assertSame(2, count(\App\Models\TripCrew::findByTripId($trip->id)), 'Crew holds only Éric + guest sophie until élise accepts');
    $eliseInvite = \App\Models\Invitation::findPendingForUser($eliseId);
    assertSame(1, count($eliseInvite), 'élise has exactly one pending trip invitation');
    assertSame('skipper', $eliseInvite[0]->role, 'Invitation keeps the proposed skipper role');
    // Re-saving the form while élise is still pending does not duplicate the invitation
    $resync = \App\Models\TripCrew::syncForTrip($trip->id, $ericId, 'crew', [
        ['type' => 'sillage', 'user_id' => $eliseId, 'role' => 'skipper'],
        ['type' => 'guest', 'identifier' => 'sophie', 'role' => 'crew'],
    ]);
    assertSame(['élise'], $resync['invited'], 'A still-pending invitee is reported as invited again');
    assertSame(1, \App\Models\Invitation::countPendingForUser($eliseId), 'No duplicate invitation on re-save');
    assertSame(true, \App\Models\Invitation::accept($eliseInvite[0]->id, $eliseId), 'élise accepts the invitation');

    $crew = \App\Models\TripCrew::findByTripId($trip->id);
    assertSame(3, count($crew), 'Should store 3 crew entries (élise + Éric + guest sophie)');
    assertSame($eliseId, $crew[0]->user_id, 'Skipper élise should be first');
    assertSame('skipper', $crew[0]->role, 'élise should have skipper role');
    $guestEntries = array_values(array_filter($crew, fn($m) => !$m->isLinkedUser()));
    assertSame(1, count($guestEntries), 'Should have 1 unlinked guest entry');
    assertSame('sophie', $guestEntries[0]->name, 'Guest name should be sophie with user_id NULL');

    // Linking a Sillage user explicitly by email (case-insensitive) works
    $syncByEmail = \App\Models\TripCrew::syncForTrip($trip->id, $ericId, 'crew', [
        ['type' => 'sillage', 'user_id' => $eliseId, 'role' => 'skipper'],
        ['type' => 'sillage', 'identifier' => strtoupper($sophieEmail), 'role' => 'crew'],
        ['type' => 'guest', 'identifier' => 'Marie', 'role' => 'crew'],
    ]);
    assertSame([], $syncByEmail['not_found'], 'Valid email should match cleanly');
    assertSame(['sophie'], $syncByEmail['invited'], 'Explicit Sillage email invites that account');
    assertSame(false, $trip->hasAccess($sophieId), 'Invited by email: no access before accepting');
    assertSame(true, $trip->hasAccess($eliseId), 'Re-saving keeps the accepted member élise');
    \App\Models\Invitation::accept(\App\Models\Invitation::findPendingForUser($sophieId)[0]->id, $sophieId);
    assertSame(true, $trip->hasAccess($sophieId), 'Explicit Sillage email links the account once accepted');
    // Have sophie leave so remaining assertions test Eric + élise
    assertSame(true, $trip->leaveTrip($sophieId), 'Sophie can leave trip');
    assertSame(false, $trip->hasAccess($sophieId), 'Sophie no longer has access after leaving');
    assertSame($ericId, \App\Models\Trip::findById($trip->id)?->user_id, 'A non-creator leaving keeps the creator on record');

    // Equal member permissions: both can edit, neither can delete while >= 2 linked members
    assertSame(true, $trip->hasAccess($ericId), 'Eric has access');
    assertSame(true, $trip->hasAccess($eliseId), 'Linked crew member élise has access');
    assertSame(false, $trip->canDelete($ericId), 'Eric cannot delete while élise is still on trip');
    assertSame(false, $trip->canDelete($eliseId), 'élise cannot delete while Eric is still on trip');
    assertSame(true, $trip->canLeave($ericId), 'Eric can leave shared trip');
    assertSame(true, $trip->canLeave($eliseId), 'élise can leave shared trip');

    // Editing crew cannot expel another linked Sillage user
    \App\Models\TripCrew::syncForTrip($trip->id, $eliseId, 'skipper', [
        ['identifier' => 'Marie', 'role' => 'crew'], // Eric omitted from form, must be preserved
    ]);
    assertSame(true, $trip->hasAccess($ericId), 'Other linked Sillage member must be preserved on edit');

    // Shared trip appears in élise's logbook with her own skipper role
    $eliseTrips = \App\Models\Trip::findAllByUser($eliseId, $boat->id);
    assertSame(1, count($eliseTrips), 'Shared trip must appear in élise boat trips');
    assertSame(true, $eliseTrips[0]->isSkipper(), 'élise effective role must be skipper');
    assertSame(true, $eliseTrips[0]->is_shared_trip, 'Shared trip flag must be true');

    // Stats for élise count 10 NM and 3 days under skipper; stats for Eric count under crew
    $eliseStats = \App\Models\Trip::getUserStats($eliseId, $boat->id);
    assertSame(10.0, $eliseStats['skipper_nm'], 'élise should get 10.0 skipper NM');
    assertSame(0.0, $eliseStats['crew_nm'], 'élise should have 0 crew NM');
    assertSame(1, $eliseStats['skipper_trips'], 'élise should have 1 skipper trip');
    assertSame(3, $eliseStats['skipper_days'], 'élise should have 3 skipper days');

    $ericStats = \App\Models\Trip::getUserStats($ericId, $boat->id);
    assertSame(0.0, $ericStats['skipper_nm'], 'Eric should have 0 skipper NM on this boat');
    assertSame(10.0, $ericStats['crew_nm'], 'Eric should get 10.0 crew NM');

    // Creator Eric leaves the shared trip -> élise becomes sole linked member and can delete
    assertSame(true, $trip->leaveTrip($ericId), 'Eric should be able to leave shared trip');
    assertSame(false, $trip->hasAccess($ericId), 'Eric no longer has access after leaving');
    assertSame(null, \App\Models\Trip::findById($trip->id)?->user_id, 'Creator leaving clears trips.user_id (no residual link)');
    assertSame(true, $trip->canDelete($eliseId), 'Last remaining member élise can now delete trip');
    assertSame(false, $trip->canLeave($eliseId), 'Sole remaining member cannot leave without deleting');

    $boat->delete();
});

test('Trip::canView enforces private and unlisted token visibility rules', function () {
    $pdo = \App\Utils\Database::getConnection();
    $ownerUser = 'vis_owner_' . bin2hex(random_bytes(3));
    $otherUser = 'vis_other_' . bin2hex(random_bytes(3));
    $hash = password_hash('Password123!', PASSWORD_BCRYPT);

    $stmt = $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$ownerUser, $ownerUser . '@example.test', $hash]);
    $ownerId = (int)$pdo->lastInsertId();
    $stmt->execute([$otherUser, $otherUser . '@example.test', $hash]);
    $otherId = (int)$pdo->lastInsertId();

    $publicTrip = \App\Models\Trip::create($ownerId, 'Public Trip', null, null, null, '', 'public');
    $unlistedTrip = \App\Models\Trip::create($ownerId, 'Unlisted Trip', null, null, null, '', 'unlisted');
    $privateTrip = \App\Models\Trip::create($ownerId, 'Private Trip', null, null, null, '', 'private');

    // Public: anyone can view
    assertSame(true, $publicTrip->canView(null, null), 'Guest can view public trip');
    assertSame(true, $publicTrip->canView($otherId, null), 'Non-member can view public trip');
    assertSame(true, $publicTrip->canView($ownerId, null), 'Member can view public trip');

    // Unlisted: member can view without token; non-member/guest MUST provide exact token
    assertTrue(!empty($unlistedTrip->unlisted_token), 'Unlisted trip should have a generated token');
    assertSame(true, $unlistedTrip->canView($ownerId, null), 'Member can view unlisted trip without token');
    assertSame(false, $unlistedTrip->canView(null, null), 'Guest cannot view unlisted trip without token');
    assertSame(false, $unlistedTrip->canView(null, ''), 'Guest cannot view unlisted trip with empty token');
    assertSame(false, $unlistedTrip->canView(null, 'wrong-token'), 'Guest cannot view unlisted trip with wrong token');
    assertSame(false, $unlistedTrip->canView($otherId, null), 'Non-member cannot view unlisted trip without token');
    assertSame(false, $unlistedTrip->canView($otherId, 'wrong-token'), 'Non-member cannot view unlisted trip with wrong token');
    assertSame(true, $unlistedTrip->canView(null, $unlistedTrip->unlisted_token), 'Guest can view unlisted trip with valid token');
    assertSame(true, $unlistedTrip->canView($otherId, $unlistedTrip->unlisted_token), 'Non-member can view unlisted trip with valid token');

    // Private: only members can view, even if an old unlisted_token still exists
    $unlistedTrip->visibility = 'private';
    $unlistedTrip->update();
    assertSame(false, $unlistedTrip->canView(null, $unlistedTrip->unlisted_token), 'Old token must not grant access after switching to private');
    assertSame(false, $privateTrip->canView(null, null), 'Guest cannot view private trip');
    assertSame(false, $privateTrip->canView($otherId, null), 'Non-member cannot view private trip');
    assertSame(true, $privateTrip->canView($ownerId, null), 'Member can view private trip');
});

test('Database::ensureLegacyColumns restores missing api_tokens.last_used_at idempotently', function () {
    $pdo = \App\Utils\Database::getConnection();
    $pdo->exec('ALTER TABLE api_tokens DROP COLUMN last_used_at');

    $colsBefore = array_column($pdo->query('PRAGMA table_info(api_tokens)')->fetchAll(), 'name');
    assertSame(false, in_array('last_used_at', $colsBefore, true), 'Column should be absent before ensureLegacyColumns');

    \App\Utils\Database::ensureLegacyColumns();
    $colsAfter = array_column($pdo->query('PRAGMA table_info(api_tokens)')->fetchAll(), 'name');
    assertSame(true, in_array('last_used_at', $colsAfter, true), 'Column should be restored by ensureLegacyColumns');

    // Second call must be a safe no-op
    \App\Utils\Database::ensureLegacyColumns();
    $tokens = \App\Models\ApiToken::findByUserId(1);
    assertTrue(is_array($tokens), 'ApiToken::findByUserId should succeed after restoration');
});

test('Deleting a user preserves shared boats, shared trips, and resolves both new and legacy GPX paths', function () {
    $pdo = \App\Utils\Database::getConnection();
    $hash = password_hash('Password123!', PASSWORD_BCRYPT);
    $u1 = 'del_u1_' . bin2hex(random_bytes(3));
    $u2 = 'del_u2_' . bin2hex(random_bytes(3));

    $stmt = $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$u1, $u1 . '@example.test', $hash]);
    $u1Id = (int)$pdo->lastInsertId();
    $stmt->execute([$u2, $u2 . '@example.test', $hash]);
    $u2Id = (int)$pdo->lastInsertId();

    $boat = \App\Models\Boat::create($u1Id, ['name' => 'SharedSurvivor', 'boat_type' => 'sailboat']);
    $boat->addCoowner($u2Id);

    $trip = \App\Models\Trip::create($u1Id, 'Survivor Trip', '2026-09-01', '2026-09-02', $boat->name, '', 'private', true, $boat->id);
    \App\Models\TripCrew::upsertMember($trip->id, $u2Id, 'crew');

    // Attach a new GPX track (must be stored under trip_{id}/)
    $sampleGpx = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="Test">
  <trk><name>Leg</name><trkseg>
    <trkpt lat="47.5000" lon="-3.1000"><time>2026-09-01T10:00:00Z</time></trkpt>
    <trkpt lat="47.5100" lon="-3.1000"><time>2026-09-01T10:15:00Z</time></trkpt>
  </trkseg></trk>
</gpx>
XML;
    $tmpFile = sys_get_temp_dir() . '/sillage_survivor_' . uniqid() . '.gpx';
    file_put_contents($tmpFile, $sampleGpx);
    $res = \App\Services\GpxTrackService::attachUploadedFile($trip, $tmpFile, 'survivor.gpx');
    @unlink($tmpFile);
    assertSame('ok', $res['status'], 'GPX upload should succeed');
    $stepId = (int)$res['step']->id;
    $tracks = \App\Models\GpxTrack::findByTripStepId($stepId);
    assertTrue(str_starts_with($tracks[0]->file_path, 'trip_' . $trip->id . '/'), 'New GPX path should use user-independent trip_{id}/ directory');

    // Also simulate a legacy {user_id}/{trip_id}/ track JSON file
    $legacyStep = \App\Models\TripStep::create($trip->id, 'Legacy Leg', 1);
    $legacyRelDir = $u1Id . '/' . $trip->id;
    @mkdir(GPX_PATH . '/' . $legacyRelDir, 0755, true);
    $legacyJson = GPX_PATH . '/' . $legacyRelDir . '/track_' . $legacyStep->id . '.json';
    file_put_contents($legacyJson, '{"map_points":[],"speed_points":[]}');
    $legacyFilePath = $legacyRelDir . '/legacy.gpx';

    // Delete original creator u1 from users table
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$u1Id]);

    // Boat and trip must survive with user_id = NULL, and u2 still owns/accesses both
    $boatAfter = \App\Models\Boat::findById($boat->id);
    assertTrue($boatAfter !== null, 'Shared boat must survive deletion of original creator user');
    assertSame(null, $boatAfter->user_id, 'boats.user_id should become NULL on user delete');
    assertSame(true, $boatAfter->hasAccess($u2Id), 'Remaining co-owner u2 still has boat access');
    assertSame(true, $boatAfter->canDelete($u2Id), 'Remaining co-owner u2 can now delete boat');
    $boatStatsAfter = $boatAfter->getStats();
    assertSame(1, $boatStatsAfter['total_trips'], 'Boat::getStats() with null user_id should fall back to remaining member');

    $tripAfter = \App\Models\Trip::findById($trip->id);
    assertTrue($tripAfter !== null, 'Shared trip must survive deletion of original creator user');
    assertSame(null, $tripAfter->user_id, 'trips.user_id should become NULL on user delete');
    assertSame(true, $tripAfter->hasAccess($u2Id), 'Remaining crew u2 still has trip access');
    assertSame(true, $tripAfter->canDelete($u2Id), 'Remaining crew u2 can now delete trip');

    // Both new trip_{id}/ and legacy {old_user_id}/{trip_id}/ JSON caches resolve even with user_id = NULL
    assertTrue(
        \App\Services\GpxTrackService::resolveTrackJsonPath($tripAfter, $stepId, $tracks[0]->file_path) !== null,
        'New trip_{id}/ JSON cache should resolve when trips.user_id is NULL'
    );
    assertSame(
        $legacyJson,
        \App\Services\GpxTrackService::resolveTrackJsonPath($tripAfter, $legacyStep->id, $legacyFilePath),
        'Legacy {old_user_id}/{trip_id}/ JSON cache should still resolve via track file_path when trips.user_id is NULL'
    );

    // Cleanup files
    \App\Services\GpxTrackService::deleteTripFiles($tripAfter);
    @unlink($legacyJson);
    @rmdir(GPX_PATH . '/' . $legacyRelDir);
    @rmdir(GPX_PATH . '/' . $u1Id);
    assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll(), 'No foreign key violations should exist');
});

test('Auth registration validation and case-insensitive User::create email uniqueness', function () {
    assertSame('fields_required', \App\Core\Auth::validateRegistration('   ', 'a@b.co', '12345678'), 'Blank username rejected');
    assertSame('username_invalid_length', \App\Core\Auth::validateRegistration('a', 'a@b.co', '12345678'), '1-char username rejected');
    assertSame('username_invalid_length', \App\Core\Auth::validateRegistration(str_repeat('a', 65), 'a@b.co', '12345678'), '65-char username rejected');
    assertSame('invalid_email', \App\Core\Auth::validateRegistration('Marin', 'not-an-email', '12345678'), 'Invalid email rejected');
    assertSame('password_too_short', \App\Core\Auth::validateRegistration('Marin', 'marin@example.com', '1234567'), '7-char password rejected');
    assertSame(null, \App\Core\Auth::validateRegistration('  Élodie  ', 'ELODIE@example.com', '12345678'), 'Valid UTF-8 registration accepted');

    $suffix = bin2hex(random_bytes(3));
    $u1 = \App\Models\User::create("  Cap_{$suffix}  ", "Cap_{$suffix}@Example.Test", 'StrongPass123!');
    assertTrue($u1 !== null, 'First user creation should succeed');
    assertSame("Cap_{$suffix}", $u1->username, 'Username should be trimmed');
    assertSame("cap_{$suffix}@example.test", $u1->email, 'Email should be normalized to lowercase');

    $u2 = \App\Models\User::create("Other_{$suffix}", "CAP_{$suffix}@example.test", 'StrongPass123!');
    assertSame(null, $u2, 'Duplicate email differing only in case must be rejected');

    $u3 = \App\Models\User::create("cap_{$suffix}", "other_{$suffix}@example.test", 'StrongPass123!');
    assertSame(null, $u3, 'Duplicate username differing only in case must be rejected on create');

    $u4 = \App\Models\User::create("Unique_{$suffix}", "unique_{$suffix}@example.test", 'StrongPass123!');
    assertTrue($u4 !== null, 'Distinct user creation should succeed');
    assertSame(false, $u4->update("CAP_{$suffix}", $u4->password_hash), 'Case-only username collision must be rejected on update');
    assertSame(true, $u1->update("CAP_{$suffix}", $u1->password_hash), 'User should still be able to change casing of own username');
});

test('Usernames cannot contain @ and identifier lookup never confuses a username with an email', function () {
    assertSame('username_invalid_chars', \App\Core\Auth::validateRegistration('bob@evil.test', 'bob@example.com', '12345678'), 'Registration username with @ rejected');
    assertSame('username_invalid_chars', \App\Core\Auth::validateUsername('alice@example.com'), 'Profile username with @ rejected');
    assertSame(null, \App\Core\Auth::validateUsername('Alice.Marin-42'), 'Regular username still accepted');

    $suffix = bin2hex(random_bytes(3));
    $victimEmail = "victim_{$suffix}@example.test";

    // Legacy/impostor account registered first (lower id) with a username mimicking the victim's email
    $impostor = \App\Models\User::create($victimEmail, "impostor_{$suffix}@example.test", 'StrongPass123!');
    assertTrue($impostor !== null, 'Impostor fixture account should be created');
    $victim = \App\Models\User::create("Victim_{$suffix}", $victimEmail, 'StrongPass123!');
    assertTrue($victim !== null, 'Victim account should be created');

    $byEmail = \App\Models\User::findByUsernameOrEmail(strtoupper($victimEmail));
    assertTrue($byEmail !== null && $byEmail->id === $victim->id, 'Lookup by email must resolve to the email owner, never to a username look-alike');

    $byUsername = \App\Models\User::findByUsernameOrEmail("victim_{$suffix}");
    assertTrue($byUsername !== null && $byUsername->id === $victim->id, 'Lookup without @ must match usernames case-insensitively');

    assertSame(null, \App\Models\User::findByUsernameOrEmail("missing_{$suffix}@example.test"), 'Unknown email returns null');
});

test('Password change revokes other sessions and API tokens while keeping the current session', function () {
    $suffix = bin2hex(random_bytes(3));
    $user = \App\Models\User::create("Sess_{$suffix}", "sess_{$suffix}@example.test", 'StrongPass123!');
    assertTrue($user !== null, 'Session fixture user should be created');
    assertSame(1, $user->session_version, 'New users start at session_version 1');
    assertTrue(\App\Models\ApiToken::create($user->id, 'iPhone') !== false, 'API token fixture should be created');

    // Two sessions signed in on version 1
    $_SESSION = [];
    \App\Core\Auth::startSession($user);
    assertSame(1, $_SESSION['session_version'] ?? null, 'startSession binds the session to session_version');
    $otherSession = $_SESSION + ['lang' => 'en'];

    \App\Core\Auth::validateSession();
    assertSame($user->id, \App\Core\Auth::currentUserId(), 'Session with matching version stays authenticated');

    // Password change: revoke everything, then re-establish the current session
    assertTrue($user->revokeAllSessions(), 'revokeAllSessions should succeed');
    assertSame(2, $user->session_version, 'session_version is bumped');
    assertSame(0, count(\App\Models\ApiToken::findByUserId($user->id)), 'All API tokens are revoked');
    \App\Core\Auth::startSession($user);
    \App\Core\Auth::validateSession();
    assertSame($user->id, \App\Core\Auth::currentUserId(), 'Current session survives the password change');

    // The other session (still on version 1) is dropped, but keeps its UI language
    $_SESSION = $otherSession;
    \App\Core\Auth::validateSession();
    assertSame(null, \App\Core\Auth::currentUserId(), 'Stale session is signed out');
    assertTrue(!isset($_SESSION['session_version']) && !isset($_SESSION['username']), 'Stale session auth data is wiped');
    assertSame('en', $_SESSION['lang'] ?? null, 'UI language survives sign-out');

    // Legacy session without a version, and session of a deleted account
    $_SESSION = ['user_id' => $user->id, 'username' => $user->username];
    \App\Core\Auth::validateSession();
    assertSame(null, \App\Core\Auth::currentUserId(), 'Legacy session without session_version is signed out');

    $_SESSION = ['user_id' => 999999999, 'session_version' => 1];
    \App\Core\Auth::validateSession();
    assertSame(null, \App\Core\Auth::currentUserId(), 'Session of a missing account is signed out');

    $_SESSION = [];
});

test('RateLimiter enforces sliding windows, purges expired rows at once, groups IPv6 /64 and HMACs keys', function () use ($pdo) {
    $R = \App\Utils\RateLimiter::class;
    $now = 2_000_000_000;
    $ip = 'ip4:203.0.113.' . random_int(1, 254) . '-' . bin2hex(random_bytes(3));

    // login_ip: 5 failures per 15 min
    for ($i = 0; $i < 4; $i++) {
        $R::hit('login_ip', $ip, $now + $i);
    }
    assertSame(false, $R::tooManyAttempts('login_ip', $ip, $now + 10), '4 failures stay under the limit');
    $R::hit('login_ip', $ip, $now + 10);
    assertSame(true, $R::tooManyAttempts('login_ip', $ip, $now + 11), '5th failure triggers the limit');
    // Oldest hit (at $now) leaves the 900 s window at $now + 900
    assertSame(889, $R::retryAfter('login_ip', $ip, $now + 11), 'Retry-After points to when the oldest hit expires');
    assertSame(false, $R::tooManyAttempts('login_ip', $ip, $now + 900), 'Window slides: the oldest hit expired');

    // Buckets are independent per action and per key
    assertSame(false, $R::tooManyAttempts('login_account', $ip, $now + 11), 'Other action is not affected');
    assertSame(false, $R::tooManyAttempts('login_ip', $ip . 'x', $now + 11), 'Other key is not affected');

    // Success path clears the account counter
    $account = 'victim_' . bin2hex(random_bytes(3)) . '@example.test';
    for ($i = 0; $i < 10; $i++) {
        $R::hit('login_account', $account, $now);
    }
    assertSame(true, $R::tooManyAttempts('login_account', $account, $now + 1), '10 failures lock the account counter');
    $R::clear('login_account', $account);
    assertSame(false, $R::tooManyAttempts('login_account', $account, $now + 1), 'A successful login resets the account counter');

    // attempt() counts every call and refuses without recording once the quota is spent
    $user = 'user:' . random_int(100000, 999999);
    for ($i = 0; $i < 20; $i++) {
        assertSame(true, $R::attempt('coowner_add_user', $user, $now), "Co-owner add #{$i} allowed");
    }
    assertSame(false, $R::attempt('coowner_add_user', $user, $now), '21st co-owner add in the hour is refused');
    $count = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
    $count->execute([$R::bucket('coowner_add_user', $user)]);
    assertSame(20, (int)$count->fetchColumn(), 'Refused attempts are not recorded');

    // Buckets are keyed HMACs, not plain hashes that could be brute-forced back to an IPv4
    assertTrue($R::bucket('login_ip', 'ip4:198.51.100.7') !== hash('sha256', 'login_ip|ip4:198.51.100.7'), 'Bucket is not a plain SHA-256');
    assertSame(hash_hmac('sha256', 'login_ip|ip4:198.51.100.7', RATE_LIMIT_SECRET), $R::bucket('login_ip', 'ip4:198.51.100.7'), 'Bucket is HMAC-SHA256 keyed with RATE_LIMIT_SECRET');
    assertSame(false, $R::isValidSecret(''), 'Empty secret rejected');
    assertSame(false, $R::isValidSecret(str_repeat('a', 31)), 'Short secret rejected');
    assertSame(false, $R::isValidSecret(null), 'Missing secret rejected');
    assertSame(true, $R::isValidSecret(RATE_LIMIT_SECRET), 'Generated 64-hex secret accepted');

    // Each row is deleted as soon as its own window is over, by a mere check (no new hit needed)
    $R::hit('login_ip', $ip, $now + 2000);                 // expires at $now + 2900 (15 min window)
    $R::hit('register_ip', $ip, $now + 2000);              // expires at $now + 5600 (1 h window)
    $R::tooManyAttempts('login_account', 'nobody', $now + 2900);
    $left = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE expires_at <= ?');
    $left->execute([$now + 2900]);
    assertSame(0, (int)$left->fetchColumn(), 'Every row whose window is over is purged by a check');
    $kept = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
    $kept->execute([$R::bucket('register_ip', $ip)]);
    assertSame(1, (int)$kept->fetchColumn(), 'A row still inside its (longer) window is kept');
    $R::purgeExpired($now + 5600);
    $kept->execute([$R::bucket('register_ip', $ip)]);
    assertSame(0, (int)$kept->fetchColumn(), 'It goes as soon as its own window ends');

    // Unknown actions are a programming error
    $threw = false;
    try {
        $R::hit('no_such_action', $ip, $now);
    } catch (\InvalidArgumentException $e) {
        $threw = true;
    }
    assertTrue($threw, 'Unknown action must throw');

    // Windows double as retention: keep them short (at most 1 h) so client data never lingers
    foreach (\App\Utils\RateLimiter::LIMITS as $action => [$max, $window]) {
        assertTrue($max > 0 && $window > 0 && $window <= 3600, "{$action} must have a positive max and a window of at most 1 h");
    }

    // Client IP normalization
    assertSame('ip4:198.51.100.7', $R::clientIpKey('198.51.100.7'), 'IPv4 kept as is');
    assertSame('ip4:198.51.100.7', $R::clientIpKey('::ffff:198.51.100.7'), 'IPv4-mapped IPv6 treated as IPv4');
    assertSame($R::clientIpKey('2001:db8:1:2::1'), $R::clientIpKey('2001:db8:1:2:ffff:eeee:dddd:cccc'), 'Same IPv6 /64 shares one key');
    assertTrue($R::clientIpKey('2001:db8:1:2::1') !== $R::clientIpKey('2001:db8:1:3::1'), 'Different IPv6 /64 get different keys');
    assertSame('ip:unknown', $R::clientIpKey('not-an-ip'), 'Garbage input falls back to a fixed key');
});

test('RateLimiter generates its key file once, atomically, and fails closed when it cannot', function () {
    $R = \App\Utils\RateLimiter::class;
    $dir = DATA_PATH . '/rls_test_' . bin2hex(random_bytes(4));
    mkdir($dir, 0700, true);
    // The failure cases below log on purpose: keep those expected messages out of the test (and CI) output
    $previousErrorLog = ini_set('error_log', $dir . '/expected_errors.log');
    $path = $dir . '/' . \App\Utils\RateLimiter::SECRET_FILE;

    // First use creates a 64-hex key, readable by the owner only
    $first = $R::loadOrCreateSecretFile($path);
    assertTrue((bool)preg_match('/^[0-9a-f]{64}$/', $first), 'Generated key is 64 hex characters');
    assertSame(0600, fileperms($path) & 0777, 'Key file is owner-only (0600)');
    assertSame([\App\Utils\RateLimiter::SECRET_FILE], array_values(array_diff(scandir($dir), ['.', '..', 'expected_errors.log'])), 'No temporary file is left behind');

    // Later uses read the same key instead of generating a new one
    assertSame($first, $R::loadOrCreateSecretFile($path), 'Existing key is reused');

    // A concurrent creator that won the race keeps its key (link() never overwrites)
    $other = $dir . '/race';
    file_put_contents($other, str_repeat('b', 64));
    assertSame(str_repeat('b', 64), $R::loadOrCreateSecretFile($other), 'An existing key file is never replaced');

    // Corrupt key: refuse rather than hash with a weak key, and leave the file for inspection
    file_put_contents($path, 'short');
    $threw = false;
    try {
        $R::loadOrCreateSecretFile($path);
    } catch (\RuntimeException $e) {
        $threw = true;
    }
    assertTrue($threw, 'Corrupt key file must throw');
    assertSame('short', file_get_contents($path), 'Corrupt key file is not silently overwritten');

    // Missing directory: no fallback to the system temp dir, where the key would not persist
    $threw = false;
    try {
        $R::loadOrCreateSecretFile($dir . '/missing/' . \App\Utils\RateLimiter::SECRET_FILE);
    } catch (\RuntimeException $e) {
        $threw = true;
    }
    assertTrue($threw, 'Unwritable or missing data directory must throw');

    $logged = (string)@file_get_contents($dir . '/expected_errors.log');
    assertTrue(str_contains($logged, 'corrupt') && str_contains($logged, 'not writable'), 'Each failure explains itself in the error log');
    ini_set('error_log', $previousErrorLog === false ? '' : $previousErrorLog);
    array_map('unlink', glob($dir . '/*'));
    rmdir($dir);

    // In this test run RATE_LIMIT_SECRET is defined and valid, so it takes precedence over any file
    $R::resetSecretCache();
    assertSame(hash_hmac('sha256', 'login_ip|k', RATE_LIMIT_SECRET), $R::bucket('login_ip', 'k'), 'Configured RATE_LIMIT_SECRET wins over the generated file');
    assertTrue(!is_file(DATA_PATH . '/' . \App\Utils\RateLimiter::SECRET_FILE), 'No key file is generated when the secret is configured');
});

test('Exception messages are logged server-side, never sent to clients', function () {
    // Source-level guard: these exception messages can expose library internals or the database path
    $passkeySrc = (string)file_get_contents(SRC_PATH . '/Controllers/PasskeyController.php');
    assertTrue(!preg_match('/(jsonError|failLogin)\(\s*\$e->getMessage\(\)/', $passkeySrc), 'PasskeyController must not send $e->getMessage() to clients');
    $dbSrc = (string)file_get_contents(SRC_PATH . '/Utils/Database.php');
    assertTrue(!preg_match('/die\([^;]*getMessage\(\)/', $dbSrc), 'Database must not print the PDO message in HTTP responses');

    // The generic replacements exist in both languages
    foreach (['fr', 'en'] as $lang) {
        $strings = require SRC_PATH . "/Lang/{$lang}.php";
        foreach (['passkey_verification_failed', 'passkey_unavailable'] as $key) {
            assertTrue(isset($strings[$key]) && $strings[$key] !== '', "{$lang}.php must define {$key}");
        }
    }
});

test('Global error handler answers a clean 500 (JSON on API routes) and is installed first', function () {
    $H = \App\Core\ErrorHandler::class;

    // API detection matches the router / CSRF middleware rules
    assertSame(true, $H::isJsonRequest('api/passkey/login/verify'), 'api/ route is JSON');
    assertSame(true, $H::isJsonRequest('/api/'), 'Bare api route is JSON');
    assertSame(true, $H::isJsonRequest('delete_track', 'application/json'), 'Accept: application/json is JSON');
    assertSame(true, $H::isJsonRequest('regenerate_token', '', 'application/json; charset=utf-8'), 'JSON request body is JSON');
    assertSame(false, $H::isJsonRequest('dashboard', 'text/html'), 'Regular page is HTML');
    assertSame(false, $H::isJsonRequest('apix'), 'Route merely starting with "api" is not an API route');

    // JSON response parses, carries the keys the front-end reads, and is a 500
    $json = $H::buildResponse(true);
    assertSame(500, $json['status'], 'JSON error is a 500');
    assertTrue(str_starts_with($json['content_type'], 'application/json'), 'JSON error has a JSON content type');
    $decoded = json_decode($json['body'], true);
    assertTrue(is_array($decoded) && $decoded['success'] === false && $decoded['error'] !== '', 'JSON error body is valid JSON with an error message');

    $html = $H::buildResponse(false);
    assertSame(500, $html['status'], 'HTML error is a 500');
    assertTrue(str_starts_with($html['content_type'], 'text/html'), 'HTML error has an HTML content type');

    // Neither response may carry exception details or the PHP error page markup
    foreach ([$json['body'], $html['body']] as $body) {
        assertTrue(!str_contains($body, 'Fatal error') && !str_contains($body, '.php') && !str_contains($body, 'Stack trace'), 'Error response leaks no PHP details');
    }

    // Registered right after config.php, before anything that can throw (session, database, routing)
    $indexSrc = (string)file_get_contents(PUBLIC_PATH . '/index.php');
    $registerPos = strpos($indexSrc, 'ErrorHandler::register(');
    assertTrue($registerPos !== false, 'index.php must register the error handler');
    foreach (['session_start()', 'Database::initIfNeeded()', '->dispatch('] as $later) {
        $pos = strpos($indexSrc, $later);
        assertTrue($pos !== false && $registerPos < $pos, "Error handler must be registered before {$later}");
    }
});

test('Content-Security-Policy allowlists every external origin the pages use, and nothing broader', function () {
    $C = \App\Core\ContentSecurityPolicy::class;
    $nonce = $C::nonce();
    $policy = $C::build(['sillage://auth/callback'], $nonce);
    $directives = [];
    foreach (explode(';', $policy) as $part) {
        $tokens = preg_split('/\s+/', trim($part));
        $directives[array_shift($tokens)] = $tokens;
    }

    // Inline scripts: only the page's own nonce'd blocks, never inline handlers
    assertTrue((bool)preg_match('/^[A-Za-z0-9+\/]{24}$/', $nonce), 'Nonce is 18 random bytes in base64');
    assertSame($nonce, $C::nonce(), 'Nonce is stable within a request (header and views share it)');
    assertTrue(!in_array("'unsafe-inline'", $directives['script-src'], true), 'script-src does not allow arbitrary inline scripts');
    assertTrue(in_array("'nonce-{$nonce}'", $directives['script-src'], true), 'script-src allows the request nonce');
    assertSame(["'none'"], $directives['script-src-attr'] ?? null, 'Inline event handlers are refused');

    // Every inline <script> block of the views carries the nonce, and no view uses inline handlers
    // (the CSP would silently break those in the browser)
    foreach (array_merge(glob(SRC_PATH . '/Views/*.php'), glob(SRC_PATH . '/Views/*/*.php')) as $file) {
        $view = (string)file_get_contents($file);
        preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>/i', $view, $tags);
        foreach ($tags[0] as $tag) {
            // JSON data blocks are never executed, so the CSP does not apply to them
            if (preg_match('/\btype\s*=\s*["\']application\/(ld\+)?json["\']/i', $tag)) {
                continue;
            }
            assertTrue(str_contains($tag, 'nonce='), basename($file) . " has an inline script without nonce: {$tag}");
        }
        assertTrue(!preg_match('/<[a-z][^>]*\son[a-z]+\s*=/i', $view), basename($file) . ' must not use inline event handlers (onclick=...)');
        assertTrue(!preg_match('/href\s*=\s*["\']\s*javascript:/i', $view), basename($file) . ' must not use javascript: links');
    }
    foreach (glob(PUBLIC_PATH . '/js/*.js') as $file) {
        assertTrue(!preg_match('/<[a-z][^>]*\son[a-z]+\s*=/i', (string)file_get_contents($file)), basename($file) . ' must not generate inline event handlers');
    }

    // Hardening directives
    assertSame(["'none'"], $directives['object-src'] ?? null, 'Plugins are blocked');
    assertSame(["'self'"], $directives['base-uri'] ?? null, '<base> cannot point elsewhere');
    assertSame(["'self'"], $directives['frame-ancestors'] ?? null, 'Framing limited to same origin, like X-Frame-Options');
    assertTrue(!str_contains($policy, "'unsafe-eval'"), 'No eval allowed');
    assertTrue(!preg_match('/(^|\s)(https?:|\*)(\s|;|$)/', $policy), 'No bare scheme or wildcard source');

    // The OAuth authorize form must still be able to redirect to the iOS app
    assertTrue(in_array('sillage:', $directives['form-action'], true), 'form-action allows the sillage: app scheme');
    assertSame(['sillage:', 'https://app.example.com:8443'], $C::redirectSources(['sillage://auth/callback', 'https://app.example.com:8443/cb', 'javascript:alert(1)x', '']), 'Redirect URIs become scheme or exact-origin sources');
    assertTrue(!in_array('https:', $C::redirectSources(['https://evil.test/x']), true), 'A web redirect URI never opens form-action to all of https:');

    // Every external script/stylesheet/font/tile URL in the views and JS is covered by the policy
    $covered = function (string $url, array $sources): bool {
        foreach ($sources as $src) {
            // Path sources ending in "/" match as prefixes; host sources match the origin (with * as one label)
            $originPattern = '#^' . str_replace('\*', '[^./]+', preg_quote($src, '#')) . '(/|$)#';
            if (str_ends_with($src, '/') ? str_starts_with($url, $src) : (bool)preg_match($originPattern, $url)) {
                return true;
            }
        }
        return false;
    };
    $checks = [
        'script-src' => '/<script[^>]+src="(https:[^"]+)"|script\.src\s*=\s*\'(https:[^\']+)\'/',
        'style-src' => '/<link[^>]+href="(https:\/\/[^"]+)"[^>]*rel="stylesheet"|<link[^>]+rel="stylesheet"[^>]+href="(https:[^"]+)"/',
    ];
    $sources = '';
    foreach (array_merge(glob(SRC_PATH . '/Views/*.php'), glob(SRC_PATH . '/Views/*/*.php'), glob(PUBLIC_PATH . '/js/*.js')) as $file) {
        $sources .= file_get_contents($file);
    }
    $found = 0;
    foreach ($checks as $directive => $regex) {
        preg_match_all($regex, $sources, $m);
        foreach (array_filter(array_merge($m[1], $m[2] ?? [])) as $url) {
            $found++;
            assertTrue($covered($url, $directives[$directive]), "{$url} must be allowed by {$directive}");
        }
    }
    assertTrue($found >= 5, "Expected to find the CDN scripts and stylesheets in the views (found {$found})");
    assertTrue($covered('https://cdn.jsdelivr.net/npm/zxing-wasm@3.1.9/dist/reader/zxing_reader.wasm', $directives['connect-src']), 'Pinned zxing-wasm binary is allowed in connect-src');
    assertTrue(in_array("'wasm-unsafe-eval'", $directives['script-src'], true), 'script-src allows wasm-unsafe-eval for zxing-wasm without allowing JS eval');
    assertTrue($covered('https://a.tile.openstreetmap.org/5/16/11.png', $directives['img-src']), 'OSM tiles are allowed images');

    // Sent by the front controller
    assertTrue(str_contains((string)file_get_contents(PUBLIC_PATH . '/index.php'), "header('Content-Security-Policy: '"), 'index.php sends the CSP header');
});

test('Invitations grant no access until accepted, and only the invitee can accept or decline', function () use ($pdo) {
    $I = \App\Models\Invitation::class;
    $sfx = bin2hex(random_bytes(3));
    $owner = \App\Models\User::create("InvOwner_{$sfx}", "invowner_{$sfx}@example.test", 'StrongPass123!');
    $guest = \App\Models\User::create("InvGuest_{$sfx}", "invguest_{$sfx}@example.test", 'StrongPass123!');
    $other = \App\Models\User::create("InvOther_{$sfx}", "invother_{$sfx}@example.test", 'StrongPass123!');

    // --- Boat ---
    $boat = \App\Models\Boat::create($owner->id, ['name' => "Boat {$sfx}"]);
    assertSame($I::RESULT_FORBIDDEN, $I::inviteToBoat($boat, $guest->id, $other->id), 'A non-member cannot invite to a boat');
    assertSame($I::RESULT_ALREADY_MEMBER, $I::inviteToBoat($boat, $owner->id, $owner->id), 'Inviting an existing member (or oneself) is refused');
    assertSame($I::RESULT_CREATED, $I::inviteToBoat($boat, $guest->id, $owner->id), 'A member can invite');
    assertSame($I::RESULT_ALREADY_INVITED, $I::inviteToBoat($boat, $guest->id, $owner->id), 'A second identical invitation is refused');

    // The core guarantee: a pending invitation grants nothing
    assertSame(false, $boat->hasAccess($guest->id), 'Pending boat invitee has no access');
    assertSame(1, $boat->getMemberCount(), 'Pending boat invitee is not counted as a member');
    assertSame([], array_map(fn($b) => $b->id, \App\Models\Boat::findAllByUser($guest->id)), 'Pending boat is not in the invitee boat list');

    $pending = $I::findPendingForUser($guest->id);
    assertSame(1, count($pending), 'Invitee sees one pending invitation');
    assertSame("Boat {$sfx}", $pending[0]->boat_name, 'Pending invitation shows the boat name');
    assertSame("InvOwner_{$sfx}", $pending[0]->inviter_username, 'Pending invitation shows who invited');
    assertSame(["InvGuest_{$sfx}"], array_map(fn($i) => $i->invitee_username, $I::findPendingForBoat($boat->id)), 'Boat members see who is pending');

    // Only the invitee can accept; accepting makes them a member exactly once
    assertSame(false, $I::accept($pending[0]->id, $other->id), 'Someone else cannot accept the invitation');
    assertSame(false, $I::decline($pending[0]->id, $other->id), 'Someone else cannot decline the invitation');
    assertSame(true, $I::accept($pending[0]->id, $guest->id), 'Invitee can accept');
    assertSame(true, $boat->hasAccess($guest->id), 'Accepted boat invitee becomes co-owner');
    assertSame(2, $boat->getMemberCount(), 'Accepted invitee is counted');
    assertSame(0, $I::countPendingForUser($guest->id), 'Accepted invitation is gone');
    assertSame(false, $I::accept($pending[0]->id, $guest->id), 'An invitation cannot be accepted twice');

    // --- Trip ---
    $trip = \App\Models\Trip::create($owner->id, "Trip {$sfx}", '2026-07-01', '2026-07-02', null, null, 'public', true, null);
    assertSame($I::RESULT_CREATED, $I::inviteToTrip($trip, $other->id, $owner->id, 'skipper'), 'Trip member can invite with a role');
    assertSame(false, $trip->hasAccess($other->id), 'Pending trip invitee has no access');
    assertSame([], array_map(fn($t) => $t->id, \App\Models\Trip::findAllByUser($other->id)), 'Pending trip is not in the invitee logbook');
    assertSame(0, \App\Models\Trip::getUserStats($other->id)['total_trips'], 'Pending trip does not count in the invitee stats');
    $crewNames = array_map(fn($m) => $m->name, \App\Models\TripCrew::findByTripId($trip->id));
    assertTrue(!in_array("InvOther_{$sfx}", $crewNames, true), 'Pending invitee name is not shown in the (public) trip crew');

    // Declining leaves no trace and no access
    $tripInvite = $I::findPendingForUser($other->id)[0];
    assertSame(true, $I::decline($tripInvite->id, $other->id), 'Invitee can decline');
    assertSame(false, $trip->hasAccess($other->id), 'Declined invitee has no access');
    assertSame(0, $I::countPendingForUser($other->id), 'Declined invitation is gone');

    // Accepting a trip invitation applies the invited role
    $I::inviteToTrip($trip, $other->id, $owner->id, 'skipper');
    $I::accept($I::findPendingForUser($other->id)[0]->id, $other->id);
    assertSame('skipper', \App\Models\TripCrew::getRoleForUser($trip->id, $other->id), 'Accepted trip invitee gets the invited role');

    // Cancel: any current member, never an outsider
    $outsider = \App\Models\User::create("InvOut_{$sfx}", "invout_{$sfx}@example.test", 'StrongPass123!');
    $third = \App\Models\User::create("InvThird_{$sfx}", "invthird_{$sfx}@example.test", 'StrongPass123!');
    $I::inviteToBoat($boat, $third->id, $owner->id);
    $boatInvite = $I::findPendingForBoat($boat->id)[0];
    assertSame(false, $I::cancel($boatInvite->id, $outsider->id), 'An outsider cannot cancel an invitation');
    assertSame(true, $I::cancel($boatInvite->id, $guest->id), 'Any boat member (not only the inviter) can cancel');
    assertSame(0, $I::countPendingForUser($third->id), 'Cancelled invitation is gone');

    // Cascades: deleting the boat, the trip or the invitee removes pending invitations
    $I::inviteToBoat($boat, $third->id, $owner->id);
    $I::inviteToTrip($trip, $third->id, $owner->id);
    assertSame(2, $I::countPendingForUser($third->id), 'Two pending invitations before cascades');
    $boat->delete();
    assertSame(1, $I::countPendingForUser($third->id), 'Deleting the boat drops its invitations');
    $pdo->prepare('DELETE FROM trips WHERE id = ?')->execute([$trip->id]);
    assertSame(0, $I::countPendingForUser($third->id), 'Deleting the trip drops its invitations');
    $trip2 = \App\Models\Trip::create($owner->id, "Trip2 {$sfx}", null, null, null, null, 'private', true, null);
    $I::inviteToTrip($trip2, $third->id, $owner->id);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$third->id]);
    $left = $pdo->prepare('SELECT COUNT(*) FROM invitations WHERE invitee_user_id = ?');
    $left->execute([$third->id]);
    assertSame(0, (int)$left->fetchColumn(), 'Deleting the invitee drops their invitations');

    // Exactly one target per invitation, enforced by the database itself
    $threw = false;
    try {
        $pdo->prepare('INSERT INTO invitations (boat_id, trip_id, invitee_user_id) VALUES (NULL, NULL, ?)')->execute([$guest->id]);
    } catch (\PDOException $e) {
        $threw = true;
    }
    assertTrue($threw, 'An invitation without target is rejected by the CHECK constraint');
});

test('Boat co-owners are invited (never added directly) and invitations render safely', function () {
    // Wiring: the co-owner form sends an invitation; only accepting one inserts the membership
    $boatCtrl = (string)file_get_contents(SRC_PATH . '/Controllers/BoatController.php');
    assertTrue(str_contains($boatCtrl, 'Invitation::inviteToBoat('), 'BoatController invites co-owners');
    assertTrue(!str_contains($boatCtrl, '->addCoowner('), 'BoatController no longer adds co-owners directly');
    $routes = (string)file_get_contents(SRC_PATH . '/routes.php');
    foreach (['invitation_accept' => 'accept', 'invitation_decline' => 'decline', 'invitation_cancel' => 'cancel'] as $route => $action) {
        assertTrue(str_contains($routes, "\$router->post('{$route}', [InvitationController::class, '{$action}'])"), "{$route} is a POST route (CSRF-protected)");
    }

    // Rendering: names coming from users are escaped, and the buttons carry the invitation id
    $sfx = bin2hex(random_bytes(3));
    $owner = \App\Models\User::create("RendOwner_{$sfx}", "rendowner_{$sfx}@example.test", 'StrongPass123!');
    $invitee = \App\Models\User::create("RendGuest_{$sfx}", "rendguest_{$sfx}@example.test", 'StrongPass123!');
    $boat = \App\Models\Boat::create($owner->id, ['name' => "<b>Evil</b> {$sfx}"]);
    \App\Models\Invitation::inviteToBoat($boat, $invitee->id, $owner->id);
    $boatInvitations = \App\Models\Invitation::findPendingForUser($invitee->id);

    $render = function (string $viewFile, array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/' . $viewFile;
        return (string)ob_get_clean();
    };
    $html = $render('boats.php', ['boats' => [], 'boatInvitations' => $boatInvitations]);
    assertTrue(!str_contains($html, '<b>Evil</b>'), 'Boat name is HTML-escaped in the invitation');
    assertTrue(str_contains($html, '&lt;b&gt;Evil&lt;/b&gt;'), 'Escaped boat name is shown');
    assertTrue(str_contains($html, "RendOwner_{$sfx}"), 'Inviter name is shown');
    assertTrue(str_contains($html, 'action="?route=invitation_accept"') && str_contains($html, 'action="?route=invitation_decline"'), 'Accept and decline forms are rendered');
    assertTrue(str_contains($html, 'name="invitation_id" value="' . $boatInvitations[0]->id . '"'), 'Forms carry the invitation id');
    assertTrue(str_contains($html, 'name="_csrf"'), 'Invitation forms carry the CSRF token');

    $empty = $render('boats.php', ['boats' => [], 'boatInvitations' => []]);
    assertTrue(!str_contains($empty, 'invitation_accept'), 'No invitation section without invitations');
});

test('Trip crew invitations are listed safely on the dashboard and in the trip form', function () {
    $sfx = bin2hex(random_bytes(3));
    $owner = \App\Models\User::create("TripOwner_{$sfx}", "tripowner_{$sfx}@example.test", 'StrongPass123!');
    $invitee = \App\Models\User::create("TripGuest_{$sfx}", "tripguest_{$sfx}@example.test", 'StrongPass123!');
    $trip = \App\Models\Trip::create($owner->id, "<i>Raid</i> {$sfx}", '2026-07-01', '2026-07-03', null, null, 'public', true, null);
    $res = \App\Models\TripCrew::syncForTrip($trip->id, $owner->id, 'skipper', [
        ['type' => 'sillage', 'identifier' => "tripguest_{$sfx}@example.test", 'role' => 'crew'],
    ]);
    assertSame(["TripGuest_{$sfx}"], $res['invited'], 'Crew form invites the Sillage account');
    assertSame(false, $trip->hasAccess($invitee->id), 'No access before accepting');

    $render = function (string $viewFile, array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/' . $viewFile;
        return (string)ob_get_clean();
    };

    // Invitee dashboard: trip title escaped, inviter shown, accept / decline forms with the id
    $tripInvitations = \App\Models\Invitation::findPendingForUser($invitee->id);
    $dash = $render('dashboard.php', ['trips' => [], 'stats' => [], 'userBoats' => [], 'selectedBoat' => null, 'tripInvitations' => $tripInvitations]);
    assertTrue(!str_contains($dash, '<i>Raid</i>') && str_contains($dash, '&lt;i&gt;Raid&lt;/i&gt;'), 'Trip title is HTML-escaped on the dashboard');
    assertTrue(str_contains($dash, "TripOwner_{$sfx}"), 'Inviter is shown on the dashboard');
    assertTrue(str_contains($dash, 'action="?route=invitation_accept"') && str_contains($dash, 'name="invitation_id" value="' . $tripInvitations[0]->id . '"'), 'Dashboard renders the accept form');

    // Crew form: pending invitee with a cancel button bound (form=) to a form outside the main
    // <form>, since HTML forms cannot be nested
    $pending = \App\Models\Invitation::findPendingForTrip($trip->id);
    $form = $render('trip_form.php', ['trip' => $trip, 'userBoats' => [], 'previousBoatNames' => [], 'existingCrew' => [], 'pendingCrewInvitations' => $pending]);
    $formId = 'cancelInvitation' . $pending[0]->id;
    assertTrue(str_contains($form, "TripGuest_{$sfx}") && str_contains($form, 'badge-pending'), 'Pending invitee is listed in the crew form');
    assertTrue(str_contains($form, 'form="' . $formId . '"'), 'Cancel button targets its own form');
    // Locate the trip form itself (the layout has other forms, e.g. logout, before it)
    $mainFormStart = strpos($form, 'action="?route=edit_trip"');
    $mainFormEnd = $mainFormStart === false ? false : strpos($form, '</form>', $mainFormStart);
    $cancelFormPos = strpos($form, 'id="' . $formId . '"');
    assertTrue($mainFormEnd !== false, 'Main edit_trip form is rendered');
    assertTrue($cancelFormPos !== false && $cancelFormPos > $mainFormEnd, 'Cancel form is rendered outside (after) the main trip form');
    assertTrue(strpos($form, 'form="' . $formId . '"') < $mainFormEnd, 'Cancel button itself sits inside the main form');
});

test('Invitations expire after 30 days and are counted in the menu', function () use ($pdo) {
    $I = \App\Models\Invitation::class;
    $sfx = bin2hex(random_bytes(3));
    $owner = \App\Models\User::create("ExpOwner_{$sfx}", "expowner_{$sfx}@example.test", 'StrongPass123!');
    $guest = \App\Models\User::create("ExpGuest_{$sfx}", "expguest_{$sfx}@example.test", 'StrongPass123!');
    $boat = \App\Models\Boat::create($owner->id, ['name' => "ExpBoat {$sfx}"]);
    $trip = \App\Models\Trip::create($owner->id, "ExpTrip {$sfx}", null, null, null, null, 'private', true, null);
    $I::inviteToBoat($boat, $guest->id, $owner->id);
    $I::inviteToTrip($trip, $guest->id, $owner->id);
    assertSame(['boat' => 1, 'trip' => 1], $I::countPendingByKindForUser($guest->id), 'Menu counts one boat and one trip invitation');

    // 29 days old: still valid; 31 days old: expired everywhere
    $age = $pdo->prepare("UPDATE invitations SET created_at = datetime('now', ?) WHERE invitee_user_id = ?");
    $age->execute(['-29 days', $guest->id]);
    assertSame(2, $I::countPendingForUser($guest->id), '29-day-old invitations are still pending');
    $age->execute(['-31 days', $guest->id]);
    assertSame(0, $I::countPendingForUser($guest->id), 'Expired invitations are not counted');
    assertSame([], $I::findPendingForUser($guest->id), 'Expired invitations are not listed to the invitee');
    assertSame([], $I::findPendingForBoat($boat->id), 'Expired invitations are not listed to members');
    assertSame(['boat' => 0, 'trip' => 0], $I::countPendingByKindForUser($guest->id), 'Menu counter ignores expired invitations');
    $expiredId = (int)$pdo->query("SELECT id FROM invitations WHERE boat_id = {$boat->id}")->fetchColumn();
    assertSame(false, $I::accept($expiredId, $guest->id), 'An expired invitation cannot be accepted');
    assertSame(false, $boat->hasAccess($guest->id), 'No access from an expired invitation');

    // Re-inviting purges the expired row instead of hitting the UNIQUE constraint
    assertSame($I::RESULT_CREATED, $I::inviteToBoat($boat, $guest->id, $owner->id), 'Re-inviting after expiry works');
    assertSame(1, $I::countPendingForUser($guest->id), 'Only the fresh invitation counts');

    // Menu badge rendered in the layout for the signed-in invitee
    $_SESSION = ['user_id' => $guest->id, 'username' => $guest->username];
    $boats = []; $boatInvitations = $I::findPendingForUser($guest->id);
    ob_start();
    require SRC_PATH . '/Views/boats.php';
    $html = (string)ob_get_clean();
    $_SESSION = [];
    assertSame(1, substr_count($html, 'class="nav-badge"'), 'One menu badge (boats) for one boat invitation');
});

test('Only the creator can make a trip more visible; anyone can make it more private', function () use ($pdo) {
    $sfx = bin2hex(random_bytes(3));
    $mk = fn(string $n) => \App\Models\User::create("{$n}_{$sfx}", "{$n}_{$sfx}@example.test", 'StrongPass123!');
    $creator = $mk('VisCreator'); $mate = $mk('VisMate'); $stranger = $mk('VisStranger');
    $trip = \App\Models\Trip::create($creator->id, "VisTrip {$sfx}", null, null, null, null, 'private', true, null);
    \App\Models\TripCrew::upsertMember($trip->id, $mate->id, 'crew');
    $reload = fn() => \App\Models\Trip::findById($trip->id);

    // Creator on board: only they can widen. Everyone on the crew may keep or narrow.
    $t = $reload();
    assertSame(true, $t->canWidenVisibility($creator->id), 'Creator can widen');
    assertSame(false, $t->canWidenVisibility($mate->id), 'A crew mate cannot widen while the creator is on board');
    assertSame(false, $t->canWidenVisibility($stranger->id), 'A non-member can never widen');
    assertSame(false, $t->canChangeVisibilityTo('public', $mate->id), 'Mate cannot go private -> public');
    assertSame(false, $t->canChangeVisibilityTo('unlisted', $mate->id), 'Mate cannot go private -> unlisted');
    assertSame(true, $t->canChangeVisibilityTo('private', $mate->id), 'Keeping the same visibility is always fine');
    assertSame(true, $t->canChangeVisibilityTo('public', $creator->id), 'Creator can publish');

    $pdo->prepare("UPDATE trips SET visibility = 'public' WHERE id = ?")->execute([$trip->id]);
    $t = $reload();
    assertSame(true, $t->canChangeVisibilityTo('private', $mate->id), 'Mate can make a public trip private');
    assertSame(true, $t->canChangeVisibilityTo('unlisted', $mate->id), 'Mate can narrow public -> unlisted');
    $pdo->prepare("UPDATE trips SET visibility = 'unlisted' WHERE id = ?")->execute([$trip->id]);
    $t = $reload();
    assertSame(false, $t->canChangeVisibilityTo('public', $mate->id), 'Mate cannot widen unlisted -> public');
    assertSame(true, $t->canChangeVisibilityTo('private', $mate->id), 'Mate can narrow unlisted -> private');
    assertSame(false, $t->canChangeVisibilityTo('private', $stranger->id), 'A non-member cannot change anything');

    // Creator gone (left the trip): nobody is stuck, any member may widen
    $pdo->prepare("UPDATE trips SET visibility = 'private' WHERE id = ?")->execute([$trip->id]);
    assertSame(true, $reload()->leaveTrip($creator->id), 'Creator leaves the trip');
    $t = $reload();
    assertSame(null, $t->user_id, 'Creator leaving clears trips.user_id');
    assertSame(true, $t->canWidenVisibility($mate->id), 'Once the creator left, any member can widen');
    // ... and creator account deleted (user_id becomes NULL)
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$creator->id]);
    $t = $reload();
    assertSame(null, $t->user_id, 'Deleting the creator clears trips.user_id');
    assertSame(true, $t->canWidenVisibility($mate->id), 'No creator on record: any member can widen');

    // Server-side enforcement and form wiring
    $ctrl = (string)file_get_contents(SRC_PATH . '/Controllers/TripController.php');
    assertTrue(str_contains($ctrl, 'canChangeVisibilityTo($requestedVisibility, $userId)'), 'handleEdit enforces the rule server-side');
    $render = function (array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/trip_form.php';
        return (string)ob_get_clean();
    };
    $locked = $render(['trip' => $t, 'userBoats' => [], 'previousBoatNames' => [], 'existingCrew' => [], 'canWidenVisibility' => false]);
    assertTrue(preg_match('/value="public"[^>]*disabled/', $locked) === 1 && preg_match('/value="unlisted"[^>]*disabled/', $locked) === 1, 'Widening choices are disabled for a member who cannot widen');
    assertTrue(preg_match('/value="private"[^>]*disabled/', $locked) !== 1, 'The current (private) choice stays enabled');
    $open = $render(['trip' => $t, 'userBoats' => [], 'previousBoatNames' => [], 'existingCrew' => [], 'canWidenVisibility' => true]);
    assertTrue(!preg_match('/name="visibility"[^>]*disabled/', $open), 'Nothing is disabled for a member who can widen');
    assertTrue(str_contains($open, 'window.confirm(') && str_contains($open, 'initialVisibility'), 'The form asks before newly publishing a trip');
});

test('WebAuthn RP_ID validation and userVerification enforcement', function () {
    assertSame(true, \App\Controllers\PasskeyController::isValidRpId('localhost'), 'localhost should be valid RP_ID');
    assertSame(true, \App\Controllers\PasskeyController::isValidRpId('alcyone-sillage.com'), 'Bare domain should be valid RP_ID');
    assertSame(true, \App\Controllers\PasskeyController::isValidRpId('sub.example.org'), 'Subdomain should be valid RP_ID');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId(''), 'Empty RP_ID must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('example.com:8443'), 'RP_ID with port must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('https://example.com'), 'RP_ID with scheme must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('Example.COM'), 'Uppercase RP_ID must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('-bad.example.com'), 'Leading hyphen must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('bad..example.com'), 'Empty label must be rejected');
    assertSame(false, \App\Controllers\PasskeyController::isValidRpId('example.com/path'), 'Path in RP_ID must be rejected');

    $configSrc = (string)file_get_contents(SRC_PATH . '/config.php');
    assertTrue(!str_contains($configSrc, "\$_SERVER['HTTP_HOST']"), 'config.php must not derive WEBAUTHN_RP_ID from $_SERVER[HTTP_HOST]');

    $passkeySrc = (string)file_get_contents(SRC_PATH . '/Controllers/PasskeyController.php');
    assertTrue(!str_contains($passkeySrc, "'discouraged'"), 'PasskeyController must not set userVerification to discouraged');
    assertTrue(str_contains($passkeySrc, "'required'"), 'PasskeyController must request required userVerification');

    assertSame('SillageWeb/1.0', \App\Services\OpenFoodFactsService::getUserAgent('localhost'), 'localhost should not appear in OFF User-Agent');
    assertSame('SillageWeb/1.0', \App\Services\OpenFoodFactsService::getUserAgent(''), 'Empty domain should fall back to bare User-Agent');
    assertSame('SillageWeb/1.0 (+https://example.org)', \App\Services\OpenFoodFactsService::getUserAgent('example.org'), 'Valid domain should appear in OFF User-Agent');
    $offSrc = (string)file_get_contents(SRC_PATH . '/Services/OpenFoodFactsService.php');
    assertTrue(!str_contains($offSrc, 'alcyone-sillage.com'), 'OpenFoodFactsService must not hardcode a site domain');
});

test('OAuthAuthCode enforces PKCE S256, single-use, redirect_uri binding, and expiration', function () use ($pdo, $ericId) {
    $redirectUri = 'sillage://auth/callback';
    $verifier = str_repeat('aB3dE6gH9j', 5); // 50 chars, valid RFC 7636 verifier
    $challenge = \App\Models\OAuthAuthCode::computeS256Challenge($verifier);

    assertTrue(\App\Models\OAuthAuthCode::isValidCodeVerifier($verifier), 'Valid verifier should pass');
    assertTrue(\App\Models\OAuthAuthCode::isValidCodeChallenge($challenge), 'Computed S256 challenge should be valid');
    assertSame(false, \App\Models\OAuthAuthCode::isValidCodeVerifier('short'), 'Short verifier must be rejected');
    assertSame(null, \App\Models\OAuthAuthCode::create($ericId, 'iPhone', $redirectUri, 'too-short'), 'Invalid challenge must fail create');

    // Happy path: create, verify hashed storage, consume once, replay fails
    $code = \App\Models\OAuthAuthCode::create($ericId, 'iPhone 16', $redirectUri, $challenge, 60);
    assertTrue(is_string($code) && strlen($code) >= 40, 'Authorization code should be issued');
    $storedHash = (string)$pdo->query("SELECT code_hash FROM oauth_auth_codes WHERE device_name = 'iPhone 16' ORDER BY id DESC LIMIT 1")->fetchColumn();
    assertTrue(str_starts_with($storedHash, 'sha256:') && $storedHash !== $code, 'Code must be stored hashed');

    $grant = \App\Models\OAuthAuthCode::consume($code, $redirectUri, $verifier);
    assertSame(['user_id' => $ericId, 'device_name' => 'iPhone 16'], $grant, 'Valid PKCE exchange should succeed');
    assertSame(null, \App\Models\OAuthAuthCode::consume($code, $redirectUri, $verifier), 'Replaying consumed code must fail');

    // Wrong verifier burns the code immediately
    $code2 = \App\Models\OAuthAuthCode::create($ericId, 'iPad', $redirectUri, $challenge, 60);
    $wrongVerifier = str_repeat('zY9xW8vU7t', 5);
    assertSame(null, \App\Models\OAuthAuthCode::consume($code2, $redirectUri, $wrongVerifier), 'Wrong verifier must fail');
    assertSame(null, \App\Models\OAuthAuthCode::consume($code2, $redirectUri, $verifier), 'Code must be burned after failed PKCE check');

    // Wrong redirect_uri burns the code
    $code3 = \App\Models\OAuthAuthCode::create($ericId, 'Mac', $redirectUri, $challenge, 60);
    assertSame(null, \App\Models\OAuthAuthCode::consume($code3, 'sillage://other/callback', $verifier), 'Mismatched redirect_uri must fail');
    assertSame(null, \App\Models\OAuthAuthCode::consume($code3, $redirectUri, $verifier), 'Code must be burned after redirect_uri mismatch');

    // Expired code is rejected
    $code4 = \App\Models\OAuthAuthCode::create($ericId, 'ExpiredDev', $redirectUri, $challenge, 60);
    $pdo->prepare('UPDATE oauth_auth_codes SET expires_at = :past WHERE code_hash = :h')
        ->execute(['past' => gmdate('Y-m-d H:i:s', time() - 10), 'h' => \App\Models\OAuthAuthCode::hash($code4)]);
    assertSame(null, \App\Models\OAuthAuthCode::consume($code4, $redirectUri, $verifier), 'Expired code must be rejected');
});

if (function_exists('simplexml_load_string')) {
    test('GpxTrack uniqueness is scoped per trip (no cross-user DoS/oracle) and ignores commented UUIDs', function () use ($tmpDir, $ericId, $eliseId) {
        $tripA = \App\Models\Trip::create($ericId, 'Regatta User A', null, null, 'Alcyone', null, 'private', true, null);
        $tripB = \App\Models\Trip::create($eliseId, 'Regatta User B', null, null, 'Boreale', null, 'private', true, null);

        $sharedGpx = $tmpDir . '/shared_regatta.gpx';
        file_put_contents($sharedGpx, '<?xml version="1.0"?><gpx xmlns:sillage="https://alcyone-sillage.com/ns">'
            . '<metadata><extensions><sillage:uuid>11111111-2222-3333-4444-555555555555</sillage:uuid></extensions></metadata>'
            . '<trk><trkseg>'
            . '<trkpt lat="46.15" lon="-1.15"><time>2026-08-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.16" lon="-1.16"><time>2026-08-01T10:15:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');

        $resA = \App\Services\GpxTrackService::attachUploadedFile($tripA, $sharedGpx, 'regatta.gpx');
        assertSame('ok', $resA['status'], 'User A should attach shared GPX');

        // Same GPX in another user's trip MUST succeed
        $resB = \App\Services\GpxTrackService::attachUploadedFile($tripB, $sharedGpx, 'regatta.gpx');
        assertSame('ok', $resB['status'], 'User B must be able to attach the same GPX in their own trip');

        // Same GPX again in the SAME trip MUST be rejected as duplicate
        $resDup = \App\Services\GpxTrackService::attachUploadedFile($tripA, $sharedGpx, 'regatta_copy.gpx');
        assertSame('duplicate', $resDup['status'], 'Duplicate GPX in same trip must be rejected');

        // Different file hash with the SAME track_uuid in the SAME trip MUST be rejected as duplicate
        $sameUuidGpx = $tmpDir . '/same_uuid.gpx';
        file_put_contents($sameUuidGpx, '<?xml version="1.0"?><gpx xmlns:sillage="https://alcyone-sillage.com/ns">'
            . '<metadata><extensions><sillage:uuid>11111111-2222-3333-4444-555555555555</sillage:uuid></extensions></metadata>'
            . '<trk><trkseg>'
            . '<trkpt lat="46.15" lon="-1.15"><time>2026-08-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.17" lon="-1.17"><time>2026-08-01T10:20:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        $resUuidDup = \App\Services\GpxTrackService::attachUploadedFile($tripA, $sameUuidGpx, 'same_uuid.gpx');
        assertSame('duplicate', $resUuidDup['status'], 'Duplicate track_uuid in same trip must be rejected');

        // Commented-out sillage:uuid must be ignored
        $commentUuidGpx = $tmpDir . '/comment_uuid.gpx';
        file_put_contents($commentUuidGpx, '<?xml version="1.0"?><gpx>'
            . '<!-- <sillage:uuid>99999999-8888-7777-6666-555555555555</sillage:uuid> -->'
            . '<trk><trkseg>'
            . '<trkpt lat="46.15" lon="-1.15"><time>2026-08-02T10:00:00Z</time></trkpt>'
            . '<trkpt lat="46.16" lon="-1.16"><time>2026-08-02T10:15:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>');
        $parsedComment = \App\Utils\GpxParser::parse($commentUuidGpx);
        assertSame(null, $parsedComment['track_uuid'], 'Commented sillage:uuid must be ignored');
    });
}

test('CDN scripts and stylesheets are version-pinned with SRI and loaded only on required views', function () use ($ericId) {
    $layoutSrc = (string)file_get_contents(SRC_PATH . '/Views/layout.php');
    assertTrue(!str_contains($layoutSrc, 'cdn.jsdelivr.net/npm/chart.js"'), 'Unpinned chart.js CDN URL must not be used');
    assertTrue(str_contains($layoutSrc, 'chart.js@4.4.7/dist/chart.umd.min.js'), 'Chart.js must be pinned to an exact version');
    assertTrue(substr_count($layoutSrc, 'integrity="sha384-') === 3, 'Leaflet CSS, Leaflet JS, and Chart.js must all have SHA-384 SRI');
    assertTrue(substr_count($layoutSrc, 'crossorigin="anonymous"') === 3, 'All SRI CDN assets in layout.php must set crossorigin="anonymous"');

    $provisionsJs = (string)file_get_contents(PUBLIC_PATH . '/js/boat-provisions.js');
    assertTrue(str_contains($provisionsJs, 'zxing-wasm@3.1.9/dist/iife/reader/index.js'), 'zxing-wasm loader must be pinned to an exact version');
    assertTrue(str_contains($provisionsJs, "script.integrity = 'sha384-"), 'zxing-wasm script must set SHA-384 SRI');
    assertTrue(str_contains($provisionsJs, "script.crossOrigin = 'anonymous'"), 'zxing-wasm script must set crossOrigin anonymous');
    assertTrue(str_contains($provisionsJs, "ZXING_WASM_BIN_SRI = 'sha384-"), 'zxing-wasm binary fetch must set SHA-384 SRI');

    // Verify conditional rendering: trip_view loads Leaflet/Chart.js, login does not
    $trip = \App\Models\Trip::create($ericId, 'SRI View Test', null, null, 'Alcyone', null, 'private', true, null);
    $render = function (string $viewFile, array $vars = []): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/' . $viewFile;
        return (string)ob_get_clean();
    };
    $tripHtml = $render('trip_view.php', ['trip' => $trip, 'links' => [], 'tracksData' => [], 'linkedBoat' => null]);
    assertTrue(str_contains($tripHtml, 'leaflet@1.9.4/dist/leaflet.js'), 'trip_view should load Leaflet');
    assertTrue(str_contains($tripHtml, 'chart.js@4.4.7/dist/chart.umd.min.js'), 'trip_view should load pinned Chart.js');

    $loginHtml = $render('login.php');
    assertTrue(!str_contains($loginHtml, 'leaflet@1.9.4'), 'login should not load Leaflet');
    assertTrue(!str_contains($loginHtml, 'chart.js@'), 'login should not load Chart.js');
});

test('ErrorLogReader returns the newest entries first, keeps stack traces together and ignores a cut first entry', function () use ($tmpDir) {
    $log = $tmpDir . '/reader_error_log';
    $lines = [];
    for ($i = 1; $i <= 5; $i++) {
        $lines[] = "[09-Dec-2026 23:1{$i}:00 Europe/Paris] Uncaught RuntimeException: boom {$i} in /x.php:{$i}";
        $lines[] = 'Stack trace:';
        $lines[] = "#0 {main}";
    }
    file_put_contents($log, implode("\n", $lines) . "\n");

    $result = \App\Utils\ErrorLogReader::read($log);
    assertSame(5, count($result['entries']), 'All five entries must be parsed');
    assertTrue(str_contains($result['entries'][0]['message'], 'boom 5'), 'Newest entry must come first');
    assertTrue(str_contains($result['entries'][0]['message'], "Stack trace:\n#0 {main}"), 'Trace lines must stay attached to their entry');
    assertSame('09-Dec-2026 23:15:00 Europe/Paris', $result['entries'][0]['time'], 'Entry timestamp must be extracted');
    assertSame(false, $result['truncated'], 'A fully read file is not truncated');

    // Window smaller than the file: the cut entry must be dropped, not shown half-way
    $small = \App\Utils\ErrorLogReader::read($log, 50, 200);
    assertTrue($small['truncated'], 'A partial read must be flagged as truncated');
    foreach ($small['entries'] as $entry) {
        assertTrue($entry['time'] !== null && str_contains($entry['message'], 'boom'), 'No half-read entry may be returned');
    }
    assertTrue(count($small['entries']) < 5, 'A small window must return fewer entries');

    $limited = \App\Utils\ErrorLogReader::read($log, 2);
    assertSame(2, count($limited['entries']), 'maxEntries must be honoured');
    assertTrue($limited['truncated'], 'Dropping entries over the limit must be flagged');
});

test('ErrorLogReader caps huge entries, tolerates bad bytes and empty files', function () use ($tmpDir) {
    $log = $tmpDir . '/reader_big_log';
    file_put_contents($log, '[09-Dec-2026 23:18:00 Europe/Paris] ' . str_repeat('A', 20000) . "\xFF\xFE bad bytes\n");
    $result = \App\Utils\ErrorLogReader::read($log);
    assertTrue(mb_strlen($result['entries'][0]['message']) <= \App\Utils\ErrorLogReader::MAX_ENTRY_CHARS + 10, 'Entries must be capped');
    assertTrue(mb_check_encoding($result['entries'][0]['message'], 'UTF-8'), 'Output must be valid UTF-8');

    $empty = $tmpDir . '/reader_empty_log';
    file_put_contents($empty, '');
    assertSame([], \App\Utils\ErrorLogReader::read($empty)['entries'], 'Empty log has no entries');

    // Text without a timestamp is kept when the whole file is read
    $plain = $tmpDir . '/reader_plain_log';
    file_put_contents($plain, "something odd\n");
    assertSame('something odd', \App\Utils\ErrorLogReader::read($plain)['entries'][0]['message'], 'Untimestamped text must be kept');
});

test('ErrorLogReader resolves the configured log path and clears it', function () use ($tmpDir) {
    $dir = $tmpDir . '/logbase';
    mkdir($dir);
    assertSame(null, \App\Utils\ErrorLogReader::resolvePath('', $dir), 'No file yet: nothing to read');
    file_put_contents($dir . '/error_log', "x\n");
    assertSame($dir . '/error_log', \App\Utils\ErrorLogReader::resolvePath('error_log', $dir), 'A relative value resolves against the base dir');
    assertSame($dir . '/error_log', \App\Utils\ErrorLogReader::resolvePath('', $dir), 'An empty value falls back to error_log in the base dir');
    assertSame($dir . '/error_log', \App\Utils\ErrorLogReader::resolvePath($dir . '/error_log', $dir), 'An absolute value is used as is');
    assertSame(null, \App\Utils\ErrorLogReader::resolvePath($dir . '/missing', $dir), 'A missing file is not readable');
    assertSame(null, \App\Utils\ErrorLogReader::resolvePath('../../etc/passwd', $dir), 'A path outside any real file stays unreadable here');

    assertTrue(\App\Utils\ErrorLogReader::clear($dir . '/error_log'), 'Clearing must succeed');
    assertSame(0, (int)filesize($dir . '/error_log'), 'The file must be empty after clearing');
});

test('ErrorLogReader flags errors written after the last admin visit', function () use ($tmpDir) {
    if (!is_dir(DATA_PATH)) {
        mkdir(DATA_PATH, 0755, true);
    }
    $log = $tmpDir . '/seen_log';
    assertSame(false, \App\Utils\ErrorLogReader::hasUnseen(null), 'No log, no marker');
    file_put_contents($log, '');
    assertSame(false, \App\Utils\ErrorLogReader::hasUnseen($log), 'An empty log is not an alert');

    file_put_contents($log, "[09-Dec-2026 23:18:00 Europe/Paris] boom\n");
    if (is_file(DATA_PATH . '/error_log_seen')) {
        unlink(DATA_PATH . '/error_log_seen');
    }
    assertTrue(\App\Utils\ErrorLogReader::hasUnseen($log), 'A log never looked at must be flagged');

    \App\Utils\ErrorLogReader::markSeen();
    // Both files were written within the same second: make the log clearly older
    touch($log, time() - 60);
    assertSame(false, \App\Utils\ErrorLogReader::hasUnseen($log), 'Nothing new since the visit');

    touch($log, time() + 60);
    assertTrue(\App\Utils\ErrorLogReader::hasUnseen($log), 'A newer write must be flagged again');
});

test('Admin error log section escapes entries and the clear action is POST-only', function () use ($tmpDir) {
    $routes = (string)file_get_contents(SRC_PATH . '/routes.php');
    assertTrue(str_contains($routes, "post('admin/clear_error_log'"), 'Clearing the log must be a POST route (CSRF-protected)');
    assertTrue(!str_contains($routes, "get('admin/clear_error_log'"), 'Clearing the log must not be reachable by GET');

    $errorLog = [
        'entries' => [['time' => '09-Dec-2026 23:18:00 Europe/Paris', 'message' => '<script>alert(1)</script>']],
        'size' => 120, 'mtime' => time(), 'truncated' => false,
    ];
    $userCount = $tripCount = $trackCount = 0;
    $usersList = [];
    $_SESSION['user_id'] = 0;
    $_SESSION['username'] = 'tester';
    ob_start();
    require SRC_PATH . '/Views/admin.php';
    $html = (string)ob_get_clean();
    unset($_SESSION['user_id'], $_SESSION['username']);
    assertTrue(!str_contains($html, '<script>alert(1)</script>'), 'Log content must be HTML-escaped');
    assertTrue(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escaped log content must be displayed');
});

test('UploadLimits lowers the application caps to what the PHP settings accept', function (): void {
    $L = \App\Services\UploadLimits::class;
    assertSame(33554432, $L::parseBytes('32M'), '32M');
    assertSame(1073741824, $L::parseBytes('1G'), '1G');
    assertSame(524288, $L::parseBytes('512k'), '512k');
    assertSame(1000, $L::parseBytes('1000'), 'Plain bytes');
    assertSame(0, $L::parseBytes('0'), '0 means no limit');

    $mb = 1024 * 1024;
    assertSame(['files' => 20, 'file_bytes' => 20 * $mb, 'total_bytes' => 100 * $mb], $L::compute('32M', '20', '128M'), 'Generous server: application caps apply');
    assertSame(['files' => 20, 'file_bytes' => 20 * $mb, 'total_bytes' => 100 * $mb], $L::compute('512M', '100', '0'), 'post_max_size 0 is unlimited');
    assertSame(['files' => 5, 'file_bytes' => 2 * $mb, 'total_bytes' => 7 * $mb], $L::compute('2M', '5', '8M'), 'Small server settings win');
    assertSame(3 * $mb, $L::compute('20M', '20', '4M')['file_bytes'], 'One file can never exceed the total');
    assertSame('100', $L::formatMegabytes(100 * $mb), 'Whole megabytes');
    assertSame('1.5', $L::formatMegabytes((int)(1.5 * $mb)), 'Half megabyte');
    assertSame('19.9', $L::formatMegabytes(20 * $mb - 1), 'A limit is never rounded up');

    assertTrue($L::isRequestTooLarge('POST', (string)(9 * $mb), '8M'), 'Body over post_max_size');
    assertTrue(!$L::isRequestTooLarge('POST', (string)(7 * $mb), '8M'), 'Body under post_max_size');
    assertTrue(!$L::isRequestTooLarge('GET', (string)(9 * $mb), '8M'), 'GET has no body to drop');
    assertTrue(!$L::isRequestTooLarge('POST', (string)(9 * $mb), '0'), 'Unlimited post_max_size');
    assertTrue(!$L::isRequestTooLarge('POST', null, '8M'), 'No Content-Length');

    $routes = (string)file_get_contents(SRC_PATH . '/routes.php');
    assertTrue(strpos($routes, 'UploadLimits::middleware()') < strpos($routes, 'Csrf::middleware('), 'The size check must run before CSRF');
});

if (function_exists('simplexml_load_string')) {
    test('Multi-file upload keeps the good files and reports every file left out', function () use ($tmpDir, $ericId): void {
        $trip = \App\Models\Trip::create($ericId, 'Batch Upload', null, null, 'Alcyone', null, 'private', true, null);
        $gpx = function (string $name, string $day) use ($tmpDir): string {
            $path = $tmpDir . '/' . $name;
            file_put_contents($path, '<?xml version="1.0"?><gpx><trk><trkseg>'
                . "<trkpt lat=\"46.30\" lon=\"-1.30\"><time>2026-09-{$day}T10:00:00Z</time></trkpt>"
                . "<trkpt lat=\"46.31\" lon=\"-1.31\"><time>2026-09-{$day}T10:15:00Z</time></trkpt>"
                . '</trkseg></trk></gpx>');
            return $path;
        };
        $first = $gpx('batch1.gpx', '01');
        $second = $gpx('batch2.gpx', '02');
        $third = $gpx('batch3.gpx', '03');
        $broken = $tmpDir . '/broken.gpx';
        file_put_contents($broken, '<gpx><oops');

        $files = [
            'name' => ['batch1.gpx', 'broken.gpx', 'batch1-again.gpx', 'huge.gpx', 'partial.gpx', '', 'batch2.gpx'],
            'tmp_name' => [$first, $broken, $first, '', '', '', $second],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
        ];
        $rejected = \App\Services\GpxTrackService::attachMultipleUploads($trip, $files);
        assertSame([
            ['name' => 'broken.gpx', 'reason' => 'invalid'],
            ['name' => 'batch1-again.gpx', 'reason' => 'duplicate'],
            ['name' => 'huge.gpx', 'reason' => 'too_large'],
            ['name' => 'partial.gpx', 'reason' => 'failed'],
        ], $rejected, 'Each rejected file must be reported with its reason');
        assertSame(2, count(\App\Models\TripStep::findByTripId($trip->id)), 'The two good files must be attached');

        $limited = \App\Models\Trip::create($ericId, 'Batch Limits', null, null, 'Alcyone', null, 'private', true, null);
        $two = ['name' => ['batch3.gpx', 'batch2.gpx'], 'tmp_name' => [$third, $second], 'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK]];
        $byCount = \App\Services\GpxTrackService::attachMultipleUploads($limited, $two, 1);
        assertSame([['name' => 'batch2.gpx', 'reason' => 'too_many']], $byCount, 'Files over the count limit must be reported');

        $bySize = \App\Services\GpxTrackService::attachMultipleUploads($limited, ['name' => ['batch2.gpx'], 'tmp_name' => [$second], 'error' => [UPLOAD_ERR_OK]], 20, 10);
        assertSame([['name' => 'batch2.gpx', 'reason' => 'batch_too_large']], $bySize, 'Files over the total size must be reported');

        foreach (['too_large', 'invalid', 'duplicate', 'too_many', 'batch_too_large', 'failed'] as $reason) {
            assertTrue(__('gpx_reason_' . $reason) !== 'gpx_reason_' . $reason, "Reason '{$reason}' needs a translation");
        }
    });
}

test('ADMIN_EMAIL is protected by Turnstile on /about, /app and /legal with no hardcoded fallback', function (): void {
    foreach (['config.php', 'Controllers/PageController.php', 'Views/about.php', 'Views/app.php', 'Views/legal.php', 'Views/partials/contact_email.php'] as $rel) {
        $src = (string)file_get_contents(SRC_PATH . '/' . $rel);
        assertTrue(
            !preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $src),
            'Hardcoded fallback email found in src/' . $rel
        );
    }

    $renderView = static function (string $view, string $email, string $siteKey, string $secretKey): string {
        $script = sprintf(
            'define("BASE_PATH", %s); define("SRC_PATH", BASE_PATH . "/src"); define("PUBLIC_PATH", BASE_PATH . "/public"); '
            . 'define("BASE_URL", ""); define("ADMIN_EMAIL", %s); define("TURNSTILE_SITE_KEY", %s); define("TURNSTILE_SECRET_KEY", %s); '
            . 'spl_autoload_register(function ($c) { if (str_starts_with($c, "App\\\\")) { $f = SRC_PATH . "/" . str_replace("\\\\", "/", substr($c, 4)) . ".php"; if (file_exists($f)) require $f; } }); '
            . 'function __(string $k): string { return $k; } '
            . '$_SESSION = []; $_GET = []; $_SERVER["REQUEST_URI"] = "/"; '
            . 'require SRC_PATH . "/Views/" . %s;',
            var_export(BASE_PATH, true),
            var_export($email, true),
            var_export($siteKey, true),
            var_export($secretKey, true),
            var_export($view, true)
        );
        $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script);
        $out = shell_exec($cmd);
        assertTrue(is_string($out) && $out !== '', "Failed to render {$view}");
        return $out;
    };

    $secretEmail = 'secret-contact@example.test';
    foreach (['about.php', 'app.php', 'legal.php'] as $view) {
        // Turnstile enabled (both keys set): email must NOT appear in HTML, Turnstile script & widget MUST appear
        $htmlProtected = $renderView($view, $secretEmail, 'site-key-123', 'secret-key-456');
        assertTrue(!str_contains($htmlProtected, $secretEmail), "{$view} leaked ADMIN_EMAIL when Turnstile is enabled");
        assertTrue(str_contains($htmlProtected, 'cf-turnstile'), "{$view} missing Turnstile widget");
        assertTrue(str_contains($htmlProtected, 'challenges.cloudflare.com/turnstile/v0/api.js'), "{$view} missing Turnstile script");
        assertTrue(str_contains($htmlProtected, 'api/reveal_email'), "{$view} missing reveal_email fetch");

        // Turnstile disabled (only one key or none): falls back to direct mailto
        $htmlFallback = $renderView($view, $secretEmail, 'site-key-only', '');
        assertTrue(str_contains($htmlFallback, 'mailto:' . $secretEmail), "{$view} missing mailto fallback when Turnstile is disabled");
        assertTrue(!str_contains($htmlFallback, 'cf-turnstile'), "{$view} rendered Turnstile widget without secret key");

        // Empty ADMIN_EMAIL: neither mailto nor Turnstile contact widget rendered
        $htmlEmpty = $renderView($view, '', 'site-key-123', 'secret-key-456');
        assertTrue(!str_contains($htmlEmpty, 'mailto:'), "{$view} rendered broken mailto when ADMIN_EMAIL is empty");
        assertTrue(!str_contains($htmlEmpty, 'turnstile-container'), "{$view} rendered Turnstile contact container when ADMIN_EMAIL is empty");
    }

    $appFallback = $renderView('app.php', $secretEmail, '', '');
    assertTrue(
        str_contains($appFallback, 'mailto:' . $secretEmail . '?subject=Sillage%20Support%20Request'),
        'app.php mailto must preserve the support subject query parameter'
    );
});

test('window.TRIP_DATA only exposes public track stats and data (no internal GpxTrack metadata, file_path, step_id or title)', function () use ($ericId): void {
    $trip = \App\Models\Trip::create($ericId, 'Public Privacy Trip', null, null, 'Alcyone', null, 'public', true, null);
    $step1 = \App\Models\TripStep::create($trip->id, 'secret_local_filename_01', 0);
    $step2 = \App\Models\TripStep::create($trip->id, '11111111-2222-3333-4444-555555555555', 1);

    $legacyPath = $ericId . '/' . $trip->id . '/secret_local_filename_01.gpx';
    $fileHash = str_repeat('a', 64);
    $trackUuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    \App\Models\GpxTrack::create($step1->id, $legacyPath, [
        'file_hash' => $fileHash,
        'track_uuid' => $trackUuid,
        'start_time' => '2026-08-01 09:00:00',
        'end_time' => '2026-08-01 11:00:00',
        'distance_meters' => 18520.0,
        'duration_seconds' => 7200,
        'avg_speed_knots' => 5.0,
        'max_speed_knots' => 7.4,
    ]);
    \App\Models\GpxTrack::create($step2->id, 'trip_' . $trip->id . '/deadbeef_track2.gpx', [
        'file_hash' => str_repeat('b', 64),
        'track_uuid' => '11111111-2222-3333-4444-555555555555',
        'start_time' => '2026-08-02 14:30:00',
        'end_time' => '2026-08-02 16:00:00',
        'distance_meters' => 9260.0,
        'duration_seconds' => 5400,
        'avg_speed_knots' => 3.3,
        'max_speed_knots' => 5.8,
    ]);

    $prevSession = $_SESSION;
    $prevGet = $_GET;
    $obLevel = ob_get_level();
    try {
        // 1. Anonymous visitor on public page via TripController::showTrip()
        $_SESSION = [];
        $_GET = ['id' => (string)$trip->id];
        ob_start();
        (new \App\Controllers\TripController())->showTrip();
        $publicHtml = (string)ob_get_clean();

        assertTrue(preg_match('/window\.TRIP_DATA\s*=\s*(\[.*?\]);/s', $publicHtml, $m) === 1, 'Public trip_view must embed window.TRIP_DATA');
        $payload = json_decode($m[1], true);
        assertTrue(is_array($payload) && count($payload) === 2, 'window.TRIP_DATA must contain both tracks');

        foreach ($payload as $entry) {
            assertSame(['stats', 'data'], array_keys($entry), 'Each TRIP_DATA item must only have stats and data');
            assertSame(
                \App\Models\GpxTrack::PUBLIC_STATS_FIELDS,
                array_keys($entry['stats']),
                'Each TRIP_DATA stats object must only expose the 6 frontend stats fields'
            );
        }
        assertSame('2026-08-01 09:00:00', $payload[0]['stats']['start_time'], 'start_time must be preserved');
        assertSame(7.4, (float)$payload[0]['stats']['max_speed_knots'], 'max_speed_knots must be preserved');

        foreach ([$legacyPath, $fileHash, $trackUuid, 'secret_local_filename_01', 'deadbeef_track2', 'file_path', 'file_hash', 'track_uuid', 'trip_step_id', 'step_id'] as $forbidden) {
            assertTrue(!str_contains($m[1], $forbidden), "window.TRIP_DATA must not leak '{$forbidden}'");
        }
        assertTrue(!str_contains($publicHtml, $legacyPath), 'Public HTML must not contain file_path');
        assertTrue(!str_contains($publicHtml, $fileHash), 'Public HTML must not contain file_hash');
        assertTrue(!str_contains($publicHtml, $trackUuid), 'Public HTML must not contain track_uuid');
        assertTrue(!str_contains($publicHtml, 'secret_local_filename_01'), 'Public HTML must not leak step title/original filename');

        // 2. Owner view: download dropdown must still format UUID-titled track with start_time without warnings
        $_SESSION = ['user_id' => $ericId, 'username' => 'eric'];
        $_GET = ['id' => (string)$trip->id];
        ob_start();
        (new \App\Controllers\TripController())->showTrip();
        $ownerHtml = (string)ob_get_clean();
        assertTrue(str_contains($ownerHtml, '02/08/2026 14:30'), 'Owner download dropdown must format UUID track label using start_time');
        assertTrue(preg_match('/window\.TRIP_DATA\s*=\s*(\[.*?\]);/s', $ownerHtml, $mOwner) === 1, 'Owner trip_view must embed window.TRIP_DATA');
        assertTrue(!str_contains($mOwner[1], $fileHash), 'Owner window.TRIP_DATA must also omit internal metadata');

        // 3. Defense in depth: raw GpxTrack object & non-contiguous array keys passed directly to trip_view.php
        $rawTrack = \App\Models\GpxTrack::findByTripStepId($step1->id)[0];
        $_SESSION = [];
        $tracksData = [
            5 => [
                'step_id' => $step1->id,
                'title' => $step1->title,
                'stats' => $rawTrack,
                'data' => ['map_points' => [[46.3, -1.3]], 'speed_points' => []],
            ],
        ];
        $links = [];
        $tripCrew = [];
        $linkedBoat = null;
        $hasTripAccess = false;
        $viewerIsSkipper = true;
        ob_start();
        require SRC_PATH . '/Views/trip_view.php';
        $directHtml = (string)ob_get_clean();
        assertTrue(preg_match('/window\.TRIP_DATA\s*=\s*(\[.*?\]);/s', $directHtml, $mDirect) === 1, 'Direct trip_view render must embed window.TRIP_DATA as a JSON array');
        foreach ([$legacyPath, $fileHash, $trackUuid, 'secret_local_filename_01', 'file_path', 'file_hash', 'track_uuid', 'step_id'] as $forbidden) {
            assertTrue(!str_contains($mDirect[1], $forbidden), "Direct trip_view window.TRIP_DATA must not leak '{$forbidden}'");
        }
        $directPayload = json_decode($mDirect[1], true);
        assertTrue(is_array($directPayload) && array_is_list($directPayload) && count($directPayload) === 1, 'Direct TRIP_DATA must be a 0-indexed JSON list');
        assertSame(\App\Models\GpxTrack::PUBLIC_STATS_FIELDS, array_keys($directPayload[0]['stats']), 'Direct TRIP_DATA stats keys must match allowlist');
        assertSame('2026-08-01 09:00:00', $directPayload[0]['stats']['start_time'], 'Direct GpxTrack start_time must be extracted');
        assertSame('2026-08-01 11:00:00', $directPayload[0]['stats']['end_time'], 'Direct GpxTrack end_time must be extracted');
        assertSame(18520.0, (float)$directPayload[0]['stats']['distance_meters'], 'Direct GpxTrack distance_meters must be extracted');
        assertSame(7200, (int)$directPayload[0]['stats']['duration_seconds'], 'Direct GpxTrack duration_seconds must be extracted');
        assertSame(5.0, (float)$directPayload[0]['stats']['avg_speed_knots'], 'Direct GpxTrack avg_speed_knots must be extracted');
        assertSame(7.4, (float)$directPayload[0]['stats']['max_speed_knots'], 'Direct GpxTrack max_speed_knots must be extracted');
        assertSame([[46.3, -1.3]], $directPayload[0]['data']['map_points'], 'Direct TRIP_DATA map_points must be preserved');
    } finally {
        while (ob_get_level() > $obLevel) {
            ob_end_clean();
        }
        $_SESSION = $prevSession;
        $_GET = $prevGet;
    }
});

// --- 6. Account Deletion (GDPR erasure, shared cross-cases, guards, rate limiting, view) ---
test('AccountDeletionService erases all solo data, files (modern and legacy), credentials, invitations, and rate_limits', function () use ($pdo): void {
    $sfx = bin2hex(random_bytes(3));
    $aliceEmail = "del_solo_alice_{$sfx}@example.test";
    $alice = \App\Models\User::create("DelAlice_{$sfx}", $aliceEmail, 'DeleteMePass123!');
    $bob = \App\Models\User::create("DelBob_{$sfx}", "del_solo_bob_{$sfx}@example.test", 'OtherPass123!');
    assertTrue($alice !== null && $bob !== null, 'Fixture users must be created');
    // Simulate a legacy mixed-case/padded email stored in users so purgeUserRateLimits() normalization is exercised
    $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute(["  Del_Solo_Alice_{$sfx}@Example.Test  ", $alice->id]);

    // 1. Solo trips across all visibilities (public with modern trip_{id}/ GPX + link + guest, unlisted with legacy {uid}/{tid}/ GPX, private)
    $publicTrip = \App\Models\Trip::create($alice->id, 'Solo Public', '2026-07-01', '2026-07-02', 'SoloBoat', 'Public notes', 'public', true, null);
    \App\Models\TripLink::create($publicTrip->id, 'https://example.com/photos', 'Photos');
    \App\Models\TripCrew::syncForTrip($publicTrip->id, $alice->id, 'skipper', [
        ['type' => 'guest', 'identifier' => 'Invité Libre', 'role' => 'crew'],
    ]);
    $modernStep = \App\Models\TripStep::create($publicTrip->id, 'Modern Leg', 0);
    $modernDir = \App\Services\GpxTrackService::getTripStorageDir($publicTrip->id);
    mkdir($modernDir, 0750, true);
    $modernGpxRel = 'trip_' . $publicTrip->id . '/modern_leg.gpx';
    $modernGpxAbs = GPX_PATH . '/' . $modernGpxRel;
    $modernJsonAbs = $modernDir . '/track_' . $modernStep->id . '.json';
    file_put_contents($modernGpxAbs, '<gpx/>');
    file_put_contents($modernJsonAbs, '{"map_points":[],"speed_points":[]}');
    \App\Models\GpxTrack::create($modernStep->id, $modernGpxRel, [
        'file_hash' => hash('sha256', 'modern_' . $sfx),
        'track_uuid' => null,
        'start_time' => '2026-07-01 09:00:00',
        'end_time' => '2026-07-01 11:00:00',
        'distance_meters' => 10000.0,
        'duration_seconds' => 7200,
        'avg_speed_knots' => 5.0,
        'max_speed_knots' => 7.0,
    ]);

    $unlistedTrip = \App\Models\Trip::create($alice->id, 'Solo Unlisted', '2026-07-10', '2026-07-11', null, null, 'unlisted', true, null);
    $legacyStep = \App\Models\TripStep::create($unlistedTrip->id, 'Legacy Leg', 0);
    $legacyUserDir = GPX_PATH . '/' . $alice->id;
    $legacyTripDir = $legacyUserDir . '/' . $unlistedTrip->id;
    mkdir($legacyTripDir, 0750, true);
    $legacyGpxRel = $alice->id . '/' . $unlistedTrip->id . '/legacy_leg.gpx';
    $legacyGpxAbs = GPX_PATH . '/' . $legacyGpxRel;
    $legacyJsonAbs = $legacyTripDir . '/track_' . $legacyStep->id . '.json';
    file_put_contents($legacyGpxAbs, '<gpx/>');
    file_put_contents($legacyJsonAbs, '{"map_points":[],"speed_points":[]}');
    \App\Models\GpxTrack::create($legacyStep->id, $legacyGpxRel, [
        'file_hash' => hash('sha256', 'legacy_' . $sfx),
        'track_uuid' => null,
        'start_time' => '2026-07-10 09:00:00',
        'end_time' => '2026-07-10 11:00:00',
        'distance_meters' => 8000.0,
        'duration_seconds' => 7200,
        'avg_speed_knots' => 4.0,
        'max_speed_knots' => 6.0,
    ]);

    $privateTrip = \App\Models\Trip::create($alice->id, 'Solo Private', null, null, null, null, 'private', true, null);
    assertSame(\App\Models\Invitation::RESULT_CREATED, \App\Models\Invitation::inviteToTrip($privateTrip, $bob->id, $alice->id, 'crew'), 'Solo trip invite created');

    // 2. Solo boat with personal fields, equipment, provisions, and pending invitation
    $soloBoat = \App\Models\Boat::create($alice->id, [
        'name' => "SoloBoat_{$sfx}",
        'boat_type' => 'sailboat',
        'mmsi' => '227001234',
        'hin' => 'FR-SOLO-0001',
        'registration_number' => 'LR123456',
        'notes' => 'Private personal notes',
    ]);
    assertTrue($soloBoat !== null, 'Solo boat must be created');
    $soloEq = \App\Models\BoatEquipment::create($soloBoat->id, ['name' => 'EPIRB', 'category' => 'safety']);
    $soloProv = \App\Models\BoatProvision::create($soloBoat->id, ['name' => 'Conserves', 'category' => 'canned', 'quantity' => 3]);
    assertTrue($soloEq !== null && $soloProv !== null, 'Solo boat equipment and provisions must be created');
    assertSame(\App\Models\Invitation::RESULT_CREATED, \App\Models\Invitation::inviteToBoat($soloBoat, $bob->id, $alice->id), 'Solo boat invite created');

    // Invitation received by Alice from Bob
    $bobBoat = \App\Models\Boat::create($bob->id, ['name' => "BobBoat_{$sfx}", 'boat_type' => 'sailboat']);
    assertSame(\App\Models\Invitation::RESULT_CREATED, \App\Models\Invitation::inviteToBoat($bobBoat, $alice->id, $bob->id), 'Received invite created');

    // 3. Passkey, API token, OAuth auth code
    $pdo->prepare('INSERT INTO user_passkeys (user_id, credential_id, public_key, user_handle, sign_count, name) VALUES (?, ?, ?, ?, 0, ?)')
        ->execute([$alice->id, 'cred_' . $sfx, 'pub_' . $sfx, 'handle_' . $sfx, 'MacBook Touch ID']);
    $plainToken = \App\Models\ApiToken::create($alice->id, 'Alice iPhone');
    assertTrue(is_string($plainToken) && $plainToken !== '', 'API token must be created');
    $verifier = str_repeat('aB3dE6gH9j', 5);
    $challenge = \App\Models\OAuthAuthCode::computeS256Challenge($verifier);
    $oauthCode = \App\Models\OAuthAuthCode::create($alice->id, 'Alice iPad', 'sillage://auth/callback', $challenge, 300);
    assertTrue(is_string($oauthCode) && $oauthCode !== '', 'OAuth auth code must be created');

    // 4. Rate-limit buckets for Alice + bystander buckets for Bob and an IP
    $now = time();
    $aliceUserKey = \App\Services\AccountDeletionService::rateLimitKey($alice->id);
    $bobUserKey = \App\Services\AccountDeletionService::rateLimitKey($bob->id);
    $ipKey = 'ip4:198.51.100.' . random_int(10, 240);
    \App\Utils\RateLimiter::hit('login_account', strtolower($aliceEmail), $now);
    \App\Utils\RateLimiter::hit('delete_account_user', $aliceUserKey, $now);
    \App\Utils\RateLimiter::hit('coowner_add_user', $aliceUserKey, $now);
    \App\Utils\RateLimiter::hit('barcode_lookup_user', $aliceUserKey, $now);
    \App\Utils\RateLimiter::hit('delete_account_user', $bobUserKey, $now);
    \App\Utils\RateLimiter::hit('login_ip', $ipKey, $now);

    // Verify exact impact summary before deletion
    $summary = \App\Services\AccountDeletionService::getImpactSummary($alice->id);
    assertSame([
        'solo_trips' => 3,
        'shared_trips' => 0,
        'solo_boats' => 1,
        'shared_boats' => 0,
        'passkeys' => 1,
        'api_tokens' => 1,
        'is_last_admin' => false,
    ], $summary, 'getImpactSummary must report exact solo counts');

    // Guard against calling deleteUser inside an active transaction & missing user
    $pdo->exec('BEGIN IMMEDIATE');
    $txThrew = false;
    try {
        \App\Services\AccountDeletionService::deleteUser($alice->id);
    } catch (\LogicException $e) {
        $txThrew = true;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->exec('ROLLBACK');
        }
    }
    assertTrue($txThrew, 'deleteUser must refuse to run inside an active transaction');
    assertSame(
        ['status' => \App\Services\AccountDeletionService::STATUS_NOT_FOUND],
        \App\Services\AccountDeletionService::deleteUser(999999999),
        'deleteUser must return not_found for missing user'
    );

    // Execute atomic deletion
    $res = \App\Services\AccountDeletionService::deleteUser($alice->id);
    assertSame(['status' => \App\Services\AccountDeletionService::STATUS_DELETED], $res, 'Solo account deletion must succeed');

    // Database erasure checks
    assertSame(null, \App\Models\User::findById($alice->id), 'User row must be deleted');
    foreach ([$publicTrip->id, $unlistedTrip->id, $privateTrip->id] as $tid) {
        assertSame(null, \App\Models\Trip::findById($tid), "Solo trip {$tid} must be deleted");
        $cSteps = (int)$pdo->query("SELECT COUNT(*) FROM trip_steps WHERE trip_id = {$tid}")->fetchColumn();
        $cLinks = (int)$pdo->query("SELECT COUNT(*) FROM trip_links WHERE trip_id = {$tid}")->fetchColumn();
        $cCrew = (int)$pdo->query("SELECT COUNT(*) FROM trip_crew WHERE trip_id = {$tid}")->fetchColumn();
        assertSame(0, $cSteps + $cLinks + $cCrew, "Child rows for solo trip {$tid} must be cascaded");
    }
    assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM gpx_tracks WHERE trip_step_id IN ({$modernStep->id}, {$legacyStep->id})")->fetchColumn(), 'Solo gpx_tracks must be deleted');

    assertSame(null, \App\Models\Boat::findById($soloBoat->id), 'Solo boat must be deleted');
    assertSame(0, count(\App\Models\BoatEquipment::findAllByBoat($soloBoat->id)), 'Solo boat equipment must be deleted');
    assertSame(0, count(\App\Models\BoatProvision::findAllByBoat($soloBoat->id)), 'Solo boat provisions must be deleted');
    assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM boat_coowners WHERE boat_id = {$soloBoat->id} OR user_id = {$alice->id}")->fetchColumn(), 'Solo boat_coowners must be deleted');

    assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM invitations WHERE invitee_user_id = {$alice->id} OR boat_id = {$soloBoat->id} OR trip_id = {$privateTrip->id}")->fetchColumn(), 'Received, solo-boat, and solo-trip invitations must be deleted');
    assertTrue(\App\Models\Boat::findById($bobBoat->id) !== null, 'Unrelated user boat must remain untouched');

    assertSame(0, count(\App\Models\UserPasskey::findByUserId($alice->id)), 'Passkeys must be cascaded');
    assertSame(0, count(\App\Models\ApiToken::findByUserId($alice->id)), 'API tokens must be cascaded');
    assertSame(null, \App\Models\ApiToken::findByPlainToken($plainToken), 'Bearer token must be rejected after deletion');
    assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM oauth_auth_codes WHERE user_id = {$alice->id}")->fetchColumn(), 'OAuth auth codes must be cascaded');

    // Rate-limit purge checks: all 4 user buckets purged, bystander buckets untouched
    $countBucket = static function (string $action, string $key) use ($pdo): int {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
        $stmt->execute([\App\Utils\RateLimiter::bucket($action, $key)]);
        return (int)$stmt->fetchColumn();
    };
    assertSame(0, $countBucket('login_account', strtolower($aliceEmail)), 'login_account bucket must be purged');
    assertSame(0, $countBucket('delete_account_user', $aliceUserKey), 'delete_account_user bucket must be purged');
    assertSame(0, $countBucket('coowner_add_user', $aliceUserKey), 'coowner_add_user bucket must be purged');
    assertSame(0, $countBucket('barcode_lookup_user', $aliceUserKey), 'barcode_lookup_user bucket must be purged');
    assertSame(1, $countBucket('delete_account_user', $bobUserKey), 'Other user rate_limits bucket must stay intact');
    assertSame(1, $countBucket('login_ip', $ipKey), 'Unrelated IP rate_limits bucket must stay intact');

    // Filesystem erasure checks (modern trip_{id}/ + legacy {user_id}/{trip_id}/ + empty parent dirs)
    assertTrue(!file_exists($modernGpxAbs) && !file_exists($modernJsonAbs), 'Modern solo GPX/JSON files must be removed');
    assertTrue(!is_dir($modernDir), 'Empty modern trip_{id}/ directory must be removed');
    assertTrue(!file_exists($legacyGpxAbs) && !file_exists($legacyJsonAbs), 'Legacy solo GPX/JSON files must be removed');
    assertTrue(!is_dir($legacyTripDir), 'Empty legacy {user_id}/{trip_id}/ directory must be removed');
    assertTrue(!is_dir($legacyUserDir), 'Empty legacy GPX_PATH/{user_id} parent directory must be removed');
    assertTrue(is_dir(GPX_PATH), 'Root GPX_PATH directory must never be removed');

    assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll(), 'No foreign key violations after solo account deletion');
});

test('AccountDeletionService handles shared boats, shared trips, and cross-cases without leaking user data or files', function () use ($pdo): void {
    $sfx = bin2hex(random_bytes(3));
    $alice = \App\Models\User::create("CrossAlice_{$sfx}", "cross_alice_{$sfx}@example.test", 'StrongPass123!');
    $coowner = \App\Models\User::create("CrossCoowner_{$sfx}", "cross_coowner_{$sfx}@example.test", 'StrongPass123!');
    $thirdParty = \App\Models\User::create("CrossThird_{$sfx}", "cross_third_{$sfx}@example.test", 'StrongPass123!');
    assertTrue($alice !== null && $coowner !== null && $thirdParty !== null, 'Cross-case users must be created');

    // Shared boat created by Alice (Alice + co-owner)
    $sharedBoat = \App\Models\Boat::create($alice->id, ['name' => "SharedCross_{$sfx}", 'boat_type' => 'sailboat']);
    assertTrue($sharedBoat->addCoowner($coowner->id), 'Co-owner added to shared boat');

    // Shared boat created by co-owner where Alice is only a co-owner (boats.user_id must stay coowner)
    $coownerSharedBoat = \App\Models\Boat::create($coowner->id, ['name' => "CoownerShared_{$sfx}", 'boat_type' => 'sailboat']);
    assertTrue($coownerSharedBoat->addCoowner($alice->id), 'Alice added as co-owner to co-owner boat');

    // Solo boat (Alice only) with equipment & provision
    $soloBoat = \App\Models\Boat::create($alice->id, ['name' => "SoloCross_{$sfx}", 'boat_type' => 'sailboat']);
    \App\Models\BoatEquipment::create($soloBoat->id, ['name' => 'VHF', 'category' => 'electronics']);
    \App\Models\BoatProvision::create($soloBoat->id, ['name' => 'Riz', 'category' => 'dry', 'quantity' => 2]);

    // Cross-case A: Shared boat + shared trip with co-owner (modern GPX + legacy GPX under Alice's legacy folder + free-text guest)
    $sharedTripCoowner = \App\Models\Trip::create($alice->id, 'Shared With Coowner', '2026-08-01', '2026-08-02', $sharedBoat->name, '', 'private', true, $sharedBoat->id);
    \App\Models\TripCrew::upsertMember($sharedTripCoowner->id, $coowner->id, 'crew');
    $pdo->prepare('INSERT INTO trip_crew (trip_id, user_id, name, role) VALUES (?, NULL, ?, ?)')->execute([$sharedTripCoowner->id, 'Marc', 'crew']);

    $sharedModernStep = \App\Models\TripStep::create($sharedTripCoowner->id, 'Shared Modern', 0);
    $sharedModernDir = \App\Services\GpxTrackService::getTripStorageDir($sharedTripCoowner->id);
    mkdir($sharedModernDir, 0750, true);
    $sharedModernGpx = $sharedModernDir . '/shared_modern.gpx';
    $sharedModernJson = $sharedModernDir . '/track_' . $sharedModernStep->id . '.json';
    file_put_contents($sharedModernGpx, '<gpx/>');
    file_put_contents($sharedModernJson, '{"map_points":[],"speed_points":[]}');
    \App\Models\GpxTrack::create($sharedModernStep->id, 'trip_' . $sharedTripCoowner->id . '/shared_modern.gpx', [
        'file_hash' => hash('sha256', 'shared_modern_' . $sfx),
        'track_uuid' => null,
        'start_time' => '2026-08-01 08:00:00',
        'end_time' => '2026-08-01 12:00:00',
        'distance_meters' => 15000.0,
        'duration_seconds' => 14400,
        'avg_speed_knots' => 5.0,
        'max_speed_knots' => 7.0,
    ]);

    $sharedLegacyStep = \App\Models\TripStep::create($sharedTripCoowner->id, 'Shared Legacy', 1);
    $sharedLegacyDir = GPX_PATH . '/' . $alice->id . '/' . $sharedTripCoowner->id;
    mkdir($sharedLegacyDir, 0750, true);
    $sharedLegacyGpx = $sharedLegacyDir . '/shared_legacy.gpx';
    $sharedLegacyJson = $sharedLegacyDir . '/track_' . $sharedLegacyStep->id . '.json';
    file_put_contents($sharedLegacyGpx, '<gpx/>');
    file_put_contents($sharedLegacyJson, '{"map_points":[],"speed_points":[]}');
    \App\Models\GpxTrack::create($sharedLegacyStep->id, $alice->id . '/' . $sharedTripCoowner->id . '/shared_legacy.gpx', [
        'file_hash' => hash('sha256', 'shared_legacy_' . $sfx),
        'track_uuid' => null,
        'start_time' => '2026-08-02 08:00:00',
        'end_time' => '2026-08-02 12:00:00',
        'distance_meters' => 12000.0,
        'duration_seconds' => 14400,
        'avg_speed_knots' => 4.5,
        'max_speed_knots' => 6.5,
    ]);

    // Also add a solo trip under Alice's legacy directory to ensure solo legacy cleanup never harms shared legacy files
    $soloLegacyTrip = \App\Models\Trip::create($alice->id, 'Solo Legacy Alongside Shared', '2026-08-05', '2026-08-05', null, '', 'private', true, null);
    $soloLegacyStep = \App\Models\TripStep::create($soloLegacyTrip->id, 'Solo Leg', 0);
    $soloLegacyDir = GPX_PATH . '/' . $alice->id . '/' . $soloLegacyTrip->id;
    mkdir($soloLegacyDir, 0750, true);
    $soloLegacyGpx = $soloLegacyDir . '/solo.gpx';
    $soloLegacyJson = $soloLegacyDir . '/track_' . $soloLegacyStep->id . '.json';
    file_put_contents($soloLegacyGpx, '<gpx/>');
    file_put_contents($soloLegacyJson, '{"map_points":[],"speed_points":[]}');
    \App\Models\GpxTrack::create($soloLegacyStep->id, $alice->id . '/' . $soloLegacyTrip->id . '/solo.gpx', [
        'file_hash' => hash('sha256', 'solo_legacy_' . $sfx),
        'track_uuid' => null,
        'start_time' => '2026-08-05 09:00:00',
        'end_time' => '2026-08-05 10:00:00',
        'distance_meters' => 5000.0,
        'duration_seconds' => 3600,
        'avg_speed_knots' => 4.0,
        'max_speed_knots' => 5.0,
    ]);

    // Cross-case B: Solo boat + shared trip (with coowner)
    $sharedTripOnSoloBoat = \App\Models\Trip::create($alice->id, 'Shared On Solo Boat', '2026-08-10', '2026-08-11', $soloBoat->name, '', 'private', true, $soloBoat->id);
    \App\Models\TripCrew::upsertMember($sharedTripOnSoloBoat->id, $coowner->id, 'crew');

    // Cross-case C: Shared boat + shared trip with non-coowner third party
    $sharedTripWithThirdParty = \App\Models\Trip::create($alice->id, 'Shared With Third Party', '2026-08-15', '2026-08-16', $sharedBoat->name, '', 'private', true, $sharedBoat->id);
    \App\Models\TripCrew::upsertMember($sharedTripWithThirdParty->id, $thirdParty->id, 'crew');

    // Cross-case D: Shared boat + solo trip linked to it (solo trip must be deleted without harming shared boat)
    $soloTripOnSharedBoat = \App\Models\Trip::create($alice->id, 'Solo On Shared Boat', '2026-08-20', '2026-08-20', $sharedBoat->name, '', 'private', true, $sharedBoat->id);

    // Cross-case E: Shared trip created by another user (coowner) where Alice is only crew
    $coownerCreatedTrip = \App\Models\Trip::create($coowner->id, 'Coowner Created Trip', '2026-08-22', '2026-08-23', $sharedBoat->name, '', 'private', true, $sharedBoat->id);
    \App\Models\TripCrew::upsertMember($coownerCreatedTrip->id, $alice->id, 'crew');

    // Pending invitations sent by Alice on surviving shared resources (inviter_user_id must become NULL via ON DELETE SET NULL)
    assertSame(\App\Models\Invitation::RESULT_CREATED, \App\Models\Invitation::inviteToBoat($sharedBoat, $thirdParty->id, $alice->id), 'Shared boat invitation sent by Alice');
    assertSame(\App\Models\Invitation::RESULT_CREATED, \App\Models\Invitation::inviteToTrip($sharedTripCoowner, $thirdParty->id, $alice->id, 'crew'), 'Shared trip invitation sent by Alice');

    // Verify exact impact summary before deletion
    assertSame([
        'solo_trips' => 2,
        'shared_trips' => 4,
        'solo_boats' => 1,
        'shared_boats' => 2,
        'passkeys' => 0,
        'api_tokens' => 0,
        'is_last_admin' => false,
    ], \App\Services\AccountDeletionService::getImpactSummary($alice->id), 'Impact summary must match mixed solo/shared fixtures');

    // Execute account deletion
    $res = \App\Services\AccountDeletionService::deleteUser($alice->id);
    assertSame(['status' => \App\Services\AccountDeletionService::STATUS_DELETED], $res, 'Cross-case account deletion must succeed');

    // Verify Cross-case A: shared boat promoted, shared trip survives without Alice's crew row, shared GPX files intact
    $sharedBoatAfter = \App\Models\Boat::findById($sharedBoat->id);
    assertTrue($sharedBoatAfter !== null, 'Shared boat must survive');
    assertSame($coowner->id, $sharedBoatAfter->user_id, 'boats.user_id must be promoted to remaining co-owner');
    assertSame(true, $sharedBoatAfter->hasAccess($coowner->id), 'Co-owner keeps access to shared boat');
    assertSame(true, $sharedBoatAfter->canDelete($coowner->id), 'Sole remaining co-owner can now delete shared boat');
    assertSame(false, $sharedBoatAfter->hasAccess($alice->id), 'Deleted user no longer has access to shared boat');

    $tripCoownerAfter = \App\Models\Trip::findById($sharedTripCoowner->id);
    assertTrue($tripCoownerAfter !== null, 'Shared trip with co-owner must survive');
    assertSame($sharedBoat->id, $tripCoownerAfter->boat_id, 'Shared trip with co-owner must remain linked to shared boat');
    assertSame(null, $tripCoownerAfter->user_id, 'trips.user_id becomes NULL when creator deletes account');
    assertSame(true, $tripCoownerAfter->hasAccess($coowner->id), 'Co-owner keeps access to shared trip');
    assertSame(true, $tripCoownerAfter->canWidenVisibility($coowner->id), 'Remaining member can widen visibility after creator deletion');
    assertSame(true, $tripCoownerAfter->canDelete($coowner->id), 'Sole remaining member can delete shared trip');

    $crewAfterA = \App\Models\TripCrew::findByTripId($sharedTripCoowner->id);
    assertSame(2, count($crewAfterA), 'Shared trip crew must only keep co-owner and free-text guest Marc');
    foreach ($crewAfterA as $member) {
        assertTrue($member->user_id !== $alice->id, 'Deleted user_id must not remain in trip_crew');
        assertTrue($member->name !== $alice->username, 'Deleted username must not remain in trip_crew');
    }

    assertTrue(is_file($sharedModernGpx) && is_file($sharedModernJson), 'Shared trip modern GPX/JSON files must be preserved');
    assertTrue(is_file($sharedLegacyGpx) && is_file($sharedLegacyJson), 'Shared trip legacy GPX/JSON files must be preserved');
    assertTrue(!file_exists($soloLegacyGpx) && !file_exists($soloLegacyJson) && !is_dir($soloLegacyDir), 'Solo legacy trip files and folder must be deleted');
    assertSame(null, \App\Models\Trip::findById($soloLegacyTrip->id), 'Solo legacy trip must be deleted');

    // Verify Cross-case B: solo boat deleted, shared trip survives with boat_id = NULL and frozen boat_name
    assertSame(null, \App\Models\Boat::findById($soloBoat->id), 'Solo boat must be deleted');
    assertSame(0, count(\App\Models\BoatEquipment::findAllByBoat($soloBoat->id)), 'Solo boat equipment must cascade delete');
    assertSame(0, count(\App\Models\BoatProvision::findAllByBoat($soloBoat->id)), 'Solo boat provisions must cascade delete');

    $tripSoloBoatAfter = \App\Models\Trip::findById($sharedTripOnSoloBoat->id);
    assertTrue($tripSoloBoatAfter !== null, 'Shared trip on solo boat must survive');
    assertSame(null, $tripSoloBoatAfter->boat_id, 'Shared trip on deleted solo boat must have boat_id = NULL');
    assertSame($soloBoat->name, $tripSoloBoatAfter->boat_name, 'Shared trip on deleted solo boat must freeze trips.boat_name');
    assertSame(null, $tripSoloBoatAfter->user_id, 'trips.user_id must become NULL');
    assertSame(1, count(\App\Models\TripCrew::findByTripId($sharedTripOnSoloBoat->id)), 'Only remaining crew member stays on shared trip');
    assertSame(true, $tripSoloBoatAfter->hasAccess($coowner->id), 'Co-owner keeps access to shared trip on deleted solo boat');

    // Verify Cross-case C: shared boat + shared trip with non-coowner third party is unlinked with boat_name frozen
    $tripThirdAfter = \App\Models\Trip::findById($sharedTripWithThirdParty->id);
    assertTrue($tripThirdAfter !== null, 'Shared trip with third party must survive');
    assertSame(null, $tripThirdAfter->boat_id, 'Trip shared only with non-coowner must be unlinked from shared boat');
    assertSame($sharedBoat->name, $tripThirdAfter->boat_name, 'Unlinked trip with third party must preserve frozen boat_name');
    assertSame(null, $tripThirdAfter->user_id, 'trips.user_id must become NULL');
    assertSame(true, $tripThirdAfter->hasAccess($thirdParty->id), 'Third party keeps access to their shared trip');
    assertSame(1, count(\App\Models\TripCrew::findByTripId($sharedTripWithThirdParty->id)), 'Deleted user crew row must be removed from third-party trip');

    // Verify Cross-case D: solo trip on shared boat is deleted while the shared boat survives untouched
    assertSame(null, \App\Models\Trip::findById($soloTripOnSharedBoat->id), 'Solo trip on shared boat must be deleted');
    assertTrue(\App\Models\Boat::findById($sharedBoat->id) !== null, 'Shared boat must remain intact after solo trip deletion');

    // Verify Cross-case E: shared trip created by coowner preserves trips.user_id while removing Alice from trip_crew
    $coownerTripAfter = \App\Models\Trip::findById($coownerCreatedTrip->id);
    assertTrue($coownerTripAfter !== null, 'Shared trip created by co-owner must survive');
    assertSame($coowner->id, $coownerTripAfter->user_id, 'trips.user_id must remain the surviving creator id');
    assertSame($sharedBoat->id, $coownerTripAfter->boat_id, 'Shared trip created by co-owner stays linked to shared boat');
    assertSame(true, $coownerTripAfter->hasAccess($coowner->id), 'Creator keeps access');
    assertSame(true, $coownerTripAfter->canDelete($coowner->id), 'Sole remaining creator can delete trip');
    $crewAfterE = \App\Models\TripCrew::findByTripId($coownerCreatedTrip->id);
    assertSame(1, count($crewAfterE), 'Deleted crew member must be removed from co-owner created trip');
    assertSame($coowner->id, $crewAfterE[0]->user_id, 'Only co-owner remains in trip_crew');

    // Verify co-owner-created shared boat keeps its original user_id unchanged while detaching Alice
    $coownerBoatAfter = \App\Models\Boat::findById($coownerSharedBoat->id);
    assertTrue($coownerBoatAfter !== null, 'Co-owner-created shared boat must survive');
    assertSame($coowner->id, $coownerBoatAfter->user_id, 'Co-owner-created shared boat user_id must remain unchanged');
    assertSame(true, $coownerBoatAfter->hasAccess($coowner->id), 'Original creator keeps access');
    assertSame(false, $coownerBoatAfter->hasAccess($alice->id), 'Deleted co-owner loses access');
    assertSame(true, $coownerBoatAfter->canDelete($coowner->id), 'Sole remaining creator can delete co-owner boat');

    // Verify invitations sent by Alice on surviving shared resources survive with inviter_user_id = NULL
    $survivingBoatInv = $pdo->query("SELECT inviter_user_id FROM invitations WHERE boat_id = {$sharedBoat->id} AND invitee_user_id = {$thirdParty->id}")->fetch(PDO::FETCH_ASSOC);
    assertTrue(is_array($survivingBoatInv), 'Invitation on surviving shared boat must remain pending');
    assertSame(null, $survivingBoatInv['inviter_user_id'], 'Shared boat invitation inviter_user_id must become NULL');
    $survivingTripInv = $pdo->query("SELECT inviter_user_id FROM invitations WHERE trip_id = {$sharedTripCoowner->id} AND invitee_user_id = {$thirdParty->id}")->fetch(PDO::FETCH_ASSOC);
    assertTrue(is_array($survivingTripInv), 'Invitation on surviving shared trip must remain pending');
    assertSame(null, $survivingTripInv['inviter_user_id'], 'Shared trip invitation inviter_user_id must become NULL');

    assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll(), 'No foreign key violations after cross-case deletion');

    // Cleanup surviving shared files (deleteTripFiles also removes the now-empty legacy parent dir)
    \App\Services\GpxTrackService::deleteTripFiles($tripCoownerAfter);
    assertTrue(!is_dir(GPX_PATH . '/' . $alice->id), 'deleteTripFiles must remove the now-empty legacy parent directory');
});

test('AccountDeletionService enforces last-admin guard, password re-auth, per-user rate limiting, session/token revocation, and POST-only CSRF web route', function () use ($pdo): void {
    $sfx = bin2hex(random_bytes(3));
    $S = \App\Services\AccountDeletionService::class;
    $R = \App\Utils\RateLimiter::class;
    $now = 2_100_000_000;
    $prevSession = $_SESSION;
    $promotedAdminIds = [];

    try {
        // 1. Last-admin guard (atomic check, runs BEFORE rate limiting)
        $admin1 = \App\Models\User::create("Adm1_{$sfx}", "adm1_{$sfx}@example.test", 'Admin1Pass123!');
        $regular = \App\Models\User::create("Reg_{$sfx}", "reg_{$sfx}@example.test", 'RegularPass123!');
        assertTrue($admin1 !== null && $regular !== null, 'Admin guard fixture users must be created');
        $pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$admin1->id]);
        $promotedAdminIds[] = $admin1->id;

        assertSame(true, $S::isLastAdmin($admin1->id), 'Sole admin must be detected as last admin');
        assertSame(true, $S::getImpactSummary($admin1->id)['is_last_admin'], 'Impact summary must flag sole admin');
        assertSame(false, $S::isLastAdmin($regular->id), 'Non-admin must not be flagged as last admin');

        assertSame(['status' => $S::STATUS_LAST_ADMIN], $S::deleteUser($admin1->id), 'deleteUser must block last admin');
        assertTrue(\App\Models\User::findById($admin1->id) !== null, 'Blocked last admin account must still exist');

        // Wrong password on last admin must still return last_admin and NOT consume a rate-limit attempt
        $lastAdminAttempt = $S::deleteWithPassword($admin1->id, 'WrongPassword!', $now);
        assertSame(['status' => $S::STATUS_LAST_ADMIN], $lastAdminAttempt, 'deleteWithPassword must block last admin before password/rate-limit checks');
        $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
        $stmtCount->execute([$R::bucket($S::RATE_LIMIT_ACTION, $S::rateLimitKey($admin1->id))]);
        assertSame(0, (int)$stmtCount->fetchColumn(), 'Last-admin guard must not consume a rate-limit attempt');

        // Adding a second admin unlocks deletion of the first admin
        $admin2 = \App\Models\User::create("Adm2_{$sfx}", "adm2_{$sfx}@example.test", 'Admin2Pass123!');
        $pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$admin2->id]);
        $promotedAdminIds[] = $admin2->id;
        assertSame(false, $S::isLastAdmin($admin1->id), 'First admin is no longer the last admin');
        assertSame(false, $S::isLastAdmin($admin2->id), 'Second admin is not the last admin');

        assertSame(['status' => $S::STATUS_DELETED], $S::deleteWithPassword($admin1->id, 'Admin1Pass123!', $now), 'First admin can be deleted once a second admin exists');
        assertSame(null, \App\Models\User::findById($admin1->id), 'Deleted first admin must be gone');
        assertSame(true, $S::isLastAdmin($admin2->id), 'Remaining admin becomes the new last admin');
        assertSame(['status' => $S::STATUS_LAST_ADMIN], $S::deleteUser($admin2->id), 'Remaining admin is now blocked from deletion');

        // 2. Rate limiting config, password re-authentication, and session/Bearer token revocation
        assertSame([5, 15 * 60], $R::LIMITS['delete_account_user'], 'delete_account_user rate limit must be 5 failures per 15 min');
        assertSame('user:42', $S::rateLimitKey(42), 'Account deletion rate-limit key must follow user:<id> convention');

        $victim = \App\Models\User::create("RateVic_{$sfx}", "ratevic_{$sfx}@example.test", 'VictimPass123!');
        $bystander = \App\Models\User::create("RateOther_{$sfx}", "rateother_{$sfx}@example.test", 'OtherPass123!');
        $bearerToken = \App\Models\ApiToken::create($victim->id, 'iPhone 16');
        assertTrue(is_string($bearerToken) && \App\Models\ApiToken::findByPlainToken($bearerToken) !== null, 'Bearer token must authenticate before deletion');

        // Establish an active web session for $victim
        $_SESSION = ['lang' => 'en'];
        \App\Core\Auth::startSession($victim);
        $savedVictimSession = $_SESSION;

        assertSame(['status' => $S::STATUS_NOT_FOUND], $S::deleteWithPassword(999999999, 'anything', $now), 'Missing user returns not_found');

        // Empty password returns password_required without counting toward rate limit
        assertSame(['status' => $S::STATUS_PASSWORD_REQUIRED], $S::deleteWithPassword($victim->id, '', $now), 'Empty password returns password_required');
        $stmtCount->execute([$R::bucket($S::RATE_LIMIT_ACTION, $S::rateLimitKey($victim->id))]);
        assertSame(0, (int)$stmtCount->fetchColumn(), 'Empty password must not increment rate limit');

        // 5 failed password checks trigger rate limiting
        for ($i = 0; $i < 4; $i++) {
            assertSame(['status' => $S::STATUS_INVALID_PASSWORD], $S::deleteWithPassword($victim->id, 'BadPass!', $now + $i), "Invalid password #{$i} rejected");
        }
        assertSame(false, $R::tooManyAttempts($S::RATE_LIMIT_ACTION, $S::rateLimitKey($victim->id), $now + 10), '4 failures stay under the limit');
        assertSame(['status' => $S::STATUS_INVALID_PASSWORD], $S::deleteWithPassword($victim->id, 'BadPass!', $now + 10), '5th invalid password rejected');
        assertSame(true, $R::tooManyAttempts($S::RATE_LIMIT_ACTION, $S::rateLimitKey($victim->id), $now + 11), '5th failure locks account deletion');

        // Even with the correct password, a rate-limited user is blocked and keeps their account
        $limited = $S::deleteWithPassword($victim->id, 'VictimPass123!', $now + 11);
        assertSame($S::STATUS_RATE_LIMITED, $limited['status'], 'Rate-limited user must be blocked even with correct password');
        assertSame(889, $limited['retry_after'], 'Retry-After must match oldest hit expiry');
        assertTrue(\App\Models\User::findById($victim->id) !== null, 'Rate-limited account must not be deleted');

        // Bystander user is unaffected
        assertSame(false, $R::tooManyAttempts($S::RATE_LIMIT_ACTION, $S::rateLimitKey($bystander->id), $now + 11), 'Rate limit is isolated per user');

        // Once the 15-min window slides past the oldest hit, correct password deletes the account
        assertSame(['status' => $S::STATUS_DELETED], $S::deleteWithPassword($victim->id, 'VictimPass123!', $now + 900), 'Correct password deletes account after window expires');
        assertSame(null, \App\Models\User::findById($victim->id), 'Victim account must be deleted');

        // Immediate revocation: existing web session is invalidated by Auth::validateSession() and Bearer token is rejected
        $_SESSION = $savedVictimSession;
        \App\Core\Auth::validateSession();
        assertSame(null, \App\Core\Auth::currentUserId(), 'Existing web session must be invalidated immediately after account deletion');
        assertTrue(!isset($_SESSION['session_version']) && !isset($_SESSION['username']), 'Invalidated session auth fields must be cleared');
        assertSame('en', $_SESSION['lang'] ?? null, 'UI language survives session invalidation');
        assertSame(null, \App\Models\ApiToken::findByPlainToken($bearerToken), 'Bearer token must be refused after account deletion');

        // 3. Web route is POST-only and CSRF-protected (not exempted)
        $routesSrc = (string)file_get_contents(SRC_PATH . '/routes.php');
        assertTrue(
            str_contains($routesSrc, "post('profile/delete', [ProfileController::class, 'deleteAccount'])"),
            'profile/delete must be registered as a POST route to ProfileController::deleteAccount'
        );
        assertTrue(!str_contains($routesSrc, "get('profile/delete'"), 'profile/delete must never be reachable by GET');
        assertTrue(preg_match('/Csrf::middleware\(\s*\[(.*?)\]\s*\)/s', $routesSrc, $csrfMatch) === 1, 'Csrf::middleware exemption array must exist');
        assertTrue(!str_contains($csrfMatch[1], 'profile/delete'), 'profile/delete must not be exempted from CSRF protection');

        $profileCtrlSrc = (string)file_get_contents(SRC_PATH . '/Controllers/ProfileController.php');
        assertTrue(
            str_contains($profileCtrlSrc, "'confirm_delete'") && str_contains($profileCtrlSrc, "'delete_account_confirm_required'"),
            'ProfileController::deleteAccount must enforce the confirm_delete guard'
        );
        assertTrue(str_contains($profileCtrlSrc, 'AccountDeletionService::deleteWithPassword('), 'ProfileController::deleteAccount must use AccountDeletionService::deleteWithPassword');
        assertTrue(str_contains($profileCtrlSrc, 'Auth::clearSession()'), 'ProfileController::deleteAccount must clear session on deletion');
    } finally {
        if (!empty($promotedAdminIds)) {
            $demote = $pdo->prepare('UPDATE users SET is_admin = 0 WHERE id = ?');
            foreach ($promotedAdminIds as $adminId) {
                $demote->execute([$adminId]);
            }
        }
        $_SESSION = $prevSession;
    }
});

test('Profile danger zone view renders safely in FR & EN with distinct password ID, CSRF, impact summary, and last-admin disabled state', function () use ($ericId): void {
    $user = \App\Models\User::findById($ericId);
    assertTrue($user !== null, 'Fixture user must exist');

    $render = static function (string $viewFile, array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require SRC_PATH . '/Views/' . $viewFile;
        return (string)ob_get_clean();
    };

    $prevSession = $_SESSION;
    $obLevel = ob_get_level();
    try {
        $normalSummary = [
            'solo_trips' => 2,
            'shared_trips' => 1,
            'solo_boats' => 3,
            'shared_boats' => 4,
            'passkeys' => 5,
            'api_tokens' => 6,
            'is_last_admin' => false,
        ];
        $lastAdminSummary = array_merge($normalSummary, ['is_last_admin' => true]);

        foreach (['fr', 'en'] as $lang) {
            $_SESSION = [
                'user_id' => $user->id,
                'username' => $user->username,
                'lang' => $lang,
            ];
            \App\Utils\Translator::init();

            // Regular user state
            $html = $render('profile.php', [
                'user' => $user,
                'passkeys' => [],
                'apiTokens' => [],
                'deletionSummary' => $normalSummary,
            ]);

            assertTrue(str_contains($html, 'id="delete-account"'), "profile.php missing #delete-account card ({$lang})");
            assertSame(1, substr_count($html, 'id="current_password"'), "profile.php must have exactly one id=current_password ({$lang})");
            assertSame(1, substr_count($html, 'id="delete_current_password"'), "profile.php must have a distinct id=delete_current_password ({$lang})");
            assertTrue(str_contains($html, 'action="?route=profile/delete" method="POST"'), "profile.php missing POST profile/delete form ({$lang})");
            assertTrue(str_contains($html, 'name="confirm_delete" value="1"'), "profile.php missing confirm_delete checkbox ({$lang})");
            assertTrue(
                preg_match("/getElementById\('form-delete-account'\).*?customConfirm\([^;]*confirmOnEnter:\s*false/s", $html) === 1,
                "profile.php missing #form-delete-account customConfirm interceptor with confirmOnEnter: false ({$lang})"
            );
            assertTrue(!preg_match('/<[a-z][^>]*\son[a-z]+\s*=/i', $html), "profile.php must not contain inline event handlers ({$lang})");

            // Ensure the deletion form itself embeds a CSRF hidden input
            assertTrue(
                preg_match('/<form[^>]*id="form-delete-account"[^>]*>(.*?)<\/form>/s', $html, $formMatch) === 1,
                "profile.php missing #form-delete-account ({$lang})"
            );
            assertTrue(str_contains($formMatch[1], 'name="_csrf"'), "Deletion form must embed CSRF token ({$lang})");
            assertTrue(str_contains($formMatch[1], 'id="delete_current_password"'), "Deletion form must contain delete_current_password ({$lang})");

            // Ensure each impact label is paired with its exact counter inside #delete-account
            $dangerPos = strpos($html, 'id="delete-account"');
            $dangerSection = $dangerPos !== false ? substr($html, $dangerPos) : '';
            $expectedImpactPairs = [
                'delete_account_impact_solo_trips' => 2,
                'delete_account_impact_solo_boats' => 3,
                'delete_account_impact_passkeys' => 5,
                'delete_account_impact_api_tokens' => 6,
                'delete_account_impact_shared_trips' => 1,
                'delete_account_impact_shared_boats' => 4,
            ];
            foreach ($expectedImpactPairs as $labelKey => $expectedCount) {
                $pattern = '/<li>\s*<span>' . preg_quote(__($labelKey), '/') . '<\/span>\s*<strong[^>]*>' . $expectedCount . '<\/strong>\s*<\/li>/u';
                assertTrue(
                    preg_match($pattern, $dangerSection) === 1,
                    "Impact counter pair {$labelKey} => {$expectedCount} missing or mismatched ({$lang})"
                );
            }

            // Last-admin disabled state
            $adminHtml = $render('profile.php', [
                'user' => $user,
                'passkeys' => [],
                'apiTokens' => [],
                'deletionSummary' => $lastAdminSummary,
            ]);
            assertTrue(str_contains($adminHtml, 'id="delete-account"'), "Last-admin profile.php missing #delete-account card ({$lang})");
            assertTrue(!str_contains($adminHtml, 'action="?route=profile/delete"'), "Last-admin view must not render deletion form ({$lang})");
            assertTrue(!str_contains($adminHtml, 'id="delete_current_password"'), "Last-admin view must not render deletion password input ({$lang})");
            assertTrue(str_contains($adminHtml, __('delete_account_last_admin')), "Last-admin warning message missing ({$lang})");
            assertTrue(preg_match('/<button[^>]*class="btn btn-glass-error"[^>]*disabled\b/', $adminHtml) === 1, "Last-admin view must render disabled delete button ({$lang})");

            // Home page displays the account_deleted flash confirmation while logged out (post-Auth::clearSession())
            $_SESSION = [
                'lang' => $lang,
                'flash_success' => __('account_deleted'),
            ];
            ob_start();
            (new \App\Controllers\PageController())->showHome();
            $homeHtml = (string)ob_get_clean();
            assertTrue(str_contains($homeHtml, __('account_deleted')), "Home page must render account_deleted flash message ({$lang})");
            assertTrue(!isset($_SESSION['flash_success']), "Flash::pop() must clear flash_success after rendering home ({$lang})");
        }
    } finally {
        while (ob_get_level() > $obLevel) {
            ob_end_clean();
        }
        $_SESSION = $prevSession;
        \App\Utils\Translator::init();
    }
});

test('GpxTrackService::deleteCollectedFiles refuses paths outside GPX_PATH and never follows symlinks', function (): void {
    $sfx = bin2hex(random_bytes(3));
    if (!is_dir(GPX_PATH)) {
        mkdir(GPX_PATH, 0750, true);
    }

    $outsideDir = DATA_PATH . '/outside_guard_' . $sfx;
    $outsideEmptyDir = DATA_PATH . '/outside_empty_' . $sfx;
    $outsideFile = $outsideDir . '/keep.txt';
    $insideDir = GPX_PATH . '/symlink_guard_' . $sfx;
    $realInsideFile = $insideDir . '/real.gpx';
    $fileSymlink = $insideDir . '/link_to_outside.gpx';
    $dirSymlink = $insideDir . '/link_to_outside_dir';

    mkdir($outsideDir, 0750, true);
    mkdir($outsideEmptyDir, 0750, true);
    file_put_contents($outsideFile, 'do-not-delete');
    mkdir($insideDir, 0750, true);
    file_put_contents($realInsideFile, '<gpx/>');

    $symlinksCreated = @symlink($outsideFile, $fileSymlink) && @symlink($outsideEmptyDir, $dirSymlink);
    try {
        $filesArg = [$outsideFile, $realInsideFile];
        $dirsArg = [$outsideEmptyDir, $insideDir];
        if ($symlinksCreated) {
            $filesArg[] = $fileSymlink;
            $dirsArg[] = $dirSymlink;
        }

        \App\Services\GpxTrackService::deleteCollectedFiles($filesArg, $dirsArg);

        assertTrue(!file_exists($realInsideFile), 'Legitimate file inside GPX_PATH must be deleted');
        assertTrue(is_file($outsideFile), 'File outside GPX_PATH must never be deleted');
        assertTrue(is_dir($outsideEmptyDir), 'Empty directory outside GPX_PATH must never be removed');
        if ($symlinksCreated) {
            assertTrue(is_link($fileSymlink), 'File symlink inside GPX_PATH must not be followed or unlinked');
            assertTrue(is_link($dirSymlink), 'Directory symlink inside GPX_PATH must not be followed or removed');
            assertTrue(is_dir($insideDir), 'Directory containing preserved symlinks stays non-empty and intact');
        }
    } finally {
        if (is_link($fileSymlink)) {
            unlink($fileSymlink);
        }
        if (is_link($dirSymlink)) {
            unlink($dirSymlink);
        }
        if (is_file($realInsideFile)) {
            unlink($realInsideFile);
        }
        if (is_dir($insideDir)) {
            rmdir($insideDir);
        }
        if (is_file($outsideFile)) {
            unlink($outsideFile);
        }
        if (is_dir($outsideDir)) {
            rmdir($outsideDir);
        }
        if (is_dir($outsideEmptyDir)) {
            rmdir($outsideEmptyDir);
        }
    }
});

test('Legal & privacy page route, sections, host config, and links render in FR and EN', function (): void {
    $routesSrc = (string)file_get_contents(SRC_PATH . '/routes.php');
    assertTrue(str_contains($routesSrc, "\$router->get('legal', [PageController::class, 'showLegal'])"), 'routes.php must register GET legal');

    $savedGet = $_GET;
    $savedCookie = $_COOKIE;
    try {
        $_GET = [];
        foreach (['fr', 'en'] as $lang) {
            $_COOKIE['lang'] = $lang;
            \App\Utils\Translator::init();
            ob_start();
            (new \App\Controllers\PageController())->showLegal();
            $html = (string)ob_get_clean();

            assertTrue(str_contains($html, 'id="mentions"'), "legal.php ({$lang}) missing #mentions section");
            assertTrue(str_contains($html, 'id="privacy"'), "legal.php ({$lang}) missing #privacy section");
            assertTrue(str_contains($html, 'id="cookies"'), "legal.php ({$lang}) missing #cookies section");
            assertTrue(str_contains($html, 'id="rights"'), "legal.php ({$lang}) missing #rights section");
            assertTrue(str_contains($html, __('legal_host_unconfigured')), "legal.php ({$lang}) missing unconfigured host fallback");
            assertTrue(str_contains($html, '/?route=app#privacy'), "legal.php ({$lang}) missing link to iOS app privacy policy");
            assertTrue(str_contains($html, '/?route=legal'), "layout footer ({$lang}) missing link to legal page");
            foreach (['Leaflet', 'Chart.js', 'zxing-wasm', 'ZXing-C++', 'lbuchs/WebAuthn'] as $lib) {
                assertTrue(str_contains($html, $lib), "legal.php ({$lang}) missing open-source library credit: {$lib}");
            }
        }

        ob_start();
        require SRC_PATH . '/Views/login.php';
        $loginHtml = (string)ob_get_clean();
        assertTrue(str_contains($loginHtml, '/?route=legal#privacy'), 'login.php registration form missing privacy policy link');

        ob_start();
        require SRC_PATH . '/Views/about.php';
        $aboutHtml = (string)ob_get_clean();
        assertTrue(str_contains($aboutHtml, '/?route=legal'), 'about.php missing link to legal page');
    } finally {
        $_GET = $savedGet;
        $_COOKIE = $savedCookie;
        \App\Utils\Translator::init();
    }

    $renderLegal = static function (array $defs): string {
        $defCode = '';
        foreach ($defs as $name => $val) {
            $defCode .= sprintf('define(%s, %s); ', var_export($name, true), var_export($val, true));
        }
        $script = sprintf(
            'define("BASE_PATH", %s); define("SRC_PATH", BASE_PATH . "/src"); define("PUBLIC_PATH", BASE_PATH . "/public"); '
            . 'define("BASE_URL", ""); %s'
            . 'spl_autoload_register(function ($c) { if (str_starts_with($c, "App\\\\")) { $f = SRC_PATH . "/" . str_replace("\\\\", "/", substr($c, 4)) . ".php"; if (file_exists($f)) require $f; } }); '
            . '$_SESSION = []; $_GET = []; $_COOKIE = ["lang" => "fr"]; $_SERVER["REQUEST_URI"] = "/"; '
            . '\\App\\Utils\\Translator::init(); function __(string $k): string { return \\App\\Utils\\Translator::get($k); } '
            . 'require SRC_PATH . "/Views/legal.php";',
            var_export(BASE_PATH, true),
            $defCode
        );
        $out = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script));
        assertTrue(is_string($out) && $out !== '', 'Failed to render legal.php subprocess');
        return $out;
    };

    // Configured HOST_* constants render escaped, interpolate HOST_NAME into GDPR sections, and skip Turnstile script when ADMIN_EMAIL is empty
    $configuredHtml = $renderLegal([
        'ADMIN_EMAIL' => '',
        'TURNSTILE_SITE_KEY' => 'site-key-123',
        'TURNSTILE_SECRET_KEY' => 'secret-key-456',
        'HOST_NAME' => 'Acme <Host>',
        'HOST_DETAILS' => 'SASU 123',
        'HOST_ADDRESS' => '1 Rue Test, Paris',
        'HOST_PHONE' => '+33 1 00 00 00 00',
        'HOST_WEBSITE' => 'https://host.example.test/',
    ]);
    assertTrue(str_contains($configuredHtml, 'Acme &lt;Host&gt;'), 'HOST_NAME must be HTML-escaped');
    assertTrue(!str_contains($configuredHtml, 'Acme <Host>'), 'HOST_NAME must not render raw HTML');
    assertTrue(str_contains($configuredHtml, 'SASU 123'), 'HOST_DETAILS missing');
    assertTrue(str_contains($configuredHtml, '1 Rue Test, Paris'), 'HOST_ADDRESS missing');
    assertTrue(str_contains($configuredHtml, '+33 1 00 00 00 00'), 'HOST_PHONE missing');
    assertTrue(str_contains($configuredHtml, 'href="https://host.example.test/"'), 'HOST_WEBSITE link missing');
    assertTrue(str_contains($configuredHtml, 'Hébergeur (Acme &lt;Host&gt;)'), 'HOST_NAME must be interpolated in third-party hosting item');
    assertTrue(str_contains($configuredHtml, 'l\'hébergeur (Acme &lt;Host&gt;)'), 'HOST_NAME must be interpolated in server logs retention item');
    assertTrue(!str_contains($configuredHtml, 'challenges.cloudflare.com/turnstile/v0/api.js'), 'legal.php must not load Turnstile script when ADMIN_EMAIL is empty');

    // Unsafe HOST_WEBSITE schemes (e.g. javascript:) must be rejected
    $unsafeWebsiteHtml = $renderLegal([
        'ADMIN_EMAIL' => '',
        'TURNSTILE_SITE_KEY' => '',
        'TURNSTILE_SECRET_KEY' => '',
        'HOST_NAME' => 'SafeHost',
        'HOST_WEBSITE' => 'javascript:alert(1)',
    ]);
    assertTrue(!str_contains($unsafeWebsiteHtml, 'javascript:alert(1)'), 'Unsafe HOST_WEBSITE scheme must not be rendered');
    assertTrue(!str_contains($unsafeWebsiteHtml, 'Site web :'), 'Website label must be omitted when HOST_WEBSITE is invalid');
});

test('Trip::leaveTrip clears the creator atomically and defers to an outer transaction', function () use ($pdo) {
    $sfx = bin2hex(random_bytes(3));
    $mk = fn(string $n) => \App\Models\User::create("{$n}_{$sfx}", "{$n}_{$sfx}@example.test", 'StrongPass123!');
    $creator = $mk('LeaveCreator'); $mate = $mk('LeaveMate');
    $trip = \App\Models\Trip::create($creator->id, "LeaveTrip {$sfx}", null, null, null, null, 'private', true, null);
    \App\Models\TripCrew::upsertMember($trip->id, $mate->id, 'crew');
    $reload = fn() => \App\Models\Trip::findById($trip->id);

    // Rollback: if clearing trips.user_id fails, the creator must still be on the crew
    $pdo->exec("CREATE TEMP TRIGGER fail_clear_creator BEFORE UPDATE OF user_id ON trips
        BEGIN SELECT RAISE(ABORT, 'forced'); END");
    $threw = false;
    try {
        $reload()->leaveTrip($creator->id);
    } catch (\PDOException) {
        $threw = true;
    } finally {
        $pdo->exec('DROP TRIGGER IF EXISTS fail_clear_creator');
    }
    assertSame(true, $threw, 'leaveTrip propagates the failure of the second statement');
    assertSame(false, $pdo->inTransaction(), 'leaveTrip closes the transaction it opened');
    assertSame(true, \App\Models\TripCrew::isMember($trip->id, $creator->id), 'Rollback keeps the creator on the crew');
    assertSame($creator->id, $reload()?->user_id, 'Rollback keeps the creator on record');

    // Outer transaction: leaveTrip must neither commit nor roll it back
    $pdo->beginTransaction();
    assertSame(true, $reload()->leaveTrip($creator->id), 'Creator leaves inside an outer transaction');
    assertSame(true, $pdo->inTransaction(), 'Outer transaction is still open after leaveTrip');
    $pdo->rollBack();
    assertSame(true, \App\Models\TripCrew::isMember($trip->id, $creator->id), 'Outer rollback undoes the leave');
    assertSame($creator->id, $reload()?->user_id, 'Outer rollback restores the creator');

    // Normal path still works once the trigger is gone
    assertSame(true, $reload()->leaveTrip($creator->id), 'Creator can leave');
    assertSame(null, $reload()?->user_id, 'Creator link cleared');
});

echo "\nSummary: {$passed} passed, {$failed} failed, {$skipped} skipped.\n";
exit($failed > 0 ? 1 : 0);
