<?php
/**
 * Centralized Database Configuration
 * Uses environment variables for secure database access
 */

// Database configuration using environment variables
function getDatabasePath() {
    // Check if we're running locally (XAMPP) or on production (Render)
    // Use a more reliable method to detect local environment
    $is_local = PHP_OS_FAMILY === 'Windows' || strpos($_SERVER['DOCUMENT_ROOT'] ?? '', 'xampp') !== false;
    
    if ($is_local) {
        // Local development - use relative path from API directory
        $api_dir = __DIR__; // Current directory (api/config)
        $db_path = dirname(dirname($api_dir)) . '/db/narrrf_world.sqlite'; // Go up from api/config to project root, then to db
        
        // Debug logging for local development
        error_log("Local development detected. Database path: " . $db_path);
        error_log("File exists: " . (file_exists($db_path) ? 'YES' : 'NO'));
        error_log("PHP OS: " . PHP_OS_FAMILY);
        error_log("Document root: " . ($_SERVER['DOCUMENT_ROOT'] ?? 'NOT SET'));
    } else {
        // Production - use the ACTUAL production database path
        // Based on the user's report, the live DB is at /var/www/html/db/narrrf_world.sqlite
        $db_path = '/var/www/html/db/narrrf_world.sqlite';
        error_log("Production environment detected. Using live database path: " . $db_path);
        
        // Verify the live database exists and is readable
        if (!file_exists($db_path)) {
            error_log("ERROR: Live database not found at: " . $db_path);
            // Fallback to /data if live DB doesn't exist
            $db_path = '/data/narrrf_world.sqlite';
            error_log("Falling back to: " . $db_path);
        } else {
            $size = filesize($db_path);
            error_log("Live database found at: " . $db_path . " (Size: " . $size . " bytes)");
        }
    }
    
    // Validate path for security
    if (strpos($db_path, '..') !== false || strpos($db_path, '//') !== false) {
        error_log('Invalid database path detected: ' . $db_path);
        throw new Exception('Invalid database path');
    }
    
    return $db_path;
}

// Get PDO connection with error handling
function getDatabaseConnection() {
    $db_path = getDatabasePath();
    
    if (!file_exists($db_path)) {
        error_log('Database not found at: ' . $db_path);
        throw new Exception('Database not found');
    }
    
    try {
        $pdo = new PDO("sqlite:$db_path");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        throw new Exception('Database connection failed');
    }
}

// Get PDO connection (alias for getDatabaseConnection)
function getPDOConnection() {
    return getDatabaseConnection();
}

// Get SQLite3 connection (for backward compatibility)
function getSQLite3Connection() {
    $db_path = getDatabasePath();
    
    if (!file_exists($db_path)) {
        error_log('Database not found at: ' . $db_path);
        throw new Exception('Database not found');
    }
    
    try {
        $db = new SQLite3($db_path);
        return $db;
    } catch (Exception $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        throw new Exception('Database connection failed');
    }
}

// Validate database path for security
function validateDatabasePath($path) {
    // Check for directory traversal attempts
    if (strpos($path, '..') !== false || strpos($path, '//') !== false) {
        return false;
    }
    
    // Check if path is within allowed directory
    $real_path = realpath($path);
    $allowed_dir = realpath('/data');
    
    if ($real_path === false || $allowed_dir === false) {
        return false;
    }
    
    return strpos($real_path, $allowed_dir) === 0;
}

/**
 * Track and manage explicit SQLite BEGIN IMMEDIATE transactions on PDO instances
 * so concurrent writers serialize cleanly instead of racing on DEFERRED locks.
 */
function &narrrfs_sqlite_transaction_registry(): array {
    static $registry = [];
    return $registry;
}

function narrrfs_sqlite_begin_immediate(PDO $pdo, int $busyTimeoutMs = 5000): void {
    $timeout = max(100, $busyTimeoutMs);
    $pdo->exec('PRAGMA busy_timeout = ' . $timeout);
    $pdo->exec('BEGIN IMMEDIATE');
    $registry = &narrrfs_sqlite_transaction_registry();
    $registry[spl_object_id($pdo)] = true;
}

function narrrfs_sqlite_in_transaction(PDO $pdo): bool {
    $registry = &narrrfs_sqlite_transaction_registry();
    return !empty($registry[spl_object_id($pdo)]) || $pdo->inTransaction();
}

function narrrfs_sqlite_commit(PDO $pdo): void {
    $registry = &narrrfs_sqlite_transaction_registry();
    $id = spl_object_id($pdo);
    if (!empty($registry[$id])) {
        unset($registry[$id]);
        $pdo->exec('COMMIT');
        return;
    }
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
}

function narrrfs_sqlite_rollback(PDO $pdo): void {
    $registry = &narrrfs_sqlite_transaction_registry();
    $id = spl_object_id($pdo);
    if (!empty($registry[$id])) {
        unset($registry[$id]);
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $ignore) {
        }
        return;
    }
    if ($pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $ignore) {
        }
    }
}
?>
