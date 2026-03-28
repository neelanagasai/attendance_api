<?php
// seed_test_data.php
require_once 'api_init.php'; // Ensure this points to your DB connection file

try {
    $dept = 'CSE';
    $year = '2';
    $sec = 'A';
    $date = '2026-03-15'; // Force it into March 2026
    
    // 1. Create a Session
    $stmt = $pdo->prepare("INSERT INTO AttendanceSessions (department, year, section, course_code, date, start_time, end_time) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$dept, $year, $sec, 'CS201', $date, '09:00:00', '10:00:00']);
    $session1 = $pdo->lastInsertId();

    $stmt->execute([$dept, $year, $sec, 'CS202', $date, '10:00:00', '11:00:00']);
    $session2 = $pdo->lastInsertId();

    $stmt->execute([$dept, $year, $sec, 'CS203', $date, '11:00:00', '12:00:00']);
    $session3 = $pdo->lastInsertId();

    // 2. Insert Students
    $students = [
        ['id' => 'STU001', 'name' => 'Perfect Peter', 's1' => 1, 's2' => 1, 's3' => 1], // Perfect
        ['id' => 'STU002', 'name' => 'Bunking Bob', 's1' => 1, 's2' => 0, 's3' => 0],   // Missed 2 classes
        ['id' => 'STU003', 'name' => 'Absent Alice', 's1' => 0, 's2' => 0, 's3' => 0],  // Full day absent
    ];

    // Check if schema uses 'attended' (int) or 'status' (string)
    $cols = $pdo->query("PRAGMA table_info(AttendanceRecords)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $useAttended = in_array('attended', $cols);

    $insertRec = $pdo->prepare("INSERT INTO AttendanceRecords (session_id, student_id, student_name, " . ($useAttended ? "attended" : "status") . ") VALUES (?, ?, ?, ?)");

    foreach ($students as $stu) {
        $insertRec->execute([$session1, $stu['id'], $stu['name'], $useAttended ? $stu['s1'] : ($stu['s1'] ? 'Present' : 'Absent')]);
        $insertRec->execute([$session2, $stu['id'], $stu['name'], $useAttended ? $stu['s2'] : ($stu['s2'] ? 'Present' : 'Absent')]);
        $insertRec->execute([$session3, $stu['id'], $stu['name'], $useAttended ? $stu['s3'] : ($stu['s3'] ? 'Present' : 'Absent')]);
    }

    // Do the exact same thing for the next day to trigger the >= 2 days algorithm threshold
    $date2 = '2026-03-16';
    $stmt->execute([$dept, $year, $sec, 'CS201', $date2, '09:00:00', '10:00:00']); $s1_d2 = $pdo->lastInsertId();
    $stmt->execute([$dept, $year, $sec, 'CS202', $date2, '10:00:00', '11:00:00']); $s2_d2 = $pdo->lastInsertId();
    $stmt->execute([$dept, $year, $sec, 'CS203', $date2, '11:00:00', '12:00:00']); $s3_d2 = $pdo->lastInsertId();

    foreach ($students as $stu) {
        $insertRec->execute([$s1_d2, $stu['id'], $stu['name'], $useAttended ? $stu['s1'] : ($stu['s1'] ? 'Present' : 'Absent')]);
        $insertRec->execute([$s2_d2, $stu['id'], $stu['name'], $useAttended ? $stu['s2'] : ($stu['s2'] ? 'Present' : 'Absent')]);
        $insertRec->execute([$s3_d2, $stu['id'], $stu['name'], $useAttended ? $stu['s3'] : ($stu['s3'] ? 'Present' : 'Absent')]);
    }

    echo "Success! Perfect ML test data created for CSE, Year 2, Section A in March 2026.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>