<?php

require_once 'session_config.php';

const FITAUSTIN_XP_PER_COMPLETED_CLASS = 25;
const FITAUSTIN_XP_PER_STREAK_DAY = 5;

function runAttendanceArchiveIfDue(mysqli $conn): void {
    static $alreadyAttempted = false;

    if ($alreadyAttempted) {
        return;
    }

    $alreadyAttempted = true;

    try {
        $conn->query('CALL ArchiveOldReservations()');

        while ($conn->more_results() && $conn->next_result()) {
            $result = $conn->store_result();
            if ($result instanceof mysqli_result) {
                $result->free();
            }
        }
    } catch (Throwable $exception) {
        // If the database event scheduler is already handling archival or the
        // procedure is unavailable in a local environment, continue gracefully.
    }
}

function ensureGamificationSchema(mysqli $conn): void {
    $requiredUserColumns = [
        'Monthly_Attendance_Goal' => 'INT NOT NULL DEFAULT 8'
    ];

    foreach ($requiredUserColumns as $columnName => $definition) {
        $stmt = $conn->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Users' AND COLUMN_NAME = ?"
        );
        $stmt->bind_param('s', $columnName);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            $conn->query("ALTER TABLE Users ADD COLUMN {$columnName} {$definition}");
        }
    }
}

function getMonthlyAttendanceStats(mysqli $conn, int $userId): array {
    ensureGamificationSchema($conn);
    runAttendanceArchiveIfDue($conn);

    $goalStmt = $conn->prepare('SELECT Monthly_Attendance_Goal FROM Users WHERE UserID = ?');
    $goalStmt->bind_param('i', $userId);
    $goalStmt->execute();
    $goalRow = $goalStmt->get_result()->fetch_assoc();
    $goalStmt->close();

    $goal = max(1, (int) ($goalRow['Monthly_Attendance_Goal'] ?? 8));

    $progressStmt = $conn->prepare(
        "SELECT COUNT(*) AS completed_count
         FROM Reservation_History
         WHERE UserID = ?
           AND YEAR(Class_Date) = YEAR(CURDATE())
           AND MONTH(Class_Date) = MONTH(CURDATE())"
    );
    $progressStmt->bind_param('i', $userId);
    $progressStmt->execute();
    $progressRow = $progressStmt->get_result()->fetch_assoc();
    $progressStmt->close();

    $completed = (int) ($progressRow['completed_count'] ?? 0);
    $remaining = max(0, $goal - $completed);
    $percent = (int) min(100, round(($completed / $goal) * 100));

    return [
        'goal' => $goal,
        'completed' => $completed,
        'remaining' => $remaining,
        'percent' => $percent,
        'goal_met' => $completed >= $goal,
        'month_label' => date('F')
    ];
}

function getUserBadgeProgress(mysqli $conn, int $userId): array {
    $monthlyStats = getMonthlyAttendanceStats($conn, $userId);

    $totalsStmt = $conn->prepare(
        "SELECT
            COUNT(*) AS total_completed,
            COALESCE(AVG(NULLIF(Rating, 0)), 0) AS average_rating
         FROM Reservation_History
         WHERE UserID = ?"
    );
    $totalsStmt->bind_param('i', $userId);
    $totalsStmt->execute();
    $totals = $totalsStmt->get_result()->fetch_assoc() ?: [];
    $totalsStmt->close();

    $upcomingStmt = $conn->prepare(
        "SELECT COUNT(*) AS upcoming_count
         FROM Reservations r
         INNER JOIN Classes c ON r.ClassID = c.ClassID
         WHERE r.UserID = ?
           AND r.Status = 'active'
           AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()"
    );
    $upcomingStmt->bind_param('i', $userId);
    $upcomingStmt->execute();
    $upcoming = $upcomingStmt->get_result()->fetch_assoc() ?: [];
    $upcomingStmt->close();

    $totalCompleted = (int) ($totals['total_completed'] ?? 0);
    $averageRating = round((float) ($totals['average_rating'] ?? 0), 1);
    $upcomingCount = (int) ($upcoming['upcoming_count'] ?? 0);

    $badges = [
        [
            'key' => 'first_class',
            'label' => 'First Burn',
            'icon' => 'fa-seedling',
            'description' => 'Complete your first class.',
            'unlocked' => $totalCompleted >= 1,
            'progress_text' => min($totalCompleted, 1) . '/1 completed'
        ],
        [
            'key' => 'momentum',
            'label' => 'Momentum Builder',
            'icon' => 'fa-bolt',
            'description' => 'Complete 4 classes in one month.',
            'unlocked' => $monthlyStats['completed'] >= 4,
            'progress_text' => min($monthlyStats['completed'], 4) . '/4 this month'
        ],
        [
            'key' => 'goal_crusher',
            'label' => 'Goal Crusher',
            'icon' => 'fa-trophy',
            'description' => 'Hit your monthly attendance goal.',
            'unlocked' => $monthlyStats['goal_met'],
            'progress_text' => $monthlyStats['completed'] . '/' . $monthlyStats['goal'] . ' this month'
        ],
        [
            'key' => 'regular',
            'label' => 'Austin Regular',
            'icon' => 'fa-fire',
            'description' => 'Complete 12 classes overall.',
            'unlocked' => $totalCompleted >= 12,
            'progress_text' => min($totalCompleted, 12) . '/12 completed'
        ],
        [
            'key' => 'stacked_schedule',
            'label' => 'Schedule Stacked',
            'icon' => 'fa-calendar-check',
            'description' => 'Keep 3 upcoming classes booked.',
            'unlocked' => $upcomingCount >= 3,
            'progress_text' => min($upcomingCount, 3) . '/3 upcoming'
        ],
        [
            'key' => 'crowd_favorite',
            'label' => 'Crowd Favorite',
            'icon' => 'fa-star',
            'description' => 'Maintain a 4.5 average rating.',
            'unlocked' => $averageRating >= 4.5,
            'progress_text' => $averageRating > 0 ? $averageRating . '/5 avg rating' : 'Rate a class to start'
        ]
    ];

    return [
        'monthly' => $monthlyStats,
        'badges' => $badges,
        'unlocked_count' => count(array_filter($badges, static function (array $badge): bool {
            return !empty($badge['unlocked']);
        })),
        'total_count' => count($badges),
        'total_completed' => $totalCompleted
    ];
}

