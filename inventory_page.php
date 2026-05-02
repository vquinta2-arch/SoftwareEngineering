<?php
require_once 'session_config.php';

// Require authenticated user; redirect to login if not signed in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$alert = null;
if (isset($_SESSION['alert'])) {
    $alert = $_SESSION['alert'];
    unset($_SESSION['alert']); // Clears after displaying once
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Classes - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=DM+Sans:wght@400;500;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="inventory_styles.css">
    <script src="inventory_page.js" defer></script>
</head>

<body>
    <?php include 'nav_header.php'; ?>
    
    <?php if ($alert): ?>
      <div id="alertBox" class="custom-alert <?= htmlspecialchars($alert['type']) ?>">
          <span><?= htmlspecialchars($alert['message']) ?></span>
          <button id="closeAlertBtn">×</button>
      </div>
    <?php endif; ?>

    <div class="container">
        <div class="header">
            <div class="header-row">
                <div class="header-left">
                    <a href="home_page.php" class="brand-link">
                        <h1 class="brand-title"><i class="fas fa-dumbbell"></i> FitAustin</h1>
                    </a>
                    <p>Manage your workout classes and gym schedule</p>
                </div>
                <div class="header-right">
                    <a href="calendar_view.php" class="btn btn-primary">
                        <i class="fas fa-calendar-alt"></i> Book via Calendar
                    </a>
                </div>
            </div>
        </div>

        <div class="search-section">
            <div class="search-bar">
                <input type="text" id="searchClass" placeholder="🔍 Search for classes by name, type, or instructor...">
                <button class="btn btn-primary" id="searchButton">
                    <i class="fas fa-search"></i> Search
                </button>
            </div>
        </div>

        <div id="experienceFeedback" class="experience-feedback" aria-live="polite"></div>

        <div class="grid">
            <div class="card">
                <h2><i class="fas fa-plus-circle"></i> Quick Actions</h2>
                <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
                <form id="classForm" action="manage_class.php" method="POST">
                    <div class="form-group">
                        <label for="action">Action</label>
                        <select id="action" name="action" required>
                            <option value="">Select action...</option>
                            <option value="add">Register for Class</option>
                            <option value="drop">Cancel Registration</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="facility">Facility</label>
                        <select id="facility" name="facility" required>
                            <option value="">Select facility...</option>
                            <option value="FitAustin Downtown">FitAustin Downtown</option>
                            <option value="FitAustin South Congress">FitAustin South Congress</option>
                            <option value="FitAustin North Austin Center">FitAustin North Austin Center</option>
                            <option value="FitAustin West Campus">FitAustin West Campus</option>
                            <option value="FitAustin East Side">FitAustin East Side</option>
                            <option value="FitAustin Mueller">FitAustin Mueller</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="className">Class Name</label>
                        <input type="text" id="className" name="className" placeholder="e.g., Rock Climbing" required>
                    </div>
                    <div class="form-group">
                        <label for="classDate">Date & Time</label>
                        <input type="datetime-local" id="classDate" name="classDate" required>
                    </div>
                    <button type="submit" class="btn btn-success btn-full">
                        <i class="fas fa-save"></i> Submit Request
                    </button>
                </form>
            </div>

            <div class="card">
                <h2><i class="fas fa-calendar-check"></i> Upcoming Classes</h2>
                <div id="upcomingClasses">
                    <p id="loadingMessage">Loading classes...</p>
                </div>
            </div>

            <div class="card">
                <h2><i class="fas fa-history"></i> Available Classes</h2>
                <div id="classHistory">
                </div>
            </div>
        </div>

        <div class="card">
            <h2><i class="fas fa-map-marker-alt"></i> Class Types Around Austin</h2>
            <div class="category-grid">
                <div class="category-card" data-type="yoga"><i class="fas fa-spa"></i><h3>Yoga</h3><p>15 locations</p></div>
                <div class="category-card" data-type="pilates"><i class="fas fa-dumbbell"></i><h3>Pilates</h3><p>12 locations</p></div>
                <div class="category-card" data-type="hiit"><i class="fas fa-fire"></i><h3>HIIT</h3><p>20 locations</p></div>
                <div class="category-card" data-type="dance"><i class="fas fa-music"></i><h3>Dance</h3><p>10 locations</p></div>
                <div class="category-card" data-type="strength"><i class="fas fa-weight-hanging"></i><h3>Strength</h3><p>18 locations</p></div>
                <div class="category-card" data-type="cycling"><i class="fas fa-bicycle"></i><h3>Cycling</h3><p>8 locations</p></div>
            </div>
        </div>
    </div>

    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-edit"></i> Reschedule Reservation</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editOldClassId">
                <p id="editModalSubtitle" style="margin-bottom: 20px; color: #666;"></p>
                <div id="similarClassesList" class="similar-classes-list"></div>
            </div>
        </div>
    </div>

    <div id="cancelReasonModal" class="modal">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom: 1px solid #ef4444;">
                <h2><i class="fas fa-exclamation-circle"></i> Cancel Reservation</h2>
                <span class="close-cancel" style="cursor:pointer; font-size: 24px;">&times;</span>
            </div>
            <div class="modal-body">
                <form id="cancelReasonForm" action="manage_class.php" method="POST">
                    <input type="hidden" name="action" value="drop">
                    <input type="hidden" id="cancelTargetClassId" name="classId">
                    
                    <p style="margin-bottom: 15px; color: #4b5563; line-height: 1.5;">
                        Are you sure you want to cancel? You may leave an optional message for the instructor below.
                    </p>
                    
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label for="cancel_reason" style="display:block; margin-bottom:8px; font-weight:600; font-size:0.85rem;">Cancellation Message (Optional)</label>
                        <textarea id="cancel_reason" name="cancel_reason" rows="3" 
                            placeholder="e.g., I have a conflict, feeling unwell..." 
                            style="width: 100%; padding: 12px; border-radius: 8px; border: 1px solid #ddd; font-family: inherit;"></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 12px;">
                        <button type="submit" class="btn btn-danger" style="flex: 2; background: #ef4444; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                            Confirm Cancellation
                        </button>
                        <button type="button" id="abortCancelBtn" class="btn btn-secondary" style="flex: 1; padding: 12px; border-radius: 8px; cursor: pointer;">
                            Back
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</body>
</html>
