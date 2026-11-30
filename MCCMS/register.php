
<?php
session_start();
require_once "config/database.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($full_name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === "" || $password === "") {
        $error = "Fadlan buuxi dhammaan xogta si sax ah.";
    } elseif ($password !== $confirm_password) {
        $error = "Labada password isma laha.";
    } elseif (strlen($password) < 8) {
        $error = "Password-ku waa inuu ugu yaraan ahaadaa 8 xaraf.";
    } else {

        $check = $conn->prepare(
            "SELECT user_id FROM users WHERE email = :email OR phone = :phone LIMIT 1"
        );

        $check->execute([
            "email" => $email,
            "phone" => $phone
        ]);

        if ($check->fetch()) {
            $error = "Email ama telefoonkan horay ayaa loo isticmaalay.";
        } else {

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $sql = "INSERT INTO users
                    (full_name, email, phone, password, role, is_active)
                    VALUES
                    (:full_name, :email, :phone, :password, 'citizen', 1)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                "full_name" => $full_name,
                "email" => $email,
                "phone" => $phone,
                "password" => $hashed_password
            ]);

            $success = "Diiwaangelintaadu waa guul! Hadda waad login samayn kartaa.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MCCMS - Citizen Registration</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="login-container">

    <div class="login-box">

        <div class="logo">
            <h1>MCCMS</h1>
            <p>Mogadishu City Cleanliness Complaint Management System</p>
        </div>

        <h2>Create Account</h2>

        <p class="subtitle">Register as a Citizen</p>

        <?php if ($error !== ""): ?>
            <div class="error-message">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div style="background:#e2f7e9;color:#176b35;padding:12px;border-radius:6px;margin-bottom:15px;">
                <?= htmlspecialchars($success) ?>
                <br><br>
                <a href="login.php">Go to Login</a>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php">

            <label>Full Name</label>
            <input
                type="text"
                name="full_name"
                placeholder="Enter your full name"
                required
            >

            <label>Email Address</label>
            <input
                type="email"
                name="email"
                placeholder="Enter your email"
                required
            >

            <label>Phone Number</label>
            <input
                type="tel"
                name="phone"
                placeholder="Enter your phone number"
                required
            >

            <label>Password</label>
            <input
                type="password"
                name="password"
                placeholder="Create password (minimum 8 characters)"
                minlength="8"
                required
            >

            <label>Confirm Password</label>
            <input
                type="password"
                name="confirm_password"
                placeholder="Confirm your password"
                required
            >

            <button type="submit">Register</button>

        </form>

        <p class="footer-text">
            Already have an account?
            <a href="login.php">Login Here</a>
        </p>

    </div>

</div>

</body>
</html>
