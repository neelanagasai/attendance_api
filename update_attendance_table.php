<?php
// update_attendance_table.php
// WARNING: This script WILL DELETE all existing attendance data to reset the table structure.

include 'database.php';

echo "<h3>Updating Attendance Table Schema...</h3>";

try {
    // 1. Drop the old table
    $db->exec("DROP TABLE IF EXISTS Attendance");
    echo "<span style='color:orange'>🗑️ Dropped existing 'Attendance' table (Data cleared).</span><br>";

    // 2. Create the new table with all required columns
    $sql = "CREATE TABLE Attendance (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        course_code TEXT,
        faculty_id TEXT,
        student_id TEXT,
        student_name TEXT,
        status TEXT,
        date TEXT,
        department TEXT,
        year TEXT,
        semester TEXT,
        section TEXT,
        start_time TEXT,
        end_time TEXT,
        submission_time DATETIME DEFAULT CURRENT_TIMESTAMP
    )";
    
    $db->exec($sql);
    echo "<span style='color:green'>✅ Created new 'Attendance' table with correct columns:</span><br>";
    echo "<ul>
            <li>department</li>
            <li>year</li>
            <li>semester</li>
            <li>section</li>
            <li>start_time</li>
            <li>end_time</li>
            <li>submission_time</li>
            <li>...and standard fields</li>
          </ul>";

    echo "<hr><p><strong>Success!</strong> You can now take attendance, and it will save the class details correctly.</p>";

} catch (PDOException $e) {
    echo "<h3 style='color:red'>Error:</h3> " . $e->getMessage();
}
?>