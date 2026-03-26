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

// Hash the User password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// Load database credentials from .env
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

// Prepare the INSERT query
$stmt = $conn->prepare("
    INSERT INTO Users 
    (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password)
    VALUES (?, ?, ?, ?, ?, ?)
");

// Check if email already exists before insert
$checkStmt = $conn->prepare("SELECT UserID FROM Users WHERE Email = ?");
$checkStmt->bind_param("s", $email);
$checkStmt->execute();
$checkStmt->store_result();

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
    // Optional: automatically log in the user
    $_SESSION['user_id'] = $stmt->insert_id;
    $_SESSION['email'] = $email;
    header("Location: profile_dual.php");
    exit();
} else {
    // Duplicate email or other error
    die("Registration failed: " . $stmt->error);
}

// Close statement and connection, cleanup
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Registration Form</title>
  <link rel="stylesheet" href="register.css">
</head>
<body>

  <div class="container">
    <div class="logo"> <a href="home_page.html">FitAustin</a></div>
    <h2>Register</h2>

    <form id="registerForm" action="register.php" method="POST">
      <label for="firstName">First Name</label>
      <input type="text" id="firstName" name="first_name" 
             pattern="[a-zA-Z\s\-]+" 
             title="Only letters, spaces, and hyphens are allowed." 
             required>

      <label for="lastName">Last Name</label>
      <input type="text" id="lastName" name="last_name" 
             pattern="[a-zA-Z\s\-]+" 
             title="Only letters, spaces, and hyphens are allowed." 
             required>

      <label for="email">Email</label>
      <input type="email" id="email" name="email" required>

      <label for="phone">Phone Number</label>
      <input type="tel" id="phone" name="phone_number" pattern="[0-9+\-() ]{7,20}" placeholder="+1234567890" required>

      <label for="dob">Date of Birth</label>
      <input type="date" id="dob" name="dob" required>

      <label for="password">Password</label>
      <div class="password-container">
        <input type="password" id="password" name="password" required>
        <button type="button" id="togglePassword">👁️</button>
      </div>

      <label for="confirm_password">Confirm Password</label>
      <div class="password-container">
        <input type="password" id="confirm_password" name="confirm_password" required>
        <button type="button" id="toggleConfirmPassword">👁️</button>
      </div>

      <p id="error" style="color: red; font-size: 14px;"></p>

      <button type="submit">Register</button>
    </form>
    <div class="link">
      Have an account?    
0      <a href="login.php">Log In here</a>
    </div>
  </div>

  <script src="register.js"></script>

</body>
</html>
