<?php
// get_class_students.php
// Fetches students matching Dept, Year, and Sem from Online DB

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit();

// 1. INPUT VALIDATION
// `dept`, `year`, and `section` are required; `sem` is optional so that
// miscellaneous attendance or legacy data without semester can still work.
$required_params = ['dept', 'year', 'section'];
$missing_params = [];
foreach ($required_params as $param) {
    if (!isset($_GET[$param]) || $_GET[$param] === '') {
        $missing_params[] = $param;
    }
}

if (!empty($missing_params)) {
    http_response_code(400); // Bad Request
    $message = "Missing required parameter(s): " . implode(', ', $missing_params);
    echo json_encode(["status" => "error", "message" => $message]);
    exit();
}

// Assign variables after validation
$dept    = $_GET['dept'];
$year    = $_GET['year'];
$sem     = isset($_GET['sem']) ? $_GET['sem'] : null; // optional
$section = $_GET['section'];

// Normalize year so that both numeric ("3") and ordinal ("3rd") forms
// can match the local SQLite `Student.Year` column.
$year_numeric = preg_replace('/\D/', '', (string) $year); 
$year_variants = [];
if ($year !== '') $year_variants[] = $year;
if ($year_numeric !== '' && $year_numeric !== $year) $year_variants[] = $year_numeric;
if ($year_numeric !== '') {
    $suffix = '';
    if ($year_numeric === '1') $suffix = 'st';
    elseif ($year_numeric === '2') $suffix = 'nd';
    elseif ($year_numeric === '3') $suffix = 'rd';
    else $suffix = 'th';
    $ordinal = $year_numeric . $suffix;
    if (!in_array($ordinal, $year_variants, true)) {
        $year_variants[] = $ordinal;
    }
}
$year_variants = array_values(array_unique($year_variants));

// 2. ONLINE CREDENTIALS (MASTER DB)
$host = 'mentor.mictech.edu.in';
$dbname = 'mentormic_mentor';
$user = 'mentormic_user';
$pass = 'Mentor_user@123';

$studentMap = [];
$errors = [];

// 3. FETCH FROM MAIN MYSQL (PRIMARY SOURCE)
try {
    $conn = new mysqli($host, $user, $pass, $dbname);
    if ($conn->connect_error) throw new Exception("Connection Failed");

    // SMART MAPPING (Short -> Long Dept Name)
    $dept_map = [
        "CSE" => "Computer Science",
        "IT"  => "Information Technology",
        "ECE" => "Electronics & Communication Engineering",
        "MECH" => "Mechanical Engineering",
        "CIVIL" => "Civil Engineering"
    ];
    $long_dept = isset($dept_map[$dept]) ? $dept_map[$dept] : $dept;

    $sql = "SELECT s.rollno, b.student_name 
            FROM students s 
            JOIN biodata b ON s.rollno = b.regd_no 
            WHERE (s.dept = ? OR s.dept = ?) 
              AND s.yr = ? 
              AND s.sec = ?";

    $types = "ssss"; // dept, long_dept, year, section
    $params = [$dept, $long_dept, $year, $section];

    if ($sem !== null && $sem !== '') {
        $sql .= " AND s.sem = ?";
        $types .= "s";
        $params[] = $sem;
    }

    $sql .= " ORDER BY s.rollno ASC";

    $stmt = $conn->prepare($sql);
    if ($stmt === false) throw new Exception("Prepare failed: " . $conn->error);

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $id = $row['rollno'];
        $studentMap[$id] = [
            "id"      => $id,
            "name"    => $row['student_name'],
            // Returning these parameters ensures the React frontend failsafe filter works properly
            "year"    => $year,
            "section" => $section,
            "dept"    => $dept
        ];
    }
    $stmt->close();
    $conn->close();
} catch (Exception $e) {
    $errors[] = 'MySQL: ' . $e->getMessage();
}

// 4. FETCH FROM LOCAL SQLITE (SECONDARY SOURCE)
try {
    require_once 'database.php'; // provides $pdo (SQLite) and $db alias

    // [FIXED]: Added Year filtering to the SQLite query to prevent grabbing all years
    $sqlLocal = "SELECT RollNo, Name
                 FROM Student
                 WHERE UPPER(TRIM(Department)) = UPPER(TRIM(:dept))
                   AND UPPER(TRIM(Section)) = UPPER(TRIM(:section))
                   AND UPPER(TRIM(Year)) = UPPER(TRIM(:year))";

    $stmtLocal = $pdo->prepare($sqlLocal);
    $stmtLocal->execute([
        ':dept'    => $dept,
        ':section' => $section,
        ':year'    => $year
    ]);

    while ($row = $stmtLocal->fetch(PDO::FETCH_ASSOC)) {
        $id = $row['RollNo'];
        // Only add if MySQL didn't already provide this student
        if (!isset($studentMap[$id])) {
            $studentMap[$id] = [
                "id"      => $id,
                "name"    => $row['Name'],
                // Returning these parameters ensures the React frontend failsafe filter works properly
                "year"    => $year,
                "section" => $section,
                "dept"    => $dept
            ];
        }
    }
} catch (Exception $e) {
    $errors[] = 'SQLite: ' . $e->getMessage();
}

// 5. FINAL RESPONSE
$students = array_values($studentMap);
if (!empty($students)) {
    echo json_encode(["status" => "success", "students" => $students]);
} else {
    $message = !empty($errors)
        ? ("Failed to load students from both sources: " . implode(' | ', $errors))
        : "No students found for the given filters.";
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $message]);
}
?>