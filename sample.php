<?php
// sample.php
// Connects to the online database and fetches data from the 'map' table.

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database credentials
$host = 'mentor.mictech.edu.in';
$dbname = 'mentormic_mentor';
$username = 'mentormic_user';
$password = 'Mentor_user@123';

try {
    // 1. Connect to the database
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Execute "select * from map"
    $stmt = $db->query("SELECT * FROM map");
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Output the results as JSON
    echo json_encode(["status" => "success", "message" => "Map table queried successfully.", "data" => $results], JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    // 4. Handle database errors
    http_response_code(500); // Internal Server Error
    echo json_encode(["status" => "error", "message" => "Database Error: " . $e->getMessage()]);
}
