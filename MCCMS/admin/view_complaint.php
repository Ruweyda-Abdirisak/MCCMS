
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

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$complaint_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$complaint_id) {
    die("Invalid complaint ID.");
}

// Get complaint details
$stmt = $conn->prepare("
    SELECT
        c.*,
        u.full_name AS citizen_name,
        u.email AS citizen_email,
        u.phone AS citizen_phone,
        cat.category_name,
        d.district_name
    FROM complaints c
    LEFT JOIN users u ON c.citizen_id = u.user_id
    LEFT JOIN categories cat ON c.category_id = cat.category_id
    LEFT JOIN districts d ON c.district_id = d.district_id
    WHERE c.complaint_id = :id
    LIMIT 1
");

$stmt->execute([":id" => $complaint_id]);
$complaint = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$complaint) {
    die("Complaint not found.");
}

// Get attachments
$stmt = $conn->prepare("
    SELECT *
    FROM attachments
    WHERE complaint_id = :id
");

$stmt->execute([":id" => $complaint_id]);
$attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get complaint history
$stmt = $conn->prepare("
    SELECT
        h.*,
        u.full_name AS changed_by_name
    FROM complaint_history h
    LEFT JOIN users u ON h.changed_by = u.user_id
    WHERE h.complaint_id = :id
    ORDER BY h.changed_at DESC
");

$stmt->execute([":id" => $complaint_id]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Image URL helper
function attachmentUrl($file) {

    $storedName = basename((string)($file["stored_name"] ?? ""));

    if ($storedName === "") {
        return null;
    }

    $diskPath = __DIR__ . "/../uploads/complaints/" . $storedName;

    if (!is_file($diskPath)) {
        return null;
    }

    $extension = strtolower(pathinfo($storedName, PATHINFO_EXTENSION));

    if (!in_array($extension, ["jpg", "jpeg", "png", "webp"], true)) {
        return null;
    }

    return "../uploads/complaints/" . rawurlencode($storedName);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Complaint Details | MCCMS</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 30px;
    background: #f4f7fc;
    font-family: Arial, sans-serif;
    color: #263449;
}

.container {
    max-width: 1100px;
    margin: auto;
}

.header {
    background: #123b67;
    color: white;
    padding: 22px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.header h1 {
    margin: 0 0 8px;
}

.card {
    background: white;
    padding: 22px;
    margin-bottom: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.card h2 {
    color: #1769aa;
    margin-top: 0;
    border-bottom: 1px solid #e5eaf0;
    padding-bottom: 12px;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.detail p {
    margin: 5px 0;
}

.label {
    color: #64748b;
    font-size: 13px;
}

.value {
    font-weight: bold;
}

.description {
    line-height: 1.7;
    white-space: pre-wrap;
}

.badge {
    display: inline-block;
    background: #eaf5ff;
    color: #1769aa;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 13px;
}

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 16px;
}

.image-box {
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    padding: 10px;
}

.image-box img {
    width: 100%;
    height: 190px;
    object-fit: cover;
    border-radius: 7px;
}

.image-box a {
    color: #1769aa;
    text-decoration: none;
    font-size: 14px;
}

.history-item {
    border-left: 3px solid #1769aa;
    padding: 5px 0 15px 15px;
    margin-bottom: 10px;
}

.back {
    display: inline-block;
    background: #1769aa;
    color: white;
    padding: 10px 16px;
    text-decoration: none;
    border-radius: 6px;
    margin-bottom: 20px;
}

@media(max-width:650px) {
    body { padding: 15px; }
    .details { grid-template-columns: 1fr; }
}
</style>
</head>

<body>

<div class="container">

<a class="back" href="complaints.php">← Back to Complaints</a>

<div class="header">
    <h1>Complaint Details</h1>
    <p>Mogadishu City Cleanliness Management System</p>
</div>

<div class="card">
    <h2>Complaint Information</h2>

    <div class="details">

        <div class="detail">
            <p class="label">Tracking Code</p>
            <p class="value"><?= e($complaint["tracking_code"]) ?></p>
        </div>

        <div class="detail">
            <p class="label">Status</p>
            <p><span class="badge"><?= e($complaint["status"]) ?></span></p>
        </div>

        <div class="detail">
            <p class="label">Subject</p>
            <p class="value"><?= e($complaint["subject"]) ?></p>
        </div>

        <div class="detail">
            <p class="label">Category</p>
            <p class="value"><?= e($complaint["category_name"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Priority</p>
            <p class="value"><?= e($complaint["priority"]) ?></p>
        </div>

        <div class="detail">
            <p class="label">District</p>
            <p class="value"><?= e($complaint["district_name"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Date Submitted</p>
            <p class="value"><?= e($complaint["created_at"]) ?></p>
        </div>

    </div>

    <hr>

    <h3>Description</h3>
    <p class="description"><?= e($complaint["description"]) ?></p>
</div>

<div class="card">
    <h2>Citizen Information</h2>

    <div class="details">
        <div class="detail">
            <p class="label">Full Name</p>
            <p class="value"><?= e($complaint["citizen_name"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Email</p>
            <p class="value"><?= e($complaint["citizen_email"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Phone</p>
            <p class="value"><?= e($complaint["citizen_phone"] ?? "N/A") ?></p>
        </div>
    </div>
</div>

<div class="card">
    <h2>Complaint Location</h2>

    <div class="details">
        <div class="detail">
            <p class="label">Neighborhood</p>
            <p class="value"><?= e($complaint["neighborhood"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Street Address</p>
            <p class="value"><?= e($complaint["street_address"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Landmark</p>
            <p class="value"><?= e($complaint["landmark"] ?? "N/A") ?></p>
        </div>

        <div class="detail">
            <p class="label">Coordinates</p>
            <p class="value">
                <?= e($complaint["latitude"] ?? "N/A") ?>,
                <?= e($complaint["longitude"] ?? "N/A") ?>
            </p>
        </div>
    </div>
</div>

<div class="card">
    <h2>Complaint Images</h2>

    <?php if (!empty($attachments)): ?>

        <div class="image-grid">

            <?php foreach ($attachments as $file): ?>

                <?php $imageUrl = attachmentUrl($file); ?>

                <div class="image-box">

                    <?php if ($imageUrl): ?>

                        <a href="<?= e($imageUrl) ?>" target="_blank">
                            <img
                                src="<?= e($imageUrl) ?>"
                                alt="Complaint image"
                                loading="lazy"
                            >
                        </a>

                        <p>
                            <?= e($file["original_name"] ?? "Complaint Image") ?>
                        </p>

                        <a href="<?= e($imageUrl) ?>" target="_blank">
                            View Full Image
                        </a>

                    <?php else: ?>

                        <p>Image file not found or unsupported.</p>

                        <small>
                            <?= e($file["original_name"] ?? "Unknown file") ?>
                        </small>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <p>No images uploaded for this complaint.</p>

    <?php endif; ?>
</div>

<div class="card">
    <h2>Complaint History</h2>

    <?php if (!empty($history)): ?>

        <?php foreach ($history as $item): ?>

            <div class="history-item">
                <strong><?= e($item["new_status"]) ?></strong>

                <p><?= e($item["note"] ?? "") ?></p>

                <small>
                    By <?= e($item["changed_by_name"] ?? "System") ?>
                    · <?= e($item["changed_at"]) ?>
                </small>
            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>No history available.</p>

    <?php endif; ?>
</div>

</div>

</body>
</html>
