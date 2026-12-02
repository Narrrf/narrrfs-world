<?php
declare(strict_types=1);

// Owner Control Database Overview V1.
// DEVS FOR DECADES: This library intentionally exposes only fixed database
// metadata. It accepts no caller SQL, table name, path, or destination input.

/** @return array{size_bytes:int,size_mebibytes:float,page_count:int,page_size:int,schema_version:int,user_version:int,table_count:int,tables:list<string>} */
function narrrfs_owner_database_overview_v1(string $databasePath): array
{
    if (!is_file($databasePath) || !is_readable($databasePath)) {
        throw new RuntimeException('Database unavailable.');
    }

    $db = null;
    try {
        $db = new SQLite3($databasePath, SQLITE3_OPEN_READONLY);
        $db->enableExceptions(true);
        $db->busyTimeout(5000);
        $db->exec('PRAGMA query_only = ON');

        $pageCount = $db->querySingle('PRAGMA page_count');
        $pageSize = $db->querySingle('PRAGMA page_size');
        $schemaVersion = $db->querySingle('PRAGMA schema_version');
        $userVersion = $db->querySingle('PRAGMA user_version');
        $tableCount = $db->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        $tableRows = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name COLLATE NOCASE ASC LIMIT 160");

        foreach ([$pageCount, $pageSize, $schemaVersion, $userVersion, $tableCount] as $value) {
            if (!is_numeric($value)) {
                throw new RuntimeException('Database overview unavailable.');
            }
        }
        if ($tableRows === false) {
            throw new RuntimeException('Database overview unavailable.');
        }

        $tables = [];
        while (($row = $tableRows->fetchArray(SQLITE3_ASSOC)) !== false) {
            $name = $row['name'] ?? null;
            if (!is_string($name) || $name === '') {
                throw new RuntimeException('Database overview unavailable.');
            }
            $tables[] = $name;
        }

        $sizeBytes = filesize($databasePath);
        if ($sizeBytes === false) {
            throw new RuntimeException('Database overview unavailable.');
        }

        return [
            'size_bytes' => (int)$sizeBytes,
            'size_mebibytes' => round(((int)$sizeBytes) / 1048576, 2),
            'page_count' => (int)$pageCount,
            'page_size' => (int)$pageSize,
            'schema_version' => (int)$schemaVersion,
            'user_version' => (int)$userVersion,
            'table_count' => (int)$tableCount,
            'tables' => $tables,
        ];
    } finally {
        if ($db instanceof SQLite3) {
            $db->close();
        }
    }
}

/** @return array{size_bytes:int} */
function narrrfs_owner_database_snapshot_v1(string $sourcePath, string $snapshotPath): array
{
    if (!is_file($sourcePath) || !is_readable($sourcePath) || is_link($snapshotPath) || !is_file($snapshotPath)) {
        throw new RuntimeException('Snapshot unavailable.');
    }

    $source = null;
    $destination = null;
    $verification = null;
    try {
        $source = new SQLite3($sourcePath, SQLITE3_OPEN_READONLY);
        $source->enableExceptions(true);
        $source->busyTimeout(5000);
        $source->exec('PRAGMA query_only = ON');

        $destination = new SQLite3($snapshotPath, SQLITE3_OPEN_READWRITE);
        $destination->enableExceptions(true);
        if (!$source->backup($destination)) {
            throw new RuntimeException('Snapshot unavailable.');
        }
        $destination->close();
        $destination = null;

        $verification = new SQLite3($snapshotPath, SQLITE3_OPEN_READONLY);
        $verification->enableExceptions(true);
        $check = $verification->querySingle('PRAGMA quick_check');
        if ($check !== 'ok') {
            throw new RuntimeException('Snapshot unavailable.');
        }

        // tempnam creates a zero-byte file first; clear PHP's stat cache after
        // SQLite populates it so a valid snapshot is never reported as empty.
        clearstatcache(true, $snapshotPath);
        $sizeBytes = filesize($snapshotPath);
        if ($sizeBytes === false || $sizeBytes < 1) {
            throw new RuntimeException('Snapshot unavailable.');
        }

        return ['size_bytes' => (int)$sizeBytes];
    } finally {
        if ($verification instanceof SQLite3) {
            $verification->close();
        }
        if ($destination instanceof SQLite3) {
            $destination->close();
        }
        if ($source instanceof SQLite3) {
            $source->close();
        }
    }
}
