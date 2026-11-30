
<?php
session_start();

// Citizen Authentication
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "citizen"
) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";

$user_id = $_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "Citizen";

// Logout
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["logout"])) {
    session_unset();
    session_destroy();

    header("Location: ../login.php");
    exit();
}

// Complaint Statistics
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            LOWER(status) IN ('pending', 'submitted')
        ), 0) AS submitted,

        COALESCE(SUM(
            LOWER(status) = 'under_review'
        ), 0) AS under_review,

        COALESCE(SUM(
            LOWER(status) = 'in_progress'
        ), 0) AS in_progress,

        COALESCE(SUM(
            LOWER(status) = 'resolved'
        ), 0) AS resolved,

        COALESCE(SUM(
            LOWER(status) = 'rejected'
        ), 0) AS rejected

    FROM complaints
    WHERE citizen_id = :user_id
");

$stmt->execute(["user_id" => $user_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$total = (int)($stats["total"] ?? 0);
$submitted = (int)($stats["submitted"] ?? 0);
$under_review = (int)($stats["under_review"] ?? 0);
$in_progress = (int)($stats["in_progress"] ?? 0);
$resolved = (int)($stats["resolved"] ?? 0);
$rejected = (int)($stats["rejected"] ?? 0);

// Unread Notifications
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = :user_id
    AND is_read = 0
");

$stmt->execute(["user_id" => $user_id]);
$unread_notifications = (int)$stmt->fetchColumn();

// Secure name output
$safe_name = htmlspecialchars(
    $full_name,
    ENT_QUOTES,
    "UTF-8"
);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MCCMS | Citizen Dashboard</title>

<style>

/* GLOBAL DESIGN */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f4f7fc;
    color: #263449;
}

a {
    text-decoration: none;
}

/* SIDEBAR */

.sidebar {
    width: 255px;
    height: 100vh;
    background: #123b67;
    position: fixed;
    top: 0;
    left: 0;
    padding: 30px 20px;
    color: white;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 45px;
    letter-spacing: 1px;
}

.logo span {
    color: #55c5f5;
}

.menu-title {
    color: #a9c5df;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 1.5px;
    margin-bottom: 18px;
}

.sidebar a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #e5f1ff;
    padding: 14px 15px;
    border-radius: 9px;
    margin-bottom: 9px;
    font-size: 14px;
    transition: 0.3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #247bc0;
    color: white;
    transform: translateX(3px);
}

.nav-label {
    display: flex;
    align-items: center;
    gap: 10px;
}

.notification-badge {
    background: #ef4444;
    color: white;
    padding: 4px 8px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.sidebar form {
    margin-top: auto;
    padding-top: 25px;
}

.logout {
    width: 100%;
    border: none;
    padding: 14px;
    border-radius: 9px;
    background: #d94b4b;
    color: white;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    transition: 0.3s;
}

.logout:hover {
    background: #b83232;
}

/* MAIN CONTENT */

.main {
    margin-left: 255px;
    padding: 30px 40px;
}

/* TOPBAR */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
}

.topbar h2 {
    color: #123b67;
    font-size: 24px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 12px 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
    color: #123b67;
    font-weight: bold;
    font-size: 14px;
}

/* WELCOME SECTION */

.welcome {
    background: linear-gradient(
        120deg,
        #123b67,
        #1769aa,
        #45b6e8
    );
    padding: 38px;
    border-radius: 17px;
    color: white;
    margin-bottom: 35px;
    box-shadow: 0 8px 20px rgba(23,105,170,0.15);
}

.welcome h1 {
    font-size: 29px;
    margin-bottom: 13px;
}

.welcome p {
    color: #eaf7ff;
    font-size: 14px;
    line-height: 1.8;
    max-width: 750px;
}

/* SECTION TITLE */

.section-title {
    color: #123b67;
    font-size: 20px;
    margin-bottom: 20px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 38px;
}

.stat-card {
    background: white;
    padding: 25px 22px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border-bottom: 3px solid #55c5f5;
    transition: 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.09);
}

.stat-icon {
    font-size: 27px;
    margin-bottom: 14px;
}

.stat-card h3 {
    font-size: 30px;
    color: #1769aa;
    margin-bottom: 8px;
}

.stat-card p {
    color: #75849a;
    font-size: 13px;
}

/* NOTIFICATION COUNT */

.notification-count {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: #eaf5ff;
    color: #1769aa;
    padding: 11px 16px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 22px;
}

/* SERVICE CARDS */

.services {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 22px;
}

.service-card {
    background: white;
    padding: 27px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border: 1px solid #edf2f8;
    transition: 0.3s;
}

.service-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 9px 22px rgba(0,0,0,0.09);
}

.service-icon {
    width: 55px;
    height: 55px;
    background: #eaf5ff;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 27px;
    margin-bottom: 18px;
}

.service-card h3 {
    color: #123b67;
    font-size: 18px;
    margin-bottom: 11px;
}

.service-card p {
    color: #75849a;
    font-size: 13px;
    line-height: 1.8;
    margin-bottom: 20px;
}

.service-card a {
    display: inline-block;
    background: #1769aa;
    color: white;
    padding: 11px 18px;
    border-radius: 7px;
    font-size: 13px;
    font-weight: bold;
    transition: 0.3s;
}

.service-card a:hover {
    background: #123b67;
}

/* FOOTER */

