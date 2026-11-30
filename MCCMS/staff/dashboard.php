
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

/* =========================================
   MCCMS STAFF DASHBOARD
========================================= */

if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["staff", "admin"], true)
) {
    header("Location: ../login.php");
    exit;
}

$staffId = (int) $_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

/* =========================================
   HELPER FUNCTIONS
========================================= */

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusLabel($status): string
{
    return match ($status) {
        "submitted" => "Submitted",
        "under_review" => "Under Review",
        "in_progress" => "In Progress",
        "resolved" => "Resolved",
        "rejected" => "Rejected",
        default => ucfirst(str_replace("_", " ", (string)$status))
    };
}

function statusClass($status): string
{
    return match ($status) {
        "submitted" => "submitted",
        "under_review" => "review",
        "in_progress" => "progress",
        "resolved" => "resolved",
        "rejected" => "rejected",
        default => "neutral"
    };
}

function priorityClass($priority): string
{
    return match (strtolower((string)$priority)) {
        "high" => "high",
        "medium" => "medium",
        "low" => "low",
        default => "neutral"
    };
}

/* =========================================
   LOGOUT
========================================= */

if (isset($_GET["logout"])) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: ../login.php");
    exit;
}

/* =========================================
   UPDATE COMPLAINT
========================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_status"])
) {
    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $postedToken)) {
        $error = "Codsiga lama xaqiijin. Fadlan mar kale isku day.";
    } else {

        $complaintId = (int)($_POST["complaint_id"] ?? 0);
        $newStatus = $_POST["new_status"] ?? "";
        $note = trim($_POST["note"] ?? "");

        $allowedStatuses = [
            "submitted",
            "under_review",
            "in_progress"
        ];

        if (
            $complaintId <= 0 ||
            !in_array($newStatus, $allowedStatuses, true)
        ) {
            $error = "Cabashada ama status-ka aad dooratay sax ma aha.";
        } else {

            try {

                $conn->beginTransaction();

                $check = $conn->prepare(
                    "SELECT status FROM complaints
                     WHERE complaint_id = ?
                     FOR UPDATE"
                );

                $check->execute([$complaintId]);

                $currentComplaint = $check->fetch(PDO::FETCH_ASSOC);

                if (!$currentComplaint) {
                    throw new RuntimeException("Complaint not found.");
                }

                $oldStatus = $currentComplaint["status"];

                if ($oldStatus !== $newStatus || $note !== "") {

                    if ($oldStatus !== $newStatus) {

                        $update = $conn->prepare(
                            "UPDATE complaints
                             SET status = ?, updated_at = NOW()
                             WHERE complaint_id = ?"
                        );

                        $update->execute([
                            $newStatus,
                            $complaintId
                        ]);
                    }

                    if ($note === "") {
                        $note = "Status updated from "
                            . $oldStatus . " to " . $newStatus . ".";
                    }

                    $history = $conn->prepare(
                        "INSERT INTO complaint_history
                         (complaint_id, changed_by, new_status, note)
                         VALUES (?, ?, ?, ?)"
                    );

                    $history->execute([
                        $complaintId,
                        $staffId,
                        $newStatus,
                        $note
                    ]);
                }

                $conn->commit();

                header(
                    "Location: dashboard.php?view="
                    . $complaintId . "&updated=1"
                );

                exit;

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log(
                    "MCCMS staff update error: " . $e->getMessage()
                );

                $error = "Cabashada lama cusboonaysiin. Fadlan mar kale isku day.";
            }
        }
    }
}

if (isset($_GET["updated"]) && $_GET["updated"] === "1") {
    $message = "Cabashada si guul leh ayaa loo cusboonaysiiyey.";
}

/* =========================================
   DASHBOARD STATISTICS
========================================= */

$total = (int)$conn->query(
    "SELECT COUNT(*) FROM complaints"
)->fetchColumn();

