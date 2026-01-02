<?php
/*
 * DATABASE CONNECTION FILE
 */

// 1. --- DEFINE YOUR DATABASE CREDENTIALS ---
// =============================================
$host = '127.0.0.1'; // <-- Keep this as 127.0.0.1 to fix the 2002 error
$user = 'billiards_app'; // <-- As requested
$pass = 'YourStrongPassword123!'; // <-- As requested
$db = 'cloud_billiards_db'; // <-- As requested
// =============================================

$charset = 'utf8mb4';

// 2. --- ESTABLISH THE CONNECTION ---
// Set connection options
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// Try to connect (this is the line that was crashing)
try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     // If connection fails, stop everything and show the error
     throw new \PDOException($e->getMessage(), (int)$e->getCode());
}
?>