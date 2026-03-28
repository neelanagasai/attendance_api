<?php
// generate_custom_report.php
// JSON flat grid-style attendance report for custom date ranges (percentage based).

require_once 'api_init.php';

$dept = $_GET['dept'] ?? '';
$sec_filter = $_GET['sec'] ?? '';
$year_filter = $_GET['year'] ?? '';
$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';

if ($dept === '' || $year_filter === '' || $start === '' || $end === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing required parameters: dept, year, start, end']);
    exit();
}

try {
    $schema_has_attended = false;
    try {
        $cols = $pdo->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (in_array('attended', $cols, true)) $schema_has_attended = true;
    } catch (Exception $e) {}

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
        $stmtCourse = $pdo->prepare($courseSql);
        $stmtCourse->execute([':dept' => $dept, ':year' => $current_year, ':sec' => $current_sec, ':start' => $start, ':end' => $end]);
        $activeCodes = $stmtCourse->fetchAll(PDO::FETCH_COLUMN);

        $attendance_col = $schema_has_attended ? 'r.attended' : 'r.status';
        $dataSql = "SELECT r.student_id, r.student_name, s.course_code, $attendance_col AS attendance_value FROM AttendanceRecords r JOIN AttendanceSessions s ON r.session_id = s.session_id WHERE s.department = :dept AND s.year = :year AND s.section = :sec AND s.date BETWEEN :start AND :end ORDER BY r.student_id ASC";
        $stmtData = $pdo->prepare($dataSql);
        $stmtData->execute([':dept' => $dept, ':year' => $current_year, ':sec' => $current_sec, ':start' => $start, ':end' => $end]);
        $records = $stmtData->fetchAll(PDO::FETCH_ASSOC);

        if (empty($records)) continue;

        $students = [];
        foreach ($records as $r) {
            $sid = $r['student_id'];
            if (!isset($students[$sid])) {
                $students[$sid] = ['student_name' => $r['student_name'], 'courses' => [], 'overall_p' => 0, 'overall_t' => 0];
            }
            $cc = $r['course_code'];
            if (!isset($students[$sid]['courses'][$cc])) $students[$sid]['courses'][$cc] = ['p' => 0, 't' => 0];

            $students[$sid]['courses'][$cc]['t']++;
            $students[$sid]['overall_t']++;

            $is_present = $schema_has_attended ? ((int)$r['attendance_value'] === 1) : ($r['attendance_value'] === 'Present');
            if ($is_present) {
                $students[$sid]['courses'][$cc]['p']++;
                $students[$sid]['overall_p']++;
            }
        }

        foreach ($students as $sid => $data) {
            $overallPct = ($data['overall_t'] > 0) ? round(($data['overall_p'] / $data['overall_t']) * 100) : 0;
            $status = 'Below 60%';
            if ($overallPct >= 75) $status = 'Above 75%';
            elseif ($overallPct >= 60) $status = '60% - 74%';

            // Build the flat row for the React Table
            $row = [
                'Year' => $current_year,
                'Section' => $current_sec,
                'Roll_No' => $sid,
                'Name' => $data['student_name']
            ];

            foreach ($activeCodes as $code) {
                if (isset($data['courses'][$code]) && $data['courses'][$code]['t'] > 0) {
                    $subPct = round(($data['courses'][$code]['p'] / $data['courses'][$code]['t']) * 100);
                    $row[$code] = $subPct . '%';
                } else {
                    $row[$code] = '-';
                }
            }

            $row['Overall_%'] = $overallPct . '%';
            $row['Status'] = $status;
            
            $flatReportData[] = $row;
        }
    }

    echo json_encode([
        'status' => 'success',
        'reportTitle' => "Consolidated Attendance Report ($start to $end)",
        'data' => $flatReportData
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}