<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Get POST data
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

// 1. Basic presence check
if (!$email || !$password) {
    $error_message = "❌ Email and password are required.";
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error_message = "❌ Please enter a valid email address.";
} else {
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        $error_message = "❌ Failed to load .env file";
    } else {
        $host = $env['DB_HOST'];
        $dbusername = $env['DB_USER'];
        $dbpassword = $env['DB_PASS'];
        $dbname = $env['DB_NAME'];

        // Connect to the database
        $conn = new mysqli($host, $dbusername, $dbpassword, $dbname);

        if ($conn->connect_error) {
            $error_message = "❌ DB Connection failed: " . $conn->connect_error;
        } else {
            // Prepare SELECT query
            $stmt = $conn->prepare("SELECT UserID, Email, User_Password FROM Users WHERE Email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                // Check if account is active
                if ($user['Status'] === 'deactivated') {
                    $error_message = "❌ Your account has been deactivated. Please contact support.";
                // Verify password hash
                } elseif (password_verify($password, $user['User_Password'])) {
                    $_SESSION['user_id'] = $user['UserID'];
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['UserID'];    // primary place to store user id
                    $_SESSION['email'] = $user['Email'];

                    // Login successful, session set, continue to show logged in page
                } else {
                    $error_message = "❌ Invalid password";
                }
            } else {
                $error_message = "❌ No user found with that email";
            }

            $stmt->close();
            $conn->close();
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login | FusionFitness</title>
  <link rel="stylesheet" href="login.css">
</head>
<body>

  <div class="container">
    <div class="logo"> <a href="home_page.html">FitAustin</a></div>
    <h2>Login</h2>

    <?php if (isset($error_message)): ?>
      <p style="color: red; font-size: 14px;"><?php echo htmlspecialchars($error_message); ?></p>
    <?php endif; ?>

    <?php if (isset($_SESSION['user_id'])): ?>
      <?php header("Location: profile_dual.php"); ?>
      <p>Welcome back, <?php echo htmlspecialchars($_SESSION['email']); ?>! You are logged in.</p>
      <a href="profile_dual.php">Go to your profile</a>
      <br><br>
      <a href="logout.php">Logout</a>
    <?php else: ?>
      <form id="loginForm" action="login.php" method="POST">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required>

        <label for="password">Password</label>
        <div class="password-container">
          <input type="password" id="password" name="password" required>
          <button type="button" id="togglePassword">👁️</button>
        </div>

        <p id="error" style="color: red; font-size: 14px;"></p>

        <button type="submit">Login</button>
      </form>

      <div class="link">
        Don’t have an account?    
        <a href="registration.php">Register here</a>
      </div>
    <?php endif; ?>
  </div>

  <script src="login.js"></script>
</body>
</html>
