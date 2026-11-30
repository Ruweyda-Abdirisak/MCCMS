
<?php
session_start();

require_once "../config/database.php";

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

// Fetch citizen complaints
$sql = "SELECT
            c.complaint_id,
            c.tracking_code,
            c.subject,
            c.description,
            c.priority,
            c.status,
            c.created_at,
            cat.category_name,
            d.district_name
        FROM complaints c
        LEFT JOIN categories cat
            ON c.category_id = cat.category_id
        LEFT JOIN districts d
            ON c.district_id = d.district_id
        WHERE c.citizen_id = :user_id
        ORDER BY c.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute(["user_id" => $user_id]);

$complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Secure output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Normalize status for display and CSS
function normalizeStatus($status) {
    $status = strtolower(trim((string)$status));

    $map = [
        "pending" => "pending",
        "submitted" => "submitted",
        "under_review" => "under_review",
        "in_progress" => "in_progress",
        "resolved" => "resolved",
        "rejected" => "rejected"
    ];

    return $map[$status] ?? "pending";
}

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

$total = count($complaints);
$pending = 0;
$in_progress = 0;
$resolved = 0;

foreach ($complaints as $complaint) {
    $status = normalizeStatus($complaint["status"]);

    if ($status === "pending" || $status === "submitted" || $status === "under_review") {
        $pending++;
    } elseif ($status === "in_progress") {
        $in_progress++;
    } elseif ($status === "resolved") {
        $resolved++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Complaints | MCCMS</title>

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

        /* Header */
        header {
            background: #123b67;
            color: white;
            padding: 22px 7%;
        }

        .header-content {
            max-width: 1250px;
            margin: auto;
        }

        header h1 {
            font-size: 27px;
            letter-spacing: 1px;
        }

        header p {
            margin-top: 6px;
            font-size: 13px;
            color: #dcecff;
        }

        /* Main container */
        .container {
            width: 90%;
            max-width: 1250px;
            margin: 35px auto;
        }

        /* Page heading */
        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 18px;
            margin-bottom: 25px;
        }

        .top h2 {
            color: #123b67;
            font-size: 25px;
            margin-bottom: 8px;
        }

        .top p {
            color: #64748b;
            font-size: 14px;
        }

        .btn {
            display: inline-block;
            background: #1769aa;
            color: white;
            padding: 12px 19px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            border: none;
            cursor: pointer;
            transition: 0.3s;
        }

        .btn:hover {
            background: #123b67;
        }

        /* Statistics */
        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 11px;
            border: 1px solid #e5edf5;
            box-shadow: 0 3px 12px rgba(18, 59, 103, 0.05);
        }

        .stat-card p {
            color: #64748b;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h3 {
            font-size: 28px;
            color: #1769aa;
        }

        /* Table section */
        .table-box {
            background: white;
            padding: 23px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(18, 59, 103, 0.05);
            border: 1px solid #e5edf5;
        }

        .table-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 22px;
        }

        .table-heading h3 {
            color: #123b67;
            font-size: 19px;
        }

        /* Search and filter */
        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .filters input,
        .filters select {
            padding: 11px 13px;
            border: 1px solid #d5e1ed;
            border-radius: 7px;
            outline: none;
            font-size: 13px;
            background: white;
            color: #263449;
        }

        .filters input {
            flex: 1;
            min-width: 200px;
        }

        .filters select {
            min-width: 160px;
        }

        .filters input:focus,
        .filters select:focus {
            border-color: #1769aa;
        }

        /* Table */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        th,
        td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #e8eef5;
            font-size: 13px;
        }

        th {
            background: #eaf5ff;
            color: #123b67;
            font-weight: bold;
            white-space: nowrap;
        }

        tbody tr:hover {
            background: #f8fbff;
        }

        td {
            color: #475569;
        }

        .tracking {
            color: #1769aa;
            font-weight: bold;
            white-space: nowrap;
        }

        /* Status badges */
        .status {
            display: inline-block;
            padding: 7px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status.pending,
        .status.submitted {
            background: #eaf5ff;
            color: #1769aa;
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

        /* Priority */
        .priority {
            font-weight: bold;
            font-size: 12px;
        }

        .priority.urgent {
            color: #c62828;
        }

        .priority.high {
            color: #e07816;
        }

        .priority.medium {
            color: #1769aa;
        }

        .priority.low {
            color: #64748b;
        }

        /* View button */
        .view-btn {
            display: inline-block;
            background: #eaf5ff;
            color: #1769aa;
            padding: 8px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .view-btn:hover {
            background: #1769aa;
            color: white;
        }

        /* Empty state */
        .empty {
            text-align: center;
            padding: 55px 15px;
            color: #64748b;
        }

        .empty h3 {
            color: #123b67;
            margin-bottom: 10px;
        }

        .empty p {
            margin-bottom: 20px;
            font-size: 14px;
        }

        .no-results {
            display: none;
            text-align: center;
            padding: 25px;
            color: #64748b;
        }

        /* Footer */
        footer {
            text-align: center;
            padding: 25px;
            margin-top: 45px;
            background: white;
            color: #64748b;
            font-size: 13px;
            border-top: 1px solid #e5edf5;
        }

        /* Responsive */
        @media (max-width: 850px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 500px) {
            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card h3 {
                font-size: 23px;
            }

            .container {
                width: 94%;
                margin-top: 25px;
            }

            .table-box {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<header>
    <div class="header-content">
        <h1>MCCMS</h1>
        <p>Mogadishu City Cleanliness Complaint Management System</p>
    </div>
</header>

<main class="container">

    <!-- Page heading -->
    <div class="top">
        <div>
            <h2>My Complaints</h2>
            <p>
                Welcome, <?= e($full_name) ?>.
                View and manage your submitted complaints.
            </p>
        </div>

        <a href="dashboard.php" class="btn">
            Back to Dashboard
        </a>
    </div>

    <!-- Statistics -->
    <div class="stats">

        <div class="stat-card">
            <p>Total Complaints</p>
            <h3><?= $total ?></h3>
        </div>

        <div class="stat-card">
            <p>Pending / Submitted</p>
            <h3><?= $pending ?></h3>
        </div>

        <div class="stat-card">
            <p>In Progress</p>
            <h3><?= $in_progress ?></h3>
        </div>

        <div class="stat-card">
            <p>Resolved</p>
            <h3><?= $resolved ?></h3>
        </div>

    </div>

    <!-- Complaints table -->
    <div class="table-box">

        <div class="table-heading">
            <h3>Complaint Records</h3>

            <a href="submit_complaint.php" class="btn">
                + New Complaint
            </a>
        </div>

        <?php if ($total > 0): ?>

            <!-- Search and filter -->
            <div class="filters">

                <input
                    type="text"
                    id="searchInput"
                    placeholder="Search tracking code or subject..."
                >

                <select id="statusFilter">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="submitted">Submitted</option>
                    <option value="under_review">Under Review</option>
                    <option value="in_progress">In Progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="rejected">Rejected</option>
                </select>

            </div>

            <div class="table-responsive">

                <table id="complaintsTable">

                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Tracking Code</th>
                            <th>Subject</th>
                            <th>Category</th>
                            <th>District</th>
                            <th>Priority</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($complaints as $index => $complaint): ?>

                            <?php
                                $status = normalizeStatus($complaint["status"]);
                                $priority = strtolower($complaint["priority"] ?? "low");
                            ?>

                            <tr
                                class="complaint-row"
                                data-status="<?= e($status) ?>"
                            >

                                <td><?= $index + 1 ?></td>

                                <td class="tracking">
                                    <?= e($complaint["tracking_code"]) ?>
                                </td>

                                <td class="subject">
                                    <?= e($complaint["subject"]) ?>
                                </td>

                                <td>
                                    <?= e($complaint["category_name"] ?? "N/A") ?>
                                </td>

                                <td>
                                    <?= e($complaint["district_name"] ?? "N/A") ?>
                                </td>

                                <td>
                                    <span class="priority <?= e($priority) ?>">
                                        <?= e(ucfirst($priority)) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(
                                        date(
                                            "d M Y",
                                            strtotime($complaint["created_at"])
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <span class="status <?= e($status) ?>">
                                        <?= e(statusLabel($status)) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="view_complaint.php?id=<?= (int)$complaint["complaint_id"] ?>"
                                        class="view-btn"
                                    >
                                        View Details
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <div class="no-results" id="noResults">
                    No complaints match your search.
                </div>

            </div>

        <?php else: ?>

            <div class="empty">
                <h3>No Complaints Found</h3>

                <p>
                    You have not submitted any complaints yet.
                </p>

                <a href="submit_complaint.php" class="btn">
                    Submit Your First Complaint
                </a>
            </div>

        <?php endif; ?>

    </div>

</main>

<footer>
    &copy; 2026 MCCMS - Mogadishu City Cleanliness Management System
</footer>

<script>
const searchInput = document.getElementById("searchInput");
const statusFilter = document.getElementById("statusFilter");
const rows = document.querySelectorAll(".complaint-row");
const noResults = document.getElementById("noResults");

function filterComplaints() {

    if (!searchInput || !statusFilter) return;

    const searchValue = searchInput.value.toLowerCase().trim();
    const selectedStatus = statusFilter.value;

    let visibleCount = 0;

    rows.forEach(row => {

        const trackingCode =
            row.cells[1].textContent.toLowerCase();

        const subject =
            row.cells[2].textContent.toLowerCase();

        const status = row.dataset.status;

        const matchesSearch =
            trackingCode.includes(searchValue) ||
            subject.includes(searchValue);

        const matchesStatus =
            selectedStatus === "" ||
            status === selectedStatus;

        if (matchesSearch && matchesStatus) {
            row.style.display = "";
            visibleCount++;
        } else {
            row.style.display = "none";
        }

    });

    if (noResults) {
        noResults.style.display =
            visibleCount === 0 ? "block" : "none";
    }
}

if (searchInput) {
    searchInput.addEventListener("input", filterComplaints);
}

if (statusFilter) {
    statusFilter.addEventListener("change", filterComplaints);
}
</script>

</body>
</html>
