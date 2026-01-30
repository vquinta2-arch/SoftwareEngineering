<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load database credentials from .env
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    die("❌ Failed to load .env file");
}

$host = $env['DB_HOST'];
$dbusername = $env['DB_USER'];
$dbpassword = $env['DB_PASS'];
$dbname = $env['DB_NAME'];

// Connect to the database
$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);

if ($conn->connect_error) {
    die("❌ DB Connection failed: " . $conn->connect_error);
}

// Prepare SELECT query
$stmt = $conn->prepare("SELECT * FROM Reservations");
$stmt->execute();

// Get results
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "No reservations found.";
} else {
    echo "<h2>Reservations</h2>";
    echo "<table border='1' cellpadding='8'>";
    echo "<tr>";

    // Print table headers dynamically
    while ($field = $result->fetch_field()) {
        echo "<th>{$field->name}</th>";
    }
    echo "</tr>";

    // Print rows
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        foreach ($row as $value) {
            echo "<td>" . htmlspecialchars($value) . "</td>";
        }
        echo "</tr>";
    }

    echo "</table>";
}

// Cleanup
$stmt->close();
$conn->close();
?>
