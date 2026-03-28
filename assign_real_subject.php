<?php
// manual_assign.php
// Manually assigns a course to a specific faculty member and updates DB schema

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$db_file = __DIR__ . '/database.sqlite';

try {
    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<h2>🛠️ Manual Assignment Tool</h2>";

    // ---------------------------------------------------------
    // 1. UPGRADE DATABASE (Add 'section' column)
    // ---------------------------------------------------------
    // We check if the column exists, if not, we add it.
    $cols = $db->query("PRAGMA table_info(Allocations)")->fetchAll(PDO::FETCH_ASSOC);
    $hasSection = false;
    foreach ($cols as $col) {
        if ($col['name'] === 'section') $hasSection = true;
    }

    if (!$hasSection) {
        $db->exec("ALTER TABLE Allocations ADD COLUMN section TEXT DEFAULT 'A'");
        echo "<span style='color:blue'>ℹ️ Upgraded Database: Added 'section' column to Allocations table.</span><br>";
    }

    // ---------------------------------------------------------
    // 2. FIND FACULTY (Kasaragadda Mahanthi)
    // ---------------------------------------------------------
    $searchName = "Kasaragadda Mahanthi";
    
    // We use LIKE to find partial matches just in case of spelling differences
    $stmt = $db->prepare("SELECT * FROM Faculty WHERE Name LIKE ? LIMIT 1");
    $stmt->execute(["%$searchName%"]);
    $faculty = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$faculty) {
        die("<h3 style='color:red'>❌ Error: Faculty member '$searchName' not found in local database. <br>Please run <a href='sync_faculty_only.php'>sync_faculty_only.php</a> first.</h3>");
    }

    echo "<p>✅ Found Faculty: <strong>" . $faculty['Name'] . "</strong> (ID: " . $faculty['id'] . ")</p>";

    // ---------------------------------------------------------
    // 3. ASSIGN THE COURSE
    // ---------------------------------------------------------
    // Course Details (Hardcoded for this specific request)
    $courseCode = "23IT2201"; // Example 23-Reg Code
    $courseName = "Full Stack Development"; // Example Name
    $dept = "IT";
    $year = "2";
    $sem  = "2";
    $section = "A";

    // Check for duplicate to prevent adding it twice
    $check = $db->prepare("SELECT count(*) FROM Allocations WHERE faculty_id = ? AND course_code = ? AND section = ?");
    $check->execute([$faculty['id'], $courseCode, $section]);

    if ($check->fetchColumn() == 0) {
        $insert = $db->prepare("INSERT INTO Allocations (faculty_id, faculty_name, course_code, course_name, department, year, sem, section) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        $insert->execute([
            $faculty['id'],
            $faculty['Name'],
            $courseCode,
            $courseName,
            $dept,
            $year,
            $sem,
            $section
        ]);

        echo "<h3 style='color:green'>🎉 Successfully Assigned!</h3>";
        echo "<ul>";
        echo "<li><strong>Faculty:</strong> " . $faculty['Name'] . "</li>";
        echo "<li><strong>Course:</strong> $courseCode - $courseName</li>";
        echo "<li><strong>Class:</strong> IT - $year-$sem (Sec $section)</li>";
        echo "</ul>";
    } else {
        echo "<h3 style='color:orange'>⚠️ This allocation already exists.</h3>";
    }

    echo "<hr><p>You can now log in as <strong>" . $faculty['Name'] . "</strong> to see this course.</p>";

} catch (PDOException $e) {
    echo "<h3 style='color:red'>Database Error: " . $e->getMessage() . "</h3>";
}
?>