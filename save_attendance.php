<?php
// save_attendance.php
// Saves attendance records using a session-based model.

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

if (!ob_get_level()) ob_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);

// Set the timezone to ensure correct timestamps (e.g., for India)
date_default_timezone_set('Asia/Kolkata');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

error_log("=== SAVE_ATTENDANCE.PHP CALLED ===");

include 'database.php';

if (!isset($db)) {
    error_log("ERROR: Database connection failed - \$db not set");
    if (ob_get_length() > 0) ob_clean();
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit();
}

$rawInput = file_get_contents("php://input");
error_log("Raw input received: " . substr($rawInput, 0, 500)); // Log first 500 chars

$data = json_decode($rawInput, true);

if ($data === null) {
    error_log("ERROR: JSON decode failed. Raw input: " . $rawInput);
    if (ob_get_length() > 0) ob_clean();
    echo json_encode(["status" => "error", "message" => "Invalid JSON format"]);
    exit();
}

// Basic Validation
if (!isset($data['course_code'], $data['records'], $data['faculty_id'], $data['section'])) {
    error_log("ERROR: Missing required fields. Data keys: " . implode(", ", array_keys($data ?? [])));
    if (ob_get_length() > 0) ob_clean();
    echo json_encode(["status" => "error", "message" => "Invalid Data: Missing course_code, faculty_id, records, or section."]);
    exit();
}

// Extract Class Details
$course_code = $data['course_code'];
$faculty_id = $data['faculty_id'];
$dept = $data['department'] ?? '';
$year = $data['year'] ?? '';
$sem  = $data['semester'] ?? ($data['sem'] ?? ''); // Handle both 'sem' and 'semester'
$sec  = $data['section'] ?? '';
$date = $data['date'] ?? date('Y-m-d');
$startTime = $data['start_time'] ?? '';
$endTime   = $data['end_time'] ?? '';
$records = $data['records'];

$currentTimestamp = date('Y-m-d H:i:s');

