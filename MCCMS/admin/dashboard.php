
<?php
session_start();

require_once "../config/database.php";

// Admin authentication
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

$adminName = $_SESSION["full_name"] ?? "Administrator";

$totalComplaints = 0;
$pendingComplaints = 0;
$inProgressComplaints = 0;
$resolvedComplaints = 0;
$rejectedComplaints = 0;
$totalCitizens = 0;
$totalStaff = 0;
$recentComplaints = [];

try {

    // Complaint statistics
    $sql = "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(LOWER(status) = 'pending'), 0) AS pending,
        COALESCE(SUM(LOWER(status) = 'in_progress'), 0) AS in_progress,
        COALESCE(SUM(LOWER(status) = 'resolved'), 0) AS resolved,
        COALESCE(SUM(LOWER(status) = 'rejected'), 0) AS rejected
        FROM complaints";

    $stmt = $conn->query($sql);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($stats) {
        $totalComplaints = (int)$stats["total"];
        $pendingComplaints = (int)$stats["pending"];
        $inProgressComplaints = (int)$stats["in_progress"];
        $resolvedComplaints = (int)$stats["resolved"];
        $rejectedComplaints = (int)$stats["rejected"];
    }

    // Total citizens
    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM users WHERE role = 'citizen'"
    );
    $stmt->execute();
    $totalCitizens = (int)$stmt->fetchColumn();

    // Total staff
    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM users WHERE role = 'staff'"
    );
    $stmt->execute();
    $totalStaff = (int)$stmt->fetchColumn();

    // Recent complaints
    $sql = "SELECT
                c.complaint_id,
                c.tracking_code,
                c.subject,
                c.status,
                c.priority,
                c.created_at,
                u.full_name,
                cat.category_name,
                d.district_name
            FROM complaints c
            LEFT JOIN users u
                ON c.citizen_id = u.user_id
            LEFT JOIN categories cat
                ON c.category_id = cat.category_id
            LEFT JOIN districts d
                ON c.district_id = d.district_id
            ORDER BY c.created_at DESC
            LIMIT 8";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $recentComplaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $dbError = "Unable to load dashboard information.";

}

function clean($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function statusClass($status) {

    $status = strtolower(trim((string)$status));

    switch ($status) {
        case "pending":
        case "submitted":
            return "pending";

        case "under_review":
            return "review";

        case "in_progress":
            return "progress";

        case "resolved":
            return "resolved";

        case "rejected":
            return "rejected";

        default:
            return "pending";
    }
}

function formatStatus($status) {
    return ucwords(str_replace("_", " ", (string)$status));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Dashboard | MCCMS</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    background: #f4f7fc;
    color: #263449;
}

/* Sidebar */

.sidebar {
    width: 255px;
    height: 100vh;
    background: #123b67;
    position: fixed;
    top: 0;
    left: 0;
    padding: 25px 16px;
    overflow-y: auto;
}

.logo {
    text-align: center;
    padding: 10px 0 30px;
    border-bottom: 1px solid rgba(255,255,255,0.12);
}

.logo-icon {
    width: 52px;
    height: 52px;
    background: #ffffff;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    font-size: 24px;
    font-weight: 800;
    margin: 0 auto 12px;
}

.logo h2 {
    color: white;
    font-size: 22px;
    letter-spacing: 1px;
}

.logo p {
    color: #b9d7f0;
    font-size: 10px;
    margin-top: 6px;
}

.menu-title {
    color: #91b7d8;
    font-size: 10px;
    font-weight: 700;
    margin: 28px 10px 12px;
    letter-spacing: 1.5px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #d7e8f7;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 8px;
    margin-bottom: 6px;
    font-size: 13px;
    transition: 0.3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #247bc0;
    color: white;
}

.sidebar a.logout {
    color: #ffb5b5;
}

.sidebar a.logout:hover {
    background: #a83232;
    color: white;
}

/* Main content */

.main {
    margin-left: 255px;
    padding: 28px;
}

/* Topbar */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h1 {
    color: #123b67;
    font-size: 25px;
}

.topbar p {
    color: #8290a1;
    font-size: 13px;
    margin-top: 5px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    padding: 10px 16px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.04);
}

.admin-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #eaf5ff;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.admin-profile strong {
    font-size: 13px;
    color: #123b67;
}

.admin-profile small {
    display: block;
    color: #8b98a8;
    font-size: 11px;
    margin-top: 3px;
}

/* Welcome section */

