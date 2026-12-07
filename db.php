<?php
// FILE LOCATION: bloomshop/config/db.php
// The ONLY place with database credentials.
// XAMPP defaults: user "root", empty password.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'bloomshop';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO {
    static $pdo = null;               // one connection per request
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // real prepared statements
            ]);
            // Keep MySQL NOW()/TIMESTAMP in the same timezone as PHP (set in config.php)
            $offset = (new DateTime('now', new DateTimeZone(date_default_timezone_get())))->format('P');
            $pdo->exec("SET time_zone = '" . $offset . "'");
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database connection failed. Check config/db.php and that MySQL is running.');
        }
    }
    return $pdo;
}
