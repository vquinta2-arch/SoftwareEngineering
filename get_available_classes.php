<?php
header('Content-Type: application/json');
session_start();

// Load .env
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    echo json_encode(['error' => 'Failed to load environment']);
    exit;
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

$user_id  = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$facility = isset($_GET['facility']) ? trim($_GET['facility']) : '';
$search   = isset($_GET['search'])   ? trim($_GET['search'])   : '';

// ── MODE 1: ?month=YYYY-MM → dates that have classes (used to mark calendar dots) ──
if (isset($_GET['month'])) {
    $month = $_GET['month'];

    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo json_encode(['success' => false, 'message' => 'Invalid month format']);
        exit;
    }

    $yearMonth = $month . '-%';
    $facilityClause = '';
    $params = [$yearMonth];
    $types  = 's';

    if ($facility !== '') {
        $facilityClause = 'AND f.Facility_Name = ?';
        $params[] = $facility;
        $types   .= 's';
    }

    $sql = "
        SELECT DISTINCT DATE_FORMAT(c.Class_Date, '%Y-%m-%d') AS class_date
        FROM Classes c
        LEFT JOIN Facilities f ON c.FacilityID = f.FacilityID
        WHERE c.Class_Date LIKE ?
          AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
          $facilityClause
        ORDER BY c.Class_Date ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $dates = [];
    while ($row = $result->fetch_assoc()) {
        $dates[] = $row['class_date'];
    }

    $stmt->close();
    $conn->close();
    echo json_encode(['success' => true, 'dates' => $dates]);
    exit;
}

// ── MODE 2: ?date=YYYY-MM-DD → full class details for that day ──
if (isset($_GET['date'])) {
    $date = $_GET['date'];

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format']);
        exit;
    }

    $facilityClause = '';
    $searchClause   = '';
    $params = [$user_id, $date];
    $types  = 'is';

    if ($facility !== '') {
        $facilityClause = 'AND f.Facility_Name = ?';
        $params[] = $facility;
        $types   .= 's';
    }

    if ($search !== '') {
        $searchClause = 'AND (c.Title LIKE ? OR c.Description LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types   .= 'ss';
    }

    // Column is `Capacity` per DB_Setup.sql — update to Max_Capacity if your
    // live Classes table differs from the schema file.
    $sql = "
        SELECT
            c.ClassID                                        AS class_id,
            c.Title                                          AS title,
            c.Description                                    AS description,
            DATE_FORMAT(c.Class_Date, '%Y-%m-%d')            AS class_date,
            TIME_FORMAT(c.Class_Start_Time, '%H:%i')         AS start_time,
            TIME_FORMAT(c.Class_End_Time,   '%H:%i')         AS end_time,
            c.Capacity                                       AS capacity,
            f.Facility_Name                                  AS facility_name,
            fr.Room_Name                                     AS room_name,
            CONCAT(u.First_Name, ' ', u.Last_Name)           AS instructor_name,
            COUNT(DISTINCT r.UserID)                         AS enrolled,
            MAX(CASE WHEN r.UserID = ? THEN 1 ELSE 0 END)   AS user_booked
        FROM Classes c
        LEFT JOIN Facilities f     ON c.FacilityID     = f.FacilityID
        LEFT JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
        LEFT JOIN Instructors i    ON c.InstructID     = i.InstructID
        LEFT JOIN Users u          ON i.UserID         = u.UserID
        LEFT JOIN Reservations r   ON c.ClassID        = r.ClassID
        WHERE c.Class_Date = ?
          $facilityClause
          $searchClause
        GROUP BY
            c.ClassID, c.Title, c.Description,
            c.Class_Date, c.Class_Start_Time, c.Class_End_Time,
            c.Capacity, f.Facility_Name, fr.Room_Name, instructor_name
        ORDER BY c.Class_Start_Time ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $classes = [];
    while ($row = $result->fetch_assoc()) {
        $row['capacity']    = (int) $row['capacity'];
        $row['enrolled']    = (int) $row['enrolled'];
        $row['user_booked'] = (int) $row['user_booked'];
        $row['class_id']    = (int) $row['class_id'];
        $classes[] = $row;
    }

    $stmt->close();
    $conn->close();
    echo json_encode(['success' => true, 'classes' => $classes]);
    exit;
}

$conn->close();
echo json_encode(['success' => false, 'message' => 'Missing required parameter: date or month']);
