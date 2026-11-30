
<?php
session_start();

require_once "../config/database.php";

// ==========================================
// ADMIN AUTHENTICATION
// ==========================================

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

$admin_id = (int) $_SESSION["user_id"];

// ==========================================
// HELPER FUNCTION
// ==========================================

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusLabel($status) {
    return ucwords(str_replace("_", " ", $status));
}

function statusClass($status) {
    return strtolower(str_replace(" ", "_", $status));
}

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

$message = "";
$error = "";

// ==========================================
// GET COMPLAINT ID
// ==========================================

$complaint_id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$complaint_id || $complaint_id <= 0) {
    die("Invalid complaint ID.");
}

// ==========================================
// GET AVAILABLE STATUSES
// ==========================================

try {

    $statusColumn = $conn->query(
        "SHOW COLUMNS FROM complaints LIKE 'status'"
    )->fetch(PDO::FETCH_ASSOC);

    if (!$statusColumn) {
        throw new Exception("Status column not found.");
    }

    preg_match_all(
        "/'((?:[^'\\\\]|\\\\.)*)'/",
        $statusColumn["Type"],
        $matches
    );

    $allowedStatuses = $matches[1];

    if (empty($allowedStatuses)) {
        throw new Exception("No statuses found.");
    }

} catch (Exception $ex) {
    die("Database error: " . e($ex->getMessage()));
}

