<?php
require_once "config/auth.php";
require_once "config/db.php";

// Get claims submitted by the currently logged-in user
$user_id = $_SESSION["user_id"];

$sql = "
    SELECT
        claims.id,
        claims.proof_description,
        claims.status,
        claims.admin_remarks,
        claims.created_at,
        items.title AS item_title,
        items.category,
        items.location
    FROM claims
    INNER JOIN items ON claims.item_id = items.id
    WHERE claims.claimant_id = ?
    ORDER BY claims.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Used for the navbar
$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Claims | Community Lost & Found</title>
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
                        <a href="my-reports.php">My Reports</a>
                        <a href="my-claims.php" class="is-active">My Claims</a>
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
            <span class="eyebrow">My claims</span>
            <h1 class="title">Your claims.</h1>
            <p class="lead">Track the status of your ownership claims.</p>
        </div>
    </section>


    <!-- CLAIMS LIST -->
    <section class="section section-gray">
        <div class="container">

            <div class="card-grid">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($claim = $result->fetch_assoc()): ?>

                        <?php
                        $status = $claim["status"];
                        $statusClass = in_array($status, ["pending", "approved", "rejected"], true)
                            ? "badge-" . $status
                            : "badge-neutral";
                        ?>

                        <article class="item-card">

                            <div class="item-card-top">
                                <span class="item-emoji">📝</span>
                                <span class="badge <?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars(ucfirst($status)); ?>
                                </span>
                            </div>

                            <h3><?php echo htmlspecialchars($claim["item_title"]); ?></h3>

                            <dl class="item-details">
                                <div>
                                    <dt>Category</dt>
                                    <dd><?php echo htmlspecialchars($claim["category"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Location</dt>
                                    <dd><?php echo htmlspecialchars($claim["location"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Submitted</dt>
                                    <dd><?php echo htmlspecialchars($claim["created_at"]); ?></dd>
                                </div>
                            </dl>

                            <div class="claim-proof">
                                <strong>Your ownership proof</strong>
                                <p><?php echo nl2br(htmlspecialchars($claim["proof_description"])); ?></p>
                            </div>

                            <?php if (!empty($claim["admin_remarks"])): ?>
                                <div class="claim-remarks">
                                    <strong>Admin remarks</strong>
                                    <p><?php echo htmlspecialchars($claim["admin_remarks"]); ?></p>
                                </div>
                            <?php endif; ?>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <article class="item-card">
                        <h3>No claims yet</h3>
                        <p class="item-desc">You haven't submitted any ownership claims.</p>

                        <div class="report-actions">
                            <a href="found-items.php" class="btn btn-primary">Browse found items</a>
                        </div>
                    </article>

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

<?php
$stmt->close();
?>