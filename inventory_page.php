<?php
session_start();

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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="inventory_styles.css">
    <script src="inventory_page.js" defer></script>
</head>

<body>
    <?php if ($alert): ?>
    <div id="alertOverlay" class="alert-overlay">
        <div id="alertBox" class="custom-alert <?= htmlspecialchars($alert['type']) ?>">
            <div class="alert-icon">
                <?php if ($alert['type'] === 'success'): ?>
                    <i class="fas fa-check-circle"></i>
                <?php else: ?>
                    <i class="fas fa-exclamation-circle"></i>
                <?php endif; ?>
            </div>
            <div class="alert-content">
                <h3><?= $alert['type'] === 'success' ? 'Success!' : 'Notice' ?></h3>
                <p><?= htmlspecialchars($alert['message']) ?></p>
            </div>
            <button id="closeAlertBtn" class="alert-close-btn">Dismiss</button>
        </div>
    </div>
    <?php endif; ?>
    <div class="container">
        <div class="header">
            <div class="header-row">
                <div class="header-left">
                    <a href="home_page.html" class="brand-link">
                        <h1 class="brand-title"><i class="fas fa-dumbbell"></i> FitAustin</h1>
                    </a>
                    <p>Manage your workout classes and gym schedule</p>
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
                            <option value="FusionFitness Downtown">FusionFitness Downtown</option>
                            <option value="FusionFitness South Congress">FusionFitness South Congress</option>
                            <option value="FusionFitness North Austin Center">FusionFitness North Austin Center</option>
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
                <h2><i class="fas fa-calendar-check"></i> Reserved Classes</h2>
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

</body>

</html>