footer {
    text-align: center;
    color: #8794a5;
    margin-top: 45px;
    padding: 20px 0;
    border-top: 1px solid #e5eaf1;
    font-size: 12px;
}

/* RESPONSIVE DESIGN */

@media (max-width: 1100px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .main {
        padding: 25px;
    }
}

@media (max-width: 700px) {

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
        padding: 22px;
    }

    .logo {
        margin-bottom: 25px;
    }

    .sidebar form {
        margin-top: 10px;
        padding-top: 10px;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .topbar {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }

    .welcome {
        padding: 27px 22px;
    }

    .welcome h1 {
        font-size: 23px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }

    .stat-card {
        padding: 18px 14px;
    }

    .stat-card h3 {
        font-size: 25px;
    }

    .services {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 380px) {

    .stats {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">
        MCCMS<span>.</span>
    </div>

    <div class="menu-title">
        MAIN MENU
    </div>

    <a href="dashboard.php" class="active">
        <span class="nav-label">🏠 Dashboard</span>
    </a>

    <a href="submit_complaint.php">
        <span class="nav-label">📝 Submit Complaint</span>
    </a>

    <a href="my_complaints.php">
        <span class="nav-label">📋 My Complaints</span>
    </a>

    <a href="track_complaint.php">
        <span class="nav-label">🔍 Track Complaint</span>
    </a>

    <a href="notifications.php">

        <span class="nav-label">🔔 Notifications</span>

        <?php if ($unread_notifications > 0): ?>

            <span class="notification-badge">
                <?= $unread_notifications ?>
            </span>

        <?php endif; ?>

    </a>

    <a href="my_account.php">
        <span class="nav-label">👤 My Account</span>
    </a>

    <form method="POST">

        <button
            type="submit"
            name="logout"
            class="logout"
        >
            🚪 Logout
        </button>

    </form>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <div class="topbar">

        <h2>Citizen Dashboard</h2>

        <div class="profile">
            👤 <?= $safe_name ?>
        </div>

    </div>

    <!-- WELCOME -->

    <section class="welcome">

        <h1>
            Welcome, <?= $safe_name ?>! 👋
        </h1>

        <p>
            Welcome to Mogadishu City Cleanliness Complaint
            Management System.

            Help us make Mogadishu a cleaner and better city
            by reporting cleanliness problems in your area.

            Your contribution makes a difference!
        </p>

    </section>

    <!-- STATISTICS -->

    <h2 class="section-title">
        Complaint Statistics
    </h2>

    <section class="stats">

        <div class="stat-card">

            <div class="stat-icon">📊</div>

            <h3><?= $total ?></h3>

            <p>Total Complaints</p>

        </div>

        <div class="stat-card">

            <div class="stat-icon">📝</div>

            <h3><?= $submitted ?></h3>

            <p>Pending / Submitted</p>

        </div>

        <div class="stat-card">

            <div class="stat-icon">🔍</div>

            <h3><?= $under_review ?></h3>

            <p>Under Review</p>

        </div>

        <div class="stat-card">

            <div class="stat-icon">⚙️</div>

            <h3><?= $in_progress ?></h3>

            <p>In Progress</p>

        </div>

        <div class="stat-card">

            <div class="stat-icon">✅</div>

            <h3><?= $resolved ?></h3>

            <p>Resolved</p>

        </div>

        <div class="stat-card">

            <div class="stat-icon">❌</div>

            <h3><?= $rejected ?></h3>

            <p>Rejected</p>

        </div>

    </section>

    <!-- SERVICES -->

    <h2 class="section-title">
        Our Services
    </h2>

    <div class="notification-count">

        🔔 Unread Notifications:

        <?= $unread_notifications ?>

    </div>

    <section class="services">

        <!-- Submit Complaint -->

        <div class="service-card">

            <div class="service-icon">📝</div>

            <h3>Submit Complaint</h3>

            <p>
                Report cleanliness problems, waste dumping
                and other environmental issues in your neighborhood.
            </p>

            <a href="submit_complaint.php">
                Submit Now →
            </a>

        </div>

        <!-- My Complaints -->

        <div class="service-card">

            <div class="service-icon">📋</div>

            <h3>My Complaints</h3>

            <p>
                View all complaints you have submitted and
                check their current status.
            </p>

            <a href="my_complaints.php">
                View Complaints →
            </a>

        </div>

        <!-- Track Complaint -->

        <div class="service-card">

            <div class="service-icon">🔍</div>

            <h3>Track Complaint</h3>

            <p>
                Follow your complaint using its tracking code
                and see its progress.
            </p>

            <a href="track_complaint.php">
                Track Now →
            </a>

        </div>

        <!-- My Account -->

        <div class="service-card">

            <div class="service-icon">👤</div>

            <h3>My Account</h3>

            <p>
                View your personal information and manage
                your account details.
            </p>

            <a href="my_account.php">
                View Account →
            </a>

        </div>

        <!-- Notifications -->

        <div class="service-card">

            <div class="service-icon">🔔</div>

            <h3>Notifications</h3>

            <p>
                View updates about your complaints and receive
                important information from the staff.
            </p>

            <p>
                <strong>
                    Unread Notifications:
                    <?= $unread_notifications ?>
                </strong>
            </p>

            <a href="notifications.php">
                View Notifications →
            </a>

        </div>

    </section>

    <!-- FOOTER -->

    <footer>

        © 2026 MCCMS - Mogadishu City Cleanliness
        Complaint Management System

    </footer>

</main>

</body>
</html>
