<?php
require_once 'session_config.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'auth.php';
require_staff_access(); // Only staff can access this page

// load db creds
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("❌ Failed to load .env file");
}
$host = $env['DB_HOST'];
$dbusername = $env['DB_USER'];
$dbpassword = $env['DB_PASS'];
$dbname = $env['DB_NAME'];

$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);
if ($conn->connect_error) {
    die("❌ DB Connection failed: " . $conn->connect_error);
}

// handle form submission
$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $instruct   = isset($_POST['instruct_id']) ? intval($_POST['instruct_id']) : null;
    $facility   = isset($_POST['facility_id']) ? intval($_POST['facility_id']) : null;
    $room       = isset($_POST['room_id']) ? intval($_POST['room_id']) : null;
    $date       = $_POST['class_date'] ?? '';
    $start      = $_POST['start_time'] ?? '';
    $end        = $_POST['end_time'] ?? '';
    $capacity   = isset($_POST['capacity']) ? intval($_POST['capacity']) : 0;
    $title      = $_POST['title'] ?? '';
    $description= $_POST['description'] ?? '';

    // Call the CreateNewClass stored procedure with validation and error handling
    try {
        $stmt = $conn->prepare("CALL CreateNewClass(?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iiissssss", $instruct, $facility, $room, $date, $start, $end, $capacity, $title, $description);
            if ($stmt->execute()) {
                // Get the result from the procedure
                $result = $stmt->get_result();
                if ($result && $row = $result->fetch_assoc()) {
                    $success = $row['Message'];
                }
            } else {
                $error = "Procedure failed: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error = "Prepare failed: " . $conn->error;
        }
    } catch (mysqli_sql_exception $e) {
        // Catch the SIGNAL from the stored procedure
        $error = $e->getMessage();
    }
}

// fetch drop-down data
$instructors = [];
$facilities  = [];
$rooms       = [];
$currentUserInstructorID = null;
$currentUserFacilityID = null;
$isFacilityManager = false;

// Check if current user is an instructor and get their ID
$userId = $_SESSION['user_id'];
$res = $conn->query("SELECT InstructID FROM Instructors WHERE UserID = $userId");
if ($res && $row = $res->fetch_assoc()) {
    $currentUserInstructorID = $row['InstructID'];
}

// Check if current user is a facility manager and get their facility ID
$res = $conn->query("SELECT FacilityID FROM FacilityManagers WHERE UserID = $userId");
if ($res && $row = $res->fetch_assoc()) {
    $currentUserFacilityID = $row['FacilityID'];
    $isFacilityManager = true;
}

$res = $conn->query("SELECT InstructID, UserID FROM Instructors");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $instructors[] = $r;
    }
}
$res = $conn->query("SELECT FacilityID, Facility_Name FROM Facilities");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $facilities[] = $r;
    }
}
$res = $conn->query("SELECT FacilityRoomID, FacilityID, Room_Name FROM FacilityRooms");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $rooms[] = $r;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create New Class - FitAustin</title>
    <link rel="stylesheet" href="register.css">
    <style>
        .success { color: green; text-align: center; }
        .error { color: red; text-align: center; }
    </style>
</head>
<body>
    <?php include 'nav_header.php'; ?>

  <div class="container">
    <div class="logo"> <a href="home_page.php">FitAustin</a></div>
    <h2>Create Class</h2>

    <?php if ($success): ?>
        <p class="success"><?php echo htmlspecialchars($success); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="create_class.php">
        <label for="instruct">Instructor</label>
        <select id="instruct" name="instruct_id" required <?php echo $currentUserInstructorID !== null ? 'disabled' : ''; ?>>
            <option value="">-- select --</option>
            <?php foreach ($instructors as $ins): ?>
                <option value="<?php echo $ins['InstructID']; ?>" <?php echo ($currentUserInstructorID !== null && $currentUserInstructorID == $ins['InstructID']) ? 'selected' : ''; ?>><?php echo '#'.$ins['InstructID'].' (user '.$ins['UserID'].')'; ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($currentUserInstructorID !== null): ?>
            <input type="hidden" name="instruct_id" value="<?php echo $currentUserInstructorID; ?>">
            <p style="font-size: 0.9em; color: #666; margin-top: 5px;">Your instructor ID is locked in.</p>
        <?php endif; ?>

        <label for="facility">Facility</label>
        <select id="facility" name="facility_id" <?php echo $isFacilityManager ? 'disabled' : 'required'; ?>>
            <option value="">-- select --</option>
            <?php foreach ($facilities as $f): ?>
                <option value="<?php echo $f['FacilityID']; ?>" <?php echo ($isFacilityManager && $currentUserFacilityID == $f['FacilityID']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($f['Facility_Name']); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($isFacilityManager): ?>
            <input type="hidden" name="facility_id" value="<?php echo $currentUserFacilityID; ?>">
            <p style="font-size: 0.9em; color: #666; margin-top: 5px;">Your facility is locked in.</p>
        <?php endif; ?>

        <label for="room">Room</label>
        <select id="room" name="room_id" required>
            <option value="">-- select facility first --</option>
        </select>

        <label for="class_date">Class Date</label>
        <input type="date" id="class_date" name="class_date" required>

        <label for="start_time">Start Time</label>
        <input type="time" id="start_time" name="start_time" required>

        <label for="end_time">End Time</label>
        <input type="time" id="end_time" name="end_time" required>

        <label for="capacity">Capacity</label>
        <input type="number" id="capacity" name="capacity" min="1" required>

        <label for="title">Title</label>
        <input type="text" id="title" name="title" required>

        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3" required></textarea>

        <button type="submit">Create Class</button>
    </form>
  </div>

  <script>
    const facilitySelect = document.getElementById('facility');
    const roomSelect = document.getElementById('room');
    const roomsData = <?php echo json_encode($rooms); ?>;

    function populateRooms(fid) {
        roomSelect.innerHTML = '<option value="">-- select --</option>';
        roomsData.filter(r => r.FacilityID == fid).forEach(r => {
            const opt = document.createElement('option');
            opt.value = r.FacilityRoomID;
            opt.textContent = r.Room_Name + ' (#' + r.FacilityRoomID + ')';
            roomSelect.appendChild(opt);
        });
    }

    facilitySelect.addEventListener('change', () => {
        const fid = facilitySelect.value;
        populateRooms(fid);
    });

    // If facility manager, populate rooms on page load
    <?php if ($isFacilityManager && $currentUserFacilityID !== null): ?>
    document.addEventListener('DOMContentLoaded', () => {
        populateRooms(<?php echo $currentUserFacilityID; ?>);
    });
    <?php endif; ?>
  </script>
</body>
</html>
