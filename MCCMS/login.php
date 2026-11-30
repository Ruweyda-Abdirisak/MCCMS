
<?php
session_start();

require_once "config/database.php";

$error = "";

// Redirect users who are already logged in
if (isset($_SESSION["user_id"], $_SESSION["role"])) {

    if ($_SESSION["role"] === "admin") {
        header("Location: admin/dashboard.php");
        exit;
    }

    if ($_SESSION["role"] === "staff") {
        header("Location: staff/dashboard.php");
        exit;
    }

    if ($_SESSION["role"] === "citizen") {
        header("Location: citizen/dashboard.php");
        exit;
    }
}

// Process login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    // Validate input
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === "") {

        $error = "Fadlan geli email iyo password sax ah.";

    } else {

        try {

            // Find user
            $sql = "SELECT
                        user_id,
                        full_name,
                        email,
                        password,
                        role,
                        is_active
                    FROM users
                    WHERE email = :email
                    LIMIT 1";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":email" => $email
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Check email and password
            if (!$user || !password_verify($password, $user["password"])) {

                $error = "Email ama password waa khalad.";

            } 
            // Check account status
            elseif ((int)$user["is_active"] !== 1) {

                $error = "Akoonkaaga hadda ma shaqaynayo. Fadlan la xiriir maamulka.";

            } else {

                // Normalize role
                $role = strtolower(trim($user["role"]));

                // Check valid role
                if (!in_array($role, ["citizen", "staff", "admin"], true)) {

                    $error = "Role-ka account-kaaga lama aqoonsan.";

                } else {

                    // Regenerate session ID
                    session_regenerate_id(true);

                    // Store user information in session
                    $_SESSION["user_id"] = $user["user_id"];
                    $_SESSION["full_name"] = $user["full_name"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = $role;

                    // Redirect according to role
                    if ($role === "admin") {

                        header("Location: admin/dashboard.php");
                        exit;

                    } elseif ($role === "staff") {

                        header("Location: staff/dashboard.php");
                        exit;

                    } elseif ($role === "citizen") {

                        header("Location: citizen/dashboard.php");
                        exit;

                    }
                }
            }

        } catch (PDOException $e) {

            $error = "Cilad ayaa dhacday. Fadlan mar kale isku day.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MCCMS | Login</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 25px;

    background:
        radial-gradient(circle at 15% 20%, rgba(35, 150, 200, 0.28), transparent 30%),
        radial-gradient(circle at 85% 80%, rgba(0, 200, 170, 0.20), transparent 30%),
        linear-gradient(135deg, #071b35, #103e65, #087e91);

    overflow-x: hidden;
    position: relative;
}

/* Background decorations */

body::before,
body::after {
    content: "";
    position: fixed;
    border-radius: 50%;
    pointer-events: none;
}

body::before {
    width: 350px;
    height: 350px;
    top: -130px;
    right: -100px;
    background: rgba(255,255,255,0.07);
    filter: blur(2px);
}

body::after {
    width: 300px;
    height: 300px;
    bottom: -130px;
    left: -100px;
    background: rgba(255,255,255,0.06);
}

/* Main container */

.login-container {
    width: 100%;
    max-width: 460px;
    position: relative;
    z-index: 2;
}

/* Login card */

.login-box {
    background: rgba(255,255,255,0.97);
    padding: 42px 38px;
    border-radius: 20px;

    box-shadow:
        0 25px 70px rgba(0,0,0,0.30),
        0 5px 20px rgba(0,0,0,0.10);

    animation: appear 0.7s ease;
}

@keyframes appear {
    from {
        opacity: 0;
        transform: translateY(25px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Logo */

.logo {
    text-align: center;
    margin-bottom: 30px;
}

.logo-icon {
    width: 68px;
    height: 68px;
    background: linear-gradient(135deg, #087b9d, #13a88d);
    border-radius: 18px;

    display: flex;
    justify-content: center;
    align-items: center;

    color: white;
    font-size: 29px;
    font-weight: bold;

    margin: 0 auto 15px;

    box-shadow: 0 8px 20px rgba(8,123,157,0.25);
}

.logo h1 {
    color: #123d60;
    font-size: 30px;
    font-weight: 800;
    letter-spacing: 2px;
}

.logo p {
    color: #758493;
    font-size: 12px;
    line-height: 1.6;
    margin-top: 7px;
}

/* Heading */

.login-box h2 {
    color: #173c5a;
    font-size: 25px;
    text-align: center;
    margin-bottom: 7px;
}

.subtitle {
    color: #84909b;
    text-align: center;
    font-size: 14px;
    margin-bottom: 28px;
}

/* Form */

form label {
    display: block;
    color: #34495e;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
}

form input {
    width: 100%;
    padding: 14px 15px;
    border: 1px solid #dce4ec;
    border-radius: 9px;
    outline: none;
    font-size: 14px;
    color: #263b50;
    background: #f9fbfd;
    margin-bottom: 20px;
    transition: 0.3s;
}

form input:focus {
    border-color: #0788a5;
    background: white;
    box-shadow: 0 0 0 3px rgba(8,136,165,0.12);
}

form input::placeholder {
    color: #a8b2bd;
}

/* Password field */

.password-wrapper {
    position: relative;
}

.password-wrapper input {
    padding-right: 65px;
}

.show-password {
    position: absolute;
    right: 12px;
    top: 12px;
    border: none;
    background: transparent;
    color: #07839c;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

/* Login button */

.login-button {
    width: 100%;
    padding: 15px;
    border: none;
    border-radius: 9px;

    background: linear-gradient(135deg, #087c9b, #12a58d);

    color: white;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;

    margin-top: 5px;
    transition: 0.3s;

    box-shadow: 0 7px 17px rgba(8,124,155,0.20);
}

.login-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(8,124,155,0.30);
}

.login-button:active {
    transform: scale(0.98);
}

/* Error message */

.error-message {
    background: #fff0f0;
    border: 1px solid #ffcaca;
    color: #c0392b;
    padding: 12px;
    border-radius: 8px;
    font-size: 13px;
    text-align: center;
    margin-bottom: 20px;
}

/* Footer */

.footer-text {
    text-align: center;
    color: #99a5af;
    font-size: 11px;
    margin-top: 27px;
    padding-top: 18px;
    border-top: 1px solid #edf0f3;
}

/* Mobile responsive */

@media(max-width: 480px) {

    body {
        padding: 15px;
    }

    .login-box {
        padding: 32px 23px;
    }

    .logo h1 {
        font-size: 26px;
    }

}

</style>

</head>

<body>

<div class="login-container">

    <div class="login-box">

        <div class="logo">

            <div class="logo-icon">
                M
            </div>

            <h1>MCCMS</h1>

            <p>
                Mogadishu City Cleanliness<br>
                Complaint Management System
            </p>

        </div>

        <h2>Welcome Back!</h2>

        <p class="subtitle">
            Login to access your account
        </p>

        <?php if ($error !== ""): ?>

            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <label for="email">
                Email Address
            </label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email address"
                autocomplete="username"
                value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                required
            >

            <label for="password">
                Password
            </label>

            <div class="password-wrapper">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="show-password"
                    id="togglePassword"
                >
                    Show
                </button>

            </div>

            <button type="submit" class="login-button">
                Login to Account →
            </button>

        </form>

        <p class="footer-text">
            © 2026 MCCMS | Mogadishu City Cleanliness Management
        </p>

    </div>

</div>

<script>

const passwordInput = document.getElementById("password");
const toggleButton = document.getElementById("togglePassword");

toggleButton.addEventListener("click", function () {

    if (passwordInput.type === "password") {

        passwordInput.type = "text";
        toggleButton.textContent = "Hide";

    } else {

        passwordInput.type = "password";
        toggleButton.textContent = "Show";

    }

});

</script>

</body>
</html>
