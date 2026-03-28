<?php
// check_tables.php
// This script looks inside your SQLite file and prints the Truth.

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

try {
    // 1. Connect to SQLite
    $db_file = __DIR__ . '/database.sqlite';
    if (!file_exists($db_file)) {
        die(json_encode(["error" => "database.sqlite not found! Check folder."]));
    }
    $db = new PDO("sqlite:" . $db_file);
    
    // 2. Get List of ALL Tables
    $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);

    $structure = [];

    // 3. For each table, get the Columns and First Row of data
    foreach ($tables as $table) {
        // Get Columns
        $columns = $db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC);
        
        // Get 1 row of data (to check capitalization of data)
        $firstRow = $db->query("SELECT * FROM $table LIMIT 1")->fetch(PDO::FETCH_ASSOC);

        $structure[$table] = [
            "columns" => array_column($columns, 'name'),
            "sample_data" => $firstRow
        ];
    }

    echo json_encode(["status" => "success", "database_structure" => $structure], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>