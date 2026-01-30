<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Get POST data from the login form
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

if (!$email || !$password) {
    die("❌ Email and password are required.");
}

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

// Prepare SELECT query to get the user by email
$stmt = $conn->prepare("SELECT UserID, Email, User_Password FROM Users WHERE Email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

// Check if a user with that email exists
if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // 6️⃣ Verify the password against the hash stored in the database
    if (password_verify($password, $user['User_Password'])) {
        // Password matches — login successful
        $_SESSION['user_id'] = $user['UserID'];
        $_SESSION['email'] = $user['Email'];

        echo "✅ Successfully logged in";
        // Optional: redirect to dashboard
        header("Location: inventory_page.html");
        exit();
    } else {
        // Password does not match
        echo "❌ Invalid password";
    }
} else {
    // No user found with that email
    echo "❌ No user found with that email";
}

// Close statement and database connection
$stmt->close();
$conn->close();
?>
