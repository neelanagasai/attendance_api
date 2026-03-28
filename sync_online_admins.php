<?php
// sync_online_admins.php
// Bridges Online MySQL and Local SQLite to import Department Heads as Admins locally.

// --------------------------------------------------------------------------
// 1. CONFIGURATION
// --------------------------------------------------------------------------
$local_db_file = __DIR__ . '/database.sqlite';

// MySQL Credentials (Taken from your database.php)
$online_host = 'mentor.mictech.edu.in'; 
$online_db   = 'Mentormic_mentor';   
$online_user = 'mentormic_user';    
$online_pass = 'Mentor_user@123';  

header('Content-Type: application/json; charset=utf-8');
// ...existing code...

try {
    // ----------------------------------------------------------------------
    // 2. CONNECT TO BOTH DATABASES
    // ----------------------------------------------------------------------
    
    // Connect to Online MySQL (Source)
    // ...existing code...
    $mysql = new PDO("mysql:host=$online_host;dbname=$online_db;charset=utf8", $online_user, $online_pass);
    $mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // ...existing code...

    // Connect to Local SQLite (Destination)
    // ...existing code...
    $sqlite = new PDO("sqlite:" . $local_db_file);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // ...existing code...

    // ----------------------------------------------------------------------
    // 3. FETCH DATA FROM ONLINE MySQL
    // ----------------------------------------------------------------------
    // ...existing code...

    // Logic: Select the row with the MINIMUM 'fac_id' for each unique 'dept'
    // Note: We map MySQL columns (fac_name, dept) to your variables
    $sql = "SELECT * FROM Staff t1 
            WHERE fac_id = (
                SELECT MIN(fac_id) FROM Staff t2 
                WHERE t2.dept = t1.dept
            )";
            
    $stmt = $mysql->prepare($sql);
    $stmt->execute();
    $onlineAdmins = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [
        'status' => 'success',
        'onlineAdminsCount' => count($onlineAdmins),
        'onlineAdmins' => $onlineAdmins
    ];

    // ...existing code...
    $count = 0;
    
    // Prepare SQLite Insert Statement
    $insertSql = "INSERT INTO Admin (Name, Password, Department) VALUES (:name, :pass, :dept)";
    $insertStmt = $sqlite->prepare($insertSql);

    // Prepare SQLite Check Statement (to prevent duplicates)
    $checkSql = "SELECT count(*) FROM Admin WHERE Name = :name AND Department = :dept";
    $checkStmt = $sqlite->prepare($checkSql);

    foreach ($onlineAdmins as $admin) {
        // Map MySQL columns to SQLite Columns
        $pName = $admin['fac_name']; // Online column: fac_name
        $pDept = $admin['dept'];     // Online column: dept
        
        // Use the online password if it exists (and you added that column online), 
        // otherwise default to your standard dev password.
        $pPass = isset($admin['Password']) ? $admin['Password'] : 'MIC@2026';

        // Check if this admin already exists locally
        $checkStmt->execute([':name' => $pName, ':dept' => $pDept]);
        
        if ($checkStmt->fetchColumn() == 0) {
            // Insert into Local SQLite
            $insertStmt->execute([
                ':name' => $pName,
                ':pass' => $pPass,
                ':dept' => $pDept
            ]);
            echo "<li>✅ <strong>IMPORTED:</strong> $pName ($pDept)</li>";
            $count++;
        } else {
            echo "<li>ℹ️ <strong>SKIPPED:</strong> $pName ($pDept) - Already exists locally.</li>";
        }
    }

    $result['importedCount'] = $count;

    echo json_encode($result);
} catch (PDOException $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database Error: ' . $e->getMessage()
    ]);
}
?>