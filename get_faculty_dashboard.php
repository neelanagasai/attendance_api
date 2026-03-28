<?php
// get_faculty_dashboard.php
// Fetches courses assigned to a specific faculty member


header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

// Set up error handling for production. Errors will be logged but not displayed to the user.
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Handle CORS preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

// --- INPUT VALIDATION ---
$fid = isset($_GET['id']) ? trim($_GET['id']) : '';

if (empty($fid)) {
    http_response_code(400); // Bad Request
    echo json_encode(["status" => "error", "message" => "Faculty ID is required."]);
    exit();
}

// --- DATABASE CONNECTION & QUERY ---
$db_file = __DIR__ . '/database.sqlite';

try {
    if (!file_exists($db_file)) {
        http_response_code(503); // Service Unavailable
        throw new Exception("Database file not found. Please contact an administrator.");
    }

    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Fetch all allocation details for the given faculty ID
    $stmt = $db->prepare("SELECT * FROM Allocations WHERE faculty_id = :faculty_id");
    $stmt->execute([':faculty_id' => $fid]);
    $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Attach timetable slots (day/period/time) for each allocation so the
    // faculty dashboard can render a centralized weekly timetable.
    $slotsByAlloc = [];
    if (!empty($courses)) {
        $ids = array_column($courses, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $slotSql = "SELECT allocation_id, day, period, start_time, end_time
                    FROM TimetableSlots
                    WHERE allocation_id IN ($placeholders)
                    ORDER BY
                      CASE day
                        WHEN 'Monday' THEN 1
                        WHEN 'Tuesday' THEN 2
                        WHEN 'Wednesday' THEN 3
                        WHEN 'Thursday' THEN 4
                        WHEN 'Friday' THEN 5
                        WHEN 'Saturday' THEN 6
                        ELSE 7
                      END,
                      start_time";

        $slotStmt = $db->prepare($slotSql);
        $slotStmt->execute($ids);
        while ($s = $slotStmt->fetch(PDO::FETCH_ASSOC)) {
            $aid = (int)$s['allocation_id'];
            if (!isset($slotsByAlloc[$aid])) {
                $slotsByAlloc[$aid] = [];
            }
            $slotsByAlloc[$aid][] = [
                'day'        => $s['day'],
                'period'     => $s['period'],
                'start_time' => $s['start_time'],
                'end_time'   => $s['end_time'],
            ];
        }
    }

    foreach ($courses as &$course) {
        $aid = (int)$course['id'];
        $course['slots'] = $slotsByAlloc[$aid] ?? [];
    }
    unset($course);

    http_response_code(200); // OK
    echo json_encode([
        "status" => "success",
        "faculty_id" => $fid,
        "courses" => $courses,
    ]);

} catch (Exception $e) {
    // If an HTTP error code hasn't been set, default to 500
    if (http_response_code() < 400) {
        http_response_code(500); // Internal Server Error
    }
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>