<?php
// fix_attendance_table.php
// DROPS the old Attendance table and creates the NEW session-based tables.

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$db_file = __DIR__ . '/database.sqlite';

try {
    $db = new PDO("sqlite:" . $db_file);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<h2>🛠️ Upgrading Attendance Tables to Session-Based Model...</h2>";

    // 1. DROP the old table (Warning: clears existing attendance logs)
    $db->exec("DROP TABLE IF EXISTS Attendance");
    $db->exec("DROP TABLE IF EXISTS AttendanceRecords");
    $db->exec("DROP TABLE IF EXISTS AttendanceSessions");
    echo "<span style='color:orange'>🗑️ Old attendance tables deleted.</span><br>";

    // 2. CREATE the new 'AttendanceSessions' table
    $sessionSql = "CREATE TABLE AttendanceSessions (
        session_id INTEGER PRIMARY KEY AUTOINCREMENT,
        course_code TEXT,
        faculty_id TEXT,
        date TEXT,
        department TEXT,
        year TEXT,
        semester TEXT,
        section TEXT,
        start_time TEXT,
        end_time TEXT,
        submission_time DATETIME,
    )";
    $db->exec($sessionSql);
    echo "<span style='color:green'>✅ New 'AttendanceSessions' table created successfully!</span><br>";
    echo "Columns: session_id, course_code, faculty_id, date, class details, etc.<br>";

    // 3. CREATE the new 'AttendanceRecords' table
    $recordSql = "CREATE TABLE AttendanceRecords (
        record_id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id INTEGER NOT NULL,
        student_id TEXT NOT NULL,
        student_name TEXT,
        attended INTEGER NOT NULL,
        FOREIGN KEY(session_id) REFERENCES AttendanceSessions(session_id) ON DELETE CASCADE
    )";
    $db->exec($recordSql);
    echo "<span style='color:green'>✅ New 'AttendanceRecords' table created successfully!</span><br>";
    echo "Columns: record_id, session_id, student_id, student_name, attended (1 for Present, 0 for Absent)<br>";
    
    // 4. Create indexes for performance
    $db->exec("CREATE INDEX IF NOT EXISTS idx_session_lookup ON AttendanceSessions(faculty_id, course_code, date, section)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_record_session ON AttendanceRecords(session_id)");
    echo "<span style='color:blue'>ℹ️ Created indexes for faster queries.</span><br>";

    echo "<hr><p>You can now go back and <strong>Take Attendance</strong> using the new session model.</p>";

} catch (PDOException $e) {
    echo "<h3 style='color:red'>Error: " . $e->getMessage() . "</h3>";
}
?>