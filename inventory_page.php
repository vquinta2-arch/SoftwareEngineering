<?php
session_start();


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
    <title>Manage Classes - Austin Fitness Studio</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=DM+Sans:wght@300;400;500;600&family=Syne:wght@700;800&display=swap"
        rel="stylesheet">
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

        <!-- Search Section -->
        <div class="search-section">
            <div class="search-bar">
                <input type="text" id="searchClass" placeholder="🔍 Search for classes by name, type, or instructor...">
                <button class="btn btn-primary" id="searchButton">
                    <i class="fas fa-search"></i> Search
                </button>
            </div>
        </div>

        <!-- Main Grid -->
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

            <!-- Upcoming Classes Card -->
            <div class="card">
                <h2><i class="fas fa-calendar-check"></i> Upcoming Classes</h2>
                <div id="upcomingClasses">
                    <p id="loadingMessage">Loading classes...</p>
                </div>
            </div>

            <!-- Class History Card -->
            <div class="card">
                <h2><i class="fas fa-history"></i> Available Classes</h2>
                <div id="classHistory">
                </div>
            </div>
        </div>

        <!-- Class Types Around Austin -->
        <div class="card">
            <h2><i class="fas fa-map-marker-alt"></i> Class Types Around Austin</h2>
            <div class="category-grid">
                <div class="category-card" data-type="yoga">
                    <i class="fas fa-spa"></i>
                    <h3>Yoga</h3>
                    <p>15 locations</p>
                </div>
                <div class="category-card" data-type="pilates">
                    <i class="fas fa-dumbbell"></i>
                    <h3>Pilates</h3>
                    <p>12 locations</p>
                </div>
                <div class="category-card" data-type="hiit">
                    <i class="fas fa-fire"></i>
                    <h3>HIIT</h3>
                    <p>20 locations</p>
                </div>
                <div class="category-card" data-type="dance">
                    <i class="fas fa-music"></i>
                    <h3>Dance</h3>
                    <p>10 locations</p>
                </div>
                <div class="category-card" data-type="strength">
                    <i class="fas fa-weight-hanging"></i>
                    <h3>Strength Training</h3>
                    <p>18 locations</p>
                </div>
                <div class="category-card" data-type="cycling">
                    <i class="fas fa-bicycle"></i>
                    <h3>Cycling</h3>
                    <p>8 locations</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Reservation Modal - MOVED OUTSIDE CONTAINER -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-edit"></i> Reschedule Reservation</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editOldClassId">
                <p id="editModalSubtitle" style="margin-bottom: 20px; color: #666;"></p>
                <div id="similarClassesList" class="similar-classes-list">
                    <!-- Similar classes will be loaded here -->
                </div>
            </div>
        </div>
    </div>
    <!-- Sprint 5 -->
    <div id="cancelModal" class="modal">
    <div class="modal-content">
        <div class="modal-header" style="border-bottom: 1px solid #ef4444;">
            <h2><i class="fas fa-exclamation-triangle"></i> Cancel Reservation</h2>
            <span class="close-cancel">&times;</span>
        </div>
        <div class="modal-body">
            <form id="cancelForm" action="manage_class.php" method="POST">
                <input type="hidden" name="action" value="drop">
                <input type="hidden" id="cancelClassId" name="classID">
                
                <p style="margin-bottom: 15px; color: #4b5563;">
                    Are you sure you want to cancel? You can leave a message for the instructor below (optional).
                </p>
                
                <div class="form-group">
                    <label for="cancel_reason">Message to Instructor (Optional)</label>
                    <textarea id="cancel_reason" name="cancel_reason" rows="3" 
                        placeholder="e.g., Change of plans, feeling unwell..." 
                        style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #ddd;"></textarea>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" class="btn btn-danger" style="background: #ef4444; flex: 1;">
                        Confirm Cancellation
                    </button>
                    <button type="button" id="closeCancelModalBtn" class="btn btn-secondary" style="flex: 1;">
                        Keep Reservation
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

</body>

</html>