.welcome {
    background: linear-gradient(110deg, #1769aa, #123b67);
    padding: 27px;
    border-radius: 13px;
    color: white;
    margin-bottom: 27px;
    box-shadow: 0 8px 20px rgba(18,59,103,0.13);
}

.welcome h2 {
    font-size: 21px;
    margin-bottom: 8px;
}

.welcome p {
    font-size: 13px;
    color: #dcecff;
}

/* Statistics */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.section-heading h2 {
    color: #123b67;
    font-size: 18px;
}

.section-heading span {
    color: #8794a4;
    font-size: 12px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
    border: 1px solid #edf1f6;
    transition: 0.3s;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.blue {
    background: #eaf5ff;
    color: #1769aa;
}

.orange {
    background: #fff3e6;
    color: #e58a27;
}

.purple {
    background: #f1ebff;
    color: #7952c8;
}

.green {
    background: #e7f8ef;
    color: #20965a;
}

.red {
    background: #fff0f0;
    color: #d34c4c;
}

.stat-card h3 {
    color: #123b67;
    font-size: 27px;
    margin-top: 18px;
}

.stat-card p {
    color: #8794a4;
    font-size: 12px;
    margin-top: 5px;
}

/* Table */

.table-container {
    background: white;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
    border: 1px solid #edf1f6;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

thead {
    background: #f4f8fc;
}

th {
    text-align: left;
    color: #65778c;
    font-size: 11px;
    padding: 14px 12px;
    text-transform: uppercase;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf1f6;
    font-size: 12px;
    color: #45566b;
}

tbody tr:hover {
    background: #f8fbff;
}

.tracking {
    color: #1769aa;
    font-weight: 700;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.pending {
    background: #fff3df;
    color: #b87517;
}

.review {
    background: #f0eaff;
    color: #7952c8;
}

.progress {
    background: #eaf5ff;
    color: #1769aa;
}

.resolved {
    background: #e4f7ec;
    color: #20834e;
}

.rejected {
    background: #ffeaea;
    color: #c0392b;
}

.priority {
    font-weight: 700;
}

.priority.low {
    color: #25945b;
}

.priority.medium {
    color: #b78321;
}

.priority.high {
    color: #e07828;
}

.priority.urgent {
    color: #d93636;
}

.view-link {
    color: #1769aa;
    text-decoration: none;
    font-weight: 700;
}

.view-link:hover {
    text-decoration: underline;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #8995a5;
}

/* Bottom cards */

.bottom-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-top: 25px;
}

.info-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    border: 1px solid #edf1f6;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
}

.info-card h3 {
    color: #123b67;
    font-size: 15px;
    margin-bottom: 15px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px solid #edf1f6;
    font-size: 12px;
}

.info-row:last-child {
    border-bottom: none;
}

.info-row span {
    color: #8290a1;
}

.info-row strong {
    color: #1769aa;
}

/* Error */

.error-box {
    background: #fff0f0;
    border: 1px solid #ffcaca;
    color: #c0392b;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
}

/* Responsive */

@media(max-width: 1100px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 750px) {

    .sidebar {
        width: 75px;
        padding: 20px 8px;
    }

    .logo h2,
    .logo p,
    .menu-title,
    .sidebar a span {
        display: none;
    }

    .logo-icon {
        width: 43px;
        height: 43px;
        font-size: 19px;
    }

    .sidebar a {
        justify-content: center;
        font-size: 19px;
        padding: 14px 5px;
    }

    .main {
        margin-left: 75px;
        padding: 18px;
    }

    .bottom-grid {
        grid-template-columns: 1fr;
    }

}

@media(max-width: 480px) {

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome {
        padding: 20px;
    }

    .main {
        padding: 13px;
    }

}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">

        <div class="logo-icon">M</div>

        <h2>MCCMS</h2>

        <p>ADMINISTRATION PANEL</p>

    </div>

    <div class="menu-title">MAIN MENU</div>

    <a href="dashboard.php" class="active">
        <span>▦ &nbsp; Dashboard</span>
        <b>▦</b>
    </a>

    <a href="manage_complaints.php">
        <b>▤</b>
        <span>Manage Complaints</span>
    </a>

    <a href="manage_citizens.php">
        <b>♙</b>
        <span>Manage Citizens</span>
    </a>

    <a href="manage_staff.php">
        <b>♧</b>
        <span>Manage Staff</span>
    </a>

    <div class="menu-title">MANAGEMENT</div>

    <a href="categories.php">
        <b>▣</b>
        <span>Categories</span>
    </a>

    <a href="districts.php">
        <b>⌖</b>
        <span>Districts</span>
    </a>

    <a href="reports.php">
        <b>▥</b>
        <span>Reports</span>
    </a>

    <a href="settings.php">
        <b>⚙</b>
        <span>Settings</span>
    </a>

    <div class="menu-title">ACCOUNT</div>

    <a href="../logout.php" class="logout">
        <b>⇥</b>
        <span>Logout</span>
    </a>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div>
            <h1>Admin Dashboard</h1>
            <p>Welcome to MCCMS Administration Panel</p>
        </div>

        <div class="admin-profile">

            <div class="admin-avatar">
                <?= strtoupper(substr($adminName, 0, 1)) ?>
            </div>

            <div>
                <strong><?= clean($adminName) ?></strong>
                <small>System Administrator</small>
            </div>

        </div>

    </header>

    <!-- WELCOME -->

    <section class="welcome">

        <h2>Welcome Back, <?= clean($adminName) ?>!</h2>

        <p>
            Manage cleanliness complaints, monitor activities
            and oversee Mogadishu city cleanliness services.
        </p>

    </section>

    <?php if (isset($dbError)): ?>

        <div class="error-box">
            <?= clean($dbError) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="section-heading">

        <h2>System Overview</h2>

        <span>Live database statistics</span>

    </div>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon blue">▤</div>
            </div>

            <h3><?= $totalComplaints ?></h3>

            <p>Total Complaints</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon orange">◷</div>
            </div>

            <h3><?= $pendingComplaints ?></h3>

            <p>Pending Complaints</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon purple">⚙</div>
            </div>

            <h3><?= $inProgressComplaints ?></h3>

            <p>In Progress</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon green">✓</div>
            </div>

            <h3><?= $resolvedComplaints ?></h3>

            <p>Resolved Complaints</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon red">✕</div>
            </div>

            <h3><?= $rejectedComplaints ?></h3>

            <p>Rejected Complaints</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon blue">♙</div>
            </div>

            <h3><?= $totalCitizens ?></h3>

            <p>Total Citizens</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon purple">♧</div>
            </div>

            <h3><?= $totalStaff ?></h3>

            <p>Total Staff</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon green">▣</div>
            </div>

            <h3>
                <?= $totalComplaints > 0
                    ? round(($resolvedComplaints / $totalComplaints) * 100)
                    : 0 ?>%
            </h3>

            <p>Resolution Rate</p>

        </div>

    </section>

    <!-- RECENT COMPLAINTS -->

    <div class="section-heading">

        <h2>Recent Complaints</h2>

        <span>Latest 8 complaints</span>

    </div>

    <section class="table-container">

        <table>

            <thead>

                <tr>
                    <th>Tracking Code</th>
                    <th>Citizen</th>
                    <th>Subject</th>
                    <th>Category</th>
                    <th>District</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>

            </thead>

            <tbody>

            <?php if (!empty($recentComplaints)): ?>

                <?php foreach ($recentComplaints as $complaint): ?>

                    <tr>

                        <td class="tracking">
                            <?= clean($complaint["tracking_code"]) ?>
                        </td>

                        <td>
                            <?= clean($complaint["full_name"]) ?>
                        </td>

                        <td>
                            <?= clean($complaint["subject"]) ?>
                        </td>

                        <td>
                            <?= clean($complaint["category_name"]) ?>
                        </td>

                        <td>
                            <?= clean($complaint["district_name"]) ?>
                        </td>

                        <td>
                            <span class="priority <?= strtolower(clean($complaint["priority"])) ?>">
                                <?= clean($complaint["priority"]) ?>
                            </span>
                        </td>

                        <td>
                            <span class="status <?= statusClass($complaint["status"]) ?>">
                                <?= clean(formatStatus($complaint["status"])) ?>
                            </span>
                        </td>

                        <td>
                            <?= !empty($complaint["created_at"])
                                ? date("d M Y", strtotime($complaint["created_at"]))
                                : "-" ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" class="empty">
                        No complaints found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </section>

    <!-- BOTTOM INFORMATION -->

    <section class="bottom-grid">

        <div class="info-card">

            <h3>Complaint Status Summary</h3>

            <div class="info-row">
                <span>Pending</span>
                <strong><?= $pendingComplaints ?></strong>
            </div>

            <div class="info-row">
                <span>In Progress</span>
                <strong><?= $inProgressComplaints ?></strong>
            </div>

            <div class="info-row">
                <span>Resolved</span>
                <strong><?= $resolvedComplaints ?></strong>
            </div>

            <div class="info-row">
                <span>Rejected</span>
                <strong><?= $rejectedComplaints ?></strong>
            </div>

        </div>

        <div class="info-card">

            <h3>System Users</h3>

            <div class="info-row">
                <span>Registered Citizens</span>
                <strong><?= $totalCitizens ?></strong>
            </div>

            <div class="info-row">
                <span>Registered Staff</span>
                <strong><?= $totalStaff ?></strong>
            </div>

            <div class="info-row">
                <span>Total Complaints</span>
                <strong><?= $totalComplaints ?></strong>
            </div>

            <div class="info-row">
                <span>Resolution Rate</span>
                <strong>
                    <?= $totalComplaints > 0
                        ? round(($resolvedComplaints / $totalComplaints) * 100)
                        : 0 ?>%
                </strong>
            </div>

        </div>

    </section>

</main>

</body>
</html>
