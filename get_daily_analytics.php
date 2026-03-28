
<?php
// get_daily_analytics.php
// Returns daily snapshot with specific Bunk/Absent/Present classification

/**
 * API Response Structure:
 * {
 *   status: 'success',
 *   classReports: array,
 *   bunkers: [
 *     {
 *       id: string|int,
 *       name: string,
 *       section: string,
 *       days_absent: int, // always present, default 0
 *       classes_missed: int, // always present, default 0 (use missed_sessions count)
 *     }, ...
 *   ],
 *   periodStats: array
 * }
 */

function normalize_daily_student($stu) {
    return [
        'id' => $stu['id'] ?? $stu['student_id'] ?? '',
        'name' => $stu['name'] ?? $stu['student_name'] ?? '',
        'section' => $stu['section'] ?? '',
        'days_absent' => isset($stu['days_absent']) ? (int)$stu['days_absent'] : 0,
        'classes_missed' => isset($stu['missed_sessions']) ? (int)count($stu['missed_sessions']) : (isset($stu['classes_missed']) ? (int)$stu['classes_missed'] : 0)
    ];
}

// Shared function to identify bunkers
function identify_bunkers($students, $totalPeriods, $section, $threshold = 40) {
    $bunkers = [];
    foreach ($students as $sid => $stu) {
        $attended = $stu['attended_count'];
        $pctAbsent = $totalPeriods > 0 ? 100 - (($attended / $totalPeriods) * 100) : 100;
        if ($pctAbsent > $threshold) {
            $bunkers[] = normalize_daily_student([
                'id' => $sid,
                'name' => $stu['name'],
                'section' => $section,
                'missed_sessions' => $stu['absent_sessions']
            ]);
        }
    }
    return $bunkers;
}

require_once 'api_init.php';

$dept       = $_GET['dept']  ?? '';
$date       = $_GET['date']  ?? date('Y-m-d');
$yearFilter = $_GET['year']  ?? '';
$secFilter  = $_GET['sec']   ?? '';

if ($dept === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing dept']);
    exit();
}

