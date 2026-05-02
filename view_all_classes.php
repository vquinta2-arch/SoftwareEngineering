<?php
require_once 'session_config.php';
include 'auth.php';
require_user_ids(); 

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

$sql = "SELECT c.*, f.Facility_Name, fr.Room_Name, 
               CONCAT(u.First_Name, ' ', u.Last_Name) AS Instructor_Name 
        FROM Classes c
        LEFT JOIN Facilities f ON c.FacilityID = f.FacilityID
        LEFT JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
        LEFT JOIN Instructors i ON c.InstructID = i.InstructID
        LEFT JOIN Users u ON i.UserID = u.UserID
        ORDER BY c.Class_Date DESC, c.Class_Start_Time DESC";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View All Classes</title>
    <link rel="stylesheet" href="view_all_reservations.css">
</head>
<body>

    <div class="gradient-bg"></div>

    <header>
        <a href="home_page.php" class="logo">Portal</a>
        <nav>
            <a href="home_page.php" class="back-btn">Back to Home</a>
        </nav>
    </header>

    <div class="container">
        <h1>Class Directory</h1>

        <input type="text" id="classSearch" class="search-box" placeholder="Search by class, instructor, or location..." onkeyup="filterTable()">

        <div class="table-container">
            <table id="classesTable">
                <thead>
                    <tr>
                        <th>Class Details</th>
                        <th>Instructor</th>
                        <th>Location</th>
                        <th>Schedule</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <strong style="color: #60a5fa; display: block;">#<?php echo $row['ClassID']; ?></strong>
                                <?php echo htmlspecialchars($row['Title']); ?>
                            </td>
                            <td><?php echo htmlspecialchars($row['Instructor_Name'] ?? 'Unassigned'); ?></td>
                            <td>
                                <span style="color: #60a5fa; font-weight: bold;">#<?php echo $row['FacilityID']; ?></span> 
                                <?php echo htmlspecialchars($row['Facility_Name']); ?>
                                <div style="font-size: 12px; opacity: 0.6;"><?php echo htmlspecialchars($row['Room_Name']); ?></div>
                            </td>
                            <td>
                                <?php echo date('M j, Y', strtotime($row['Class_Date'])); ?>
                                <div style="font-size: 12px; opacity: 0.6;"><?php echo date('g:i A', strtotime($row['Class_Start_Time'])); ?></div>
                            </td>
                            <td>
                                <span style="
                                    padding: 4px 12px; 
                                    border-radius: 50px; 
                                    font-size: 11px; 
                                    font-weight: bold; 
                                    text-transform: uppercase;
                                    background: <?php echo ($row['Status'] === 'active') ? 'rgba(34, 197, 94, 0.2)' : 'rgba(239, 68, 68, 0.2)'; ?>;
                                    color: <?php echo ($row['Status'] === 'active') ? '#4ade80' : '#fca5a5'; ?>;
                                    border: 1px solid <?php echo ($row['Status'] === 'active') ? 'rgba(34, 197, 94, 0.5)' : 'rgba(239, 68, 68, 0.5)'; ?>;
                                ">
                                    <?php echo htmlspecialchars($row['Status']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        function filterTable() {
            let input = document.getElementById("classSearch").value.toUpperCase();
            let tr = document.getElementById("classesTable").getElementsByTagName("tr");
            for (let i = 1; i < tr.length; i++) {
                let text = tr[i].textContent || tr[i].innerText;
                tr[i].style.display = text.toUpperCase().includes(input) ? "" : "none";
            }
        }
    </script>
</body>
</html>
