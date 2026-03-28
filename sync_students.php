<?php
// sync_students.php
// Syncs Students from Online MySQL to Local SQLite Student Table

header("Access-Control-Allow-Origin: *");
// Removed the application/json header since we are outputting HTML for the browser to render properly
// header('Content-Type: application/json; charset=utf-8'); 

error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. CREDENTIALS (Matching your reference script)
$online_host = 'mentor.mictech.edu.in';
$online_db   = 'mentormic_mentor';
$online_user = 'mentormic_user';
$online_pass = 'Mentor_user@123';

$local_db_file = __DIR__ . '/database.sqlite';

try {
    // --- CONNECT LOCAL (SQLite) ---
    $sqlite = new PDO("sqlite:" . $local_db_file);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // --- CONNECT ONLINE (MySQL) ---
    $mysql = new mysqli($online_host, $online_user, $online_pass, $online_db);
    if ($mysql->connect_error) {
        echo "<h3 style='color:red'>Online Connection Failed: " . $mysql->connect_error . "</h3>";
        exit();
    }

    // ---------------------------------------------------------
    // A. FETCH ONLINE STUDENTS FIRST
    // ---------------------------------------------------------
    // Fetch data before deleting to ensure we don't accidentally wipe the local DB
    $fetchQuery = "
        SELECT 
            b.student_name AS Name, 
            s.rollno AS RollNo, 
            s.dept AS Department, 
            s.yr AS Year, 
            s.sec AS Section
        FROM students s
        JOIN biodata b ON s.rollno = b.regd_no
    ";
    
    $result = $mysql->query($fetchQuery);

    echo "<h3>Importing Students...</h3><ul>";

    $count = 0;

    if ($result && $result->num_rows > 0) {
        
        // ---------------------------------------------------------
        // B. DELETE OLD DATA & RESYNC
        // ---------------------------------------------------------
        // Delete existing data only because we know we have new data to sync
        $sqlite->exec("DELETE FROM Student");
        
        // Reset the auto-increment counter so new IDs start at 1 again
        $sqlite->exec("DELETE FROM sqlite_sequence WHERE name='Student'");

        // Ensure table exists with the correct schema
        $sqlite->exec("CREATE TABLE IF NOT EXISTS Student (
            id INTEGER PRIMARY KEY AUTOINCREMENT, 
            Name TEXT,
            RollNo TEXT,
            Department TEXT,
            Year TEXT,
            Section TEXT
        )");

        $insertStmt = $sqlite->prepare("INSERT INTO Student (Name, RollNo, Department, Year, Section) VALUES (:Name, :RollNo, :Department, :Year, :Section)");
        
        // Use a transaction for much faster SQLite bulk inserts
        $sqlite->beginTransaction();
        
        try {
            while ($row = $result->fetch_assoc()) {
                $insertStmt->execute([
                    ':Name'       => $row['Name'],
                    ':RollNo'     => $row['RollNo'],
                    ':Department' => $row['Department'],
                    ':Year'       => $row['Year'],
                    ':Section'    => $row['Section']
                ]);
                $count++;
            }
            // Commit all inserts at once
            $sqlite->commit();
            
        } catch (PDOException $e) {
            // Rollback if an error occurs during the insertion loop
            $sqlite->rollBack();
            echo "<li style='color:red'>Error inserting records: " . $e->getMessage() . "</li>";
        }
        
    } else {
        if (!$result) {
            echo "<li style='color:red'>Query Failed: " . $mysql->error . "</li>";
        } else {
            echo "<li style='color:orange'>No students found on the remote server.</li>";
        }
    }

    echo "</ul>";
    echo "<hr>";
    echo "<h2 style='color:green'>🎉 Sync Complete!</h2>";
    echo "<p>✅ <strong>$count</strong> Students successfully imported into the local database.</p>";

    $mysql->close();

} catch (Exception $e) {
    echo "<h3 style='color:red'>Error: " . $e->getMessage() . "</h3>";
}
?>