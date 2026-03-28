<?php
// test_vulnerabilities.php
// This script tests the fixes for the SQL injection vulnerabilities.

header('Content-Type: application/json; charset=utf-8');
// This script tests the fixes for the SQL injection vulnerabilities.

// Test 1: get_class_students.php
echo "<h2>Test 1: get_class_students.php</h2>";
$url = "http://localhost/attendance_api/get_class_students.php?dept=' OR '1'='1&year=1&sem=1";
// URL: " . htmlspecialchars($url) . "<br>";
$response = file_get_contents($url);
$data = json_decode($response, true);
if ($data && isset($data['students']) && count($data['students']) === 0) {
    $test1['result'] = 'success';
    $test1['message'] = 'The exploit failed as expected. The query returned no students.';
} else {
    $test1['result'] = 'failure';
    $test1['message'] = 'The exploit may have succeeded. The query returned students.';
    $test1['response'] = $response;
}

// Test 2: db_info.php
echo "<h2>Test 2: db_info.php</h2>";
$url = "http://localhost/attendance_api/db_info.php";
// URL: " . htmlspecialchars($url) . "<br>";
$response = file_get_contents($url);
$data = json_decode($response, true);
if ($data && isset($data['status']) && $data['status'] === 'success') {
    $test2['result'] = 'success';
    $test2['message'] = 'The script ran without errors.';
} else {
    $test2['result'] = 'failure';
    $test2['message'] = 'The script failed to run.';
    $test2['response'] = $response;
}

// Test 3: check_tables.php
echo "<h2>Test 3: check_tables.php</h2>";
$url = "http://localhost/attendance_api/check_tables.php";
// URL: " . htmlspecialchars($url) . "<br>";
$response = file_get_contents($url);
$data = json_decode($response, true);
if ($data && isset($data['status']) && $data['status'] === 'success') {
    $test3['result'] = 'success';
    $test3['message'] = 'The script ran without errors.';
} else {
    $test3['result'] = 'failure';
    $test3['message'] = 'The script failed to run.';
    $test3['response'] = $response;
}

echo json_encode([
    'test1' => $test1,
    'test2' => $test2,
    'test3' => $test3
]);

?>