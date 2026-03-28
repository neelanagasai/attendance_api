<?php
// get_attendance_history.php

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

require_once 'api_init.php';

error_log("=== GET_ATTENDANCE_HISTORY.PHP CALLED ===");
error_log("Query params: " . json_encode($_GET));

$student_id = $_GET['studentid'] ?? null;
$faculty_id = $_GET['faculty_id'] ?? null;

error_log("Student ID: " . ($student_id ?: "NULL"));
error_log("Faculty ID: " . ($faculty_id ?: "NULL"));

if (!$student_id && !$faculty_id) {
    error_log("ERROR: Missing studentid or faculty_id in query parameters");
    throw new Exception("Missing studentid or faculty_id");
}

// --- Schema Compatibility Check (AttendanceRecords) ---
$schema_has_attended = false;
try {
    $cols = $pdo->query("PRAGMA table_info(AttendanceRecords)")
               ->fetchAll(PDO::FETCH_COLUMN, 1);
    if (in_array('attended', $cols)) {
        $schema_has_attended = true;
    }
} catch (Exception $e) {
    // ignore, will fall back
}

$present_count_expr = $schema_has_attended
    ? "SUM(r.attended)"
    : "SUM(CASE WHEN r.status = 'Present' THEN 1 ELSE 0 END)";

// If studentid => return summary for that student (existing behaviour)
if ($student_id) {
    error_log("Fetching student summary for: $student_id");

    // Summary
    $sql = "
        SELECT
            COUNT(DISTINCT s.session_id) AS collegeworkingdays,
            $present_count_expr AS studentpresentdays
        FROM AttendanceSessions s
        JOIN AttendanceRecords r ON s.session_id = r.session_id
        WHERE r.student_id = :sid
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':sid' => $student_id]);
    $summaryRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $collegeworkingdays = (int)($summaryRow['collegeworkingdays'] ?? 0);
    $present_count = (int)($summaryRow['studentpresentdays'] ?? 0);

    $summary = [
        "collegeworkingdays"   => $collegeworkingdays,
        "studentpresentdays"   => $present_count,
    ];

    // Daily attendance breakdown - Detailed Session Fetch
    $present_expr_daily = $schema_has_attended ? "r.attended" : "CASE WHEN r.status = 'Present' THEN 1 ELSE 0 END";

    // Fetch all records with session details, newest dates first
    $sql_daily = "
        SELECT
            s.date,
            s.start_time,
            COALESCE((SELECT course_name FROM Allocations a WHERE a.course_code = s.course_code LIMIT 1), s.course_code) as subject,
            $present_expr_daily AS is_present
        FROM AttendanceSessions s
        JOIN AttendanceRecords r ON s.session_id = r.session_id
        WHERE r.student_id = :sid
        ORDER BY s.date DESC, s.start_time ASC
    ";
    $stmt_daily = $pdo->prepare($sql_daily);
    $stmt_daily->execute([':sid' => $student_id]);
    $daily_records = $stmt_daily->fetchAll(PDO::FETCH_ASSOC);

    // Group records by date
    $daily_grouped = [];
    foreach ($daily_records as $rec) {
        $date = $rec['date'];
        if (!isset($daily_grouped[$date])) {
            $daily_grouped[$date] = ['date' => $date, 'total' => 0, 'present' => 0, 'sessions' => []];
        }
        $daily_grouped[$date]['total']++;
        $is_present = (int)$rec['is_present'];
        if ($is_present === 1) {
            $daily_grouped[$date]['present']++;
        }
        
        $daily_grouped[$date]['sessions'][] = [
            'time' => $rec['start_time'] ?: 'Time N/A',
            'subject' => $rec['subject'] ?: 'Unknown Subject',
            'status' => $is_present === 1 ? 'Present' : 'Missed'
        ];
    }

    // Apply the Bunked vs Absent Logic
    $daily_attendance = [];
    foreach ($daily_grouped as $day) {
        $total = $day['total'];
        $present = $day['present'];
        
        $absent_count = 0;
        $bunked_count = 0;

        if ($present === 0) {
            $absent_count = $total; // Missed all = Absent
        } elseif ($present < $total) {
            $bunked_count = $total - $present; // Missed some = Bunked
        }

        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;
        
        $daily_attendance[] = [
            "date" => $day['date'],
            "present" => $present,
            "absent" => $absent_count,
            "bunked" => $bunked_count,
            "total" => $total,
            "percentage" => $percentage,
            "status" => ($percentage >= 75 ? "Good" : "Need Improvement"),
            "sessions" => $day['sessions'] // Passing the detailed report to React
        ];
    }

    // Monthly attendance breakdown - calculate percentage per month
    $present_expr_monthly = $schema_has_attended
        ? "r.attended"
        : "CASE WHEN r.status = 'Present' THEN 1 ELSE 0 END";

    $sql_monthly = "
        SELECT
            strftime('%Y-%m', s.date) AS month,
            COUNT(DISTINCT s.session_id) AS total,
            SUM($present_expr_monthly) AS present
        FROM AttendanceSessions s
        JOIN AttendanceRecords r ON s.session_id = r.session_id
        WHERE r.student_id = :sid
        GROUP BY month
        ORDER BY month ASC
    ";
    $stmt_monthly = $pdo->prepare($sql_monthly);
    $stmt_monthly->execute([':sid' => $student_id]);
    $monthly_rows = $stmt_monthly->fetchAll(PDO::FETCH_ASSOC);

    $monthly_attendance = array_map(function($row) {
        $total = (int)$row['total'];
        $present = (int)$row['present'];
        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;
        return [
            "month" => $row['month'],
            "present" => $present,
            "total" => $total,
            "percentage" => $percentage
        ];
    }, $monthly_rows);

    echo json_encode([
        "status"  => "success",
        "summary" => $summary,
        "dailyAttendance" => $daily_attendance,
        "monthlyAttendance" => $monthly_attendance
    ]);
    exit();
}

// If faculty_id => return per‑session history for analytics
error_log("Starting history fetch for faculty: $faculty_id");

$sql = "
    SELECT
        s.session_id,
        s.date,
        s.course_code,
        s.section,
        s.start_time,
        s.end_time,
        s.submission_time,
        COUNT(r.record_id) AS total_students,
        $present_count_expr AS present_count
    FROM AttendanceSessions s
    LEFT JOIN AttendanceRecords r ON s.session_id = r.session_id
    WHERE s.faculty_id = :fid
    GROUP BY s.session_id
    ORDER BY s.submission_time DESC
";

error_log("Executing faculty history query: " . str_replace("\n", " ", $sql));

$stmt = $pdo->prepare($sql);
if (!$stmt) {
    throw new Exception("Failed to prepare statement: " . implode(", ", $pdo->errorInfo()));
}

$stmt->execute([':fid' => $faculty_id]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

error_log("Faculty history query executed. Rows: " . count($history));
if (count($history) > 0) {
    error_log("First record: " . json_encode($history[0]));
}

echo json_encode([
    "status"        => "success",
    "history"       => $history,
    "total_records" => count($history)
]);