// ==========================================
// UPDATE COMPLAINT STATUS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrf_token, $token)) {

        $error = "Invalid request. Please refresh the page.";

    } else {

        $new_status = $_POST["status"] ?? "";
        $note = trim($_POST["note"] ?? "");

        if (!in_array($new_status, $allowedStatuses, true)) {

            $error = "Please select a valid status.";

        } else {

            try {

                $conn->beginTransaction();

                // Lock complaint row
                $check = $conn->prepare("
                    SELECT status
                    FROM complaints
                    WHERE complaint_id = :id
                    FOR UPDATE
                ");

                $check->execute([
                    ":id" => $complaint_id
                ]);

                $current = $check->fetch(PDO::FETCH_ASSOC);

                if (!$current) {
                    throw new Exception("Complaint not found.");
                }

                $old_status = $current["status"];

                // Update status and save history
                if ($old_status !== $new_status) {

                    $update = $conn->prepare("
                        UPDATE complaints
                        SET status = :status
                        WHERE complaint_id = :id
                    ");

                    $update->execute([
                        ":status" => $new_status,
                        ":id" => $complaint_id
                    ]);

                    $history = $conn->prepare("
                        INSERT INTO complaint_history
                        (
                            complaint_id,
                            changed_by,
                            new_status,
                            note
                        )
                        VALUES
                        (
                            :complaint_id,
                            :changed_by,
                            :new_status,
                            :note
                        )
                    ");

                    $history->execute([
                        ":complaint_id" => $complaint_id,
                        ":changed_by" => $admin_id,
                        ":new_status" => $new_status,
                        ":note" => $note !== "" ? $note : null
                    ]);

                } elseif ($note !== "") {

                    // Save note even if status is unchanged
                    $history = $conn->prepare("
                        INSERT INTO complaint_history
                        (
                            complaint_id,
                            changed_by,
                            new_status,
                            note
                        )
                        VALUES
                        (
                            :complaint_id,
                            :changed_by,
                            :new_status,
                            :note
                        )
                    ");

                    $history->execute([
                        ":complaint_id" => $complaint_id,
                        ":changed_by" => $admin_id,
                        ":new_status" => $old_status,
                        ":note" => $note
                    ]);
                }

                $conn->commit();

                header(
                    "Location: view_complaint.php?id=" .
                    $complaint_id . "&success=1"
                );
                exit;

            } catch (Exception $ex) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = "Update failed: " . $ex->getMessage();
            }
        }
    }
}

// ==========================================
// SUCCESS MESSAGE
// ==========================================

if (isset($_GET["success"])) {
    $message = "Complaint updated successfully.";
}

// ==========================================
// FETCH COMPLAINT DETAILS
// ==========================================

try {

    $stmt = $conn->prepare("
        SELECT
            c.*,

            u.full_name AS citizen_name,
            u.email AS citizen_email,
            u.phone AS citizen_phone,

            cat.category_name,
            d.district_name

        FROM complaints c

        LEFT JOIN users u
            ON c.citizen_id = u.user_id

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN districts d
            ON c.district_id = d.district_id

        WHERE c.complaint_id = :id
        LIMIT 1
    ");

    $stmt->execute([
        ":id" => $complaint_id
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {
        die("Complaint not found.");
    }

} catch (PDOException $ex) {

    die("Could not load complaint details: " . e($ex->getMessage()));
}

// ==========================================
// FETCH ATTACHMENTS
// ==========================================

$attachments = [];

try {

    $stmt = $conn->prepare("
        SELECT *
        FROM attachments
        WHERE complaint_id = :id
        ORDER BY uploaded_at DESC
    ");

    $stmt->execute([
        ":id" => $complaint_id
    ]);

    $attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    $attachments = [];
}

// ==========================================
// FETCH COMPLAINT HISTORY
// ==========================================

$history = [];

try {

    $stmt = $conn->prepare("
        SELECT
            h.*,
            u.full_name AS changed_by_name

        FROM complaint_history h

        LEFT JOIN users u
            ON h.changed_by = u.user_id

        WHERE h.complaint_id = :id

        ORDER BY h.changed_at DESC, h.history_id DESC
    ");

    $stmt->execute([
        ":id" => $complaint_id
    ]);

    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    $history = [];
}

// ==========================================
// MAP LOCATION
// ==========================================

$latitude = $complaint["latitude"] ?? null;
$longitude = $complaint["longitude"] ?? null;

$hasCoordinates =
    $latitude !== null &&
    $longitude !== null &&
    $latitude !== "" &&
    $longitude !== "";

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Complaint Details | MCCMS Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f7fc;
    color: #263449;
}

/* SIDEBAR */

.sidebar {
    width: 255px;
    height: 100vh;
    background: #123b67;
    color: white;
    position: fixed;
    top: 0;
    left: 0;
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    font-size: 21px;
    font-weight: bold;
    padding: 10px;
    margin-bottom: 35px;
}

.sidebar a {
    display: block;
    text-decoration: none;
    color: #dceaff;
    padding: 14px 15px;
    margin-bottom: 8px;
    border-radius: 7px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #247bc0;
    color: white;
}

/* MAIN */

.main {
    margin-left: 255px;
    padding: 30px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    color: #123b67;
    font-size: 27px;
}

.header p {
    color: #718096;
    font-size: 14px;
    margin-top: 8px;
}

.back-btn {
    display: inline-block;
    margin-bottom: 18px;
    text-decoration: none;
    color: #1769aa;
    font-weight: bold;
    font-size: 14px;
}

/* CARDS */

.card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
    margin-bottom: 22px;
}

.card h2 {
    font-size: 18px;
    color: #123b67;
    margin-bottom: 20px;
}

/* GRID */

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.detail-item {
    padding-bottom: 12px;
    border-bottom: 1px solid #edf1f6;
}

.detail-item label {
    display: block;
    font-size: 12px;
    color: #718096;
    margin-bottom: 7px;
}

.detail-item strong {
    font-size: 14px;
    color: #263449;
    overflow-wrap: anywhere;
}

.full-width {
    grid-column: 1 / -1;
}

/* BADGES */

.badge {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.submitted {
    background: #fff3cd;
    color: #856404;
}

.under_review {
    background: #dceeff;
    color: #1769aa;
}

.in_progress {
    background: #e8e1ff;
    color: #6041a6;
}

.resolved {
    background: #d8f5e5;
    color: #167344;
}

.rejected {
    background: #ffe0e0;
    color: #b42318;
}

.low, .medium {
    background: #eaf5ff;
    color: #1769aa;
}

.high {
    background: #ffe8d5;
    color: #b45309;
}

/* DESCRIPTION */

.description {
    background: #f7faff;
    padding: 18px;
    border-radius: 8px;
    line-height: 1.8;
    font-size: 14px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* UPDATE FORM */

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

.form-group select,
.form-group textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d7e0ec;
    border-radius: 7px;
    font-size: 14px;
    outline: none;
}

.form-group textarea {
    min-height: 100px;
    resize: vertical;
}

.form-group select:focus,
.form-group textarea:focus {
    border-color: #1769aa;
}

button {
    background: #1769aa;
    color: white;
    border: none;
    padding: 12px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    background: #123b67;
}

/* IMAGES */

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 15px;
}

.image-box {
    border: 1px solid #e2e8f0;
    padding: 8px;
    border-radius: 9px;
}

.image-box img {
    width: 100%;
    height: 170px;
    object-fit: cover;
    border-radius: 6px;
}

.image-box a {
    display: block;
    text-decoration: none;
    color: #1769aa;
    font-size: 12px;
    margin-top: 8px;
    overflow-wrap: anywhere;
}

/* HISTORY */

.history-item {
    border-left: 3px solid #247bc0;
    padding: 5px 0 18px 18px;
    margin-left: 7px;
}

.history-item h4 {
    font-size: 14px;
    color: #123b67;
    margin-bottom: 6px;
}

.history-item p {
    font-size: 13px;
    color: #526174;
    line-height: 1.6;
}

.history-item small {
    display: block;
    margin-top: 6px;
    color: #8793a3;
}

.success {
    background: #d8f5e5;
    color: #167344;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.error {
    background: #ffe0e0;
    color: #b42318;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.empty {
    color: #8793a3;
    font-size: 13px;
    padding: 10px 0;
}

.map-link {
    color: #1769aa;
    text-decoration: none;
    font-weight: bold;
}

/* RESPONSIVE */

@media(max-width: 800px) {

    .sidebar {
        width: 200px;
    }

    .main {
        margin-left: 200px;
        padding: 18px;
    }

    .details-grid {
        grid-template-columns: 1fr;
    }

}

@media(max-width: 600px) {

    .sidebar {
        width: 65px;
        padding: 15px 5px;
    }

    .logo {
        font-size: 11px;
        padding: 5px;
    }

    .sidebar a {
        font-size: 0;
        text-align: center;
        padding: 14px 3px;
    }

    .main {
        margin-left: 65px;
        padding: 12px;
    }

    .header h1 {
        font-size: 21px;
    }

    .card {
        padding: 16px;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">
        MCCMS ADMIN
    </div>

    <a href="dashboard.php">
        Dashboard
    </a>

    <a href="complaints.php" class="active">
        Manage Complaints
    </a>

    <a href="manage_citizens.php">
        Manage Citizens
    </a>

    <a href="manage_staff.php">
        Manage Staff
    </a>

    <a href="categories.php">
        Categories
    </a>

    <a href="districts.php">
        Districts
    </a>

    <a href="reports.php">
        Reports
    </a>

    <a href="../logout.php">
        Logout
    </a>

</aside>

<!-- MAIN -->

<main class="main">

    <a href="complaints.php" class="back-btn">
        ← Back to Manage Complaints
    </a>

    <div class="header">

        <h1>Complaint Details</h1>

        <p>
            Review citizen complaint information and manage its progress.
        </p>

    </div>

    <?php if ($message): ?>
        <div class="success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- COMPLAINT INFORMATION -->

    <section class="card">

        <h2>Complaint Information</h2>

        <div class="details-grid">

            <div class="detail-item">
                <label>Complaint ID</label>
                <strong>#<?= (int)$complaint["complaint_id"] ?></strong>
            </div>

            <div class="detail-item">
                <label>Tracking Code</label>
                <strong><?= e($complaint["tracking_code"]) ?></strong>
            </div>

            <div class="detail-item">
                <label>Subject</label>
                <strong><?= e($complaint["subject"]) ?></strong>
            </div>

            <div class="detail-item">
                <label>Category</label>
                <strong><?= e($complaint["category_name"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>District</label>
                <strong><?= e($complaint["district_name"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Priority</label>

                <span class="badge <?= e(statusClass($complaint["priority"])) ?>">
                    <?= e(ucfirst($complaint["priority"])) ?>
                </span>
            </div>

            <div class="detail-item">
                <label>Current Status</label>

                <span class="badge <?= e(statusClass($complaint["status"])) ?>">
                    <?= e(statusLabel($complaint["status"])) ?>
                </span>
            </div>

            <div class="detail-item">
                <label>Date Submitted</label>
                <strong>
                    <?= e(date("d M Y, h:i A", strtotime($complaint["created_at"]))) ?>
                </strong>
            </div>

            <div class="detail-item">
                <label>Neighborhood</label>
                <strong><?= e($complaint["neighborhood"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Street Address</label>
                <strong><?= e($complaint["street_address"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item full-width">
                <label>Description</label>

                <div class="description">
                    <?= e($complaint["description"]) ?>
                </div>
            </div>

        </div>

    </section>

    <!-- CITIZEN INFORMATION -->

    <section class="card">

        <h2>Citizen Information</h2>

        <div class="details-grid">

            <div class="detail-item">
                <label>Full Name</label>
                <strong><?= e($complaint["citizen_name"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Email Address</label>
                <strong><?= e($complaint["citizen_email"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Phone Number</label>
                <strong><?= e($complaint["citizen_phone"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Citizen ID</label>
                <strong><?= (int)$complaint["citizen_id"] ?></strong>
            </div>

        </div>

    </section>

    <!-- LOCATION -->

    <section class="card">

        <h2>Complaint Location</h2>

        <div class="details-grid">

            <div class="detail-item">
                <label>Landmark</label>
                <strong><?= e($complaint["landmark"] ?? "N/A") ?></strong>
            </div>

            <div class="detail-item">
                <label>Latitude</label>
                <strong><?= e($latitude ?? "Not provided") ?></strong>
            </div>

            <div class="detail-item">
                <label>Longitude</label>
                <strong><?= e($longitude ?? "Not provided") ?></strong>
            </div>

        </div>

        <?php if ($hasCoordinates): ?>

            <p style="margin-top:20px;">

                <a
                    class="map-link"
                    href="https://www.google.com/maps?q=<?= rawurlencode($latitude . "," . $longitude) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Open Complaint Location in Google Maps →
                </a>

            </p>

        <?php else: ?>

            <p class="empty">
                No GPS coordinates were provided for this complaint.
            </p>

        <?php endif; ?>

    </section>

    <!-- ATTACHMENTS -->

    <section class="card">

        <h2>Complaint Attachments</h2>

        <?php if (!empty($attachments)): ?>

            <div class="image-grid">

                <?php foreach ($attachments as $file): ?>

                    <?php
                    $storedName = basename($file["stored_name"] ?? "");
                    $fileUrl = "../uploads/complaints/" . rawurlencode($storedName);
                    $extension = strtolower(pathinfo($storedName, PATHINFO_EXTENSION));
                    $isImage = in_array($extension, ["jpg", "jpeg", "png", "webp"], true);
                    ?>

                    <div class="image-box">

                        <?php if ($isImage && $storedName !== ""): ?>

                            <a
                                href="<?= e($fileUrl) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <img
                                    src="<?= e($fileUrl) ?>"
                                    alt="Complaint attachment"
                                >
                            </a>

                            <a
                                href="<?= e($fileUrl) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Open Image
                            </a>

                        <?php else: ?>

                            <p>
                                <?= e($file["original_name"] ?? "Attachment") ?>
                            </p>

                            <p class="empty">
                                Unsupported image format.
                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="empty">
                No attachments found for this complaint.
            </p>

        <?php endif; ?>

    </section>

    <!-- UPDATE STATUS -->

    <section class="card">

        <h2>Update Complaint Status</h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrf_token) ?>"
            >

            <div class="form-group">

                <label for="status">
                    Select New Status
                </label>

                <select name="status" id="status" required>

                    <?php foreach ($allowedStatuses as $status): ?>

                        <option
                            value="<?= e($status) ?>"
                            <?= $complaint["status"] === $status ? "selected" : "" ?>
                        >
                            <?= e(statusLabel($status)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="note">
                    Admin Note
                </label>

                <textarea
                    name="note"
                    id="note"
                    placeholder="Write an update or explanation for this complaint..."
                ></textarea>

            </div>

            <button type="submit">
                Save Changes
            </button>

        </form>

    </section>

    <!-- COMPLAINT HISTORY -->

    <section class="card">

        <h2>Complaint History</h2>

        <?php if (!empty($history)): ?>

            <?php foreach ($history as $item): ?>

                <div class="history-item">

                    <h4>
                        <?= e(statusLabel($item["new_status"])) ?>
                    </h4>

                    <p>
                        Updated by:
                        <strong>
                            <?= e($item["changed_by_name"] ?? "Unknown User") ?>
                        </strong>
                    </p>

                    <?php if (!empty($item["note"])): ?>

                        <p style="margin-top:7px;">
                            <?= e($item["note"]) ?>
                        </p>

                    <?php endif; ?>

                    <small>
                        <?= e(date(
                            "d M Y, h:i A",
                            strtotime($item["changed_at"])
                        )) ?>
                    </small>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty">
                No complaint history available yet.
            </p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
