<?php
require_once "config/auth.php";
require_once "config/db.php";

$error = "";
$success = "";

// Get item ID from URL
$item_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($item_id <= 0) {
    die("Invalid item selected.");
}

// Fetch the found item
$stmt = $conn->prepare(
    "SELECT id, user_id, title, category, location, status, image
     FROM items
     WHERE id = ? AND item_type = 'found'"
);

$stmt->bind_param("i", $item_id);
$stmt->execute();
$result = $stmt->get_result();
$item = $result->fetch_assoc();
$stmt->close();

if (!$item) {
    die("Found item not found.");
}

// Prevent users from claiming their own item
if ($item["user_id"] == $_SESSION["user_id"]) {
    die("You cannot claim an item that you reported yourself.");
}

// Only active items can be claimed
if ($item["status"] !== "active") {
    die("This item is no longer available for claiming.");
}

// Process claim form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $proof = trim($_POST["proof_description"] ?? "");

    if (strlen($proof) < 20) {
        $error = "Please provide at least 20 characters of ownership proof.";
    } else {

        // Prevent duplicate pending claims
        $check = $conn->prepare(
            "SELECT id FROM claims
             WHERE item_id = ?
             AND claimant_id = ?
             AND status = 'pending'"
        );

        $check->bind_param(
            "ii",
            $item_id,
            $_SESSION["user_id"]
        );

        $check->execute();
        $existingClaim = $check->get_result();

        if ($existingClaim->num_rows > 0) {
            $error = "You already have a pending claim for this item.";
        } else {

            // Save the claim
            $insert = $conn->prepare(
                "INSERT INTO claims
                 (item_id, claimant_id, proof_description)
                 VALUES (?, ?, ?)"
            );

            $insert->bind_param(
                "iis",
                $item_id,
                $_SESSION["user_id"],
                $proof
            );

            if ($insert->execute()) {
                $success = "Your claim has been submitted successfully! An administrator will review your proof.";
            } else {
                $error = "Something went wrong. Please try again.";
            }

            $insert->close();
        }

        $check->close();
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
    <title>Claim Item | Community Lost & Found</title>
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
            <a href="found-items.php" class="sn-link is-active">Found Items</a>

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
            <span class="eyebrow">Ownership claim</span>
            <h1 class="title">Claim this item.</h1>
            <p class="lead">Prove that this item belongs to you.</p>
        </div>
    </section>


    <!-- CLAIM FORM -->
    <section class="section section-gray">
        <div class="container container-narrow">

            <div class="form-card">

                <!-- Item summary -->
                <div class="claim-summary">

                    <?php if (!empty($item["image"])): ?>
                        <div class="claim-photo">
                            <img src="uploads/<?php echo htmlspecialchars(basename($item["image"])); ?>"
                                 alt="<?php echo htmlspecialchars($item["title"]); ?>">
                        </div>
                    <?php endif; ?>

                    <span class="badge badge-found">Found</span>
                    <h3><?php echo htmlspecialchars($item["title"]); ?></h3>

                    <dl class="item-details">
                        <div>
                            <dt>Category</dt>
                            <dd><?php echo htmlspecialchars($item["category"]); ?></dd>
                        </div>
                        <div>
                            <dt>Location</dt>
                            <dd><?php echo htmlspecialchars($item["location"]); ?></dd>
                        </div>
                    </dl>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>

                    <div class="alert alert-success">
                        <?php echo htmlspecialchars($success); ?>
                    </div>

                    <div class="form-actions">
                        <a href="found-items.php" class="btn btn-primary">Back to found items</a>
                        <a href="my-claims.php" class="btn btn-ghost">View my claims</a>
                    </div>

                <?php else: ?>

                    <p class="form-intro">
                        To prove that this item belongs to you, describe some unique
                        details that only its rightful owner would know.
                    </p>

                    <form method="POST" class="form">

                        <div class="field">
                            <label for="proof_description">Ownership proof</label>
                            <textarea
                                id="proof_description"
                                name="proof_description"
                                rows="6"
                                placeholder="Describe unique details about your item..."
                                required
                            ></textarea>
                            <p class="form-hint">Write at least 20 characters.</p>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block btn-lg">
                            Submit claim
                        </button>

                    </form>

                <?php endif; ?>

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