$submitted = (int)$conn->query(
    "SELECT COUNT(*) FROM complaints WHERE status = 'submitted'"
)->fetchColumn();

$underReview = (int)$conn->query(
    "SELECT COUNT(*) FROM complaints WHERE status = 'under_review'"
)->fetchColumn();

$inProgress = (int)$conn->query(
    "SELECT COUNT(*) FROM complaints WHERE status = 'in_progress'"
)->fetchColumn();

/* =========================================
   SEARCH COMPLAINTS
========================================= */

$search = trim($_GET["search"] ?? "");

$sql = "SELECT
            c.complaint_id,
            c.tracking_code,
            c.subject,
            c.priority,
            c.status,
            c.created_at,
            u.full_name
        FROM complaints c
        LEFT JOIN users u ON c.citizen_id = u.user_id";

$params = [];

if ($search !== "") {

    $sql .= " WHERE c.tracking_code LIKE ?
              OR c.subject LIKE ?
              OR u.full_name LIKE ?";

    $keyword = "%" . $search . "%";

    $params = [
        $keyword,
        $keyword,
        $keyword
    ];
}

$sql .= " ORDER BY c.created_at DESC LIMIT 100";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   SELECTED COMPLAINT
========================================= */

$selectedComplaint = null;
$historyRows = [];
$attachmentRows = [];
$attachmentError = "";

$viewId = (int)($_GET["view"] ?? 0);

