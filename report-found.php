<?php
require_once "config/auth.php";
require_once "config/db.php";

$message = "";
$messageType = "";

// Folder where photos are saved
$uploadDir = __DIR__ . "/uploads/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// If the uploaded file is bigger than the server allows, PHP sends an empty form
if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && empty($_POST)
    && isset($_SERVER["CONTENT_LENGTH"])
    && (int)$_SERVER["CONTENT_LENGTH"] > 0
) {
    $message = "The photo is too large. Please choose a photo under 3 MB.";
    $messageType = "error";
}

if (isset($_POST["submit"])) {

    // Check daily report limit
    $user_id = (int)$_SESSION["user_id"];

    $limitQuery = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM items
        WHERE user_id = ?
        AND created_at >= CURDATE()
    ");

    $limitQuery->bind_param("i", $user_id);
    $limitQuery->execute();

    $limitResult = $limitQuery->get_result();
    $reportCount = $limitResult->fetch_assoc()["total"];

    $limitQuery->close();

    if ($reportCount >= 5) {

        $message = "Daily report limit reached! You can submit up to 5 reports per day. Please try again tomorrow.";
        $messageType = "error";

    } else {

        // Collect form values
        $title = trim($_POST["title"]);
        $category = trim($_POST["category"]);
        $description = trim($_POST["description"]);
        $private_details = trim($_POST["private_details"] ?? "");
        $location = trim($_POST["location"]);
        $item_date = $_POST["item_date"];

        $photo = $_FILES["image"] ?? null;

        // Photo types we accept
        $allowedTypes = [
            "image/jpeg" => "jpg",
            "image/png"  => "png",
            "image/webp" => "webp"
        ];

        if ($private_details === "") {

            $message = "Please provide private ownership verification details.";
            $messageType = "error";

        } elseif (!$photo || $photo["error"] === UPLOAD_ERR_NO_FILE) {

            // Photo is required for found items
            $message = "Please upload a photo of the found item.";
            $messageType = "error";

        } elseif ($photo["error"] !== UPLOAD_ERR_OK) {

            $message = "The photo could not be uploaded. Please try again.";
            $messageType = "error";

        } elseif ($photo["size"] > 3 * 1024 * 1024) {

            $message = "The photo is too large. Please choose a photo under 3 MB.";
            $messageType = "error";

        } else {

            // Check what the file really is (not just its name)
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($photo["tmp_name"]);

            if (!isset($allowedTypes[$mime]) || !getimagesize($photo["tmp_name"])) {

                $message = "Only JPG, PNG or WEBP photos are allowed.";
                $messageType = "error";

            } else {

                // Give the photo a random safe name
                $imageName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mime];

                if (!move_uploaded_file($photo["tmp_name"], $uploadDir . $imageName)) {

                    $message = "The photo could not be saved. Please try again.";
                    $messageType = "error";

                } else {

                    // Insert found item into database
                    $sql = "INSERT INTO items
                            (user_id, title, description, private_details, category,
                            image, item_type, location, item_date)
                            VALUES (?, ?, ?, ?, ?, ?, 'found', ?, ?)";

                    $stmt = $conn->prepare($sql);

                    $stmt->bind_param(
                        "isssssss",
                        $user_id,
                        $title,
                        $description,
                        $private_details,
                        $category,
                        $imageName,
                        $location,
                        $item_date
                    );

                    if ($stmt->execute()) {
                        $message = "Found item reported successfully!";
                        $messageType = "success";
                    } else {
                        // Remove the photo if the database save failed
                        unlink($uploadDir . $imageName);
                        $message = "Something went wrong. Please try again.";
                        $messageType = "error";
                    }

                    $stmt->close();
                }
            }
        }
    }
}

// Used for the navbar
$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Found Item | Community Lost & Found</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<!-- NAVIGATION BAR -->
<header class="sn" id="siteNav">
    <div class="sn-inner">

        <a href="index.php" class="sn-brand" aria-label="Community Lost &amp; Found home">
            <span class="sn-logo">
                <img src="images/Logo.png" alt="Community Lost &amp; Found">
            </span>
        </a>

        <button class="sn-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" id="snToggle">
            <svg class="sn-bars" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><path d="M4 8h16M4 16h16"/></svg>
            <svg class="sn-x" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>

        <nav class="sn-menu" aria-label="Main navigation">

            <a href="index.php" class="sn-link">Home</a>
            <a href="lost-items.php" class="sn-link">Lost Items</a>
            <a href="found-items.php" class="sn-link">Found Items</a>

            <?php if ($isLoggedIn): ?>

                <details class="sn-dd is-active">
                    <summary>
                        Report
                        <svg class="sn-chevron" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 3.5L5 7l3.5-3.5"/></svg>
                    </summary>
                    <div class="sn-panel">
                        <a href="report-lost.php">Report Lost Item</a>
                        <a href="report-found.php" class="is-active">Report Found Item</a>
                    </div>
                </details>

                <details class="sn-dd">
                    <summary>
                        My Profile
                        <svg class="sn-chevron" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 3.5L5 7l3.5-3.5"/></svg>
                    </summary>
                    <div class="sn-panel">
                        <a href="my-information.php">My Information</a>
                        <a href="my-reports.php">My Reports</a>
                        <a href="my-claims.php">My Claims</a>
                    </div>
                </details>

                <div class="sn-actions">
                    <?php if ($isAdmin): ?>
                        <span class="sn-badge">ADMIN</span>
                        <a href="admin-dashboard.php" class="sn-btn sn-btn-dark">Admin Dashboard</a>
                    <?php endif; ?>
                    <a href="logout.php" class="sn-btn sn-btn-ghost">Logout</a>
                </div>

            <?php else: ?>

                <div class="sn-actions">
                    <a href="login.php" class="sn-btn sn-btn-ghost">Login</a>
                    <a href="register.php" class="sn-btn sn-btn-primary">Register</a>
                </div>

            <?php endif; ?>

        </nav>
    </div>
