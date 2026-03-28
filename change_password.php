<?php
// change_password.php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include 'database.php';

$data = json_decode(file_get_contents("php://input"));

if (!isset($data->user_id) || !isset($data->role) || !isset($data->new_password)) {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit();
}

$id = $data->user_id;
$role = $data->role;
$new_pass = $data->new_password;

try {
    // Determine which table to update based on role
    $table = ($role === 'admin') ? 'Admin' : 'Faculty';
    
    // Update the password
    $sql = "UPDATE $table SET Password = :pass WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->bindParam(':pass', $new_pass);
    $stmt->bindParam(':id', $id);
    
    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Password updated successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to update password"]);
    }
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}
?>