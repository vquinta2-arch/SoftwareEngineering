
<?php
session_start();
$userID = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Austin Fitness Hub - Find Your Flow</title>
    <link rel="stylesheet" href="home_page_styles.css">
</head>
<body>
    <div class="gradient-bg">
        <div class="orb orb1"></div>
        <div class="orb orb2"></div>
        <div class="orb orb3"></div>
    </div>
    
    <header>
        <div class="logo"><a href="home_page.php">FitAustin</a></div>
        <nav>
            <ul>
                <li><a href="#about">About</a></li>
                <li><a href="inventory_page.php">Classes</a></li> <!-- Updated to link to classes page -->
                <li><a href="#contact">Contact</a></li>
                <!-- <li><button class="login-btn" onclick="window.location.href='profile_dual.php'">User Profile</button></li> -->
                <li><button id="log_in" class="login-btn" onclick="window.location.href='login.php'">Login</button></li> <!-- Added link -->
            </ul>
        </nav>
    </header>

    <script>
        // Check if user is logged in and update header accordingly
        document.addEventListener('DOMContentLoaded', function() {
            const userID = <?php echo json_encode($userID); ?>;
            const loginBtn = document.getElementById('log_in');
            if (userID) {
                loginBtn.textContent = 'Profile';
                loginBtn.onclick = function() {
                    window.location.href = 'profile_dual.php';
                };
            }
        });
    </script>

    <main>
        <section class="hero">
            <div class="hero-content">
                <h1>Find Your <span class="gradient-text">Perfect Workout</span> in Austin</h1>
                <p>Find your next fitness journey with FitAustin! Book classes, meet instructors, and transform your wellness routine.</p>
                <div class="cta-buttons">
                    <a href="inventory_page.php" class="btn btn-primary">Browse Classes</a>
                    <a href="#about" class="btn btn-secondary">Learn More</a>
                </div>

                <!--Future example with metrics-->
                <!-- <div class="stats">
                    <div class="stat-card">
                        <div class="stat-number">500+</div>
                        <div class="stat-label">Active Members</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">50+</div>
                        <div class="stat-label">Weekly Classes</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">15+</div>
                        <div class="stat-label">Expert Instructors</div>
                    </div> -->
            </div>
        </section>

        <section id="about" class="features">
            <h2 class="section-title">Why Choose FitAustin?</h2>
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">🧘</div>
                    <h3>Diverse Classes</h3>
                    <p>From yoga to HIIT, cycling to pilates - find the perfect workout to match your goals and schedule.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">⭐</div>
                    <h3>Expert Instructors</h3>
                    <p>Learn from certified professionals who are passionate about helping you achieve your fitness goals.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">📱</div>
                    <h3>Easy Booking</h3>
                    <p>Reserve your spot in seconds. Manage your schedule, track your progress, and never miss a class.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">💪</div>
                    <h3>Community Focused</h3>
                    <p>Join a supportive community of Austin locals committed to wellness and personal growth.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">🎯</div>
                    <h3>Flexible Scheduling</h3>
                    <p>Morning, afternoon, or evening - we offer classes throughout the day to fit your lifestyle.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">🏆</div>
                    <h3>Track Progress</h3>
                    <p>Monitor your fitness journey with class history, achievements, and personalized recommendations.</p>
                </div>
            </div>
        </section>

        <section id="classes" class="cta-section">
            <div class="cta-box">
                <h2>Ready to Start Your Journey?</h2>
                <p>Join other Austinites who have already discovered their perfect workout routine. Your first class is just a click away.</p>
                <a href="registration.php" class="btn btn-primary">Sign Up Now</a>
            </div>
        </section>
    </main>

    <footer>
        <p> FitAustin | Made with 💜 in Austin, TX</p>
    </footer>
</body>
</html>
