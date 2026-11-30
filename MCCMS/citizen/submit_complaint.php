
<?php
session_start();

require_once "../config/database.php";

// ===============================
// 1. CITIZEN AUTHENTICATION
// ===============================
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "citizen"
) {
    header("Location: ../login.php");
    exit;
}

$citizen_id = (int) $_SESSION["user_id"];

$message = "";
$success = false;
$tracking_code = "";
$old = [];

$uploadDir = dirname(__DIR__) . "/uploads/complaints/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ===============================
// 2. HELPER FUNCTIONS
// ===============================
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function cleanInput($value) {
    return trim((string)$value);
}

// ===============================
// 3. CSRF TOKEN
// ===============================
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// ===============================
// 4. GET CITIZEN INFORMATION
// ===============================
$userStmt = $conn->prepare("
    SELECT full_name, email, phone
    FROM users
    WHERE user_id = ?
      AND role = 'citizen'
      AND is_active = 1
");

$userStmt->execute([$citizen_id]);
$citizen = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$citizen) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

// ===============================
// 5. LOAD CATEGORIES
// ===============================
$categoryStmt = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
");

$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

// ===============================
// 6. LOAD DISTRICTS
// ===============================
$districtStmt = $conn->query("
    SELECT district_id, district_name
    FROM districts
    ORDER BY district_name ASC
");

$districts = $districtStmt->fetchAll(PDO::FETCH_ASSOC);

// ===============================
// 7. FORM SUBMISSION
// ===============================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $old = $_POST;
    $movedFiles = [];

    try {

        // CSRF verification
        if (
            !isset($_POST["csrf_token"]) ||
            !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
        ) {
            throw new RuntimeException(
                "Fadlan dib u cusbooneysii bogga oo isku day mar kale."
            );
        }

        // Get form values
        $category_id = (int)($_POST["category_id"] ?? 0);
        $district_id = (int)($_POST["district_id"] ?? 0);

        $subject = cleanInput($_POST["subject"] ?? "");
        $description = cleanInput($_POST["description"] ?? "");
        $priority = cleanInput($_POST["priority"] ?? "");

        $neighborhood = cleanInput($_POST["neighborhood"] ?? "");
        $street_address = cleanInput($_POST["street_address"] ?? "");
        $landmark = cleanInput($_POST["landmark"] ?? "");

        // ===============================
        // 8. VALIDATION
        // ===============================
        if (
            $category_id <= 0 ||
            $district_id <= 0 ||
            $subject === "" ||
            $description === ""
        ) {
            throw new RuntimeException(
                "Fadlan buuxi dhammaan meelaha muhiimka ah."
            );
        }

        if (!in_array($priority, ["Low", "Medium", "High", "Urgent"], true)) {
            throw new RuntimeException("Dooro mudnaan sax ah.");
        }

        if (mb_strlen($subject) < 5 || mb_strlen($subject) > 150) {
            throw new RuntimeException(
                "Cinwaanka cabashadu waa inuu u dhexeeyaa 5 ilaa 150 xaraf."
            );
        }

        if (mb_strlen($description) < 10) {
            throw new RuntimeException(
                "Faahfaahinta cabashadu waa inay ka koobnaataa ugu yaraan 10 xaraf."
            );
        }

        // Verify category
        $checkCategory = $conn->prepare("
            SELECT category_id
            FROM categories
            WHERE category_id = ?
        ");

        $checkCategory->execute([$category_id]);

        if (!$checkCategory->fetch()) {
            throw new RuntimeException(
                "Qaybta cabashada aad dooratay sax ma aha."
            );
        }

        // Verify district
        $checkDistrict = $conn->prepare("
            SELECT district_id
            FROM districts
            WHERE district_id = ?
        ");

        $checkDistrict->execute([$district_id]);

        if (!$checkDistrict->fetch()) {
            throw new RuntimeException(
                "Degmada aad dooratay sax ma aha."
            );
        }

        // ===============================
        // 9. VALIDATE UPLOADED IMAGES
        // ===============================
        $validFiles = [];

        if (isset($_FILES["complaint_images"])) {

            $files = $_FILES["complaint_images"];

            $allowedTypes = [
                "image/jpeg",
                "image/png",
                "image/webp"
            ];

            $maxSize = 5 * 1024 * 1024;

            $fileCount = count($files["name"]);

            if ($fileCount > 3) {
                throw new RuntimeException(
                    "Waxaad soo gelin kartaa ugu badnaan 3 sawir."
                );
            }

            for ($i = 0; $i < $fileCount; $i++) {

                if ($files["error"][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ($files["error"][$i] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(
                        "Waxaa khalad ka dhacay soo gelinta sawirka."
                    );
                }

                $tmp = $files["tmp_name"][$i];
                $name = basename($files["name"][$i]);
                $size = (int)$files["size"][$i];

                if (!is_uploaded_file($tmp)) {
                    throw new RuntimeException(
                        "Sawirka la soo geliyey ma aha upload sax ah."
                    );
                }

                if ($size > $maxSize) {
                    throw new RuntimeException(
                        "Sawir kasta waa inuusan ka weynaan 5MB."
                    );
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tmp);

                if (!in_array($mime, $allowedTypes, true)) {
                    throw new RuntimeException(
                        "Sawirrada la oggol yahay waa JPG, PNG iyo WEBP."
                    );
                }

                $imageInfo = getimagesize($tmp);

                if ($imageInfo === false) {
                    throw new RuntimeException(
                        "Faylka aad soo gelisay ma aha sawir sax ah."
                    );
                }

                $extension = match ($mime) {
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp",
                    default => throw new RuntimeException(
                        "Nooca sawirka lama aqoonsan."
                    )
                };

                // SHA-256 image hash
                $imageHash = hash_file("sha256", $tmp);

                if ($imageHash === false) {
                    throw new RuntimeException(
                        "Sawirka lama xaqiijin karin."
                    );
                }

                $validFiles[] = [
                    "tmp" => $tmp,
                    "name" => $name,
                    "size" => $size,
                    "mime" => $mime,
                    "extension" => $extension,
                    "file_hash" => $imageHash
                ];
            }
        }

        // ===============================
        // 10. CHECK DUPLICATES IN SAME FORM
        // ===============================
        $submittedHashes = [];

        foreach ($validFiles as $file) {

            $hash = $file["file_hash"];

            if (isset($submittedHashes[$hash])) {
                throw new RuntimeException(
                    "Waxaad isla sawirka ku soo gelisay cabashadan wax ka badan hal mar."
                );
            }

            $submittedHashes[$hash] = true;
        }

        // ===============================
        // 11. CHECK ALL CITIZENS
        // ===============================
        $duplicateStmt = $conn->query("
            SELECT
                complaint_id,
                file_path,
                file_hash
            FROM attachments
        ");

        $existingAttachments = $duplicateStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($existingAttachments as $attachment) {

            $existingHash = $attachment["file_hash"];

            // Calculate hash for older attachments
            if (empty($existingHash) && !empty($attachment["file_path"])) {

                $existingPath = dirname(__DIR__) . "/" .
                    ltrim($attachment["file_path"], "/\\");

                if (is_file($existingPath)) {

                    $existingHash = hash_file("sha256", $existingPath);

                    if ($existingHash !== false) {

                        $updateHash = $conn->prepare("
                            UPDATE attachments
                            SET file_hash = ?
                            WHERE complaint_id = ?
                              AND file_path = ?
                              AND (file_hash IS NULL OR file_hash = '')
                        ");

                        $updateHash->execute([
                            $existingHash,
                            $attachment["complaint_id"],
                            $attachment["file_path"]
                        ]);
                    }
                }
            }

            if (
                !empty($existingHash) &&
                isset($submittedHashes[$existingHash])
            ) {
                throw new RuntimeException(
                    "Sawirkan hore ayaa loogu isticmaalay cabasho kale. Fadlan dooro sawir cusub."
                );
            }
        }

        // ===============================
        // 12. GENERATE TRACKING CODE
        // ===============================
        $tracking_code = "MCCMS-" . strtoupper(bin2hex(random_bytes(12)));

        // ===============================
        // 13. DATABASE TRANSACTION
        // ===============================
        $conn->beginTransaction();

        // Insert complaint
        $complaintStmt = $conn->prepare("
            INSERT INTO complaints (
                tracking_code,
                citizen_id,
                category_id,
                district_id,
                neighborhood,
                street_address,
                landmark,
                subject,
                description,
                priority,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
        ");

        $complaintStmt->execute([
            $tracking_code,
            $citizen_id,
            $category_id,
            $district_id,
            $neighborhood,
            $street_address,
            $landmark,
            $subject,
            $description,
            $priority
        ]);

        $complaint_id = (int)$conn->lastInsertId();

        // ===============================
        // 14. COMPLAINT HISTORY
        // ===============================
        $historyStmt = $conn->prepare("
            INSERT INTO complaint_history (
                complaint_id,
                changed_by,
                new_status,
                note
            )
            VALUES (?, ?, ?, ?)
        ");

        $historyStmt->execute([
            $complaint_id,
            $citizen_id,
            "Pending",
            "Complaint submitted by citizen."
        ]);

        // ===============================
        // 15. SAVE ATTACHMENTS
        // ===============================
        $attachmentStmt = $conn->prepare("
            INSERT INTO attachments (
                complaint_id,
                uploaded_by,
                original_name,
                stored_name,
                file_path,
                file_type,
                file_size,
                file_hash
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($validFiles as $file) {

            $newName = bin2hex(random_bytes(16)) . "." . $file["extension"];

            $destination = $uploadDir . $newName;

            if (!move_uploaded_file($file["tmp"], $destination)) {
                throw new RuntimeException("Sawirka lama kaydin karin.");
            }

            $movedFiles[] = $destination;

            $filePath = "uploads/complaints/" . $newName;

            $attachmentStmt->execute([
                $complaint_id,
                $citizen_id,
                $file["name"],
                $newName,
                $filePath,
                $file["mime"],
                $file["size"],
                $file["file_hash"]
            ]);
        }

        // ===============================
        // 16. COMMIT
        // ===============================
        $conn->commit();

        $success = true;
        $message = "Cabashadaada si guul leh ayaa loo gudbiyey.";

        $old = [];

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        // Delete uploaded files if database operation fails
        foreach ($movedFiles as $filePath) {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }

        $message = $e instanceof RuntimeException
            ? $e->getMessage()
            : "Cilad ayaa dhacday markii cabashada la gudbinayey. Fadlan isku day mar kale.";

        error_log("MCCMS submission error: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Submit Complaint | MCCMS</title>

<style>

/* ===============================
   GLOBAL DESIGN
================================ */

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

/* ===============================
   TOPBAR
================================ */

.topbar {
    background: #123b67;
    color: white;
    padding: 20px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.brand {
    font-size: 24px;
    font-weight: bold;
    letter-spacing: 1px;
}

.brand span {
    color: #55c5f5;
}

.topbar a {
    color: white;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
    padding: 10px 16px;
    border-radius: 7px;
    transition: .3s;
}

.topbar a:hover {
    background: #247bc0;
}

/* ===============================
   PAGE CONTAINER
================================ */

.page-container {
    max-width: 1000px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-title {
    margin-bottom: 22px;
}

.page-title h1 {
    color: #123b67;
    font-size: 28px;
    margin-bottom: 8px;
}

.page-title p {
    color: #75849a;
    font-size: 14px;
}

/* ===============================
   INFORMATION BANNER
================================ */

.info-banner {
    background: #eaf5ff;
    border-left: 5px solid #1769aa;
    padding: 16px;
    margin-bottom: 25px;
    border-radius: 7px;
    color: #123b67;
    font-size: 14px;
    line-height: 1.6;
}

/* ===============================
   FORM CARD
================================ */

.form-card {
    background: white;
    padding: 30px;
    border-radius: 13px;
    box-shadow: 0 4px 18px rgba(0,0,0,.05);
    margin-bottom: 25px;
    border: 1px solid #edf2f8;
}

.section-title {
    color: #123b67;
    font-size: 19px;
    margin-bottom: 22px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e4eaf2;
}

/* ===============================
   FORM GRID
================================ */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    margin-bottom: 18px;
}

.full-width {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 9px;
    color: #263449;
    font-size: 14px;
}

/* ===============================
   INPUTS
================================ */

input,
select,
textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #ccd8e6;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
    background: white;
    color: #263449;
    transition: .3s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.10);
}

textarea {
    resize: vertical;
    min-height: 125px;
    line-height: 1.6;
}

input[readonly] {
    background: #f1f6fc;
    color: #52647a;
}

/* ===============================
   IMAGE UPLOAD
================================ */

.upload-area {
    border: 2px dashed #7eb5df;
    padding: 30px 22px;
    border-radius: 12px;
    text-align: center;
    background: #f8fbff;
    transition: .3s;
}

.upload-area:hover {
    border-color: #1769aa;
    background: #f0f7ff;
}

.upload-title {
    font-size: 20px;
    font-weight: bold;
    color: #123b67;
    margin-bottom: 11px;
}

.upload-description {
    color: #52647a;
    font-size: 14px;
    margin-bottom: 15px;
    line-height: 1.7;
}

.upload-info {
    display: inline-block;
    background: #eaf5ff;
    color: #1769aa;
    padding: 9px 15px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.upload-area input {
    border: none;
    margin-top: 18px;
    max-width: 100%;
    cursor: pointer;
}

/* ===============================
   IMAGE PREVIEW
================================ */

.preview-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-top: 20px;
}

.preview-grid img {
    width: 100%;
    height: 155px;
    object-fit: cover;
    border-radius: 9px;
    border: 2px solid #eaf5ff;
}

/* ===============================
   SUBMIT BUTTON
================================ */

.submit-btn {
    background: #1769aa;
    color: white;
    border: none;
    padding: 16px 25px;
    border-radius: 8px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    width: 100%;
    transition: .3s;
    box-shadow: 0 4px 12px rgba(23,105,170,.15);
}

.submit-btn:hover {
    background: #123b67;
    transform: translateY(-2px);
}

/* ===============================
   ALERT MESSAGES
================================ */

.alert {
    padding: 17px;
    border-radius: 8px;
    margin-bottom: 22px;
    line-height: 1.6;
    font-size: 14px;
}

.alert-error {
    background: #ffe8e8;
    color: #a52323;
    border-left: 5px solid #d94b4b;
}

.alert-success {
    background: #eaf5ff;
    color: #1769aa;
    border-left: 5px solid #1769aa;
}

.tracking {
    font-size: 17px;
    font-weight: bold;
    margin-top: 12px;
    color: #123b67;
    word-break: break-word;
}

/* ===============================
   RESPONSIVE DESIGN
================================ */

@media(max-width: 650px) {

    .topbar {
        padding: 18px 20px;
    }

    .brand {
        font-size: 21px;
    }

    .page-container {
        margin: 25px auto;
    }

    .page-title h1 {
        font-size: 24px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-card {
        padding: 21px;
    }

    .preview-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .upload-area {
        padding: 22px 14px;
    }

    .upload-title {
        font-size: 18px;
    }

}

@media(max-width: 380px) {

    .preview-grid {
        grid-template-columns: 1fr;
    }

    .topbar a {
        font-size: 12px;
        padding: 8px;
    }

}

</style>

</head>

<body>

<!-- ===============================
     TOPBAR
================================ -->

<header class="topbar">

    <div class="brand">
        MCCMS<span>.</span>
    </div>

    <a href="dashboard.php">
        ← Back to Dashboard
    </a>

</header>

<main class="page-container">

    <!-- PAGE TITLE -->

    <div class="page-title">

        <h1>Submit a Complaint</h1>

        <p>
            Report cleanliness problems in your district.
        </p>

    </div>

    <!-- INFORMATION -->

    <div class="info-banner">

        Fadlan buuxi xogta cabashadaada si maamulka magaalada
        uu u helo una xalliyo dhibaatada.

    </div>

    <!-- ALERT MESSAGE -->

    <?php if ($message): ?>

        <div class="alert <?= $success ? 'alert-success' : 'alert-error' ?>">

            <?= h($message) ?>

            <?php if ($success): ?>

                <div class="tracking">
                    Tracking Code: <?= h($tracking_code) ?>
                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

    <?php if (!$success): ?>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= h($_SESSION["csrf_token"]) ?>"
        >

        <!-- ===============================
             CITIZEN INFORMATION
        ================================ -->

        <section class="form-card">

            <h2 class="section-title">
                01. Citizen Information
            </h2>

            <div class="form-grid">

                <div class="form-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        value="<?= h($citizen["full_name"]) ?>"
                        readonly
                    >

                </div>

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        value="<?= h($citizen["email"]) ?>"
                        readonly
                    >

                </div>

                <div class="form-group">

                    <label>Phone Number</label>

                    <input
                        type="text"
                        value="<?= h($citizen["phone"]) ?>"
                        readonly
                    >

                </div>

            </div>

        </section>

        <!-- ===============================
             COMPLAINT INFORMATION
        ================================ -->

        <section class="form-card">

            <h2 class="section-title">
                02. Complaint Information
            </h2>

            <div class="form-grid">

                <div class="form-group">

                    <label>Complaint Category *</label>

                    <select name="category_id" required>

                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>

                            <option
                                value="<?= (int)$category["category_id"] ?>"
                                <?= (($old["category_id"] ?? "") == $category["category_id"]) ? "selected" : "" ?>
                            >
                                <?= h($category["category_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Priority *</label>

                    <select name="priority" required>

                        <option value="">Select Priority</option>

                        <?php foreach (["Low", "Medium", "High", "Urgent"] as $p): ?>

                            <option
                                value="<?= h($p) ?>"
                                <?= (($old["priority"] ?? "") === $p) ? "selected" : "" ?>
                            >
                                <?= h($p) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group full-width">

                    <label>Complaint Subject *</label>

                    <input
                        type="text"
                        name="subject"
                        maxlength="150"
                        required
                        value="<?= h($old["subject"] ?? "") ?>"
                        placeholder="Enter complaint subject"
                    >

                </div>

                <div class="form-group full-width">

                    <label>Complaint Description *</label>

                    <textarea
                        name="description"
                        required
                        placeholder="Describe the cleanliness problem..."
                    ><?= h($old["description"] ?? "") ?></textarea>

                </div>

            </div>

        </section>

        <!-- ===============================
             COMPLAINT LOCATION
        ================================ -->

        <section class="form-card">

            <h2 class="section-title">
                03. Complaint Location
            </h2>

            <div class="form-grid">

                <div class="form-group">

                    <label>District *</label>

                    <select name="district_id" required>

                        <option value="">Select District</option>

                        <?php foreach ($districts as $district): ?>

                            <option
                                value="<?= (int)$district["district_id"] ?>"
                                <?= (($old["district_id"] ?? "") == $district["district_id"]) ? "selected" : "" ?>
                            >
                                <?= h($district["district_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Neighborhood</label>

                    <input
                        type="text"
                        name="neighborhood"
                        value="<?= h($old["neighborhood"] ?? "") ?>"
                        placeholder="Enter neighborhood"
                    >

                </div>

                <div class="form-group">

                    <label>Street Address</label>

                    <input
                        type="text"
                        name="street_address"
                        value="<?= h($old["street_address"] ?? "") ?>"
                        placeholder="Enter street address"
                    >

                </div>

                <div class="form-group">

                    <label>Nearby Landmark</label>

                    <input
                        type="text"
                        name="landmark"
                        value="<?= h($old["landmark"] ?? "") ?>"
                        placeholder="Enter nearby landmark"
                    >

                </div>

            </div>

        </section>

        <!-- ===============================
             IMAGE UPLOAD
        ================================ -->

        <section class="form-card">

            <h2 class="section-title">
                04. Upload Complaint Images
            </h2>

            <div class="upload-area">

                <p class="upload-title">
                    📸 Upload Your Complaint Photos
                </p>

                <p class="upload-description">
                    Help us understand the cleanliness issue through clear photos.
                </p>

                <p class="upload-info">
                    JPG, PNG or WEBP | Maximum 3 photos | 5MB per photo
                </p>

                <input
                    type="file"
                    name="complaint_images[]"
                    id="complaintImages"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                >

                <div
                    class="preview-grid"
                    id="previewGrid"
                ></div>

            </div>

        </section>

        <!-- SUBMIT -->

        <button type="submit" class="submit-btn">

            Submit Complaint

        </button>

    </form>

    <?php endif; ?>

</main>

<!-- ===============================
     IMAGE PREVIEW JAVASCRIPT
================================ -->

<script>

const imageInput = document.getElementById("complaintImages");
const previewGrid = document.getElementById("previewGrid");

if (imageInput) {

    imageInput.addEventListener("change", function () {

        previewGrid.innerHTML = "";

        const files = Array.from(this.files);

        if (files.length > 3) {

            alert("Waxaad soo gelin kartaa ugu badnaan 3 sawir.");

            this.value = "";

            return;
        }

        for (const file of files) {

            if (
                !["image/jpeg", "image/png", "image/webp"].includes(file.type)
            ) {

                alert("Fadlan dooro JPG, PNG ama WEBP.");

                this.value = "";
                previewGrid.innerHTML = "";

                return;
            }

            if (file.size > 5 * 1024 * 1024) {

                alert("Sawir kasta waa inuusan ka weynaan 5MB.");

                this.value = "";
                previewGrid.innerHTML = "";

                return;
            }

            const reader = new FileReader();

            reader.onload = function (event) {

                const img = document.createElement("img");

                img.src = event.target.result;

                img.alt = "Complaint image preview";

                previewGrid.appendChild(img);

            };

            reader.readAsDataURL(file);

        }

    });

}

</script>

</body>
</html>
