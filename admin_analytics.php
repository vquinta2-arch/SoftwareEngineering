<?php
require_once 'session_config.php'; // This replaces your old session_start()

include 'auth.php';
require_user_ids();

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) die('Failed to load .env');

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) die('DB Connection failed: ' . $conn->connect_error);

// ─── Helpers ─────────────────────────────────────────────────────────────────
function q(mysqli $conn, string $sql): int {
    $r = $conn->query($sql);
    if (!$r) return 0;
    $row = $r->fetch_assoc();
    return (int)($row['cnt'] ?? 0);
}

function qf(mysqli $conn, string $sql): ?float {
    $r = $conn->query($sql);
    if (!$r) return null;
    $row = $r->fetch_assoc();
    $val = $row['val'] ?? null;
    return $val !== null ? round((float)$val, 1) : null;
}

// ─── All-time metrics ────────────────────────────────────────────────────────
$allTimeUsers        = q($conn, "SELECT COUNT(*) AS cnt FROM Users");
$allTimeReservations = q($conn, "SELECT COUNT(*) AS cnt FROM Reservations");

// ─── This-month filter helpers (calendar month, not rolling 30 days) ─────────
//     Monthly context comes from the class date since Reservations has no
//     created_at column.
$thisMonthClause = "MONTH(c.Class_Date) = MONTH(CURDATE())
                    AND YEAR(c.Class_Date)  = YEAR(CURDATE())";

