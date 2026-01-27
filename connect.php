<!-- PHP file that connects to the database.
 In order to connect, need to use the fields of the registering form (html form)
 and establish a connection with the database using the root username and a password to be defined. -->

<?php
# Two fields for the registration/login form, still have to work together with front end field selection for the registration form.
$email = filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL);
$password = filter_input(INPUT_POST, 'Password');

$host = 'localhost'; # Keep as localhost
$dbusername = 'root'; # Username should be root.
$dbpassword = ''; # Password as root to access the database.
$dbname = 'FusionFitness'; # Name of the database, has to be the exact same as the database name.

$conn = new mysqli($host, $dbusername, $dbpassword, $dbname); # MySQL connection.

if ($conn->connect_error) {
    die('Connect error (' . $conn->connect_errno . ') ' . $conn->connect_error);
} else {

    // Password is hashed for security.
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Prepare SQL.
    $stmt = $conn->prepare(
        "INSERT INTO Users (Email, Password) VALUES (?, ?)"
    );

    $stmt->bind_param("ss", $email, $hashedPassword);

    if ($stmt->execute()) {
        echo "New user registered successfully";
    } else {
        echo "Error: " . $stmt->error;
    }

    $stmt->close();
    $conn->close();
}
?>