if ($viewId > 0) {

    $detailStmt = $conn->prepare(
        "SELECT
            c.*,
            u.full_name,
            u.email,
            u.phone
         FROM complaints c
         LEFT JOIN users u ON c.citizen_id = u.user_id
         WHERE c.complaint_id = ?
         LIMIT 1"
    );

    $detailStmt->execute([$viewId]);

    $selectedComplaint = $detailStmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedComplaint) {

        /* Complaint History */

        $historyStmt = $conn->prepare(
            "SELECT
                h.new_status,
                h.note,
                h.changed_at,
                u.full_name AS changed_by_name
             FROM complaint_history h
             LEFT JOIN users u ON h.changed_by = u.user_id
             WHERE h.complaint_id = ?
             ORDER BY h.changed_at DESC"
        );

        $historyStmt->execute([$viewId]);

        $historyRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

        /* =================================
           LOAD ATTACHMENTS
        ================================= */

        try {

            $columnsStmt = $conn->query(
                "SHOW COLUMNS FROM attachments"
            );

            $attachmentColumns = $columnsStmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            $filenameCandidates = [
                "stored_name",
                "file_name",
                "filename",
                "file_path",
                "path"
            ];

            $filenameColumn = null;

            foreach ($filenameCandidates as $candidate) {

                if (in_array($candidate, $attachmentColumns, true)) {
                    $filenameColumn = $candidate;
                    break;
                }
            }

            $originalCandidates = [
                "original_name",
                "original_filename",
                "original_file_name"
            ];

            $originalColumn = null;

            foreach ($originalCandidates as $candidate) {

                if (in_array($candidate, $attachmentColumns, true)) {
                    $originalColumn = $candidate;
                    break;
                }
            }

            if ($filenameColumn !== null) {

                $attachmentStmt = $conn->prepare(
                    "SELECT *
                     FROM attachments
                     WHERE complaint_id = ?"
                );

                $attachmentStmt->execute([$viewId]);

                $attachmentRows = $attachmentStmt->fetchAll(
                    PDO::FETCH_ASSOC
                );

            } else {

                $attachmentError =
                    "Image filename column was not found in attachments table.";
            }

        } catch (Throwable $e) {

            error_log(
                "MCCMS attachment loading error: " . $e->getMessage()
            );

            $attachmentError = "Unable to load complaint images.";
        }

    } else {

        $error = "Cabashada aad raadisay lama helin.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Staff Dashboard | MCCMS</title>

<style>

:root {
    --navy: #102b46;
    --blue: #2477b5;
    --teal: #18a999;
    --ink: #1d2d3d;
    --muted: #718096;
    --line: #e8edf3;
    --page: #f3f6fa;
    --white: #fff;
    --shadow: 0 12px 32px rgba(22,43,66,.07);
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: var(--page);
    color: var(--ink);
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 250px;
    padding: 28px 18px;
    color: white;
    background: linear-gradient(180deg,#102b46,#17466b);
    display: flex;
    flex-direction: column;
    z-index: 5;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 4px 9px 30px;
    border-bottom: 1px solid rgba(255,255,255,.13);
    margin-bottom: 25px;
}

.brand-mark {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: linear-gradient(135deg,#22b8a6,#2382bd);
    font-size: 21px;
    font-weight: 800;
}

.brand strong {
    display: block;
    font-size: 16px;
}

.brand small {
    display: block;
    color: #b7c9d9;
    margin-top: 4px;
    font-size: 11px;
}

.nav-label {
    color: #8eabc3;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
    padding: 0 12px 10px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    color: #dce8f2;
    text-decoration: none;
    border-radius: 10px;
    margin-bottom: 7px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    color: white;
    background: rgba(255,255,255,.13);
}

.sidebar .logout {
    margin-top: auto;
    color: #ffd9d9;
}

/* MAIN */

.main {
    margin-left: 250px;
    padding: 32px 36px 45px;
    max-width: 1700px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 28px;
}

.eyebrow {
    color: var(--blue);
    text-transform: uppercase;
    letter-spacing: 1.5px;
    font-size: 10px;
    font-weight: 800;
    margin-bottom: 8px;
}

h1 {
    font-size: 27px;
    color: var(--navy);
}

.welcome {
    color: var(--muted);
    margin-top: 7px;
    font-size: 13px;
}

.system-tag {
    background: white;
    color: #52677c;
    border: 1px solid var(--line);
    padding: 11px 15px;
    border-radius: 30px;
    font-size: 12px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border: 1px solid var(--line);
    border-radius: 15px;
    padding: 21px;
    box-shadow: var(--shadow);
}

.stat-icon {
    width: 39px;
    height: 39px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    background: var(--tint);
    color: var(--accent);
    font-size: 18px;
}

.stat-card p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 17px;
}

.stat-card strong {
    display: block;
    color: var(--navy);
    font-size: 29px;
    margin-top: 5px;
}

/* PANELS */

.panel {
    background: white;
    border: 1px solid var(--line);
    border-radius: 16px;
    box-shadow: var(--shadow);
    margin-bottom: 24px;
    overflow: hidden;
}

.panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 21px 23px;
    border-bottom: 1px solid var(--line);
}

.panel-head h2 {
    color: var(--navy);
    font-size: 17px;
}

.panel-head p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

/* BUTTONS */

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    border: 0;
    border-radius: 9px;
    background: var(--blue);
    color: white;
    padding: 10px 15px;
    text-decoration: none;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
}

.btn:hover {
    background: #195f94;
}

.btn-light {
    background: #edf4fa;
    color: #235b85;
}

.btn-light:hover {
    background: #dcebf7;
}

/* SEARCH */

.search-form {
    display: flex;
    gap: 8px;
}

input,
select,
textarea {
    font: inherit;
    color: var(--ink);
    background: white;
    border: 1px solid #dce4ed;
    border-radius: 9px;
    outline: none;
}

