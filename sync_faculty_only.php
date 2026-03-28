<?php
// sync_faculty_only.php
// Syncs Staff from Online MySQL to Local SQLite Faculty Table
// EXCLUDES anyone who is already an Admin locally.

header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json; charset=utf-8');

error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. CREDENTIALS
$online_host = 'mentor.mictech.edu.in';
$online_db   = 'mentormic_mentor';
$online_user = 'mentormic_user';
$online_pass = 'Mentor_user@123';

$local_db_file = __DIR__ . '/database.sqlite';

// ...existing code...

try {
    // --- CONNECT LOCAL (SQLite) ---
    $sqlite = new PDO("sqlite:" . $local_db_file);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // --- CONNECT ONLINE (MySQL) ---
    $mysql = new mysqli($online_host, $online_user, $online_pass, $online_db);
    if ($mysql->connect_error) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Online Connection Failed',
            'error' => $mysql->connect_error
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // A. GET LIST OF EXISTING ADMINS (To Ignore)
    // ---------------------------------------------------------
    $adminNames = [];
    $stmt = $sqlite->query("SELECT Name FROM Admin");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $adminNames[] = $row['Name']; // Collect names like 'Dr. Devarasetty Prasad'
    }
    
    // ...existing code...

    // ---------------------------------------------------------
    // B. PREPARE LOCAL FACULTY TABLE
    // ---------------------------------------------------------
    $sqlite->exec("DELETE FROM Faculty");
    // Ensure table exists with correct ID handling
    $sqlite->exec("CREATE TABLE IF NOT EXISTS Faculty (
        id INTEGER PRIMARY KEY, 
        Name TEXT NOT NULL,
        Password TEXT NOT NULL,
        Department TEXT
    )");
    // ...existing code...

    // ---------------------------------------------------------
    // C. FETCH & FILTER ONLINE STAFF
    // ---------------------------------------------------------
    $sql = "SELECT fac_id, fac_name, dept FROM staff ORDER BY fac_name ASC";
    $result = $mysql->query($sql);

    echo "<h3>Importing Faculty...</h3><ul>";

    $insertStmt = $sqlite->prepare("INSERT INTO Faculty (id, Name, Password, Department) VALUES (:id, :name, 'MIC@2026', :dept)");
    
    $count = 0;
    $skipped = 0;

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $name = $row['fac_name'];
            $id = $row['fac_id'];
            $dept = $row['dept'];

            // CRITICAL CHECK: Is this person already an Admin?
            if (in_array($name, $adminNames)) {
                $skipped++;
                // echo "<li style='color:gray'>Skipped Admin: $name</li>"; 
                continue; 
            }

            try {
                $insertStmt->execute([
                    ':id'   => $id,
                    ':name' => $name,
                    ':dept' => $dept
                ]);
                // echo "<li>✅ Imported: $name ($dept)</li>";
                $count++;
            } catch (PDOException $e) {
                echo "<li style='color:red'>Error: " . $e->getMessage() . "</li>";
            }
        }
    }

    echo "</ul>";
    echo "<hr>";
    echo "<h2 style='color:green'>🎉 Sync Complete!</h2>";
    echo "<p>✅ <strong>$count</strong> Faculty members imported.</p>";
    echo "<p>🚫 <strong>$skipped</strong> Admins excluded (they stay in the Admin table).</p>";

    $mysql->close();

} catch (Exception $e) {
    echo "<h3 style='color:red'>Error: " . $e->getMessage() . "</h3>";
}
?>