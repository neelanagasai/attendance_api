<?php
// test_functionality.php
// This script tests the functionality of the files that have been modified.

echo "<h1>Functionality Tests</h1>";

// Test 1: get_class_students.php
echo "<h2>Test 1: get_class_students.php</h2>";
// Note: This test will depend on the data in the database.
// We will test with a valid department, year, and semester.
$url = "http://localhost/attendance_api/get_class_students.php?dept=CSE&year=1&sem=1";
echo "URL: " . htmlspecialchars($url) . "<br>";
$response = file_get_contents($url);
$data = json_decode($response, true);
if ($data && isset($data['status']) && $data['status'] === 'success') {
    echo "<span style='color:green'>SUCCESS:</span> The script ran without errors.<br>";
    if (isset($data['students'])) {
        echo "Found " . count($data['students']) . " students.<br>";
    }
} else {
    echo "<span style='color:red'>FAILURE:</span> The script failed to run.<br>";
    echo "<pre>" . htmlspecialchars($response) . "</pre>";
}

?>