$reservationsThisMonth = q($conn,
    "SELECT COUNT(*) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
    -- Count active monthly reservations only; canceled rows are tracked separately.
    WHERE  r.Status = 'active'
    AND    $thisMonthClause");

$uniqueUsersThisMonth = q($conn,
    "SELECT COUNT(DISTINCT r.UserID) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
     WHERE  r.Status = 'active'
     AND    $thisMonthClause");

// ─── Top 3 requested items this month (equipment tied to classes) ────────────
$topItems = [];
$r = $conn->query(
    "SELECT e.Equipment_Name AS name, COUNT(*) AS cnt
     FROM   Equipment_Reservations er
     JOIN   Equipment e  ON er.EquipmentID = e.EquipmentID
     JOIN   Classes   c  ON er.ClassID     = c.ClassID
     WHERE  $thisMonthClause
     GROUP  BY e.EquipmentID, e.Equipment_Name
     ORDER  BY cnt DESC
     LIMIT  3"
);
if ($r) while ($row = $r->fetch_assoc()) $topItems[] = $row;

// Fallback: if no equipment-reservation data exists yet, show top classes by booking volume
if (empty($topItems)) {
    $r = $conn->query(
        "SELECT c.Title AS name, COUNT(r.UserID) AS cnt
         FROM   Reservations r
         JOIN   Classes c ON r.ClassID = c.ClassID
         WHERE  r.Status = 'active'
         AND    $thisMonthClause
         GROUP  BY c.ClassID, c.Title
         ORDER  BY cnt DESC
         LIMIT  3"
    );
    if ($r) while ($row = $r->fetch_assoc()) $topItems[] = $row;
}

// ─── Top 3 staff (by reservations on their classes this month) ───────────────
$topStaff = [];
$r = $conn->query(
    "SELECT CONCAT(u.First_Name, ' ', u.Last_Name) AS name,
            COUNT(r.UserID) AS cnt
     FROM   Reservations r
     JOIN   Classes     c ON r.ClassID     = c.ClassID
     JOIN   Instructors i ON c.InstructID  = i.InstructID
     JOIN   Users       u ON i.UserID      = u.UserID
     WHERE  r.Status = 'active'
     AND    $thisMonthClause
     GROUP  BY i.InstructID, u.First_Name, u.Last_Name
     ORDER  BY cnt DESC
     LIMIT  3"
);
if ($r) while ($row = $r->fetch_assoc()) $topStaff[] = $row;

// ─── Top 3 users (by reservations this month) ───────────────────────────────
$topUsers = [];
$r = $conn->query(
    "SELECT CONCAT(u.First_Name, ' ', u.Last_Name) AS name,
            COUNT(r.ClassID) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
     JOIN   Users   u ON r.UserID  = u.UserID
     WHERE  r.Status = 'active'
     AND    $thisMonthClause
     GROUP  BY r.UserID, u.First_Name, u.Last_Name
     ORDER  BY cnt DESC
     LIMIT  3"
);
if ($r) while ($row = $r->fetch_assoc()) $topUsers[] = $row;

// ─── Cancellation metrics ────────────────────────────────────────────────────
$totalCancellations = q($conn,
    "SELECT COUNT(*) AS cnt FROM Reservations WHERE Status = 'deactivated'");

$cancellationsThisMonth = q($conn,
    "SELECT COUNT(*) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
     WHERE  r.Status = 'deactivated'
     AND    $thisMonthClause");

// By admin: cancelled by a user who is in the Admins table
$cancelByAdmin = q($conn,
    "SELECT COUNT(*) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
     WHERE  r.Status = 'deactivated'
     AND    $thisMonthClause
     AND    r.Cancelled_By_UserID IN (SELECT UserID FROM Admins)");

// By staff: cancelled by an instructor or facility manager, but NOT an admin
$cancelByStaff = q($conn,
    "SELECT COUNT(*) AS cnt
     FROM   Reservations r
     JOIN   Classes c ON r.ClassID = c.ClassID
     WHERE  r.Status = 'deactivated'
     AND    $thisMonthClause
     AND    r.Cancelled_By_UserID IN (
                SELECT UserID FROM Instructors
                UNION
                SELECT UserID FROM FacilityManagers
            )
     AND    r.Cancelled_By_UserID NOT IN (SELECT UserID FROM Admins)");

// By user: everything else (self-cancellation or NULL cancelled_by)
$cancelByUser = max(0, $cancellationsThisMonth - $cancelByAdmin - $cancelByStaff);

// ─── Rating metrics ──────────────────────────────────────────────────────────
$allTimeAvgRating = qf($conn,
    "SELECT AVG(Rating) AS val FROM Reservation_History WHERE Rating IS NOT NULL");

$monthlyAvgRating = qf($conn,
    "SELECT AVG(Rating) AS val
     FROM   Reservation_History
     WHERE  Rating IS NOT NULL
     AND    MONTH(Class_Date) = MONTH(CURDATE())
     AND    YEAR(Class_Date)  = YEAR(CURDATE())");

$highestRated = null;
$r = $conn->query(
    "SELECT rh.Class_Title, rh.Rating, rh.Class_Date,
            CONCAT(u.First_Name, ' ', u.Last_Name) AS user_name
     FROM   Reservation_History rh
     JOIN   Users u ON rh.UserID = u.UserID
     WHERE  rh.Rating IS NOT NULL
     AND    MONTH(rh.Class_Date) = MONTH(CURDATE())
     AND    YEAR(rh.Class_Date)  = YEAR(CURDATE())
     ORDER  BY rh.Rating DESC, rh.Class_Date DESC
     LIMIT  1"
);
if ($r) $highestRated = $r->fetch_assoc();

$lowestRated = null;
$r = $conn->query(
    "SELECT rh.Class_Title, rh.Rating, rh.Class_Date,
            CONCAT(u.First_Name, ' ', u.Last_Name) AS user_name
     FROM   Reservation_History rh
     JOIN   Users u ON rh.UserID = u.UserID
     WHERE  rh.Rating IS NOT NULL
     AND    MONTH(rh.Class_Date) = MONTH(CURDATE())
     AND    YEAR(rh.Class_Date)  = YEAR(CURDATE())
     ORDER  BY rh.Rating ASC, rh.Class_Date DESC
     LIMIT  1"
);
if ($r) $lowestRated = $r->fetch_assoc();

$conn->close();

// ─── Current month label ─────────────────────────────────────────────────────
$monthLabel = date('F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics Dashboard – FitAustin Admin</title>
    <style>
        :root {
            --bg:       #041623;
            --surface:  #0c2438;
            --surface2: #12344f;
            --text:     #e7f0fa;
            --muted:    #a9bfd4;
            --line:     rgba(255,255,255,0.12);
            --blue:     #38bdf8;
            --green:    #22c55e;
            --orange:   #fb923c;
            --red:      #ef4444;
            --purple:   #a78bfa;
            --yellow:   #fbbf24;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background: radial-gradient(circle at 20% 10%, #1d4f73 0%, var(--bg) 40%, #030b13 100%);
            color: var(--text);
            min-height: 100vh;
        }

        /* ── Page header ── */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 22px 28px;
            border-bottom: 1px solid var(--line);
            background: rgba(3,10,18,0.75);
            position: sticky;
            top: 0;
            backdrop-filter: blur(6px);
            z-index: 10;
        }
        .page-header h1 { font-size: 1.25rem; font-weight: 800; }
        .page-header .month-badge {
            background: rgba(56,189,248,0.15);
            border: 1px solid rgba(56,189,248,0.35);
            color: var(--blue);
            border-radius: 999px;
            padding: 5px 14px;
            font-size: 0.85rem;
            font-weight: 700;
        }

        /* ── Layout ── */
        .analytics-body {
            max-width: 1200px;
            margin: 0 auto;
            padding: 28px 20px 60px;
        }

        /* ── Section titles ── */
        .section-title {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 10px;
            margin-top: 32px;
        }
        .section-title:first-of-type { margin-top: 0; }

        /* ── Stat grids ── */
        .stat-grid {
            display: grid;
            gap: 12px;
        }
        .stat-grid.cols-2 { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }
        .stat-grid.cols-3 { grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); }
        .stat-grid.cols-4 { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }

        .stat-card {
            background: rgba(12,36,56,0.82);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 18px 20px;
        }
        .stat-card .value {
            font-size: 2rem;
            font-weight: 800;
            line-height: 1;
        }
        .stat-card .label {
            margin-top: 6px;
            font-size: 0.8rem;
            color: var(--muted);
        }

        .color-blue   { color: var(--blue); }
        .color-green  { color: var(--green); }
        .color-orange { color: var(--orange); }
        .color-red    { color: var(--red); }
        .color-purple { color: var(--purple); }
        .color-yellow { color: var(--yellow); }

        /* ── Rating stars ── */
        .star-display { color: var(--yellow); font-size: 1.1rem; letter-spacing: 1px; }
        .rating-detail-card {
            background: rgba(12,36,56,0.82);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 18px 20px;
        }
        .rating-detail-card .card-label {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 10px;
        }
        .rating-detail-card .class-name {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .rating-detail-card .class-meta {
            font-size: 0.8rem;
            color: var(--muted);
            margin-bottom: 8px;
        }

        /* ── Ranked list ── */
        .rank-block {
            background: rgba(12,36,56,0.82);
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
        }
        .rank-block .block-title {
            padding: 14px 18px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--muted);
            border-bottom: 1px solid var(--line);
        }
        .rank-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 18px;
            border-bottom: 1px solid var(--line);
        }
        .rank-item:last-child { border-bottom: none; }
        .rank-num {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: rgba(56,189,248,0.15);
            color: var(--blue);
            font-size: 0.8rem;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .rank-name { flex: 1; font-size: 0.92rem; }
        .rank-count {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--blue);
            white-space: nowrap;
        }
        .rank-empty {
            padding: 18px;
            color: var(--muted);
            font-size: 0.85rem;
            font-style: italic;
        }

        /* ── Cancel breakdown bar ── */
        .cancel-bar-wrap {
            background: rgba(12,36,56,0.82);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 18px 20px;
        }
        .cancel-bar-wrap .bar-label {
            display: flex;
            justify-content: space-between;
            font-size: 0.82rem;
            margin-bottom: 6px;
        }
        .bar-track {
            height: 10px;
            background: rgba(255,255,255,0.08);
            border-radius: 999px;
            overflow: hidden;
            margin-bottom: 14px;
        }
        .bar-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.6s ease;
        }
        .bar-user   { background: var(--blue); }
        .bar-staff  { background: var(--orange); }
        .bar-admin  { background: var(--red); }

        .cancel-legend {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 0.8rem;
            color: var(--muted);
        }
        .legend-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        @media (max-width: 640px) {
            .page-header { flex-direction: column; align-items: flex-start; gap: 8px; }
        }
    </style>
</head>
<body>
<div class="page-header">
    <h1>Analytics Dashboard</h1>
    <span class="month-badge">Showing: <?php echo htmlspecialchars($monthLabel); ?></span>
</div>

<div class="analytics-body">

    <!-- ── All-time metrics ── -->
    <p class="section-title">All-Time</p>
    <div class="stat-grid cols-2">
        <div class="stat-card">
            <div class="value color-blue"><?php echo number_format($allTimeUsers); ?></div>
            <div class="label">Registered Users</div>
        </div>
        <div class="stat-card">
            <div class="value color-green"><?php echo number_format($allTimeReservations); ?></div>
            <div class="label">Total Reservations</div>
        </div>
    </div>

    <!-- ── This month's activity ── -->
    <p class="section-title">This Month — <?php echo htmlspecialchars($monthLabel); ?></p>
    <div class="stat-grid cols-2">
        <div class="stat-card">
            <div class="value color-blue"><?php echo number_format($reservationsThisMonth); ?></div>
            <div class="label">Reservations This Month</div>
        </div>
        <div class="stat-card">
            <div class="value color-purple"><?php echo number_format($uniqueUsersThisMonth); ?></div>
            <div class="label">Unique Users This Month</div>
        </div>
    </div>

    <!-- ── Top-3 leaderboards ── -->
    <p class="section-title">Top 3 — This Month</p>
    <div class="stat-grid cols-3">

        <!-- Top items -->
        <div class="rank-block">
            <div class="block-title">Requested Items / Classes</div>
            <?php if (empty($topItems)): ?>
                <p class="rank-empty">No data this month.</p>
            <?php else: ?>
                <?php foreach ($topItems as $i => $row): ?>
                    <div class="rank-item">
                        <span class="rank-num"><?php echo $i + 1; ?></span>
                        <span class="rank-name"><?php echo htmlspecialchars($row['name']); ?></span>
                        <span class="rank-count"><?php echo (int)$row['cnt']; ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Top staff -->
        <div class="rank-block">
            <div class="block-title">Staff (Most Reserved)</div>
            <?php if (empty($topStaff)): ?>
                <p class="rank-empty">No data this month.</p>
            <?php else: ?>
                <?php foreach ($topStaff as $i => $row): ?>
                    <div class="rank-item">
                        <span class="rank-num"><?php echo $i + 1; ?></span>
                        <span class="rank-name"><?php echo htmlspecialchars($row['name']); ?></span>
                        <span class="rank-count"><?php echo (int)$row['cnt']; ?> bookings</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Top users -->
        <div class="rank-block">
            <div class="block-title">Users (Most Reservations)</div>
            <?php if (empty($topUsers)): ?>
                <p class="rank-empty">No data this month.</p>
            <?php else: ?>
                <?php foreach ($topUsers as $i => $row): ?>
                    <div class="rank-item">
                        <span class="rank-num"><?php echo $i + 1; ?></span>
                        <span class="rank-name"><?php echo htmlspecialchars($row['name']); ?></span>
                        <span class="rank-count"><?php echo (int)$row['cnt']; ?> bookings</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>

    <!-- ── Cancellation metrics ── -->
    <p class="section-title">Cancellations</p>
    <div class="stat-grid cols-4" style="margin-bottom:14px;">
        <div class="stat-card">
            <div class="value color-red"><?php echo number_format($totalCancellations); ?></div>
            <div class="label">Total Cancellations</div>
        </div>
        <div class="stat-card">
            <div class="value color-orange"><?php echo number_format($cancellationsThisMonth); ?></div>
            <div class="label">Cancellations This Month</div>
        </div>
        <div class="stat-card">
            <div class="value color-blue"><?php echo number_format($cancelByUser); ?></div>
            <div class="label">By User (this month)</div>
        </div>
        <div class="stat-card">
            <div class="value color-orange"><?php echo number_format($cancelByStaff); ?></div>
            <div class="label">By Staff (this month)</div>
        </div>
    </div>

    <!-- Admin-cancel card + visual breakdown -->
    <div class="stat-grid cols-2">
        <div class="stat-card">
            <div class="value color-red"><?php echo number_format($cancelByAdmin); ?></div>
            <div class="label">By Admin (this month)</div>
        </div>

        <!-- Proportional bar breakdown -->
        <div class="cancel-bar-wrap">
            <?php
                $total = $cancellationsThisMonth > 0 ? $cancellationsThisMonth : 1;
                $pUser  = round(($cancelByUser  / $total) * 100);
                $pStaff = round(($cancelByStaff / $total) * 100);
                $pAdmin = round(($cancelByAdmin / $total) * 100);
            ?>
            <div class="bar-label">
                <span>User</span><span><?php echo $pUser; ?>%</span>
            </div>
            <div class="bar-track"><div class="bar-fill bar-user" style="width:<?php echo $pUser; ?>%"></div></div>

            <div class="bar-label">
                <span>Staff</span><span><?php echo $pStaff; ?>%</span>
            </div>
            <div class="bar-track"><div class="bar-fill bar-staff" style="width:<?php echo $pStaff; ?>%"></div></div>

            <div class="bar-label">
                <span>Admin</span><span><?php echo $pAdmin; ?>%</span>
            </div>
            <div class="bar-track"><div class="bar-fill bar-admin" style="width:<?php echo $pAdmin; ?>%"></div></div>

            <div class="cancel-legend">
                <div class="legend-item"><span class="legend-dot" style="background:var(--blue)"></span>User</div>
                <div class="legend-item"><span class="legend-dot" style="background:var(--orange)"></span>Staff / Employee</div>
                <div class="legend-item"><span class="legend-dot" style="background:var(--red)"></span>Admin</div>
            </div>
        </div>
    </div>

    <!-- ── Ratings ── -->
    <p class="section-title">User Ratings</p>

    <!-- Average rating stat cards -->
    <div class="stat-grid cols-2" style="margin-bottom:14px;">
        <div class="stat-card">
            <div class="value color-yellow">
                <?php echo $allTimeAvgRating !== null ? number_format($allTimeAvgRating, 1) : '—'; ?>
                <?php if ($allTimeAvgRating !== null): ?><span style="font-size:1.2rem;">★</span><?php endif; ?>
            </div>
            <div class="label">All-Time Average Rating</div>
        </div>
        <div class="stat-card">
            <div class="value color-yellow">
                <?php echo $monthlyAvgRating !== null ? number_format($monthlyAvgRating, 1) : '—'; ?>
                <?php if ($monthlyAvgRating !== null): ?><span style="font-size:1.2rem;">★</span><?php endif; ?>
            </div>
            <div class="label">Monthly Average Rating — <?php echo htmlspecialchars($monthLabel); ?></div>
        </div>
    </div>

    <!-- Highest / Lowest rated reservation this month -->
    <div class="stat-grid cols-2">

        <?php
        function renderRatingStars(int $rating): string {
            return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
        }
        ?>

        <div class="rating-detail-card">
            <div class="card-label" style="color: var(--green);">&#9650; Highest Rated — This Month</div>
            <?php if ($highestRated): ?>
                <div class="class-name"><?php echo htmlspecialchars($highestRated['Class_Title']); ?></div>
                <div class="class-meta">
                    <?php echo htmlspecialchars($highestRated['user_name']); ?> &middot;
                    <?php echo date('M d, Y', strtotime($highestRated['Class_Date'])); ?>
                </div>
                <div class="star-display"><?php echo renderRatingStars((int)$highestRated['Rating']); ?></div>
            <?php else: ?>
                <p style="color:var(--muted); font-size:0.85rem; font-style:italic;">No rated reservations this month.</p>
            <?php endif; ?>
        </div>

        <div class="rating-detail-card">
            <div class="card-label" style="color: var(--red);">&#9660; Lowest Rated — This Month</div>
            <?php if ($lowestRated): ?>
                <div class="class-name"><?php echo htmlspecialchars($lowestRated['Class_Title']); ?></div>
                <div class="class-meta">
                    <?php echo htmlspecialchars($lowestRated['user_name']); ?> &middot;
                    <?php echo date('M d, Y', strtotime($lowestRated['Class_Date'])); ?>
                </div>
                <div class="star-display"><?php echo renderRatingStars((int)$lowestRated['Rating']); ?></div>
            <?php else: ?>
                <p style="color:var(--muted); font-size:0.85rem; font-style:italic;">No rated reservations this month.</p>
            <?php endif; ?>
        </div>

    </div>

</div><!-- /analytics-body -->
</body>
</html>