function calculateAttendanceStreak(array $attendanceDates): int {
    if (empty($attendanceDates)) {
        return 0;
    }

    $dates = array_values(array_unique(array_filter($attendanceDates)));
    rsort($dates);

    $latestDate = new DateTimeImmutable($dates[0]);
    $today = new DateTimeImmutable('today');
    $daysSinceLatest = (int) $today->diff($latestDate)->format('%r%a');

    if ($daysSinceLatest < -1) {
        return 0;
    }

    $streak = 1;
    $previousDate = $latestDate;

    for ($index = 1, $total = count($dates); $index < $total; $index++) {
        $currentDate = new DateTimeImmutable($dates[$index]);
        $gap = (int) $previousDate->diff($currentDate)->format('%a');

        if ($gap !== 1) {
            break;
        }

        $streak++;
        $previousDate = $currentDate;
    }

    return $streak;
}

function getUserProgressSummary(mysqli $conn, int $userId): array {
    $badgeProgress = getUserBadgeProgress($conn, $userId);

    $attendanceStmt = $conn->prepare(
        "SELECT Class_Date
         FROM Reservation_History
         WHERE UserID = ?
         ORDER BY Class_Date DESC"
    );
    $attendanceStmt->bind_param('i', $userId);
    $attendanceStmt->execute();
    $attendanceResult = $attendanceStmt->get_result();
    $attendanceDates = [];

    while ($row = $attendanceResult->fetch_assoc()) {
        $attendanceDates[] = $row['Class_Date'];
    }
    $attendanceStmt->close();

    $completedClasses = (int) $badgeProgress['total_completed'];
    $currentStreak = calculateAttendanceStreak($attendanceDates);
    $xpTotal = ($completedClasses * FITAUSTIN_XP_PER_COMPLETED_CLASS) + ($currentStreak * FITAUSTIN_XP_PER_STREAK_DAY);
    $level = max(1, (int) floor($xpTotal / 150) + 1);

    if ($xpTotal >= 900) {
        $rankLabel = 'Gold';
    } elseif ($xpTotal >= 400) {
        $rankLabel = 'Silver';
    } else {
        $rankLabel = 'Bronze';
    }

    return [
        'xp_total' => $xpTotal,
        'level' => $level,
        'rank_label' => $rankLabel,
        'current_streak' => $currentStreak,
        'completed_classes' => $completedClasses,
        'badge_count' => $badgeProgress['unlocked_count'],
        'monthly' => $badgeProgress['monthly'],
        'badges' => $badgeProgress['badges'],
        'total_badges' => $badgeProgress['total_count']
    ];
}

function buildGamificationPayload(mysqli $conn, int $userId): array {
    $progress = getUserBadgeProgress($conn, $userId);
    $newlyUnlocked = array_values(array_filter($progress['badges'], static function (array $badge): bool {
        return !empty($badge['unlocked']);
    }));
    $profileSummary = getUserProgressSummary($conn, $userId);

    return [
        'monthly' => $progress['monthly'],
        'badges' => $progress['badges'],
        'unlocked_count' => $progress['unlocked_count'],
        'total_count' => $progress['total_count'],
        'headline_badge' => $newlyUnlocked ? end($newlyUnlocked) : null,
        'total_completed' => $progress['total_completed'],
        'profile' => $profileSummary
    ];
}
