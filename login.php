<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Get POST data
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

// 1. Basic presence check
if (!$email || !$password) {
    die("❌ Email and password are required.");
}

// 2. Server-side Email Verification
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("❌ Please enter a valid email address.");
}

// Note: Password complexity checks belong in registration, not login.

// Load database credentials
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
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
$stmt = $conn->prepare("SELECT UserID, Email, User_Password FROM Users WHERE Email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // Verify password hash
    if (password_verify($password, $user['User_Password'])) {
        $_SESSION['user_id'] = $user['UserID'];
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['UserID'];    // primary place to store user id
        $_SESSION['email'] = $user['Email'];

        // Redirect to profile page after successful login
        header("Location: profile_dual.php");
        exit();
    } else {
        echo "❌ Invalid password";
    }
} else {
    echo "❌ No user found with that email";
}

$stmt->close();
$conn->close();
?>
