<?php
// login.php

// Use the central API initializer for CORS, error handling, and DB connection.
require_once 'api_init.php'; // Provides $pdo

// Capture JSON input from the request body.
$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput);

// Validate input
if (!$data || empty($data->username) || empty($data->password)) {
    throw new Exception("Missing username or password");
}

$username = trim($data->username);
$password = $data->password;

    // =========================================================
    // CHECK 1: LOOK IN SEPARATE "ADMIN" TABLE
    // =========================================================
    $stmt = $pdo->prepare("SELECT * FROM Admin WHERE Name = :name COLLATE NOCASE");
    $stmt->bindParam(':name', $username);
    $stmt->execute();
    $adminUser = $stmt->fetch(PDO::FETCH_ASSOC);

    // Support both hashed and existing plain-text passwords (e.g. MIC@2026)
    if ($adminUser) {
        $dbPass = $adminUser['Password'] ?? '';
        $isValid = false;

        if ($dbPass !== '') {
            // 1) Preferred: verify against a password_hash
            if (password_verify($password, $dbPass)) {
                $isValid = true;
            }
            // 2) Backwards-compatible: accept direct string match for legacy rows
            elseif (hash_equals($dbPass, $password)) {
                $isValid = true;
            }
        }

        if ($isValid) {
            // Check if the department is explicitly empty or NULL
            $isSuperAdmin = empty(trim($adminUser['Department'] ?? ''));
            
            // Force the role to 'super_admin' if no department exists
            $role = $isSuperAdmin ? 'super_admin' : ($adminUser['Role'] ?? 'admin');
            
            // Set a friendly department name for the frontend UI
            $displayDepartment = $isSuperAdmin ? 'All Departments' : $adminUser['Department'];

            echo json_encode([
                "status" => "success",
                "role" => $role,
                "user_id" => $adminUser['id'],
                "name" => $adminUser['Name'],
                "department" => $displayDepartment
            ]);
            exit();
        }
    }

    // =========================================================
    // CHECK 2: LOOK IN SEPARATE "FACULTY" TABLE
    // =========================================================
    $stmt = $pdo->prepare("SELECT * FROM Faculty WHERE Name = :name COLLATE NOCASE");
    $stmt->bindParam(':name', $username);
    $stmt->execute();
    $facultyUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($facultyUser) {
         // Gracefully handle faculty who may not have a password set in the DB.
         $dbPass = $facultyUser['Password'] ?? null;
         
         if ($dbPass) {
             $isValid = false;
             // 1) Check hashed password
             if (password_verify($password, $dbPass)) {
                 $isValid = true;
             }
             // 2) Fallback: direct string match for legacy plain-text passwords
             elseif (hash_equals($dbPass, $password)) {
                 $isValid = true;
             }

             if ($isValid) {
                 echo json_encode([
                     "status" => "success", 
                     "role" => "faculty", 
                     "user_id" => $facultyUser['id'], 
                     "name" => $facultyUser['Name'],
                     "department" => $facultyUser['Department'] ?? 'General'
                 ]);
                 exit();
             }
         }
    }

    // =========================================================
    // FAIL: USER NOT FOUND IN EITHER TABLE
    // =========================================================
    http_response_code(401); // Unauthorized
    echo json_encode(["status" => "error", "message" => "Invalid username or password"]);
?>