
<?php
// get_period_absents.php
// Returns the list of absent students for a given department/year/section
// for a specific date and period (start_hour).

/**
 * API Response Structure:
 * {
 *   status: 'success',
 *   dept: string,
 *   year: string|int,
 *   section: string,
 *   date: string|null,
 *   startTime: string,
 *   endTime: string,
 *   absentees: [
 *     {
 *       id: string|int,
 *       name: string,
 *       days_absent: int, // always 0 for period absentees
 *       classes_missed: int, // always 1 for period absentees
 *     }, ...
 *   ]
 * }
 */

function normalize_period_absentee($stu) {
    return [
        'id' => $stu['student_id'] ?? $stu['id'] ?? '',
        'name' => $stu['student_name'] ?? $stu['name'] ?? '',
        'days_absent' => 0,
        'classes_missed' => 1
    ];
}

require_once 'api_init.php'; // sets CORS + JSON headers and $pdo

$dept      = $_GET['dept']    ?? '';
$year      = $_GET['year']    ?? '';
// Support both "section" and legacy "sec" parameter names.
$section   = $_GET['section'] ?? ($_GET['sec'] ?? '');
// Two modes:
//  - Per-day:  expects `date` + `start_hour`.
//  - Range:   expects `start` + `end` + `start_hour` (for monthly analytics).
$date      = $_GET['date']    ?? '';
$start     = $_GET['start']   ?? '';
$end       = $_GET['end']     ?? '';
$startHour = $_GET['start_hour'] ?? '';

$hasDate  = ($date !== '');
$hasRange = ($start !== '' && $end !== '');

if ($dept === '' || $year === '' || $section === '' || $startHour === '' || (!$hasDate && !$hasRange)) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Missing required parameters: dept, year, section/sec, start_hour, and either date or (start & end)',
    ]);
    exit();
}

// Normalise start/end times based on hour bucket, e.g. "09" -> 09:00 to 10:00
$hour = (int)$startHour;
if ($hour < 0 || $hour > 23) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Invalid start_hour value',
    ]);
    exit();
}

// We'll still compute a human-readable window for debugging/response,
// but the actual filtering will be done using hour-of-day extraction in SQL
// so it works even if start_time is stored as '9:00', '09:00', or '09:00:00'.
$startTime = sprintf('%02d:00', $hour);
$endTime   = sprintf('%02d:00', ($hour + 1) % 24);
$bucketHour = sprintf('%02d', $hour);

// Determine if AttendanceRecords has an integer "attended" column or legacy "status" text
$schema_has_attended = false;
try {
    $cols = $pdo->query("SELECT name FROM pragma_table_info('AttendanceRecords')")->fetchAll(PDO::FETCH_COLUMN, 0);
    if (in_array('attended', $cols, true)) {
        $schema_has_attended = true;
    }
} catch (Exception $e) {
    // fall back to status-based logic
}

try {
    // Build the date predicate depending on mode (per-day vs range).
    if ($hasDate) {
        $dateWhere  = 'AND s.date = :date';
        $dateParams = [':date' => $date];
    } else {
        $dateWhere  = 'AND s.date BETWEEN :start AND :end';
        $dateParams = [':start' => $start, ':end' => $end];
    }

    if ($schema_has_attended) {
        // attended = 0 means absent
        $sql = "SELECT DISTINCT r.student_id, r.student_name
                FROM AttendanceRecords r
                JOIN AttendanceSessions s ON r.session_id = s.session_id
                WHERE s.department = :dept
                  AND s.year = :year
                  AND s.section = :section
                  $dateWhere
                  AND CAST(substr(s.start_time, 1, 2) AS INTEGER) = :hour
                  AND r.attended = 0
                ORDER BY r.student_id ASC";
        $params = array_merge([
            ':dept'       => $dept,
            ':year'       => $year,
            ':section'    => $section,
            ':hour'       => $hour,
        ], $dateParams);
    } else {
        // Legacy: status = 'Absent'
        $sql = "SELECT DISTINCT r.student_id, r.student_name
                FROM AttendanceRecords r
                JOIN AttendanceSessions s ON r.session_id = s.session_id
                WHERE s.department = :dept
                  AND s.year = :year
                  AND s.section = :section
                  $dateWhere
                  AND CAST(substr(s.start_time, 1, 2) AS INTEGER) = :hour
                  AND (r.status = 'Absent' OR r.status IS NULL OR r.status = '')
                ORDER BY r.student_id ASC";
        $params = array_merge([
            ':dept'       => $dept,
            ':year'       => $year,
            ':section'    => $section,
            ':hour'       => $hour,
        ], $dateParams);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $absentees = array_map(function($stu) { return normalize_period_absentee($stu); }, $rows);
    echo json_encode([
        'status'    => 'success',
        'dept'      => $dept,
        'year'      => $year,
        'section'   => $section,
        'date'      => $date !== '' ? $date : null,
        'start'     => $start !== '' ? $start : null,
        'end'       => $end   !== '' ? $end   : null,
        'startTime' => $startTime,
        'endTime'   => $endTime,
        'absentees' => $absentees,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => $e->getMessage(),
    ]);
}
