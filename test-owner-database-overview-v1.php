<?php
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/api/config/admin-authorization.php';
require_once __DIR__ . '/api/lib/owner-database-overview-v1.php';

function database_overview_test_assert(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

$policyPath = __DIR__ . '/api/config/admin-route-policies.php';
$environmentNames = [
    'NARRRFS_OWNER_DATABASE_OVERVIEW_UI_ENABLED',
    'NARRRFS_OWNER_DATABASE_OVERVIEW_READ_ENABLED',
    'NARRRFS_OWNER_DATABASE_DOWNLOAD_ENABLED',
];
$priorEnvironment = [];
foreach ($environmentNames as $name) {
    $priorEnvironment[$name] = getenv($name);
    putenv($name . '=1');
}

try {
    $registry = require $policyPath;
    $routeKeys = [
        'owner_control.database_overview.ui.v1',
        'owner_control.database_overview.read.v1',
        'owner_control.database_download.read.v1',
    ];
    foreach ($routeKeys as $routeKey) {
        $policy = $registry['routes'][$routeKey] ?? null;
        database_overview_test_assert(narrrfs_validate_admin_route_policy($policy) !== null, $routeKey . ' is a valid policy');
        database_overview_test_assert(($policy['methods'] ?? null) === ['GET', 'HEAD'], $routeKey . ' only permits GET and HEAD');
        database_overview_test_assert(($policy['mutating'] ?? null) === false && ($policy['csrf'] ?? null) === false, $routeKey . ' remains non-mutating');
    }

    $owner = '111111111111111111';
    $now = 2000000000;
    $ownerSession = [
        'discord_id' => $owner,
        NARRRFS_ADMIN_PROVENANCE_SESSION_KEY => NARRRFS_ADMIN_AUTH_PROVENANCE,
        NARRRFS_ADMIN_AUTH_ISSUED_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_LAST_SEEN_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_EXPIRES_AT_SESSION_KEY => $now + NARRRFS_ADMIN_AUTH_ABSOLUTE_SECONDS,
    ];
    $downloadPolicy = $registry['routes']['owner_control.database_download.read.v1'];
    database_overview_test_assert(narrrfs_admin_authorization_decision($downloadPolicy, $ownerSession, ['method' => 'GET'], [$owner], $now)['allowed'] === true, 'owner may request a snapshot');
    database_overview_test_assert(narrrfs_admin_authorization_decision($downloadPolicy, [], ['method' => 'GET'], [$owner], $now)['status'] === 401, 'anonymous snapshot request is denied');
    $nonOwnerSession = $ownerSession;
    $nonOwnerSession['discord_id'] = '222222222222222222';
    database_overview_test_assert(narrrfs_admin_authorization_decision($downloadPolicy, $nonOwnerSession, ['method' => 'GET'], [$owner], $now)['status'] === 403, 'non-owner snapshot request is denied');
    database_overview_test_assert(narrrfs_admin_authorization_decision($downloadPolicy, $ownerSession, ['method' => 'POST'], [$owner], $now)['status'] === 405, 'snapshot POST is denied');

    putenv('NARRRFS_OWNER_DATABASE_DOWNLOAD_ENABLED=0');
    $disabledRegistry = require $policyPath;
    database_overview_test_assert(
        narrrfs_admin_authorization_decision($disabledRegistry['routes']['owner_control.database_download.read.v1'] ?? null, $ownerSession, ['method' => 'GET'], [$owner], $now)['status'] === 404,
        'download gate defaults closed when it is not exactly enabled'
    );
    putenv('NARRRFS_OWNER_DATABASE_DOWNLOAD_ENABLED=1');

    $sourcePath = tempnam(sys_get_temp_dir(), 'owner-db-source-');
    $snapshotPath = tempnam(sys_get_temp_dir(), 'owner-db-snapshot-');
    database_overview_test_assert(is_string($sourcePath) && is_string($snapshotPath), 'temporary fixture paths exist');
    try {
        $fixture = new SQLite3($sourcePath);
        $fixture->exec('CREATE TABLE tbl_users (discord_id TEXT PRIMARY KEY, username TEXT NOT NULL)');
        $fixture->exec("INSERT INTO tbl_users (discord_id, username) VALUES ('1', 'Owner')");
        $fixture->close();

        $overview = narrrfs_owner_database_overview_v1($sourcePath);
        database_overview_test_assert($overview['table_count'] === 1 && $overview['tables'] === ['tbl_users'], 'overview returns fixed schema metadata only');
        database_overview_test_assert($overview['size_bytes'] > 0 && $overview['page_count'] > 0 && $overview['page_size'] > 0, 'overview reports valid storage metadata');

        $before = hash_file('sha256', $sourcePath);
        $snapshot = narrrfs_owner_database_snapshot_v1($sourcePath, $snapshotPath);
        database_overview_test_assert($snapshot['size_bytes'] > 0, 'snapshot has content');
        database_overview_test_assert(hash_file('sha256', $sourcePath) === $before, 'snapshot leaves source database unchanged');
        $verifiedSnapshot = new SQLite3($snapshotPath, SQLITE3_OPEN_READONLY);
        database_overview_test_assert($verifiedSnapshot->querySingle('PRAGMA quick_check') === 'ok', 'snapshot passes integrity check');
        database_overview_test_assert((int)$verifiedSnapshot->querySingle('SELECT COUNT(*) FROM tbl_users') === 1, 'snapshot preserves fixture rows');
        $verifiedSnapshot->close();
    } finally {
        if (isset($sourcePath) && is_string($sourcePath) && is_file($sourcePath)) unlink($sourcePath);
        if (isset($snapshotPath) && is_string($snapshotPath) && is_file($snapshotPath)) unlink($snapshotPath);
    }

    $overviewRoute = file_get_contents(__DIR__ . '/api/owner-control/v1/database-overview.php');
    $downloadRoute = file_get_contents(__DIR__ . '/api/owner-control/v1/database-download.php');
    $uiRoute = file_get_contents(__DIR__ . '/owner-control/v1/database-overview.php');
    database_overview_test_assert(is_string($overviewRoute) && is_string($downloadRoute) && is_string($uiRoute), 'database route sources are readable');
    database_overview_test_assert(str_contains($overviewRoute, "narrrfs_require_admin_request('owner_control.database_overview.read.v1')"), 'overview uses exact read policy');
    database_overview_test_assert(str_contains($downloadRoute, "narrrfs_require_admin_request('owner_control.database_download.read.v1')"), 'download uses exact download policy');
    database_overview_test_assert(str_contains($downloadRoute, 'narrrfs_owner_database_snapshot_v1') && !str_contains($downloadRoute, 'readfile(getDatabasePath'), 'download streams only a generated snapshot');
    database_overview_test_assert(str_contains($uiRoute, "narrrfs_require_admin_request('owner_control.database_overview.ui.v1')"), 'UI uses exact owner policy');
    database_overview_test_assert(!preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|ATTACH|DETACH|exec|shell_exec|system|passthru|proc_open)\b/i', $overviewRoute), 'overview route contains no write or process action');

    echo "PASS: owner database overview V1\n";
} finally {
    foreach ($priorEnvironment as $name => $value) {
        if ($value === false) {
            putenv($name);
        } else {
            putenv($name . '=' . $value);
        }
    }
}
