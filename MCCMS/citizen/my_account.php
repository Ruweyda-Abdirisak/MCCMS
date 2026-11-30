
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

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Escape Output
function clean($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

// Verify CSRF Token
function validCsrf() {
    return isset($_POST["csrf_token"], $_SESSION["csrf_token"])
        && hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        );
}

// Logout
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["logout"])
) {
    if (!validCsrf()) {
        die("Invalid request.");
    }

    session_unset();
    session_destroy();

    header("Location: ../login.php");
    exit();
}

// ======================================
// UPDATE PROFILE
// ======================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_profile"])
) {
    if (!validCsrf()) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $full_name = trim($_POST["full_name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        if ($full_name === "" || $phone === "") {

            $message = "Name and phone number are required.";
            $message_type = "error";

        } elseif (
            strlen($full_name) > 100 ||
            strlen($phone) > 20
        ) {

            $message = "Name or phone number is too long.";
            $message_type = "error";

        } else {

            // Check Duplicate Phone
            $check = $conn->prepare("
                SELECT user_id
                FROM users
                WHERE phone = :phone
                AND user_id != :user_id
                LIMIT 1
            ");

            $check->execute([
                "phone" => $phone,
                "user_id" => $user_id
            ]);

            if ($check->fetch()) {

                $message = "This phone number is already registered.";
                $message_type = "error";

            } else {

                // Update Profile
                $update = $conn->prepare("
                    UPDATE users
                    SET full_name = :full_name,
                        phone = :phone
                    WHERE user_id = :user_id
                ");

                $update->execute([
                    "full_name" => $full_name,
                    "phone" => $phone,
                    "user_id" => $user_id
                ]);

                $_SESSION["full_name"] = $full_name;

                $message = "Profile updated successfully!";
                $message_type = "success";
            }
        }
    }
}

// ======================================
// CHANGE PASSWORD
// ======================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["change_password"])
) {
    if (!validCsrf()) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $current_password = $_POST["current_password"] ?? "";
        $new_password = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        // Get Current Password
        $pass_stmt = $conn->prepare("
            SELECT password
            FROM users
            WHERE user_id = :user_id
            LIMIT 1
        ");

        $pass_stmt->execute([
            "user_id" => $user_id
        ]);

        $account = $pass_stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$account ||
            !password_verify(
                $current_password,
                $account["password"]
            )
        ) {

            $message = "Your current password is incorrect.";
            $message_type = "error";

        } elseif (strlen($new_password) < 8) {

            $message = "New password must be at least 8 characters.";
            $message_type = "error";

        } elseif ($new_password !== $confirm_password) {

            $message = "New passwords do not match.";
            $message_type = "error";

        } elseif ($current_password === $new_password) {

            $message = "New password must be different from current password.";
            $message_type = "error";

        } else {

            // Hash New Password
            $hashed_password = password_hash(
                $new_password,
                PASSWORD_DEFAULT
            );

            // Update Password
            $update_pass = $conn->prepare("
                UPDATE users
                SET password = :password
                WHERE user_id = :user_id
            ");

            $update_pass->execute([
                "password" => $hashed_password,
                "user_id" => $user_id
            ]);

            $message = "Password changed successfully!";
            $message_type = "success";
        }
    }
}

// ======================================
// GET ACCOUNT INFORMATION
// ======================================

$stmt = $conn->prepare("
    SELECT
        full_name,
        email,
        phone,
        role,
        is_active,
        created_at
    FROM users
    WHERE user_id = :user_id
    LIMIT 1
");

$stmt->execute([
    "user_id" => $user_id
]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_unset();
    session_destroy();

    header("Location: ../login.php");
    exit();
}

// Account Status
$status = ((int)$user["is_active"] === 1)
    ? "Active"
    : "Inactive";

$status_color = ((int)$user["is_active"] === 1)
    ? "#16834a"
    : "#d43d3d";

// Registration Date
$registration_date = !empty($user["created_at"])
    ? date("d M Y", strtotime($user["created_at"]))
    : "Not available";

// Unread Notifications
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = :user_id
    AND is_read = 0
");

$stmt->execute([
    "user_id" => $user_id
]);

$unread_notifications = (int)$stmt->fetchColumn();

$csrf_token = clean($_SESSION["csrf_token"]);
$safe_name = clean($user["full_name"]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Account | MCCMS</title>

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
    margin-bottom: 25px;
}

.page-header h1 {
    color: #123b67;
    font-size: 27px;
    margin-bottom: 9px;
}

.page-header p {
    color: #75849a;
    font-size: 14px;
    line-height: 1.6;
}

/* ACCOUNT CARD */

.account-card {
    background: white;
    max-width: 950px;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 4px 18px rgba(0,0,0,0.05);
}

/* PROFILE HEADER */

.profile-header {
    text-align: center;
    padding-bottom: 25px;
    border-bottom: 1px solid #e8edf3;
    margin-bottom: 25px;
}

.avatar {
    width: 85px;
    height: 85px;
    border-radius: 50%;
    background: #eaf5ff;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 38px;
    margin: 0 auto 15px;
}

.profile-header h2 {
    color: #123b67;
    margin-bottom: 8px;
    font-size: 22px;
}

.profile-header p {
    color: #75849a;
    font-size: 14px;
}

/* ACCOUNT STATUS */

.account-status {
    display: inline-block;
    margin-top: 12px;
    padding: 6px 13px;
    border-radius: 20px;
    background: #eaf5ff;
    color: #1769aa;
    font-size: 12px;
    font-weight: bold;
}

/* MESSAGES */

.message {
    padding: 14px 16px;
    border-radius: 8px;
    margin-bottom: 22px;
    font-size: 14px;
    line-height: 1.5;
}

.success {
    background: #e5f7eb;
    color: #16834a;
    border-left: 4px solid #16834a;
}

.error {
    background: #ffe9e9;
    color: #c0392b;
    border-left: 4px solid #c0392b;
}

/* ACCOUNT INFORMATION */

.section-heading {
    color: #123b67;
    font-size: 19px;
    margin-bottom: 20px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.info-item {
    background: #f5f9fd;
    padding: 19px;
    border-radius: 10px;
    border: 1px solid #edf2f8;
}

.info-item label {
    display: block;
    font-size: 13px;
    color: #75849a;
    margin-bottom: 9px;
}

.info-item p {
    font-weight: bold;
    color: #123b67;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.info-item .status {
    color: <?php echo $status_color; ?>;
}

/* FORM SECTIONS */

.edit-section,
.password-section {
    margin-top: 32px;
    padding-top: 27px;
    border-top: 1px solid #e8edf3;
}

.edit-section h3,
.password-section h3 {
    color: #123b67;
    font-size: 19px;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 19px;
}

.form-group label {
    display: block;
    margin-bottom: 9px;
    color: #52657c;
    font-size: 14px;
    font-weight: bold;
}

.form-group input {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #d6e1ed;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
    background: #ffffff;
    color: #263449;
    transition: 0.3s;
}

.form-group input:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,0.10);
}

/* BUTTONS */

.buttons {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.update-btn,
.password-btn {
    background: #1769aa;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    transition: 0.3s;
}

.update-btn:hover,
.password-btn:hover {
    background: #123b67;
}

/* BACK BUTTON */

.back-btn {
    display: inline-block;
    margin-top: 28px;
    background: #eaf5ff;
    color: #1769aa;
    padding: 12px 22px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: bold;
    transition: 0.3s;
}

.back-btn:hover {
    background: #d8edff;
}

/* FOOTER */

footer {
    text-align: center;
    color: #8794a5;
    margin-top: 35px;
    padding: 20px 0;
    border-top: 1px solid #e5eaf1;
    font-size: 12px;
}

/* RESPONSIVE */

@media(max-width: 900px) {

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

    .info-grid {
        grid-template-columns: 1fr;
    }

    .account-card {
        padding: 20px;
    }

    .page-header h1 {
        font-size: 23px;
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

    <a href="notifications.php">

        <span class="nav-label">🔔 Notifications</span>

        <?php if ($unread_notifications > 0): ?>

            <span class="notification-badge">
                <?= $unread_notifications ?>
            </span>

        <?php endif; ?>

    </a>

    <a href="my_account.php" class="active">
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

        <h1>My Account 👤</h1>

        <p>
            View and update your personal information
            and manage your account security.
        </p>

    </section>

    <!-- ACCOUNT CARD -->

    <section class="account-card">

        <!-- MESSAGE -->

        <?php if ($message !== ""): ?>

            <div class="message <?= clean($message_type) ?>">

                <?= clean($message) ?>

            </div>

        <?php endif; ?>

        <!-- PROFILE HEADER -->

        <div class="profile-header">

            <div class="avatar">
                👤
            </div>

            <h2>
                <?= clean($user["full_name"]) ?>
            </h2>

            <p>Citizen Account</p>

            <span class="account-status">
                <?= clean($status) ?> Account
            </span>

        </div>

        <!-- ACCOUNT INFORMATION -->

        <h3 class="section-heading">
            📋 Account Information
        </h3>

        <div class="info-grid">

            <div class="info-item">

                <label>Full Name</label>

                <p>
                    <?= clean($user["full_name"]) ?>
                </p>

            </div>

            <div class="info-item">

                <label>Email Address</label>

                <p>
                    <?= clean($user["email"]) ?>
                </p>

            </div>

            <div class="info-item">

                <label>Phone Number</label>

                <p>
                    <?= clean($user["phone"]) ?>
                </p>

            </div>

            <div class="info-item">

                <label>Account Role</label>

                <p>
                    <?= ucfirst(clean($user["role"])) ?>
                </p>

            </div>

            <div class="info-item">

                <label>Account Status</label>

                <p class="status">
                    <?= clean($status) ?>
                </p>

            </div>

            <div class="info-item">

                <label>Registration Date</label>

                <p>
                    <?= clean($registration_date) ?>
                </p>

            </div>

        </div>

        <!-- EDIT PROFILE -->

        <div class="edit-section">

            <h3>✏️ Edit Profile</h3>

            <form method="POST" action="my_account.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= $csrf_token ?>"
                >

                <div class="form-group">

                    <label for="full_name">
                        Full Name
                    </label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="100"
                        value="<?= clean($user["full_name"]) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="phone">
                        Phone Number
                    </label>

                    <input
                        type="text"
                        id="phone"
                        name="phone"
                        maxlength="20"
                        value="<?= clean($user["phone"]) ?>"
                        required
                    >

                </div>

                <div class="buttons">

                    <button
                        type="submit"
                        name="update_profile"
                        class="update-btn"
                    >
                        💾 Save Changes
                    </button>

                </div>

            </form>

        </div>

        <!-- CHANGE PASSWORD -->

        <div class="password-section">

            <h3>🔐 Change Password</h3>

            <form method="POST" action="my_account.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= $csrf_token ?>"
                >

                <div class="form-group">

                    <label for="current_password">
                        Current Password
                    </label>

                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        placeholder="Enter current password"
                        autocomplete="current-password"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="new_password">
                        New Password
                    </label>

                    <input
                        type="password"
                        id="new_password"
                        name="new_password"
                        placeholder="Enter new password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="confirm_password">
                        Confirm New Password
                    </label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Confirm new password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                </div>

                <button
                    type="submit"
                    name="change_password"
                    class="password-btn"
                >
                    🔐 Change Password
                </button>

            </form>

        </div>

        <!-- BACK BUTTON -->

        <a href="dashboard.php" class="back-btn">
            ← Back to Dashboard
        </a>

    </section>

    <!-- FOOTER -->

    <footer>

        © 2026 MCCMS - Mogadishu City Cleanliness
        Complaint Management System

    </footer>

</main>

</body>
</html>
