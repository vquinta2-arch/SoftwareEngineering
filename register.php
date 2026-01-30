<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// 1️⃣ Get POST data from the registration form
$firstName = filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_STRING);
$lastName = filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_STRING);
$dob = filter_input(INPUT_POST, 'dob', FILTER_SANITIZE_STRING); // format: YYYY-MM-DD
$phone = filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_STRING);
$email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
$password = filter_input(INPUT_POST, 'password');

if (!$firstName || !$lastName || !$email || !$password) {
    die("❌ First name, last name, email, and password are required.");
}

// 2️⃣ Hash the password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// 3️⃣ Load database credentials from .env
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    die("❌ Failed to load .env file");
}

$host = $env['DB_HOST'];
$dbusername = $env['DB_USER'];
$dbpassword = $env['DB_PASS'];
$dbname = $env['DB_NAME'];

// 4️⃣ Connect to the database
$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);

if ($conn->connect_error) {
    die("❌ DB Connection failed: " . $conn->connect_error);
}

// 5️⃣ Prepare the INSERT query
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

// 6️⃣ Execute and check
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
}

// 7️⃣ Close statement and connection
$stmt->close();
$conn->close();
?>