.search-form input {
    width: 245px;
    padding: 10px 12px;
    font-size: 12px;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

th {
    text-align: left;
    color: #718096;
    background: #f8fafc;
    font-size: 10px;
    text-transform: uppercase;
    padding: 14px 15px;
}

td {
    padding: 15px;
    border-top: 1px solid #edf1f5;
    color: #405367;
    font-size: 12px;
}

.code {
    color: #236c9f;
    font-weight: 700;
}

.subject {
    color: var(--navy);
    font-weight: 700;
    max-width: 190px;
}

.pill {
    display: inline-block;
    border-radius: 30px;
    padding: 6px 9px;
    font-size: 10px;
    font-weight: 700;
}

.submitted {
    color: #9a6500;
    background: #fff5dc;
}

.review {
    color: #2465a1;
    background: #eaf3ff;
}

.progress {
    color: #16806f;
    background: #e3f8f2;
}

.resolved {
    color: #187344;
    background: #e8f8ef;
}

.rejected {
    color: #b42318;
    background: #ffeded;
}

.high {
    color: #b42318;
    background: #ffeded;
}

.medium {
    color: #9a6500;
    background: #fff5dc;
}

.low {
    color: #16806f;
    background: #e3f8f2;
}

.neutral {
    color: #586879;
    background: #edf1f5;
}

.action-link {
    color: #216da6;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}

/* ALERTS */

.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
}

.alert.success {
    background: #e8f8ef;
    color: #187344;
}

.alert.error {
    background: #fff0ef;
    color: #a62b24;
}

/* COMPLAINT DETAILS */

.detail-grid {
    display: grid;
    grid-template-columns: minmax(0,1.4fr) minmax(280px,.8fr);
    gap: 20px;
    padding: 22px;
}

.detail-main h3 {
    font-size: 20px;
    color: var(--navy);
    margin: 12px 0 10px;
}

.detail-main .description {
    color: #526477;
    line-height: 1.75;
    font-size: 13px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.detail-meta {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 12px;
    margin-top: 22px;
}

.meta-item {
    background: #f7f9fc;
    padding: 13px;
    border-radius: 10px;
}

.meta-item small {
    display: block;
    color: #8997a5;
    font-size: 10px;
    margin-bottom: 6px;
}

.meta-item strong {
    color: #34495e;
    font-size: 12px;
    overflow-wrap: anywhere;
}

/* COMPLAINT IMAGES */

.complaint-images {
    margin-top: 25px;
}

.complaint-images h3 {
    color: var(--navy);
    font-size: 16px;
    margin-bottom: 14px;
}

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill,minmax(150px,1fr));
    gap: 14px;
}

.image-card {
    background: #f7f9fc;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 9px;
    overflow: hidden;
}

.image-card img {
    width: 100%;
    height: 155px;
    object-fit: cover;
    border-radius: 8px;
    display: block;
    cursor: pointer;
    transition: .2s;
}

.image-card img:hover {
    transform: scale(1.03);
}

.image-card p {
    color: #526477;
    font-size: 11px;
    margin-top: 9px;
    overflow-wrap: anywhere;
}

.no-images {
    background: #f7f9fc;
    padding: 15px;
    border-radius: 9px;
    color: #718096;
    font-size: 12px;
}

/* UPDATE FORM */

.update-box {
    background: #f7fafd;
    border: 1px solid #e5edf4;
    border-radius: 13px;
    padding: 18px;
}

.update-box h3 {
    color: var(--navy);
    font-size: 15px;
    margin-bottom: 7px;
}

.update-box p {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
    margin-bottom: 15px;
}

.field {
    margin-bottom: 13px;
}

.field label {
    display: block;
    color: #53677b;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 7px;
}

.field select,
.field textarea {
    width: 100%;
    padding: 11px;
    font-size: 12px;
}

.field textarea {
    min-height: 105px;
    resize: vertical;
}

.update-box .btn {
    width: 100%;
    padding: 12px;
}

/* HISTORY */

.history-list {
    padding: 5px 22px 22px;
}

.history-item {
    position: relative;
    padding: 12px 0 12px 23px;
    border-left: 2px solid #dceaf4;
}

.history-item:before {
    content: "";
    position: absolute;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: var(--teal);
    left: -5.5px;
    top: 17px;
}

.history-item strong {
    color: var(--navy);
    font-size: 12px;
}