try {
    // 1. Schema Detection (Legacy vs New)
    $schema_has_attended = false;
    $cols = $pdo->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (in_array('attended', $cols, true)) { $schema_has_attended = true; }
    $attendance_col = $schema_has_attended ? 'r.attended' : 'r.status';

    // 2. Identify Active Classes (Year/Section) for today
    $classSql = "SELECT DISTINCT year, section FROM AttendanceSessions 
                 WHERE department = :dept AND date = :date";
    $params = [':dept' => $dept, ':date' => $date];
    if ($yearFilter !== '') { $classSql .= " AND year = :y"; $params[':y'] = $yearFilter; }
    if ($secFilter !== '') { $classSql .= " AND section = :s"; $params[':s'] = $secFilter; }
    
    $stmt = $pdo->prepare($classSql);
    $stmt->execute($params);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $classReports = [];
    $bunkersGlobal = []; // Accumulate bunkers from all sections

    foreach ($classes as $class) {
        $y = $class['year'];
        $s = $class['section'];

        // 3. Fetch all sessions for this specific class today, ordered by time
        $sessSql = "SELECT session_id, start_time, course_code 
                    FROM AttendanceSessions
                    WHERE department = :dept AND date = :date AND year = :y AND section = :s
                    ORDER BY start_time ASC";
        $stmtSess = $pdo->prepare($sessSql);
        $stmtSess->execute([':dept' => $dept, ':date' => $date, ':y' => $y, ':s' => $s]);
        $sessions = $stmtSess->fetchAll(PDO::FETCH_ASSOC);

        if (empty($sessions)) continue;

        // Map session_id to details for quick lookup
        $sessionMap = [];
        foreach ($sessions as $sess) {
            $sessionMap[$sess['session_id']] = $sess;
        }
        $sessionIds = array_keys($sessionMap);
        $totalPeriods = count($sessionIds);
        
        // Identify First Period (Earliest) and Afternoon Periods (>= 12:00)
        $firstSessionId = $sessions[0]['session_id'];
        $afternoonSessionIds = [];
        foreach($sessions as $sess) {
            $hour = (int)substr($sess['start_time'] ?? '00', 0, 2);
            if ($hour >= 12) {
                $afternoonSessionIds[] = $sess['session_id'];
            }
        }

        // 4. Fetch all attendance records for these sessions
        $inQuery = implode(',', array_fill(0, count($sessionIds), '?'));
        $recSql = "SELECT r.student_id, r.student_name, r.session_id, $attendance_col AS val
                   FROM AttendanceRecords r 
                   WHERE r.session_id IN ($inQuery)";
        $stmtRec = $pdo->prepare($recSql);
        $stmtRec->execute($sessionIds);
        $records = $stmtRec->fetchAll(PDO::FETCH_ASSOC);

        // Group by Student
        $students = [];
        foreach ($records as $r) {
            $sid = $r['student_id'];
            if (!isset($students[$sid])) {
                $students[$sid] = [
                    'id' => $sid, 
                    'name' => $r['student_name'], 
                    'attended_count' => 0, 
                    'absent_sessions' => []
                ];
            }
            
            $isPresent = $schema_has_attended ? ((int)$r['val'] === 1) : ($r['val'] === 'Present');
            
            if ($isPresent) {
                $students[$sid]['attended_count']++;
            } else {
                $students[$sid]['absent_sessions'][] = $r['session_id'];
            }
        }

        // 5. Classify Students
        $cat = ['present' => [], 'absent' => [], 'bunked' => []];
        foreach ($students as $sid => $stu) {
            $attended = $stu['attended_count'];
            if ($attended === $totalPeriods) {
                $cat['present'][] = ['id' => $sid, 'name' => $stu['name'], 'overall' => 100];
            } elseif ($attended === 0) {
                $cat['absent'][] = ['id' => $sid, 'name' => $stu['name'], 'overall' => 0];
            } else {
                $cat['bunked'][] = ['id' => $sid, 'name' => $stu['name'], 'overall' => round(($attended / $totalPeriods) * 100)];
            }
        }
        $bunkers = identify_bunkers($students, $totalPeriods, $s);
        $bunkersGlobal = array_merge($bunkersGlobal, $bunkers);

        // For compatibility with dashboard "Categories" logic (Low/Mid/High)
        // We map our new precise categories to the dashboard's expected format approx.
        // Dashboard expects: above75, between60and74, below60
        // We will construct these based on percentages calculated above
        $legacyCat = ['above75' => [], 'between60and74' => [], 'below60' => []];
        foreach($students as $sid => $stu) {
             $pct = $totalPeriods > 0 ? round(($stu['attended_count'] / $totalPeriods) * 100) : 0;
             $entry = ['student_id' => $sid, 'student_name' => $stu['name'], 'overall' => $pct];
             if ($pct >= 75) $legacyCat['above75'][] = $entry;
             elseif ($pct >= 60) $legacyCat['between60and74'][] = $entry;
             else $legacyCat['below60'][] = $entry;
        }

        $classReports[] = [
            'year' => $y, 
            'section' => $s, 
            'total_periods' => $totalPeriods,
            'categories' => $legacyCat, // Keep for legacy chart compatibility
            'classification' => $cat // New precise classification
        ];
    }

    // 6. Period-wise Stats (Standard calculation)
    $periodStats = [];
    // MODIFIED: Use Allocations table instead of Course table via a safe subquery to prevent duplication
    $pSql = "SELECT s.start_time, 
             GROUP_CONCAT(DISTINCT COALESCE((SELECT course_name FROM Allocations a WHERE a.course_code = s.course_code LIMIT 1), s.course_code)) as course_identifier, 
             COUNT(r.record_id) as t, 
             SUM(CASE WHEN $attendance_col " . ($schema_has_attended ? "= 1" : "= 'Present'") . " THEN 1 ELSE 0 END) as p
             FROM AttendanceSessions s 
             LEFT JOIN AttendanceRecords r ON s.session_id = r.session_id
             WHERE s.department = :dept AND s.date = :date";
    if ($yearFilter !== '') $pSql .= " AND s.year = :y";
    if ($secFilter !== '') $pSql .= " AND s.section = :s";
    $pSql .= " GROUP BY s.start_time ORDER BY s.start_time";

    $stmtP = $pdo->prepare($pSql);
    $pParams = [':dept' => $dept, ':date' => $date];
    if ($yearFilter !== '') $pParams[':y'] = $yearFilter;
    if ($secFilter !== '') $pParams[':s'] = $secFilter;
    $stmtP->execute($pParams);

    $pIndex = 1;
    while ($row = $stmtP->fetch(PDO::FETCH_ASSOC)) {
        $time = $row['start_time'] ?: '00:00';
        $periodStats[] = [
            'label' => "Period $pIndex",
            'time' => $time,
            'subject' => $row['course_identifier'] ?: 'Unknown Subject', // Feeds the React frontend
            'percent' => $row['t'] > 0 ? round(($row['p'] / $row['t']) * 100, 1) : 0,
            'periodNumber' => $pIndex,
            'start_hour' => (int)substr($time, 0, 2)
        ];
        $pIndex++;
    }

    // Final normalization for output (guarantee all fields, types)
    $bunkersOut = array_map(function($stu) { return normalize_daily_student($stu); }, $bunkersGlobal);
    echo json_encode([
        'status' => 'success',
        'classReports' => $classReports,
        'bunkers' => $bunkersOut, // Exposed globally for easy access
        'periodStats' => $periodStats
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>