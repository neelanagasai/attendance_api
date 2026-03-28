<?php
// init_db.php
// RUN THIS FILE ONCE TO SETUP YOUR SQLITE DATABASE TABLES & DUMMY DATA

include 'database.php';

try {
    // 1. Create Admin Table
    $db->exec("CREATE TABLE IF NOT EXISTS Admin (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        Name TEXT NOT NULL,
        Password TEXT NOT NULL,
        Role TEXT DEFAULT 'admin'
    )");

    // 2. Create Faculty Table (Matches Online 'Staff' Structure)
    $db->exec("CREATE TABLE IF NOT EXISTS Faculty (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        Name TEXT NOT NULL,
        Password TEXT NOT NULL,
        Department TEXT
    )");

    // 3. Create Student Table
    $db->exec("CREATE TABLE IF NOT EXISTS Student (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        Name TEXT NOT NULL,
        RollNo TEXT UNIQUE,
        Department TEXT
    )");

    // 4. Create Course Table
    $db->exec("CREATE TABLE IF NOT EXISTS Course (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        CourseName TEXT NOT NULL,
        CourseCode TEXT,
        FacultyID INTEGER
    )");

    // 5. Create Attendance Table
    $db->exec("CREATE TABLE IF NOT EXISTS Attendance (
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
    )");

    // ---------------------------------------------------------
    // 6. INSERT SAMPLE DATA (Critical for Local Testing)
    // ---------------------------------------------------------
    
    // A. Clear existing tables to prevent duplicates during testing
    $db->exec("DELETE FROM Faculty");
    $db->exec("DELETE FROM Admin");

    // B. Insert Sample Faculty for Computer Science
    // The first one (Dr. Sarah) should become the Admin after running add_columns.php
    $db->exec("INSERT INTO Faculty (Name, Password, Department) VALUES ('Dr. Sarah Smith', 'MIC@2026', 'Computer Science')");
    $db->exec("INSERT INTO Faculty (Name, Password, Department) VALUES ('Prof. John Doe', 'MIC@2026', 'Computer Science')");

    // C. Insert Sample Faculty for Mathematics
    // The first one (Dr. Alan Turing) should become the Admin
    $db->exec("INSERT INTO Faculty (Name, Password, Department) VALUES ('Dr. Alan Turing', 'MIC@2026', 'Mathematics')");
    $db->exec("INSERT INTO Faculty (Name, Password, Department) VALUES ('Prof. Euler', 'MIC@2026', 'Mathematics')");

    // D. Insert Default Global Admin
    $db->exec("INSERT INTO Admin (Name, Password, Role) VALUES ('admin', 'MIC@2026', 'admin')");
    // E. Insert Super Admin (Controller)
    $db->exec("INSERT INTO Admin (Name, Password, Role) VALUES ('Controller', 'MIC@2026', 'super_admin')");

    echo "<h2 style='color:green'>Database Initialized & Seeded Successfully!</h2>";
    echo "<p>Added sample faculty for <strong>Computer Science</strong> and <strong>Mathematics</strong>.</p>";
    echo "<p><strong>Next Step:</strong> Run <a href='add_columns.php'>add_columns.php</a> to sync these faculty as Department Admins.</p>";

} catch (PDOException $e) {
    echo "<h2 style='color:red'>Error Initializing Database:</h2>";
    echo $e->getMessage();
}
?>