</header>


<main>

    <!-- PAGE HEADING -->
    <section class="page-head">
        <div class="container">
            <span class="eyebrow">Report found item</span>
            <h1 class="title">Found something?</h1>
            <p class="lead">Help someone recover their belongings by reporting an item you found.</p>
        </div>
    </section>


    <!-- FORM -->
    <section class="section section-gray">
        <div class="container container-narrow">

            <div class="form-card">

                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" enctype="multipart/form-data" class="form">

                    <div class="field">
                        <label for="title">Item name</label>
                        <input type="text" id="title" name="title"
                               placeholder="Example: Blue water bottle" required>
                    </div>

                    <div class="field">
                        <label for="category">Category</label>
                        <select id="category" name="category" required>
                            <option value="">Select category</option>
                            <option value="Electronics">Electronics</option>
                            <option value="Wallet">Wallet</option>
                            <option value="ID Card">ID Card</option>
                            <option value="Books">Books</option>
                            <option value="Clothing">Clothing</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="5"
                                  placeholder="Describe the item you found..." required></textarea>
                    </div>

                    <div class="field">
                        <label for="image">Photo of the item *</label>
                        <input type="file" id="image" name="image"
                               accept="image/jpeg,image/png,image/webp" required>
                        <p class="form-hint">
                            JPG, PNG or WEBP, up to 3 MB. Do not show the secret mark or
                            detail you use for verification in the photo.
                        </p>
                        <img id="photoPreview" class="photo-preview" alt="Photo preview" style="display:none;">
                    </div>

                    <div class="field field-private">
                        <label for="private_details">🔒 Private ownership verification details</label>
                        <textarea id="private_details" name="private_details" rows="4"
                                  placeholder="Enter secret identifying details, such as a hidden mark, scratch, sticker, or unique feature of the item..."
                                  required></textarea>
                        <p class="form-hint">
                            These details are private and will only be used by the admin
                            to verify ownership. They will not appear in public listings.
                        </p>
                    </div>

                    <div class="field">
                        <label for="location">Found location</label>
                        <input type="text" id="location" name="location"
                               placeholder="Where did you find it?" required>
                    </div>

                    <div class="field">
                        <label for="item_date">Date found</label>
                        <input type="date" id="item_date" name="item_date" required>
                    </div>

                    <button type="submit" name="submit" class="btn btn-primary btn-block btn-lg">
                        Submit found item
                    </button>

                </form>

            </div>

        </div>
    </section>

</main>


<!-- FOOTER -->
<footer class="site-footer">
    <div class="container">
        <p class="copyright">© 2026 Community Lost &amp; Found. All rights reserved.</p>
    </div>
</footer>


<script>
    (function () {
        var nav = document.getElementById("siteNav");
        var toggle = document.getElementById("snToggle");
        if (!nav || !toggle) return;

        toggle.addEventListener("click", function () {
            var open = nav.classList.toggle("is-open");
            toggle.setAttribute("aria-expanded", open ? "true" : "false");
        });

        var dds = nav.querySelectorAll("details.sn-dd");
        dds.forEach(function (d) {
            d.addEventListener("toggle", function () {
                if (d.open) dds.forEach(function (o) { if (o !== d) o.open = false; });
            });
        });
        document.addEventListener("click", function (e) {
            if (!nav.contains(e.target)) {
                dds.forEach(function (d) { d.open = false; });
                nav.classList.remove("is-open");
                toggle.setAttribute("aria-expanded", "false");
            }
        });
    })();

    // Show a small preview of the chosen photo
    (function () {
        var input = document.getElementById("image");
        var preview = document.getElementById("photoPreview");
        if (!input || !preview) return;

        input.addEventListener("change", function () {
            var file = input.files && input.files[0];
            if (!file) {
                preview.style.display = "none";
                return;
            }
            preview.src = URL.createObjectURL(file);
            preview.style.display = "block";
        });
    })();
</script>

</body>
</html>