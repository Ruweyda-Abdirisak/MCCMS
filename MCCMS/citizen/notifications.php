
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

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";

// Logout
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["logout"])
) {
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request.");
    }

    session_unset();
    session_destroy();

    header("Location: ../login.php");
    exit();
}

// Mark One Notification as Read
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["mark_read"])
) {
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request.");
    }

    $notification_id = filter_input(
        INPUT_POST,
        "notification_id",
        FILTER_VALIDATE_INT
    );

    if ($notification_id && $notification_id > 0) {

        $stmt = $conn->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE notification_id = :notification_id
            AND user_id = :user_id
        ");

        $stmt->execute([
            ":notification_id" => $notification_id,
            ":user_id" => $user_id
        ]);

        $message = "Notification marked as read.";

    } else {
        $message = "Invalid notification.";
    }
}

// Mark All Notifications as Read
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["mark_all"])
) {
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request.");
    }

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = :user_id
        AND is_read = 0
    ");

    $stmt->execute([
        ":user_id" => $user_id
    ]);

    $message = "All notifications marked as read.";
}

// Get Unread Notification Count
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = :user_id
    AND is_read = 0
");

$stmt->execute([
    ":user_id" => $user_id
]);

$unread_count = (int)$stmt->fetchColumn();

// Get All Notifications
$stmt = $conn->prepare("
    SELECT *
    FROM notifications
    WHERE user_id = :user_id
    ORDER BY created_at DESC
");

$stmt->execute([
    ":user_id" => $user_id
]);

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Escape Output
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$safe_name = e($full_name);
$csrf_token = e($_SESSION["csrf_token"]);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Notifications | MCCMS</title>

<style>

/* GLOBAL */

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

/* MAIN */

.main {
    margin-left: 255px;
    padding: 30px 40px;
}

/* TOPBAR */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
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

/* PAGE HEADER */

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.page-header h1 {
    color: #123b67;
    font-size: 27px;
    margin-bottom: 9px;
}

.subtitle {
    color: #75849a;
    font-size: 14px;
}

/* COUNT CARD */

.count-card {
    background: white;
    padding: 20px 25px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border-left: 4px solid #1769aa;
    min-width: 170px;
}

.count-card p {
    color: #75849a;
    font-size: 13px;
    margin-bottom: 7px;
}

.count-card h2 {
    color: #1769aa;
    font-size: 28px;
}

/* ALERT */

.alert {
    background: #eaf5ff;
    color: #1769aa;
    padding: 15px 18px;
    border-radius: 9px;
    margin-bottom: 22px;
    border-left: 4px solid #1769aa;
    font-size: 14px;
}

/* ACTIONS */

.actions {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 20px;
}

button {
    border: none;
    cursor: pointer;
    padding: 11px 17px;
    border-radius: 8px;
    background: #1769aa;
    color: white;
    font-weight: bold;
    font-size: 13px;
    transition: 0.3s;
}

button:hover {
    background: #123b67;
}

.mark-all-btn {
    background: #1769aa;
}

/* NOTIFICATION CARD */

.notification {
    background: white;
    padding: 23px;
    border-radius: 12px;
    margin-bottom: 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    border-left: 5px solid #d8e2ee;
    box-shadow: 0 4px 14px rgba(0,0,0,0.04);
    transition: 0.3s;
}

.notification:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 18px rgba(0,0,0,0.07);
}

.notification.unread {
    background: #eaf5ff;
    border-left-color: #1769aa;
}

.notification-content {
    flex: 1;
    min-width: 0;
}

.notification h3 {
    color: #123b67;
    font-size: 16px;
    margin-bottom: 10px;
}

.notification p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.notification small {
    display: block;
    margin-top: 12px;
    color: #8995a5;
    font-size: 12px;
}

.new-badge {
    display: inline-block;
    background: #1769aa;
    color: white;
    font-size: 10px;
    padding: 4px 8px;
    border-radius: 20px;
    margin-left: 7px;
    vertical-align: middle;
}

