<?php
// db_info.php - Diagnostic tool to inspect SQLite database schema and sample data

// --- CORS HEADERS ---
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

// --- CONNECT TO DATABASE ---
try {
    $db_file = __DIR__ . '/database.sqlite';
    
    if (!file_exists($db_file)) {
        throw new Exception("Database file not found at: $db_file");
    }

    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "DB Connection Failed: " . $e->getMessage()]);
    exit();
}

// --- LIST ALL TABLES ---
try {
    $stmt = $db->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $result = [
        "status" => "success",
        "database_file" => $db_file,
        "tables" => []
    ];
    
    foreach ($tables as $table) {
        // Get columns
        $stmt = $db->query("PRAGMA table_info('$table')");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get row count
        $stmt = $db->query("SELECT COUNT(*) as count FROM '$table'");
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get sample row (first 1)
        $stmt = $db->query("SELECT * FROM '$table' LIMIT 1");
        $sample = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $result["tables"][] = [
            "name" => $table,
            "row_count" => (int)$count,
            "columns" => $columns,
            "sample_row" => $sample
        ];
    }
    
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Query Error: " . $e->getMessage()]);
}
?>
