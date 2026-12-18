<?php
require_once "config/auth.php";
require_once "config/db.php";

$user_id = (int)$_SESSION["user_id"];
$report_id = (int)($_GET["id"] ?? 0);

if ($report_id <= 0) {
    die("Invalid report.");
}

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";

// Get only this user's active report
$stmt = $conn->prepare(
    "SELECT id, title, description, category, location, item_date
     FROM items
     WHERE id = ? AND user_id = ? AND status = 'active'"
);

$stmt->bind_param("ii", $report_id, $user_id);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$report) {
    die("Report not found, or it is no longer available for editing.");
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        die("Invalid request. Please refresh the page and try again.");
    }

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $item_date = $_POST["item_date"] ?? "";

    $dateObject = DateTime::createFromFormat("!Y-m-d", $item_date);
    $validDate = $dateObject && $dateObject->format("Y-m-d") === $item_date;

    if (
        $title === "" ||
        $description === "" ||
        $category === "" ||
        $location === "" ||
        !$validDate
    ) {
        $message = "Please complete all fields with a valid date.";
    } elseif (
        strlen($title) > 150 ||
        strlen($category) > 100 ||
        strlen($location) > 200
    ) {
        $message = "Some fields exceed their allowed length.";
    } else {

        $stmt = $conn->prepare(
            "UPDATE items
             SET title = ?, description = ?, category = ?,
                 location = ?, item_date = ?
             WHERE id = ? AND user_id = ? AND status = 'active'"
        );

        $stmt->bind_param(
            "sssssii",
            $title,
            $description,
            $category,
            $location,
            $item_date,
            $report_id,
            $user_id
        );

        $stmt->execute();

        if ($stmt->affected_rows >= 0) {
            $stmt->close();
            header("Location: my-reports.php");
            exit();
        }

        $message = "Could not update your report. Please try again.";
        $stmt->close();
    }

    // Keep submitted values visible if validation fails
    $report["title"] = $title;
    $report["description"] = $description;
    $report["category"] = $category;
    $report["location"] = $location;
    $report["item_date"] = $item_date;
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
    <title>Edit Report | Community Lost & Found</title>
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

                <details class="sn-dd">
                    <summary>
                        Report
                        <svg class="sn-chevron" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 3.5L5 7l3.5-3.5"/></svg>
                    </summary>
                    <div class="sn-panel">
                        <a href="report-lost.php">Report Lost Item</a>
                        <a href="report-found.php">Report Found Item</a>
                    </div>
                </details>

                <details class="sn-dd is-active">
                    <summary>
                        My Profile
                        <svg class="sn-chevron" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 3.5L5 7l3.5-3.5"/></svg>
                    </summary>
                    <div class="sn-panel">
                        <a href="my-information.php">My Information</a>
                        <a href="my-reports.php" class="is-active">My Reports</a>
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
            <span class="eyebrow">Edit report</span>
            <h1 class="title">Edit your report.</h1>
            <p class="lead">Update the details of your reported item.</p>
        </div>
    </section>


    <!-- FORM -->
    <section class="section section-gray">
        <div class="container container-narrow">

            <div class="form-card">

                <?php if ($message !== ""): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="form">

                    <input type="hidden" name="csrf_token"
                           value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                    <div class="field">
                        <label for="title">Item title</label>
                        <input type="text" id="title" name="title" maxlength="150"
                               value="<?php echo htmlspecialchars($report["title"]); ?>" required>
                    </div>

                    <div class="field">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="5" required><?php
                            echo htmlspecialchars($report["description"]);
                        ?></textarea>
                    </div>

                    <div class="field">
                        <label for="category">Category</label>
                        <input type="text" id="category" name="category" maxlength="100"
                               value="<?php echo htmlspecialchars($report["category"]); ?>" required>
                    </div>

                    <div class="field">
                        <label for="location">Location</label>
                        <input type="text" id="location" name="location" maxlength="200"
                               value="<?php echo htmlspecialchars($report["location"]); ?>" required>
                    </div>

                    <div class="field">
                        <label for="item_date">Item date</label>
                        <input type="date" id="item_date" name="item_date"
                               value="<?php echo htmlspecialchars($report["item_date"]); ?>" required>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary btn-lg">
                            Save changes
                        </button>

                        <a href="my-reports.php" class="btn btn-ghost btn-lg">
                            Cancel
                        </a>
                    </div>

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
</script>

</body>
</html>