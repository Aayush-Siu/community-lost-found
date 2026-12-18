<?php
require_once "config/admin-auth.php";
require_once "config/db.php";

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Get dashboard statistics
$statsQuery = "
    SELECT
        (SELECT COUNT(*) FROM items) AS total_reports,
        (SELECT COUNT(*) FROM claims WHERE status = 'pending') AS pending_claims,
        (SELECT COUNT(*) FROM items WHERE moderation_status = 'hidden') AS hidden_reports,
        (SELECT COUNT(*) FROM items WHERE status = 'returned') AS returned_items
";

$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Get all submitted claims
$sql = "
    SELECT
        claims.id AS claim_id,
        claims.proof_description,
        claims.status AS claim_status,
        claims.created_at,
        items.title AS item_title,
        items.description AS item_description,
        items.private_details,
        items.category,
        items.location,
        users.full_name AS claimant_name,
        users.email AS claimant_email
    FROM claims
    INNER JOIN items ON claims.item_id = items.id
    INNER JOIN users ON claims.claimant_id = users.id
    ORDER BY claims.created_at DESC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Control Center | Community Lost & Found</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<!-- ADMIN NAVIGATION BAR -->
<header class="sn" id="siteNav">
    <div class="sn-inner">

        <a href="admin-dashboard.php" class="sn-brand" aria-label="Admin dashboard">
            <span class="sn-logo">
                <img src="images/Logo.png" alt="Community Lost &amp; Found">
            </span>
        </a>

        <button class="sn-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" id="snToggle">
            <svg class="sn-bars" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><path d="M4 8h16M4 16h16"/></svg>
            <svg class="sn-x" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>

        <nav class="sn-menu" aria-label="Admin navigation">

            <span class="sn-badge">ADMIN</span>

            <a href="admin-dashboard.php" class="sn-link is-active">Dashboard</a>
            <a href="admin-reports.php" class="sn-link">Manage Reports</a>
            <a href="index.php" class="sn-link">View Website</a>

            <div class="sn-actions">
                <a href="logout.php" class="sn-btn sn-btn-ghost">Logout</a>
            </div>

        </nav>
    </div>
</header>


<main>

    <!-- PAGE HEADING -->
    <section class="page-head">
        <div class="container">
            <span class="eyebrow">Administration</span>
            <h1 class="title">Admin control center.</h1>
            <p class="lead">
                Monitor community activity, review ownership claims,
                and keep the platform safe.
            </p>
        </div>
    </section>


    <!-- STATISTICS -->
    <section class="section section-gray">
        <div class="container">

            <div class="bento">

                <div class="bento-card">
                    <span class="bento-icon">📦</span>
                    <h3><?php echo (int)$stats["total_reports"]; ?></h3>
                    <p>Total reports</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">⏳</span>
                    <h3><?php echo (int)$stats["pending_claims"]; ?></h3>
                    <p>Pending claims</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">🚫</span>
                    <h3><?php echo (int)$stats["hidden_reports"]; ?></h3>
                    <p>Hidden reports</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">🤝</span>
                    <h3><?php echo (int)$stats["returned_items"]; ?></h3>
                    <p>Returned items</p>
                </div>

            </div>

        </div>
    </section>


    <!-- SUBMITTED CLAIMS -->
    <section class="section">
        <div class="container">

            <div class="section-head section-head-row">
                <div>
                    <span class="eyebrow">Ownership verification</span>
                    <h2 class="title">Submitted claims.</h2>
                    <p class="lead">Review claimant information and verify item ownership.</p>
                </div>

                <a href="admin-reports.php" class="btn btn-ghost">Manage all reports →</a>
            </div>

            <div class="admin-claims">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($claim = $result->fetch_assoc()): ?>

                        <?php
                        $status = $claim["claim_status"];
                        $statusClass = in_array($status, ["pending", "approved", "rejected"], true)
                            ? "badge-" . $status
                            : "badge-neutral";
                        ?>

                        <article class="admin-claim-card">

                            <div class="claim-head">
                                <div>
                                    <small class="claim-label">Item being claimed</small>
                                    <h3><?php echo htmlspecialchars($claim["item_title"]); ?></h3>
                                </div>

                                <span class="badge <?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars(ucfirst($status)); ?>
                                </span>
                            </div>

                            <dl class="item-details">
                                <div>
                                    <dt>Claimant</dt>
                                    <dd><?php echo htmlspecialchars($claim["claimant_name"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Email</dt>
                                    <dd><?php echo htmlspecialchars($claim["claimant_email"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Category</dt>
                                    <dd><?php echo htmlspecialchars($claim["category"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Location</dt>
                                    <dd><?php echo htmlspecialchars($claim["location"]); ?></dd>
                                </div>
                            </dl>

                            <div class="claim-box claim-box-proof">
                                <h4>Claimant's ownership proof</h4>
                                <p><?php echo nl2br(htmlspecialchars($claim["proof_description"])); ?></p>
                            </div>

                            <div class="claim-box">
                                <h4>Public item description</h4>
                                <p><?php echo nl2br(htmlspecialchars($claim["item_description"])); ?></p>
                            </div>

                            <div class="claim-box claim-box-private">
                                <h4>🔒 Private ownership verification details</h4>
                                <p>
                                    <?php echo nl2br(htmlspecialchars(
                                        $claim["private_details"] ?? "Not provided"
                                    )); ?>
                                </p>
                                <small>
                                    Confidential information. Only administrators should access these details.
                                </small>
                            </div>

                            <p class="claim-submitted">
                                Submitted: <?php echo htmlspecialchars($claim["created_at"]); ?>
                            </p>

                            <?php if ($claim["claim_status"] === "pending"): ?>

                                <form method="POST" action="admin-claim-action.php" class="claim-actions">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="claim_id"
                                        value="<?php echo (int)$claim["claim_id"]; ?>"
                                    >

                                    <button type="submit" name="action" value="approve"
                                            class="btn btn-success">
                                        ✓ Approve claim
                                    </button>

                                    <button type="submit" name="action" value="reject"
                                            class="btn btn-danger">
                                        ✕ Reject claim
                                    </button>

                                </form>

                            <?php else: ?>

                                <p class="claim-reviewed">
                                    This claim has already been reviewed.
                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-state">
                        <span>📋</span>
                        <h3>No claims yet</h3>
                        <p>New ownership claims submitted by users will appear here.</p>
                    </div>

                <?php endif; ?>

            </div>

        </div>
    </section>

</main>


<!-- FOOTER -->
<footer class="site-footer">
    <div class="container">
        <p class="copyright">Community Lost &amp; Found — Administration Panel</p>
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

        document.addEventListener("click", function (e) {
            if (!nav.contains(e.target)) {
                nav.classList.remove("is-open");
                toggle.setAttribute("aria-expanded", "false");
            }
        });
    })();
</script>

</body>
</html>