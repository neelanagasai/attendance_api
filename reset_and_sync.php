<?php
// reset_and_sync.php
// 1. CLEARS the Admin table (Removes Sarah Smith, etc.)
// 2. DOWNLOADS real Department Heads from Online

// --- CONFIGURATION ---
$local_db_file = __DIR__ . '/database.sqlite';
$servername = "mentor.mictech.edu.in"; 
$username   = "mentormic_user";
$password   = "Mentor_user@123"; 
$dbname     = "mentormic_mentor";

echo "<h2>🚀 Starting Fresh Database Sync...</h2>";

try {
    // 1. Connect to Local SQLite
    $sqlite = new PDO("sqlite:" . $local_db_file);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 2. WIPE EXISTING DATA (Get rid of dummy users)
    $sqlite->exec("DELETE FROM Admin");
    // Reset the ID counter to 1
    $sqlite->exec("DELETE FROM sqlite_sequence WHERE name='Admin'");
    
    echo "<span style='color:orange'>🗑️ Cleared all old/fake data from Admin table.</span><br>";

    // 3. Connect to Online MySQL
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($servername, $username, $password, $dbname);
    echo "<span style='color:green'>✅ Connected to Online Server.</span><br><hr>";

    // 4. Fetch All Staff
    $sql = "SELECT fac_name, dept FROM staff"; 
    $result = $conn->query($sql);

    echo "<h3>Importing Real Data:</h3><ul>";

    $found_depts = [];
    $count = 0;

    // Prepare Insert Statement
    $insertStmt = $sqlite->prepare("INSERT INTO Admin (Name, Password, Department) VALUES (:name, 'MIC@2026', :dept)");

    while($row = $result->fetch_assoc()) {
        $name = $row['fac_name'];
        $dept = $row['dept'];

        // Only take the FIRST person from each department
        if (!in_array($dept, $found_depts)) {
            $found_depts[] = $dept; 
            
            // Insert into SQLite
            $insertStmt->execute([':name' => $name, ':dept' => $dept]);
            
            echo "<li>✅ <strong>$dept Admin:</strong> $name</li>";
            $count++;
        }
    }
    echo "</ul>";
    echo "<hr><h2 style='color:green'>🎉 Sync Complete! Imported $count Admins.</h2>";

} catch (Exception $e) {
    echo "<h3 style='color:red'>Error: " . $e->getMessage() . "</h3>";
}
?>