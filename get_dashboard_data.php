<?php
// get_dashboard_data.php
// Refactored to use api_init.php for robustness and consistency.

require_once 'api_init.php'; // Provides headers, error handling, and a $pdo instance for SQLite.

$dept = $_GET['dept'] ?? null;
if (empty($dept)) {
    // The exception handler in api_init.php will format this into a proper JSON response
    throw new Exception("Department parameter is missing");
}

// The $pdo object from api_init.php is our local SQLite connection.
// The original script connected to a remote MySQL DB. For offline/dev use,
// we treat remote connection failures as non-fatal so the dashboard can
// still render using local data.
$host = 'mentor.mictech.edu.in';
$dbname = 'mentormic_mentor';
$username = 'mentormic_user';
$password = 'Mentor_user@123';

$mysql_pdo = null;
$remote_error = null;

try {
    // Establish the separate connection to the remote MySQL database.
    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";
    $mysql_pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    // Do NOT throw here; log and continue with empty remote-backed stats.
    $remote_error = 'Remote DB connection failed: ' . $e->getMessage();
    error_log($remote_error);
}

// Smart Mapping for department names
$dept_map = [
    "CSE" => "Computer Science",
    "ECE" => "Electronics & Communication Engineering",
    "IT"  => "Information Technology",
    "MECH" => "Mechanical Engineering",
    "CIVIL" => "Civil Engineering"
];
$long_dept = $dept_map[$dept] ?? $dept;

$response = [
    "status" => "success",
    "stats" => ["faculty" => 0, "students" => 0, "courses" => 0],
    "facultyList" => [],
    "studentList" => [],
    "courseList" => [],
    "allocationList" => [],
    "remoteError" => $remote_error,
];

// A. FETCH STATS from remote MySQL (if available)
if ($mysql_pdo) {
    $stmt = $mysql_pdo->prepare("SELECT COUNT(*) FROM staff WHERE dept = ?");
    $stmt->execute([$dept]);
    $response['stats']['faculty'] = (int)$stmt->fetchColumn();

    $stmt = $mysql_pdo->prepare("SELECT COUNT(*) FROM students s JOIN biodata b ON s.rollno = b.regd_no WHERE s.dept = ? OR s.dept = ?");
    $stmt->execute([$dept, $long_dept]);
    $response['stats']['students'] = (int)$stmt->fetchColumn();

    $stmt = $mysql_pdo->prepare("SELECT COUNT(*) FROM subjects WHERE branch = ?");
    $stmt->execute([$dept]);
    $response['stats']['courses'] = (int)$stmt->fetchColumn();

    // B. FETCH FACULTY from remote MySQL
    $stmt = $mysql_pdo->prepare("SELECT fac_id, fac_name, dept FROM staff WHERE dept = ? ORDER BY fac_name ASC");
    $stmt->execute([$dept]);
    while ($row = $stmt->fetch()) {
        $response['facultyList'][] = [
            "id" => $row['fac_id'],
            "name" => $row['fac_name'],
            "dept" => $row['dept'],
            "email" => str_replace(' ', '.', strtolower($row['fac_name'])) . "@mictech.edu.in"
        ];
    }

    // C. FETCH STUDENTS from remote MySQL (full list for this department)
    // Previously this was limited to 20 rows; now we return all matching students,
    // ordered by roll number so the admin "Students" tab can show the complete list.
    $stmt = $mysql_pdo->prepare(
        "SELECT s.rollno, b.student_name, s.yr, s.dept
         FROM students s
         JOIN biodata b ON s.rollno = b.regd_no
         WHERE (s.dept = ? OR s.dept = ?)
         ORDER BY s.rollno ASC"
    );
    $stmt->execute([$dept, $long_dept]);
    while ($row = $stmt->fetch()) {
        $response['studentList'][] = [
            "id"   => $row['rollno'],
            "name" => $row['student_name'],
            "year" => $row['yr'],
            "dept" => $row['dept']
        ];
    }

    // D. FETCH COURSES from remote MySQL
    $stmt = $mysql_pdo->prepare("SELECT DISTINCT subject_code, subject_name, year, sem FROM subjects WHERE branch = ? ORDER BY year ASC, sem ASC");
    $stmt->execute([$dept]);
    while ($row = $stmt->fetch()) {
        $response['courseList'][] = [
            "code" => $row['subject_code'],
            "name" => $row['subject_name'],
            "year" => $row['year'],
            "sem" => $row['sem']
        ];
    }
}

// E. FETCH ALLOCATIONS (from Local SQLite using the $pdo from api_init.php)
// This ensures the Allocations table exists in the local SQLite DB.
$pdo->exec("CREATE TABLE IF NOT EXISTS Allocations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    faculty_id TEXT,
    faculty_name TEXT,
    course_code TEXT,
    course_name TEXT,
    department TEXT,
    year TEXT,
    sem TEXT,
    section TEXT,
    day TEXT
)");

// For existing databases where Allocations was created without the 'day'
// column, attempt to add it. If it already exists, this will throw and we can
// safely ignore the error.
try {
    $pdo->exec("ALTER TABLE Allocations ADD COLUMN day TEXT");
} catch (Exception $e) {
    // Likely the column already exists; no action needed.
}

// Enforce logical uniqueness for allocations per (faculty_id, course_code,
// department, year, sem, section) so we don't get duplicates even if multiple
// uploads or manual inserts occur.
try {
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_alloc_fac_course_class
                ON Allocations(faculty_id, course_code, department, year, sem, section)");
} catch (Exception $e) {
    // If index creation fails (e.g. due to legacy duplicates), we log and continue.
    error_log('Allocations unique index creation failed: ' . $e->getMessage());
}

$stmt_alloc = $pdo->prepare("SELECT * FROM Allocations WHERE department = ? ORDER BY id DESC");
$stmt_alloc->execute([$dept]);
$response['allocationList'] = $stmt_alloc->fetchAll(PDO::FETCH_ASSOC);

// Send the final response
echo json_encode($response);
