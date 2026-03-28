<?php
// fix_allocation.php
// 1. Removes OLD allocations for Kasaragadda Mahanthi
// 2. Assigns '23IT4T04' (Database Management) specifically

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CONFIG
$local_db_file = __DIR__ . '/database.sqlite';
$online_host = 'mentor.mictech.edu.in';
$online_db   = 'mentormic_mentor';
$online_user = 'mentormic_user';
$online_pass = 'Mentor_user@123';

echo "<h2>🛠️ Fixing Allocation...</h2>";

try {
    // ---------------------------------------------------------
    // 1. CONNECT TO LOCAL SQLITE & ONLINE MYSQL
    // ---------------------------------------------------------
    $sqlite = new PDO("sqlite:" . $local_db_file);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $mysql = new mysqli($online_host, $online_user, $online_pass, $online_db);
    if ($mysql->connect_error) die("MySQL Connection Failed: " . $mysql->connect_error);

    // ---------------------------------------------------------
    // 2. FIND FACULTY (Local)
    // ---------------------------------------------------------
    $facName = "Kasaragadda Mahanthi";
    $stmt = $sqlite->prepare("SELECT * FROM Faculty WHERE Name LIKE ? LIMIT 1");
    $stmt->execute(["%$facName%"]);
    $faculty = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$faculty) {
        die("<h3 style='color:red'>❌ Faculty '$facName' not found locally.</h3>");
    }
    echo "✅ <strong>Faculty Found:</strong> " . $faculty['Name'] . "<br>";

    // ---------------------------------------------------------
    // 3. DELETE OLD ALLOCATIONS (The "Remove" Step)
    // ---------------------------------------------------------
    $del = $sqlite->prepare("DELETE FROM Allocations WHERE faculty_id = ?");
    $del->execute([$faculty['id']]);
    echo "<span style='color:orange'>🗑️ Removed all previous allocations for this faculty.</span><br>";

    // ---------------------------------------------------------
    // 4. FIND SPECIFIC COURSE (Online)
    // ---------------------------------------------------------
    $targetCode = "23IT4T04"; 
    
    $sql_sub = "SELECT * FROM subjects WHERE subject_code = '$targetCode' LIMIT 1";
    $result = $mysql->query($sql_sub);
    $subject = $result->fetch_assoc();

    if (!$subject) {
        die("<h3 style='color:red'>❌ Course '$targetCode' not found in online DB.</h3>");
    }

    echo "✅ <strong>Course Found:</strong> " . $subject['subject_name'] . " (" . $subject['subject_code'] . ")<br>";

    // ---------------------------------------------------------
    // 5. INSERT NEW ALLOCATION
    // ---------------------------------------------------------
    $section = "A";

    $insert = $sqlite->prepare("INSERT INTO Allocations 
        (faculty_id, faculty_name, course_code, course_name, department, year, sem, section) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    
    $insert->execute([
        $faculty['id'],
        $faculty['Name'],
        $subject['subject_code'],
        $subject['subject_name'],
        'IT', // Forcing IT department
        $subject['year'],
        $subject['sem'],
        $section
    ]);

    echo "<hr><h2 style='color:green'>🎉 Success!</h2>";
    echo "<p><strong>Assignment Updated:</strong><br>";
    echo "Faculty: " . $faculty['Name'] . "<br>";
    echo "Course: " . $subject['subject_name'] . " (" . $subject['subject_code'] . ")<br>";
    echo "Class: IT " . $subject['year'] . "-" . $subject['sem'] . " (Sec $section)</p>";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>