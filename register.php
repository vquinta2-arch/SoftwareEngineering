<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Get POST data from the registration form
$firstName = isset($_POST['first_name']) ? trim($_POST['first_name']) : '';
$lastName = isset($_POST['last_name']) ? trim($_POST['last_name']) : '';
$dob = isset($_POST['dob']) ? trim($_POST['dob']) : ''; // format: YYYY-MM-DD
$phone = isset($_POST['phone_number']) ? trim($_POST['phone_number']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

// First check for the First name, last name, email and password fields
if (!$firstName || !$lastName || !$email || !$password) {
    die("❌ First name, last name, email, and password are required.");
}

// Check for the email validation, make sure it contains the right structure
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("❌ Please enter a valid email address");
}

// Check for the password strength
$passwordPattern = '/^(?=.*\d)(?=.*[^a-zA-Z0-9]).{8,}$/';

if (!preg_match($passwordPattern, $password)) {
    die("❌ Password must be atleast 8 characters and contain atleast one number and one special character");
}

// Hash the User password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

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

// Prepare the INSERT query
$stmt = $conn->prepare("
    INSERT INTO Users 
    (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password)
    VALUES (?, ?, ?, ?, ?, ?)
");

// Check if email already exists
$checkStmt = $conn->prepare("SELECT UserID FROM Users WHERE Email = ?");
$checkStmt->bind_param("s", $email);
$checkStmt->execute();
$chechStmt->store_result();

if ($checkStmt->num_rows > 0){
    die("❌ An account with that email already exists");
}
$checkStmt->close();

// Insert user
$stmt = $conn->prepare("
    INSERT INTO Users 
    (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password)
    VALUES (?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "ssssss",
    $firstName,
    $lastName,
    $dob,
    $phone,
    $email,
    $hashedPassword
);

// Execute and check
if ($stmt->execute()) {
    echo "✅ User registered successfully!";
    // Optional: automatically log in the user
    $_SESSION['user_id'] = $stmt->insert_id;
    $_SESSION['email'] = $email;
    header("Location: inventory_page.html");
    exit();
} else {
    // Duplicate email or other error
    echo "❌ Registration failed: " . $stmt->error;
    header("Location: registration.html");
    exit();
}

// Close statement and connection, cleanup
$stmt->close();
$conn->close();
?>
