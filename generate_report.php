<?php
// generate_report.php
// JSON flat grid-style attendance report for Daily/Date Range view.

require_once 'api_init.php';

$dept = $_GET['dept'] ?? null;
$sec_filter = $_GET['sec'] ?? '';
$year_filter = $_GET['year'] ?? '';
$start = $_GET['start'] ?? date('Y-m-d');
$end = $_GET['end'] ?? date('Y-m-d');

if (empty($dept)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Department is required.']);
    exit();
}

try {
    $schema_has_attended = in_array(
        'attended',
        $pdo->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1)
    );

    $classSql = "SELECT DISTINCT year, section FROM AttendanceSessions WHERE department = :dept AND date BETWEEN :start AND :end";
    $classParams = [':dept' => $dept, ':start' => $start, ':end' => $end];

    if ($year_filter !== '') { $classSql .= " AND year = :year"; $classParams[':year'] = $year_filter; }
    if ($sec_filter !== '') { $classSql .= " AND section = :sec"; $classParams[':sec'] = $sec_filter; }
    $classSql .= " ORDER BY year, section";

    $stmt = $pdo->prepare($classSql);
    $stmt->execute($classParams);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $flatReportData = [];

    foreach ($classes as $class) {
        $current_year = $class['year'];
        $current_sec  = $class['section'];

        $courseSql = "SELECT DISTINCT course_code FROM AttendanceSessions WHERE department = :dept AND year = :year AND section = :sec AND date BETWEEN :start AND :end ORDER BY course_code ASC";
        $stmtCourses = $pdo->prepare($courseSql);
        $stmtCourses->execute([':dept' => $dept, ':year' => $current_year, ':sec' => $current_sec, ':start' => $start, ':end' => $end]);
        $activeCodes = $stmtCourses->fetchAll(PDO::FETCH_COLUMN);

        $attendance_col = $schema_has_attended ? 'r.attended' : 'r.status';
        $dataSql = "SELECT r.student_id, r.student_name, s.course_code, $attendance_col AS attendance_value FROM AttendanceRecords r JOIN AttendanceSessions s ON r.session_id = s.session_id WHERE s.department = :dept AND s.year = :year AND s.section = :sec AND s.date BETWEEN :start AND :end ORDER BY r.student_id ASC";
        $stmtData = $pdo->prepare($dataSql);
        $stmtData->execute([':dept' => $dept, ':year' => $current_year, ':sec' => $current_sec, ':start' => $start, ':end' => $end]);
        $records = $stmtData->fetchAll(PDO::FETCH_ASSOC);

        $students = [];
        foreach ($records as $r) {
            $sid = $r['student_id'];
            if (!isset($students[$sid])) {
                $students[$sid] = ['name' => $r['student_name'], 'attendance' => [], 'present_count' => 0, 'total_count' => 0];
            }
            $students[$sid]['attendance'][$r['course_code']] = $r['attendance_value'];
            $students[$sid]['total_count']++;

            $is_present = $schema_has_attended ? ((int)$r['attendance_value'] === 1) : ($r['attendance_value'] === 'Present');
            if ($is_present) $students[$sid]['present_count']++;
        }

        foreach ($students as $sid => $data) {
            // Build the flat row for the React Table
            $row = [
                'Year' => $current_year,
                'Section' => $current_sec,
                'Roll_No' => $sid,
                'Name' => $data['name']
            ];

            foreach ($activeCodes as $code) {
                $val = $data['attendance'][$code] ?? null;
                if ($val === null) {
                    $row[$code] = '-';
                } else {
                    $is_present = $schema_has_attended ? ((int)$val === 1) : ($val === 'Present');
                    $row[$code] = $is_present ? 'Present' : 'Absent';
                }
            }

            $row['Total_Present'] = $data['present_count'];
            $row['Total_Classes'] = $data['total_count'];
            $row['Attendance_%'] = $data['total_count'] > 0 ? round(($data['present_count'] / $data['total_count']) * 100) . '%' : '0%';

            $flatReportData[] = $row;
        }
    }

    echo json_encode([
        'status' => 'success',
        'reportTitle' => "Daily Attendance Report ($start to $end)",
        'data' => $flatReportData
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}