try {
    // --- Schema Compatibility Check ---
    // This checks if the DB has been updated to use the 'attended' column (integer)
    // or if it's still using the old 'status' column (string).
    $schema_has_attended = false;
    try {
        $cols = $db->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (in_array('attended', $cols)) {
            $schema_has_attended = true;
        }
    } catch (Exception $e) {
        // Table probably doesn't exist yet. The creation logic below will use the NEW schema,
        $schema_has_attended = true;
    }

    // Ensure tables exist. This is safe and won't run if they are already there.
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS AttendanceSessions ( session_id INTEGER PRIMARY KEY AUTOINCREMENT, course_code TEXT, faculty_id TEXT, date TEXT, department TEXT, year TEXT, semester TEXT, section TEXT, start_time TEXT, end_time TEXT, submission_time DATETIME )");
        $db->exec("CREATE TABLE IF NOT EXISTS AttendanceRecords ( record_id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INTEGER NOT NULL, student_id TEXT NOT NULL, student_name TEXT, attended INTEGER NOT NULL, FOREIGN KEY(session_id) REFERENCES AttendanceSessions(session_id) ON DELETE CASCADE )");
    } catch (Exception $e) {
        // Tables likely exist, ignore error.
    }

    $db->beginTransaction();

    // Check for an existing session within the grace/lock period (per faculty/course/date/section)
    $stmtCheck = $db->prepare("SELECT session_id, submission_time FROM AttendanceSessions WHERE faculty_id = :fid AND course_code = :cc AND date = :dt AND section = :sec ORDER BY submission_time DESC LIMIT 1");
    $stmtCheck->execute([':fid' => $faculty_id, ':cc' => $course_code, ':dt' => $date, ':sec' => $sec]);
    $existingSession = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    $session_id_to_update = null;
    if ($existingSession) {
        $elapsedMinutes = (strtotime($currentTimestamp) - strtotime($existingSession['submission_time'])) / 60;
        if ($elapsedMinutes < 15) { // Grace period for update
            $session_id_to_update = $existingSession['session_id'];
        } elseif ($elapsedMinutes < 75) { // Lock period
            $db->rollBack();
            if (ob_get_length() > 0) ob_clean();
            echo json_encode(["status" => "error", "message" => "This session is locked. You can submit a new record in " . ceil(75 - $elapsedMinutes) . " minutes."]);
            exit();
        }
    }

    // For miscellaneous (and normal) attendance, also detect if ANY other session
    // already exists for this class (dept/year/section/date) that overlaps the
    // requested time window, so the client can show a warning.
    $overlapWarning = false;
    if ($dept !== '' && $year !== '' && $sec !== '' && $date !== '' && $startTime !== '' && $endTime !== '') {
        try {
            $overlapSql = "SELECT session_id, course_code, faculty_id, start_time, end_time
                           FROM AttendanceSessions
                           WHERE department = :dept
                             AND year = :year
                             AND section = :sec
                             AND date = :date
                             AND NOT (end_time <= :start_time OR start_time >= :end_time)";
            $stmtOverlap = $db->prepare($overlapSql);
            $stmtOverlap->execute([
                ':dept'       => $dept,
                ':year'       => $year,
                ':sec'        => $sec,
                ':date'       => $date,
                ':start_time' => $startTime,
                ':end_time'   => $endTime,
            ]);
            $overlaps = $stmtOverlap->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($overlaps)) {
                // If we are just updating an existing session within the grace window,
                // ignore that one; otherwise flag a warning.
                foreach ($overlaps as $ov) {
                    if ($session_id_to_update && (int)$ov['session_id'] === (int)$session_id_to_update) {
                        continue;
                    }
                    $overlapWarning = true;
                    break;
                }
            }
        } catch (Exception $e) {
            // If overlap check fails, fail silently: it should not block saving.
            error_log('Overlap check failed: ' . $e->getMessage());
        }
    }

    if ($session_id_to_update) {
        $session_id = $session_id_to_update;
        $stmt = $db->prepare("UPDATE AttendanceSessions SET submission_time = :st, start_time = :start_time, end_time = :end_time WHERE session_id = :sid");
        $stmt->execute([':st' => $currentTimestamp, ':start_time' => $startTime, ':end_time' => $endTime, ':sid' => $session_id]);
        $db->prepare("DELETE FROM AttendanceRecords WHERE session_id = ?")->execute([$session_id]);
        error_log("✓ UPDATED session $session_id (within 15-min grace)");
    } else {
        $stmt = $db->prepare("INSERT INTO AttendanceSessions (course_code, faculty_id, date, department, year, semester, section, start_time, end_time, submission_time) VALUES (:cc, :fid, :dt, :dept, :yr, :sem, :sec, :start_time, :end_time, :st)");
        $stmt->execute([':cc' => $course_code, ':fid' => $faculty_id, ':dt' => $date, ':dept' => $dept, ':yr' => $year, ':sem' => $sem, ':sec' => $sec, ':start_time' => $startTime, ':end_time' => $endTime, ':st' => $currentTimestamp]);
        $session_id = $db->lastInsertId();
        error_log("✓ CREATED new session $session_id");
    }

    // Insert all the new attendance records
    if ($schema_has_attended) {
        $stmtInsertRecord = $db->prepare("INSERT INTO AttendanceRecords (session_id, student_id, student_name, attended) VALUES (:sid, :stud_id, :sname, :attended)");
    } else {
        // Fallback to old schema with 'status' column
        $stmtInsertRecord = $db->prepare("INSERT INTO AttendanceRecords (session_id, student_id, student_name, status) VALUES (:sid, :stud_id, :sname, :status)");
    }

    // Counters for per-session aggregates
    $totalCount   = 0;
    $presentCount = 0;

    foreach ($records as $key => $value) {
        $student_id = is_array($value) ? ($value['id'] ?? $key) : $key;
        $status     = is_array($value) ? ($value['status'] ?? 'Absent') : $value;
        $sName      = is_array($value) ? ($value['name'] ?? 'Unknown') : 'Unknown';

        $totalCount++;
        $isPresent = ($status === 'Present');
        if ($isPresent) {
            $presentCount++;
        }

        if ($schema_has_attended) {
            $stmtInsertRecord->execute([
                ':sid'      => $session_id,
                ':stud_id'  => $student_id,
                ':sname'    => $sName,
                ':attended' => $isPresent ? 1 : 0,
            ]);
        } else {
            $stmtInsertRecord->execute([
                ':sid'   => $session_id,
                ':stud_id' => $student_id,
                ':sname' => $sName,
                ':status'=> $status,
            ]);
        }
    }

    // Try to ensure aggregate columns exist; ignore errors if they already do
    try {
        $db->exec("ALTER TABLE AttendanceSessions ADD COLUMN conducted_count INTEGER DEFAULT 0");
    } catch (Exception $e) {
        // column likely already exists
    }
    try {
        $db->exec("ALTER TABLE AttendanceSessions ADD COLUMN attended_count INTEGER DEFAULT 0");
    } catch (Exception $e) {
        // column likely already exists
    }

    // Update per-session aggregates for this session
    try {
        $stmtAgg = $db->prepare(
            "UPDATE AttendanceSessions
             SET conducted_count = :total,
                 attended_count  = :present
             WHERE session_id    = :sid"
        );
        $stmtAgg->execute([
            ':total'   => $totalCount,
            ':present' => $presentCount,
            ':sid'     => $session_id,
        ]);
    } catch (Exception $e) {
        error_log('Failed to update session aggregates: ' . $e->getMessage());
    }

    $db->commit();
    if (ob_get_length() > 0) ob_clean();

    echo json_encode([
        "status" => "success", 
        "message" => "Attendance saved for session ID: $session_id.",
        "details" => "Processed " . count($records) . " student records.",
        "session_id" => $session_id,
        "submitted_at" => $currentTimestamp,
        // If true, the frontend (including Misc attendance) should warn the user
        // that another overlapping session already exists for this class/time.
        "overlap_warning" => $overlapWarning,
    ]);

} catch (Exception $e) {
    error_log("EXCEPTION CAUGHT: " . $e->getMessage());
    error_log("Exception trace: " . $e->getTraceAsString());
    if ($db->inTransaction()) $db->rollBack();
    if (ob_get_length() > 0) ob_clean();
    echo json_encode(["status" => "error", "message" => "Database Error: " . $e->getMessage()]);
}
?>