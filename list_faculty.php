<?php
// list_faculty.php - List all faculty members in the database

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

try {
    $db_file = __DIR__ . '/database.sqlite';
    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get search query parameter if provided
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    
    if ($search) {
        $stmt = $db->prepare("SELECT id, Name, Department FROM Faculty WHERE Name LIKE :search ORDER BY Name LIMIT 20");
        $stmt->execute([':search' => "%$search%"]);
    } else {
        $stmt = $db->query("SELECT id, Name, Department FROM Faculty ORDER BY Name LIMIT 50");
    }
    
    $faculty = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        "status" => "success",
        "search_query" => $search ?: "none",
        "count" => count($faculty),
        "faculty" => $faculty
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
