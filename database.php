<?php
// database.php
// --------------------------------------------------------------------------
// Set to 'true' for Local Development (Uses database.sqlite on LAPTOP)
// --------------------------------------------------------------------------
define('IS_OFFLINE', true); 
// --------------------------------------------------------------------------

if (IS_OFFLINE) {
    // --- OFFLINE MODE (Local SQLite on Laptop) ---
    $db_file = __DIR__ . '/database.sqlite';
    
    // Check if file actually exists to give a better error
    if (!file_exists($db_file)) {
        throw new Exception("SQLite file not found at: " . $db_file);
    }

    $pdo = new PDO("sqlite:" . $db_file);
    $pdo->exec("PRAGMA foreign_keys = ON;");

    // --- IMPROVE CONCURRENCY & PREVENT LOCKS ---
    $pdo->exec("PRAGMA journal_mode = WAL;");
    $pdo->setAttribute(PDO::ATTR_TIMEOUT, 5000);
} else {
    // --- ONLINE MODE (College MySQL) ---
    $host = 'mentor.mictech.edu.in'; 
    $dbname = 'Mentormic_mentor';   
    $username = 'mentormic_user';    
    $password = 'Mentor_user@123';  

    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Backwards compatibility: many legacy scripts expect a $db handle.
// Alias $db to $pdo so old endpoints keep working.
$db = $pdo;
