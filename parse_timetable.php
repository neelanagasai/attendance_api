<?php
// parse_timetable.php

// Centralized initialization for CORS, error handling, and DB connection.
// Note: This script uses its own try/catch for transaction management.
require_once 'api_init.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload failed');
    }

    $dept    = $_POST['dept']    ?? '';
    $year    = $_POST['year']    ?? '';
    $sem     = $_POST['sem']     ?? '';
    $section = $_POST['section'] ?? '';

    if ($dept === '' || $year === '' || $sem === '' || $section === '') {
        throw new Exception('Missing dept/year/sem/section');
    }

    $tmpPath = $_FILES['file']['tmp_name'];
    $handle = fopen($tmpPath, 'r');
    if ($handle === false) {
        throw new Exception('Cannot open uploaded file');
    }

    // Read header
    $header = fgetcsv($handle);
    if ($header === false) {
        throw new Exception('Empty CSV');
    }

    $cols = array_map(function ($h) {
        return strtolower(trim($h));
    }, $header);

    $required = ['day', 'period', 'course_code', 'course_name', 'faculty_name'];
    foreach ($required as $col) {
        if (!in_array($col, $cols, true)) {
            throw new Exception("Missing required column: {$col}");
        }
    }

    $idx = function ($name) use ($cols) {
        return array_search($name, $cols, true);
    };

    $idxDay         = $idx('day');
    $idxPeriod      = $idx('period');
    $idxCourseCode  = $idx('course_code');
    $idxCourseName  = $idx('course_name');
    $idxFacultyName = $idx('faculty_name');
    // Optional time columns for richer timetable integration
    $idxStartTime   = $idx('start_time');
    $idxEndTime     = $idx('end_time');
    $hasTimeColumns = ($idxStartTime !== false && $idxEndTime !== false);

    $pdo->beginTransaction();

    // Optional: clear existing allocations for this combination
    $stmtDel = $pdo->prepare(
        'DELETE FROM Allocations
         WHERE department = :dept AND year = :year AND sem = :sem AND section = :section'
    );
    $stmtDel->execute([
        ':dept'    => $dept,
        ':year'    => $year,
        ':sem'     => $sem,
        ':section' => $section,
    ]);

    // Ensure TimetableSlots table exists for storing per-period slots
    $pdo->exec("CREATE TABLE IF NOT EXISTS TimetableSlots (
        slot_id INTEGER PRIMARY KEY AUTOINCREMENT,
        allocation_id INTEGER NOT NULL,
        day TEXT NOT NULL,
        period TEXT NOT NULL,
        start_time TEXT NOT NULL,
        end_time TEXT NOT NULL,
        FOREIGN KEY (allocation_id) REFERENCES Allocations(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_timetable_allocation ON TimetableSlots(allocation_id)");

    // Find faculty by name + dept
    $stmtFindFaculty = $pdo->prepare(
        'SELECT id FROM faculty
         WHERE TRIM(LOWER(name)) = TRIM(LOWER(:name))
           AND department = :dept
         LIMIT 1'
    );

    // Insert allocation row (stores a primary/representative day as well).
    $stmtInsertAlloc = $pdo->prepare(
        'INSERT INTO Allocations
         (faculty_id, faculty_name, course_code, course_name, department, year, sem, section, day)
         VALUES
         (:faculty_id, :faculty_name, :course_code, :course_name, :department, :year, :sem, :section, :day)'
    );

    // Insert timetable slot row
    $stmtInsertSlot = $pdo->prepare(
        'INSERT INTO TimetableSlots
         (allocation_id, day, period, start_time, end_time)
         VALUES
         (:allocation_id, :day, :period, :start_time, :end_time)'
    );

    $rowCount = 0;
    $missingFaculty = [];

    // To keep Allocations clean and avoid duplicates when the same course appears
    // in multiple time slots for the same faculty (e.g. multiple periods), we
    // only insert one allocation per unique (course_code, faculty_id) for the
    // given dept/year/sem/section.
    $uniqueAllocations = [];

    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) === 1 && trim($row[0]) === '') {
            continue;
        }

        $day         = trim($row[$idxDay]);
        $period      = trim($row[$idxPeriod]);
        $courseCode  = trim($row[$idxCourseCode]);
        $courseName  = trim($row[$idxCourseName]);
        $facultyName = trim($row[$idxFacultyName]);
        $startTime   = ($hasTimeColumns && isset($row[$idxStartTime])) ? trim($row[$idxStartTime]) : '';
        $endTime     = ($hasTimeColumns && isset($row[$idxEndTime]))   ? trim($row[$idxEndTime])   : '';

        if ($courseCode === '' || $facultyName === '') {
            continue;
        }

        // Resolve faculty_id once for this row
        $stmtFindFaculty->execute([
            ':name' => $facultyName,
            ':dept' => $dept,
        ]);
        $facRow    = $stmtFindFaculty->fetch(PDO::FETCH_ASSOC);
        $facultyId = $facRow ? (int)$facRow['id'] : null;

        if ($facultyId === null) {
            $missingFaculty[] = $facultyName;
        }

        // Logical key: (course_code, faculty_id). If we couldn't resolve
        // faculty_id, fall back to faculty name to avoid merging unrelated rows.
        $allocKey = strtolower($courseCode . '|' . ($facultyId !== null ? (string)$facultyId : $facultyName));
        $allocationId = null;

        if (isset($uniqueAllocations[$allocKey])) {
            // Allocation already created earlier in this upload
            $allocationId = (int)$uniqueAllocations[$allocKey];
        } else {
            $stmtInsertAlloc->execute([
                ':faculty_id'   => $facultyId,
                ':faculty_name' => $facultyName,
                ':course_code'  => $courseCode,
                ':course_name'  => $courseName,
                ':department'   => $dept,
                ':year'         => $year,
                ':sem'          => $sem,
                ':section'      => $section,
                // Store the first encountered day for this allocation as a
                // representative value. Detailed per-day/period info lives in
                // TimetableSlots.
                ':day'          => $day,
            ]);

            $allocationId = (int)$pdo->lastInsertId();
            $uniqueAllocations[$allocKey] = $allocationId;
            $rowCount++;
        }

        // Insert time slot if time information is present
        if ($allocationId && $day !== '' && $period !== '' && $startTime !== '' && $endTime !== '') {
            $stmtInsertSlot->execute([
                ':allocation_id' => $allocationId,
                ':day'           => $day,
                ':period'        => $period,
                ':start_time'    => $startTime,
                ':end_time'      => $endTime,
            ]);
        }
    }

    fclose($handle);
    $pdo->commit();

    $response['status']  = 'success';
    $response['message'] = "Processed and inserted {$rowCount} allocation rows.";
    if (!empty($missingFaculty)) {
        $response['warning'] = 'Some faculty names were not found in faculty table.';
        $response['missing_faculty'] = array_values(array_unique($missingFaculty));
    }
    echo json_encode($response);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Re-throw the exception to be caught by the global handler in api_init.php
    // This ensures a consistent error response format across the entire API.
    throw $e;
}
