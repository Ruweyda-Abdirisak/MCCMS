
<?php
error_reporting(E_ALL);
ini_set("display_errors", 1);

session_start();

require_once __DIR__ . "/../config/database.php";

if (!isset($conn) || !($conn instanceof PDO)) {
    die("Database connection failed.");
}

// Citizen authentication
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "citizen"
) {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "Citizen";

$complaint = null;
$history = [];
$attachments = [];
$error = "";
$tracking_code = "";

// Escape output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Normalize complaint status
function normalizeStatus($status) {
    $status = strtolower(trim((string)$status));

    $statuses = [
        "pending" => "pending",
        "submitted" => "submitted",
        "under_review" => "under_review",
        "in_progress" => "in_progress",
        "resolved" => "resolved",
        "rejected" => "rejected"
    ];

    return $statuses[$status] ?? "pending";
}

// Status display
function statusLabel($status) {
    $labels = [
        "pending" => "Pending",
        "submitted" => "Submitted",
        "under_review" => "Under Review",
        "in_progress" => "In Progress",
        "resolved" => "Resolved",
        "rejected" => "Rejected"
    ];

    $status = normalizeStatus($status);

    return $labels[$status];
}

// Progress step
function statusStep($status) {
    $steps = [
        "pending" => 1,
        "submitted" => 1,
        "under_review" => 2,
        "in_progress" => 3,
        "resolved" => 4,
        "rejected" => 1
    ];

    $status = normalizeStatus($status);

    return $steps[$status] ?? 1;
}

// Search complaint
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tracking_code = trim($_POST["tracking_code"] ?? "");

    if ($tracking_code === "") {
        $error = "Please enter your tracking code.";
    } else {

        try {

            $sql = "SELECT *
                    FROM complaints
                    WHERE tracking_code = :tracking_code
                    AND citizen_id = :user_id
                    LIMIT 1";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                "tracking_code" => $tracking_code,
                "user_id" => $user_id
            ]);

            $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$complaint) {

                $error = "No complaint found. Please check your tracking code.";

            } else {

                // Complaint history
                $history_sql = "SELECT *
                                FROM complaint_history
                                WHERE complaint_id = :complaint_id
                                ORDER BY changed_at DESC";

                $history_stmt = $conn->prepare($history_sql);

                $history_stmt->execute([
                    "complaint_id" => $complaint["complaint_id"]
                ]);

                $history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);

                // Complaint attachments
                $attachment_sql = "SELECT *
                                   FROM attachments
                                   WHERE complaint_id = :complaint_id
                                   ORDER BY uploaded_at ASC";

                $attachment_stmt = $conn->prepare($attachment_sql);

                $attachment_stmt->execute([
                    "complaint_id" => $complaint["complaint_id"]
                ]);

                $attachments = $attachment_stmt->fetchAll(PDO::FETCH_ASSOC);
            }

        } catch (PDOException $exception) {

            error_log($exception->getMessage());

            $error = "Something went wrong while retrieving your complaint.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Track Complaint | MCCMS</title>

    <style>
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

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 35px auto;
        }

        /* Header */
        .header {
            background: #123b67;
            color: white;
            padding: 27px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 4px 14px rgba(18, 59, 103, 0.12);
        }

        .header h1 {
            margin-bottom: 8px;
            font-size: 27px;
        }

        .header p {
            margin-top: 7px;
            color: #dcecff;
            font-size: 14px;
        }

        /* Cards */
        .card {
            background: #ffffff;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 22px;
            border: 1px solid #e5edf5;
            box-shadow: 0 3px 12px rgba(18, 59, 103, 0.05);
        }

        .card h2 {
            margin-bottom: 18px;
            color: #123b67;
            font-size: 20px;
        }

        /* Buttons */
        button,
        .new-complaint {
            padding: 13px 22px;
            background: #1769aa;
            color: white;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            transition: 0.3s;
        }

        button:hover,
        .new-complaint:hover {
            background: #123b67;
        }

        .new-complaint {
            margin-bottom: 20px;
        }

        /* Back link */
        .back {
            display: inline-block;
            margin-bottom: 18px;
            color: #1769aa;
            text-decoration: none;
            font-weight: bold;
        }

        .back:hover {
            color: #123b67;
        }

        /* Search form */
        .search-form {
            display: flex;
            gap: 12px;
        }

        .search-form input {
            flex: 1;
            padding: 14px;
            border: 1px solid #d5e1ed;
            border-radius: 7px;
            font-size: 15px;
            outline: none;
            color: #263449;
        }

        .search-form input:focus {
            border-color: #1769aa;
            box-shadow: 0 0 0 3px rgba(23, 105, 170, 0.10);
        }

        /* Error */
        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 18px;
            overflow-wrap: anywhere;
        }

        /* Complaint information */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .info-item {
            padding: 16px;
            background: #eaf5ff;
            border: 1px solid #e0effb;
            border-radius: 8px;
        }

        .info-item strong {
            display: block;
            color: #52647a;
            margin-bottom: 7px;
            font-size: 13px;
        }

        .info-item span {
            font-size: 15px;
            color: #263449;
            overflow-wrap: anywhere;
        }

        /* Description */
        .description {
            margin-top: 20px;
            padding: 18px;
            background: #f4f7fc;
            border-radius: 8px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .description h3 {
            margin-bottom: 10px;
            color: #123b67;
        }

        /* Status */
        .status {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 20px;
            background: #eaf5ff;
            color: #1769aa;
            font-weight: bold;
            font-size: 12px;
        }

        .status.under_review {
            background: #fff4d6;
            color: #946200;
        }

        .status.in_progress {
            background: #eee9ff;
            color: #6240a5;
        }

        .status.resolved {
            background: #e2f7e9;
            color: #176b35;
        }

        .status.rejected {
            background: #fde8e8;
            color: #b42318;
        }

        /* Progress */
        .progress {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-top: 25px;
        }

        .step {
            flex: 1;
            text-align: center;
            padding: 13px 5px;
            background: #eaf0f6;
            color: #64748b;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
        }

        .step.active {
            background: #1769aa;
            color: white;
        }

        /* Timeline */
        .timeline {
            border-left: 3px solid #1769aa;
            margin-left: 10px;
            padding-left: 22px;
        }

        .history-item {
            margin-bottom: 25px;
            position: relative;
        }

        .history-item:last-child {
            margin-bottom: 0;
        }

        .history-item::before {
            content: "";
            width: 12px;
            height: 12px;
            background: #1769aa;
            border: 3px solid #eaf5ff;
            border-radius: 50%;
            position: absolute;
            left: -30px;
            top: 4px;
        }

        .history-item h4 {
            margin-bottom: 7px;
            color: #123b67;
        }

        .history-item p {
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 5px;
            font-size: 13px;
        }

        /* Evidence images */
        .evidence-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
        }

        .evidence-item {
            background: #f4f7fc;
            padding: 10px;
            border: 1px solid #e5edf5;
            border-radius: 8px;
            overflow: hidden;
        }

        .evidence-item img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            border-radius: 6px;
            display: block;
        }

        .evidence-item p {
            margin-top: 9px;
            font-size: 13px;
            overflow-wrap: anywhere;
            line-height: 1.5;
            color: #52647a;
        }

        .empty {
            color: #64748b;
            padding: 12px 0;
        }

        /* Responsive */
        @media(max-width: 600px) {

            .container {
                width: 94%;
                margin: 18px auto;
            }

            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 23px;
            }

            .search-form {
                flex-direction: column;
            }

            .search-form button {
                width: 100%;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .progress {
                flex-direction: column;
            }

            .card {
                padding: 17px;
            }

            .new-complaint {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="dashboard.php" class="back">
        ← Back to Dashboard
    </a>

    <div class="header">
        <h1>Track Your Complaint</h1>

        <p>
            Mogadishu City Cleanliness Complaint Management System
        </p>

        <p>
            Welcome, <?= e($full_name) ?>
        </p>
    </div>

    <a href="submit_complaint.php" class="new-complaint">
        + Submit New Complaint
    </a>

    <!-- Search Complaint -->
    <div class="card">

        <h2>Search Complaint</h2>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="search-form">

            <input
                type="text"
                name="tracking_code"
                placeholder="Enter your tracking code"
                value="<?= e($tracking_code) ?>"
                required
            >

            <button type="submit">
                Track Complaint
            </button>

        </form>

    </div>

    <?php if ($complaint): ?>

        <?php
            $current_status = normalizeStatus($complaint["status"]);
            $current_step = statusStep($current_status);
            $steps = [
                "Submitted",
                "Under Review",
                "In Progress",
                "Resolved"
            ];
        ?>

        <!-- Complaint Information -->
        <div class="card">

            <h2>Complaint Information</h2>

            <div class="info-grid">

                <div class="info-item">
                    <strong>Tracking Code</strong>
                    <span><?= e($complaint["tracking_code"]) ?></span>
                </div>

                <div class="info-item">
                    <strong>Complaint ID</strong>
                    <span>#<?= e($complaint["complaint_id"]) ?></span>
                </div>

                <div class="info-item">
                    <strong>Subject</strong>
                    <span><?= e($complaint["subject"]) ?></span>
                </div>

                <div class="info-item">
                    <strong>Status</strong>
                    <span>
                        <span class="status <?= e($current_status) ?>">
                            <?= e(statusLabel($current_status)) ?>
                        </span>
                    </span>
                </div>

                <div class="info-item">
                    <strong>Priority</strong>
                    <span>
                        <?= e($complaint["priority"] ?? "Normal") ?>
                    </span>
                </div>

                <div class="info-item">
                    <strong>Date Submitted</strong>
                    <span>
                        <?= e($complaint["created_at"]) ?>
                    </span>
                </div>

            </div>

            <div class="description">

                <h3>Complaint Description</h3>

                <p>
                    <?= nl2br(e($complaint["description"])) ?>
                </p>

            </div>

        </div>

        <!-- Complaint Progress -->
        <div class="card">

            <h2>Complaint Progress</h2>

            <?php if ($current_status === "rejected"): ?>

                <p class="status rejected">
                    This complaint has been rejected.
                </p>

            <?php else: ?>

                <div class="progress">

                    <?php foreach ($steps as $index => $step): ?>

                        <div class="step <?= ($index + 1) <= $current_step ? "active" : "" ?>">
                            <?= e($step) ?>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

        <!-- Complaint History -->
        <div class="card">

            <h2>Complaint History</h2>

            <?php if (!empty($history)): ?>

                <div class="timeline">

                    <?php foreach ($history as $item): ?>

                        <div class="history-item">

                            <h4>
                                <?= e(statusLabel($item["new_status"] ?? "")) ?>
                            </h4>

                            <p>
                                <?= e($item["note"] ?? "Status updated") ?>
                            </p>

                            <p>
                                <?= e($item["changed_at"] ?? "") ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="empty">
                    No complaint history available yet.
                </p>

            <?php endif; ?>

        </div>

        <!-- Complaint Evidence -->
        <div class="card">

            <h2>Complaint Evidence / Uploaded Images</h2>

            <?php $visible_images = 0; ?>

            <?php if (!empty($attachments)): ?>

                <div class="evidence-grid">

                    <?php foreach ($attachments as $attachment): ?>

                        <?php
                            $file_type = $attachment["file_type"] ?? "";
                            $original_name = $attachment["original_name"] ?? "Uploaded image";

                            $stored_name = basename(
                                str_replace(
                                    "\\",
                                    "/",
                                    $attachment["stored_name"] ?? ""
                                )
                            );

                            $is_image = strpos($file_type, "image/") === 0;

                            $image_path = "/MCCMS/uploads/complaints/" .
                                rawurlencode($stored_name);
                        ?>

                        <?php if ($is_image && $stored_name !== ""): ?>

                            <?php $visible_images++; ?>

                            <div class="evidence-item">

                                <a
                                    href="<?= e($image_path) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <img
                                        src="<?= e($image_path) ?>"
                                        alt="<?= e($original_name) ?>"
                                        loading="lazy"
                                    >
                                </a>

                                <p>
                                    <strong>Image Name:</strong><br>
                                    <?= e($original_name) ?>
                                </p>

                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                </div>

                <?php if ($visible_images === 0): ?>

                    <p class="empty">
                        No image attachments are available for this complaint.
                    </p>

                <?php endif; ?>

            <?php else: ?>

                <p class="empty">
                    No images have been uploaded for this complaint.
                </p>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
