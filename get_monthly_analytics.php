<?php
// get_monthly_analytics.php
// Aggregates attendance data for an entire month for Behavioral Profiling

require_once 'api_init.php';

// 1. Inputs - Expecting 'month' (YYYY-MM) instead of 'date'
$dept        = $_GET['dept']  ?? '';
$monthParam  = $_GET['month'] ?? date('Y-m'); // e.g., "2026-03"
$yearFilter  = $_GET['year']  ?? '';
$secFilter   = $_GET['sec']   ?? '';

if ($dept === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing dept']);
    exit();
}

try {
    // Schema Detection
    $cols = $pdo->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $schema_has_attended = in_array('attended', $cols, true);
    $attendance_col = $schema_has_attended ? 'r.attended' : 'r.status';

    // 2. Identify Active Classes in this Month
    $classSql = "SELECT DISTINCT year, section FROM AttendanceSessions 
                 WHERE department = :dept AND strftime('%Y-%m', date) = :month";
    $params = [':dept' => $dept, ':month' => $monthParam];
    if ($yearFilter !== '') { $classSql .= " AND year = :y"; $params[':y'] = $yearFilter; }
    if ($secFilter !== '')  { $classSql .= " AND section = :s"; $params[':s'] = $secFilter; }
    
    $stmt = $pdo->prepare($classSql);
    $stmt->execute($params);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $classReports = [];
    $allStudentsGlobal = []; // Holds ALL students for clustering

    foreach ($classes as $class) {
        $y = $class['year'];
        $s = $class['section'];

        // 3. Get Total Session Count for this class in the month
        $sessCountSql = "SELECT COUNT(session_id) as total FROM AttendanceSessions 
                         WHERE department = :dept AND strftime('%Y-%m', date) = :month 
                         AND year = :y AND section = :s";
        $stmtCount = $pdo->prepare($sessCountSql);
        $stmtCount->execute([':dept' => $dept, ':month' => $monthParam, ':y' => $y, ':s' => $s]);
        $totalMonthlyPeriods = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

        if ($totalMonthlyPeriods === 0) continue;

        // 4. Aggregate Student Attendance (DAY-BY-DAY Extraction)
        $aggSql = "SELECT 
                    r.student_id, 
                    r.student_name,
                    s.date,
                    COUNT(s.session_id) as periods_today,
                    SUM(CASE WHEN $attendance_col " . ($schema_has_attended ? "= 1" : "= 'Present'") . " THEN 1 ELSE 0 END) as attended_today
                   FROM AttendanceSessions s
                   JOIN AttendanceRecords r ON s.session_id = r.session_id
                   WHERE s.department = :dept 
                     AND strftime('%Y-%m', s.date) = :month
                     AND s.year = :y AND s.section = :s
                   GROUP BY r.student_id, s.date";
        
        $stmtAgg = $pdo->prepare($aggSql);
        $stmtAgg->execute([':dept' => $dept, ':month' => $monthParam, ':y' => $y, ':s' => $s]);
        $studentDataRaw = $stmtAgg->fetchAll(PDO::FETCH_ASSOC);

        // Fetch all distinct dates the class was held in this month
        $datesSql = "SELECT DISTINCT date FROM AttendanceSessions WHERE department = :dept AND strftime('%Y-%m', date) = :month AND year = :y AND section = :s ORDER BY date";
        $stmtDates = $pdo->prepare($datesSql);
        $stmtDates->execute([':dept' => $dept, ':month' => $monthParam, ':y' => $y, ':s' => $s]);
        $classDates = $stmtDates->fetchAll(PDO::FETCH_COLUMN);

        // Map daily data per student
        $studentsMap = [];
        foreach ($studentDataRaw as $row) {
            $sid = $row['student_id'];
            if (!isset($studentsMap[$sid])) {
                $studentsMap[$sid] = [
                    'student_id' => $sid,
                    'student_name' => $row['student_name'],
                    'days_present_at_least_once' => 0,
                    'attended_count' => 0,
                    'daily_records' => []
                ];
            }
            $studentsMap[$sid]['days_present_at_least_once']++;
            $studentsMap[$sid]['attended_count'] += $row['attended_today'];
            $studentsMap[$sid]['daily_records'][$row['date']] = [
                'periods_today' => $row['periods_today'],
                'attended_today' => $row['attended_today']
            ];
        }

        $totalDaysHeld = count($classDates);

        // Build the daily_pattern array for the Random Forest Pipeline
        foreach ($studentsMap as $stu) {
            $daily_pattern = [];
            foreach ($classDates as $d) {
                if (!isset($stu['daily_records'][$d])) {
                    $daily_pattern[] = 0; // 0 = Fully Absent
                } else {
                    $rec = $stu['daily_records'][$d];
                    if ($rec['attended_today'] == 0) {
                        $daily_pattern[] = 0; // 0 = Fully Absent
                    } elseif ($rec['attended_today'] < $rec['periods_today']) {
                        $daily_pattern[] = 1; // 1 = Bunked specific periods
                    } else {
                        $daily_pattern[] = 2; // 2 = Fully Present
                    }
                }
            }

            $allStudentsGlobal[] = [
                'id'             => $stu['student_id'],
                'name'           => $stu['student_name'],
                'section'        => $s,
                // REMOVED INVALID "clone" KEYWORD HERE
                'days_absent'    => $totalDaysHeld - $stu['days_present_at_least_once'], 
                'classes_missed' => $totalMonthlyPeriods - $stu['attended_count'],
                'daily_pattern'  => $daily_pattern, 
                'riskType'       => $stu['attended_count'] < ($totalMonthlyPeriods * 0.6) ? 'High Risk' : 'Moderate'
            ];
        }

        $classReports[] = [
            'year' => $y,
            'section' => $s,
            'strength' => count($studentsMap),
            'total_periods' => $totalMonthlyPeriods,
            'avg_attendance' => count($studentsMap) > 0 ? 
                array_sum(array_column($studentsMap, 'attended_count')) / (count($studentsMap) * $totalMonthlyPeriods) * 100 : 0
        ];
    }

    // 5. Monthly Period Distribution (Peak Hours)
    $pSql = "SELECT 
                s.start_time, 
                COUNT(r.record_id) as total_possible, 
                SUM(CASE WHEN $attendance_col " . ($schema_has_attended ? "= 1" : "= 'Present'") . " THEN 1 ELSE 0 END) as total_present
             FROM AttendanceSessions s 
             LEFT JOIN AttendanceRecords r ON s.session_id = r.session_id
             WHERE s.department = :dept AND strftime('%Y-%m', s.date) = :month";
    if ($yearFilter !== '') $pSql .= " AND s.year = :y";
    if ($secFilter !== '')  $pSql .= " AND s.section = :s";
    $pSql .= " GROUP BY s.start_time ORDER BY s.start_time";

    $stmtP = $pdo->prepare($pSql);
    $pParams = [':dept' => $dept, ':month' => $monthParam];
    if ($yearFilter !== '') $pParams[':y'] = $yearFilter;
    if ($secFilter !== '')  $pParams[':s'] = $secFilter;
    $stmtP->execute($pParams);

    $periodStats = [];
    $pIdx = 1;
    while ($row = $stmtP->fetch(PDO::FETCH_ASSOC)) {
        $periodStats[] = [
            'label' => "Period $pIdx",
            'time' => $row['start_time'],
            'percent' => $row['total_possible'] > 0 ? round(($row['total_present'] / $row['total_possible']) * 100, 1) : 0,
            'bunk_rate' => $row['total_possible'] > 0 ? round((($row['total_possible'] - $row['total_present']) / $row['total_possible']) * 100, 1) : 0
        ];
        $pIdx++;
    }

    echo json_encode([
        'status'       => 'success',
        'month'        => $monthParam,
        'classReports' => $classReports,
        'students'     => $allStudentsGlobal,
        'bunkers'      => $allStudentsGlobal,
        'periodStats'  => $periodStats,
        'peakBunkHours'=> array_slice(array_reverse(array_column($periodStats, null, 'bunk_rate')), 0, 3)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}