.read-badge {
    display: inline-block;
    background: #e8eef5;
    color: #64748b;
    font-size: 10px;
    padding: 4px 8px;
    border-radius: 20px;
    margin-left: 7px;
    vertical-align: middle;
}

.read-form {
    flex-shrink: 0;
}

.read-btn {
    background: #1769aa;
    white-space: nowrap;
}

.read-btn:hover {
    background: #123b67;
}

/* EMPTY STATE */

.empty {
    background: white;
    padding: 65px 20px;
    text-align: center;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.empty-icon {
    font-size: 45px;
    margin-bottom: 18px;
}

.empty h2 {
    color: #123b67;
    margin-bottom: 10px;
    font-size: 21px;
}

.empty p {
    color: #75849a;
    font-size: 14px;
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

/* RESPONSIVE */

@media(max-width: 1100px) {

    .main {
        padding: 25px;
    }
}

@media(max-width: 700px) {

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
    }

    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .count-card {
        width: 100%;
    }

    .notification {
        flex-direction: column;
        align-items: flex-start;
    }

    .read-form {
        width: 100%;
    }

    .read-btn {
        width: 100%;
    }

    .actions {
        justify-content: stretch;
    }

    .actions form,
    .mark-all-btn {
        width: 100%;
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

    <a href="dashboard.php">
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

    <a href="notifications.php" class="active">

        <span class="nav-label">🔔 Notifications</span>

        <?php if ($unread_count > 0): ?>

            <span class="notification-badge">
                <?= $unread_count ?>
            </span>

        <?php endif; ?>

    </a>

    <a href="my_account.php">
        <span class="nav-label">👤 My Account</span>
    </a>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= $csrf_token ?>"
        >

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

    <!-- PAGE HEADER -->

    <section class="page-header">

        <div>

            <h1>My Notifications 🔔</h1>

            <p class="subtitle">
                Stay updated about your complaints and their progress.
            </p>

        </div>

        <div class="count-card">

            <p>Unread Notifications</p>

            <h2><?= $unread_count ?></h2>

        </div>

    </section>

    <!-- SUCCESS MESSAGE -->

    <?php if ($message): ?>

        <div class="alert">
            ✓ <?= e($message) ?>
        </div>

    <?php endif; ?>

    <!-- MARK ALL AS READ -->

    <?php if ($unread_count > 0): ?>

        <div class="actions">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= $csrf_token ?>"
                >

                <button
                    type="submit"
                    name="mark_all"
                    class="mark-all-btn"
                >
                    ✓ Mark All as Read
                </button>

            </form>

        </div>

    <?php endif; ?>

    <!-- NOTIFICATIONS LIST -->

    <?php if (count($notifications) > 0): ?>

        <?php foreach ($notifications as $notification): ?>

            <?php
                $is_unread = ((int)$notification["is_read"] === 0);
            ?>

            <div class="notification <?= $is_unread ? 'unread' : '' ?>">

                <div class="notification-content">

                    <h3>

                        <?= e($notification["title"]) ?>

                        <?php if ($is_unread): ?>

                            <span class="new-badge">
                                NEW
                            </span>

                        <?php else: ?>

                            <span class="read-badge">
                                READ
                            </span>

                        <?php endif; ?>

                    </h3>

                    <p>
                        <?= nl2br(e($notification["message"])) ?>
                    </p>

                    <small>
                        🕒 <?= e($notification["created_at"]) ?>
                    </small>

                </div>

                <?php if ($is_unread): ?>

                    <form method="POST" class="read-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= $csrf_token ?>"
                        >

                        <input
                            type="hidden"
                            name="notification_id"
                            value="<?= (int)$notification["notification_id"] ?>"
                        >

                        <button
                            type="submit"
                            name="mark_read"
                            class="read-btn"
                        >
                            ✓ Mark as Read
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">
                🔔
            </div>

            <h2>No Notifications Yet</h2>

            <p>
                You don't have any notifications at the moment.
                New updates will appear here.
            </p>

        </div>

    <?php endif; ?>

    <!-- FOOTER -->

    <footer>

        © 2026 MCCMS - Mogadishu City Cleanliness
        Complaint Management System

    </footer>

</main>

</body>
</html>