.history-item p {
    color: #627487;
    font-size: 12px;
    line-height: 1.5;
    margin-top: 5px;
}

.history-item small {
    display: block;
    color: #96a3af;
    font-size: 10px;
    margin-top: 5px;
}

.empty {
    text-align: center;
    padding: 30px;
    color: var(--muted);
}

/* RESPONSIVE */

@media(max-width:1100px) {
    .main {
        padding: 25px 22px;
    }

    .stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .detail-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:700px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
        padding: 15px;
    }

    .brand {
        padding-bottom: 15px;
        margin-bottom: 13px;
    }

    .sidebar a {
        display: inline-flex;
        margin: 3px;
        padding: 10px;
    }

    .sidebar .logout {
        margin-top: 5px;
    }

    .main {
        margin-left: 0;
        padding: 20px 14px 35px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card strong {
        font-size: 24px;
    }

    .panel-head {
        align-items: flex-start;
        flex-direction: column;
    }

    .search-form {
        width: 100%;
    }

    .search-form input {
        width: 100%;
        min-width: 0;
    }

    .detail-grid {
        padding: 15px;
    }

    .detail-meta {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">
        <div class="brand-mark">M</div>
        <div>
            <strong>MCCMS</strong>
            <small>STAFF PORTAL</small>
        </div>
    </div>

    <div class="nav-label">MAIN MENU</div>

    <a href="dashboard.php" class="active">
        <span>▦</span> Dashboard
    </a>

    <a href="dashboard.php#complaints">
        <span>▤</span> Manage Complaints
    </a>

    <a class="logout" href="dashboard.php?logout=1">
        <span>↪</span> Logout
    </a>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <header class="topbar">

        <div>
            <div class="eyebrow">
                Mogadishu City Cleanliness System
            </div>

            <h1>Staff Dashboard</h1>

            <p class="welcome">
                Welcome back,
                <?= h($_SESSION["full_name"] ?? "Staff") ?>.
                Manage and follow up citizen complaints.
            </p>
        </div>

        <div class="system-tag">
            ● &nbsp; Staff workspace
        </div>

    </header>

    <?php if ($message): ?>
        <div class="alert success"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endif; ?>

    <!-- STATISTICS -->

    <section class="stats">

        <article class="stat-card"
            style="--tint:#eaf4fc;--accent:#2477b5">

            <div class="stat-icon">▤</div>

            <p>Total Complaints</p>

            <strong><?= $total ?></strong>

        </article>

        <article class="stat-card"
            style="--tint:#fff5dc;--accent:#c28a19">

            <div class="stat-icon">＋</div>

            <p>New Complaints</p>

            <strong><?= $submitted ?></strong>

        </article>

        <article class="stat-card"
            style="--tint:#eaf3ff;--accent:#3979b8">

            <div class="stat-icon">◷</div>

            <p>Under Review</p>

            <strong><?= $underReview ?></strong>

        </article>

        <article class="stat-card"
            style="--tint:#e3f8f2;--accent:#15947f">

            <div class="stat-icon">✓</div>

            <p>In Progress</p>

            <strong><?= $inProgress ?></strong>

        </article>

    </section>

    <!-- COMPLAINT DETAILS -->

    <?php if ($selectedComplaint): ?>

    <section class="panel" id="complaint-details">

        <div class="panel-head">

            <div>
                <h2>Complaint Details</h2>

                <p>
                    Review the citizen's complaint and record your update.
                </p>
            </div>

            <a class="btn btn-light" href="dashboard.php#complaints">
                ← Back to complaints
            </a>

        </div>

        <div class="detail-grid">

            <div class="detail-main">

                <span class="pill <?= h(statusClass($selectedComplaint["status"])) ?>">
                    <?= h(statusLabel($selectedComplaint["status"])) ?>
                </span>

                <h3><?= h($selectedComplaint["subject"]) ?></h3>

                <p class="description">
                    <?= h($selectedComplaint["description"]) ?>
                </p>

                <!-- COMPLAINT IMAGES -->

                <div class="complaint-images">

                    <h3>📷 Complaint Images</h3>

                    <?php if ($attachmentError !== ""): ?>

                        <div class="no-images">
                            <?= h($attachmentError) ?>
                        </div>

                    <?php elseif (!empty($attachmentRows)): ?>

                        <div class="image-grid">

                            <?php foreach ($attachmentRows as $attachment): ?>

                                <?php
                                    $storedName = basename(
                                        (string)(
                                            $attachment[$filenameColumn] ?? ""
                                        )
                                    );

                                    $diskPath = __DIR__
                                        . "/../uploads/complaints/"
                                        . $storedName;

                                    $imageUrl = "../uploads/complaints/"
                                        . rawurlencode($storedName);

                                    $extension = strtolower(
                                        pathinfo(
                                            $storedName,
                                            PATHINFO_EXTENSION
                                        )
                                    );

                                    $allowedExtensions = [
                                        "jpg",
                                        "jpeg",
                                        "png",
                                        "webp"
                                    ];

                                    $validImage = in_array(
                                        $extension,
                                        $allowedExtensions,
                                        true
                                    );

                                    $fileExists = (
                                        $storedName !== "" &&
                                        is_file($diskPath)
                                    );

                                    $displayName = $originalColumn
                                        ? (
                                            $attachment[$originalColumn]
                                            ?? $storedName
                                        )
                                        : $storedName;
                                ?>

                                <?php if ($validImage && $fileExists): ?>

                                    <div class="image-card">

                                        <a
                                            href="<?= h($imageUrl) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >

                                            <img
                                                src="<?= h($imageUrl) ?>"
                                                alt="Complaint Image"
                                                loading="lazy"
                                            >

                                        </a>

                                        <p><?= h($displayName) ?></p>

                                    </div>

                                <?php else: ?>

                                    <div class="no-images">
                                        Image file not found or unsupported:
                                        <?= h($displayName) ?>
                                    </div>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div class="no-images">
                            No images uploaded for this complaint.
                        </div>

                    <?php endif; ?>

                </div>

                <!-- COMPLAINT INFORMATION -->

                <div class="detail-meta">

                    <div class="meta-item">
                        <small>TRACKING CODE</small>
                        <strong>
                            <?= h($selectedComplaint["tracking_code"]) ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>PRIORITY</small>
                        <strong>
                            <span class="pill <?= h(priorityClass($selectedComplaint["priority"])) ?>">
                                <?= h(ucfirst($selectedComplaint["priority"])) ?>
                            </span>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>CITIZEN NAME</small>
                        <strong>
                            <?= h($selectedComplaint["full_name"] ?? "Unknown") ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>EMAIL / PHONE</small>
                        <strong>
                            <?= h($selectedComplaint["email"] ?? "Not provided") ?>
                            <br>
                            <?= h($selectedComplaint["phone"] ?? "Not provided") ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>NEIGHBORHOOD</small>
                        <strong>
                            <?= h($selectedComplaint["neighborhood"] ?? "Not provided") ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>STREET ADDRESS</small>
                        <strong>
                            <?= h($selectedComplaint["street_address"] ?? "Not provided") ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>LANDMARK</small>
                        <strong>
                            <?= h($selectedComplaint["landmark"] ?? "Not provided") ?>
                        </strong>
                    </div>

                    <div class="meta-item">
                        <small>DATE SUBMITTED</small>
                        <strong>
                            <?= h($selectedComplaint["created_at"]) ?>
                        </strong>
                    </div>

                </div>

            </div>

            <!-- UPDATE FORM -->

            <form
                class="update-box"
                method="POST"
                action="dashboard.php?view=<?= (int)$selectedComplaint["complaint_id"] ?>"
            >

                <h3>Update Complaint</h3>

                <p>
                    Choose the current status and write a note
                    describing the action taken or the next step.
                </p>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION["csrf_token"]) ?>"
                >

                <input
                    type="hidden"
                    name="complaint_id"
                    value="<?= (int)$selectedComplaint["complaint_id"] ?>"
                >

                <div class="field">

                    <label for="new_status">
                        Complaint Status
                    </label>

                    <select
                        name="new_status"
                        id="new_status"
                        required
                    >

                        <option value="submitted"
                            <?= $selectedComplaint["status"] === "submitted" ? "selected" : "" ?>>
                            Submitted
                        </option>

                        <option value="under_review"
                            <?= $selectedComplaint["status"] === "under_review" ? "selected" : "" ?>>
                            Under Review
                        </option>

                        <option value="in_progress"
                            <?= $selectedComplaint["status"] === "in_progress" ? "selected" : "" ?>>
                            In Progress
                        </option>

                    </select>

                </div>

                <div class="field">

                    <label for="note">Staff Note</label>

                    <textarea
                        name="note"
                        id="note"
                        placeholder="Write your update here..."
                    ></textarea>

                </div>

                <button
                    class="btn"
                    type="submit"
                    name="update_status"
                >
                    Save Update
                </button>

            </form>

        </div>

        <!-- COMPLAINT HISTORY -->

        <div class="panel-head">

            <div>
                <h2>Complaint History</h2>

                <p>
                    Previous status updates and staff notes.
                </p>
            </div>

        </div>

        <div class="history-list">

            <?php if ($historyRows): ?>

                <?php foreach ($historyRows as $history): ?>

                    <div class="history-item">

                        <strong>
                            <?= h(statusLabel($history["new_status"])) ?>
                        </strong>

                        <p>
                            <?= h($history["note"] ?? "") ?>
                        </p>

                        <small>
                            By <?= h($history["changed_by_name"] ?? "Staff") ?>
                            · <?= h($history["changed_at"]) ?>
                        </small>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="empty">
                    No history has been recorded for this complaint yet.
                </p>

            <?php endif; ?>

        </div>

    </section>

    <?php endif; ?>

    <!-- MANAGE COMPLAINTS -->

    <section class="panel" id="complaints">

        <div class="panel-head">

            <div>
                <h2>Manage Complaints</h2>

                <p>
                    Search complaints and open a record to review or update it.
                </p>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search code, subject or citizen..."
                    value="<?= h($search) ?>"
                >

                <button class="btn" type="submit">
                    Search
                </button>

                <?php if ($search !== ""): ?>

                    <a class="btn btn-light" href="dashboard.php#complaints">
                        Clear
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Tracking Code</th>
                        <th>Citizen</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Date Submitted</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if ($complaints): ?>

                    <?php foreach ($complaints as $row): ?>

                        <tr>

                            <td>
                                <?= (int)$row["complaint_id"] ?>
                            </td>

                            <td class="code">
                                <?= h($row["tracking_code"]) ?>
                            </td>

                            <td>
                                <?= h($row["full_name"] ?? "Unknown") ?>
                            </td>

                            <td class="subject">
                                <?= h($row["subject"]) ?>
                            </td>

                            <td>
                                <span class="pill <?= h(priorityClass($row["priority"])) ?>">
                                    <?= h(ucfirst($row["priority"])) ?>
                                </span>
                            </td>

                            <td>
                                <span class="pill <?= h(statusClass($row["status"])) ?>">
                                    <?= h(statusLabel($row["status"])) ?>
                                </span>
                            </td>

                            <td>
                                <?= h($row["created_at"]) ?>
                            </td>

                            <td>
                                <a
                                    class="action-link"
                                    href="dashboard.php?view=<?= (int)$row["complaint_id"] ?>#complaint-details"
                                >
                                    View Details →
                                </a>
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

        </div>

    </section>

</main>

</body>
</html>
