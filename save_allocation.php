<?php
// save_allocation.php
// Saves Faculty-Course mapping to Local SQLite

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['faculty_id']) || !isset($data['course_code'])) {
    echo json_encode(["status" => "error", "message" => "Missing required fields"]);
    exit();
}

$db_file = __DIR__ . '/database.sqlite';

try {
    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Create Table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS Allocations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faculty_id TEXT,
        faculty_name TEXT,
        course_code TEXT,
        course_name TEXT,
        department TEXT,
        year TEXT,
        sem TEXT
    )");

    // 2. Check for Duplicates (Prevent assigning same course to same teacher twice)
    $check = $db->prepare("SELECT count(*) FROM Allocations WHERE faculty_id = ? AND course_code = ?");
    $check->execute([$data['faculty_id'], $data['course_code']]);
    
    if ($check->fetchColumn() > 0) {
        echo json_encode(["status" => "error", "message" => "This allocation already exists."]);
        exit();
    }

    // 3. Insert Allocation
    $stmt = $db->prepare("INSERT INTO Allocations (faculty_id, faculty_name, course_code, course_name, department, year, sem) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $data['faculty_id'],
        $data['faculty_name'],
        $data['course_code'],
        $data['course_name'],
        $data['department'],
        $data['year'],
        $data['sem']
    ]);

    echo json_encode(["status" => "success", "message" => "Course Allocated Successfully!"]);

} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Database Error: " . $e->getMessage()]);
}
?>