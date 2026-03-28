<?php
// add_columns.php
// Run this script ONCE to setup columns and sync Department Admins based on the "First Record" rule.

include 'database.php';

// Check if IS_OFFLINE is defined, otherwise default to false (Online) just in case
if (!defined('IS_OFFLINE')) {
    define('IS_OFFLINE', false); 
}

// Check if we are offline or online to decide table names/columns
$tableName = IS_OFFLINE ? 'Faculty' : 'Staff';
$idCol     = IS_OFFLINE ? 'id' : 'fac_id';      // ID column
$nameCol   = IS_OFFLINE ? 'Name' : 'fac_name';  // Name column
$deptCol   = IS_OFFLINE ? 'Department' : 'dept'; // Department column

echo "<h3>Updating Database Schema & Syncing Admins...</h3>";
echo "Current Environment: " . (IS_OFFLINE ? "Offline (SQLite)" : "Online (MySQL)") . "<br>";
echo "Source Table: <strong>$tableName</strong><br><hr>";

try {
    // ---------------------------------------------------------
    // 1. Ensure 'Password' Column exists in Faculty/Staff
    // ---------------------------------------------------------
    if (!IS_OFFLINE) {
        try {
            $sql = "ALTER TABLE $tableName ADD COLUMN Password VARCHAR(255) DEFAULT 'MIC@2026'";
            $db->exec($sql);
            echo "<span style='color:green'>✅ Added 'Password' column to $tableName.</span><br>";
        } catch (PDOException $e) {
            echo "<span style='color:gray'>ℹ️ 'Password' column already exists in $tableName.</span><br>";
        }
    }

    // ---------------------------------------------------------
    // 2. Ensure 'Department' Column exists in Admin Table
    // ---------------------------------------------------------
    try {
        $colType = IS_OFFLINE ? 'TEXT' : 'VARCHAR(100)';
        $sql = "ALTER TABLE Admin ADD COLUMN Department $colType";
        $db->exec($sql);
        echo "<span style='color:green'>✅ Added 'Department' column to Admin table.</span><br>";
    } catch (PDOException $e) {
        echo "<span style='color:gray'>ℹ️ 'Department' column already exists in Admin table.</span><br>";
    }

    // ---------------------------------------------------------
    // 3. Sync Logic: First Record of Every Dept -> Admin
    // ---------------------------------------------------------
    echo "<h4>Promoting First Faculty of Each Department...</h4>";
    
    // Logic: Select the row with the MINIMUM ID for each unique Department
    $sql = "SELECT * FROM $tableName t1 
            WHERE $idCol = (
                SELECT MIN($idCol) FROM $tableName t2 
                WHERE t2.$deptCol = t1.$deptCol
            )";
            
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $deptAdmins = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($deptAdmins) > 0) {
        foreach ($deptAdmins as $admin) {
            $pName = $admin[$nameCol];
            $pDept = $admin[$deptCol];
            $pPass = $admin['Password'] ?? 'MIC@2026';

            // Check if this admin already exists in the Admin table to avoid duplicates
            // We check by Name + Department
            $checkSql = "SELECT count(*) FROM Admin WHERE Name = :name AND Department = :dept";
            $checkStmt = $db->prepare($checkSql);
            $checkStmt->execute([':name' => $pName, ':dept' => $pDept]);
            
            if ($checkStmt->fetchColumn() == 0) {
                // Insert into Admin table
                $insertSql = "INSERT INTO Admin (Name, Password, Department) VALUES (:name, :pass, :dept)";
                $insertStmt = $db->prepare($insertSql);
                $insertStmt->execute([
                    ':name' => $pName,
                    ':pass' => $pPass,
                    ':dept' => $pDept
                ]);
                echo "<span style='color:green'>➕ <strong>$pName</strong> (ID: " . $admin[$idCol] . ") is the first record for <strong>$pDept</strong>. Promoted to Admin.</span><br>";
            } else {
                echo "<span style='color:gray'>• <strong>$pName</strong> is already the Admin for <strong>$pDept</strong>.</span><br>";
            }
        }
    } else {
        echo "<span style='color:orange'>⚠️ No faculty records found to process.</span><br>";
    }

    echo "<hr><p><strong>Sync Complete!</strong> The first member of each department can now log in as an Admin.</p>";

} catch (PDOException $e) {
    echo "<h3 style='color:red'>Critical Error:</h3> " . $e->getMessage();
}
?>