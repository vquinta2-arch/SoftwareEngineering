<?php
require_once 'session_config.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = isset($_POST['first_name']) ? trim($_POST['first_name']) : '';
    $lastName = isset($_POST['last_name']) ? trim($_POST['last_name']) : '';
    $dob = isset($_POST['dob']) ? trim($_POST['dob']) : '';
    $phone = isset($_POST['phone_number']) ? trim($_POST['phone_number']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? trim($_POST['password']) : '';
    $confirmPassword = isset($_POST['confirm_password']) ? trim($_POST['confirm_password']) : '';

    if (!$firstName || !$lastName || !$email || !$password) {
        $error_message = "❌ First name, last name, email, and password are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "❌ Please enter a valid email address.";
    } elseif ($password !== $confirmPassword) {
        $error_message = "❌ Password and confirm password do not match.";
    } else {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
        if (!$env) {
            $error_message = "❌ Failed to load .env file";
        } else {
            $host = $env['DB_HOST'];
            $dbusername = $env['DB_USER'];
            $dbpassword = $env['DB_PASS'];
            $dbname = $env['DB_NAME'];

            $conn = new mysqli($host, $dbusername, $dbpassword, $dbname);
            if ($conn->connect_error) {
                $error_message = "❌ DB Connection failed: " . $conn->connect_error;
            } else {
                $checkStmt = $conn->prepare("SELECT UserID FROM Users WHERE Email = ?");
                $checkStmt->bind_param("s", $email);
                $checkStmt->execute();
                $checkStmt->store_result();

                if ($checkStmt->num_rows > 0) {
                    $error_message = "❌ An account with that email already exists.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO Users (First_Name, Last_Name, Date_of_Birth, Phone_Number, Email, User_Password) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param(
                        "ssssss",
                        $firstName,
                        $lastName,
                        $dob,
                        $phone,
                        $email,
                        $hashedPassword
                    );

                    if ($stmt->execute()) {
                        $_SESSION['user_id'] = (int)$stmt->insert_id;
                        $_SESSION['email'] = $email;
                        $success_message = "✅ Registration successful. You are now logged in.";
                    } else {
                        $error_message = "❌ Registration failed: " . $stmt->error;
                    }

                    $stmt->close();
                }

                $checkStmt->close();
                $conn->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Registration Form</title>
  <link rel="stylesheet" href="register.css">
</head>
<body data-celebrate-signup="<?php echo !empty($success_message) ? 'true' : 'false'; ?>">

  <div class="container">
    <div class="logo"> <a href="home_page.php">FitAustin</a></div>
    <h2>Register</h2>

    <?php if (!empty($error_message)): ?>
      <p style="color: red; font-size: 14px;"><?php echo htmlspecialchars($error_message); ?></p>
    <?php endif; ?>

    <?php if (!empty($success_message) || isset($_SESSION['user_id'])): ?>
      <div id="signupSuccessPanel" class="success-panel">
        <p style="color: green; font-size: 14px;">
          <?php echo htmlspecialchars($success_message ?: '✅ You are already logged in.'); ?>
        </p>
        <p class="success-subtitle">Fresh account, fresh momentum. Head to your dashboard and set your first monthly goal.</p>
        <a href="profile_dual.php">Go to your profile</a><br>
        <a href="logout.php">Logout</a>
      </div>
    <?php else: ?>
      <form id="registerForm" action="registration.php" method="POST"> 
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
      <a href="login.php">Log In here</a>
    </div>
  <?php endif; ?>
  </div>

  <script src="register.js"></script>

</body>
</html>
