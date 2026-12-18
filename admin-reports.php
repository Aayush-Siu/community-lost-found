<?php
require_once "config/admin-auth.php";
require_once "config/db.php";

// Generate CSRF token (used by the Hide / Restore buttons)
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$sql = "
    SELECT
        items.id,
        items.title,
        items.description,
        items.category,
        items.item_type,
        items.location,
        items.status,
        items.moderation_status,
        items.created_at,
        items.image,
        users.full_name
    FROM items
    INNER JOIN users ON items.user_id = users.id
    ORDER BY items.created_at DESC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reports | Admin</title>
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

            <a href="admin-dashboard.php" class="sn-link">Dashboard</a>
            <a href="admin-reports.php" class="sn-link is-active">Manage Reports</a>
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
            <span class="eyebrow">Moderation</span>
            <h1 class="title">Manage community reports.</h1>
            <p class="lead">Review reports and hide suspicious or inappropriate submissions.</p>
        </div>
    </section>


    <!-- REPORTS LIST -->
    <section class="section section-gray">
        <div class="container">

            <div class="card-grid">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($item = $result->fetch_assoc()): ?>

                        <article class="item-card">

                            <?php if (!empty($item["image"])): ?>

                                <!-- Photo of the item -->
                                <div class="item-photo">
                                    <img src="uploads/<?php echo htmlspecialchars(basename($item["image"])); ?>"
                                         alt="<?php echo htmlspecialchars($item["title"]); ?>"
                                         loading="lazy">

                                    <?php if ($item["moderation_status"] === "visible"): ?>
                                        <span class="badge badge-approved">Visible</span>
                                    <?php else: ?>
                                        <span class="badge badge-rejected">Hidden</span>
                                    <?php endif; ?>
                                </div>

                            <?php else: ?>

                                <!-- No photo: show the emoji -->
                                <div class="item-card-top">
                                    <span class="item-emoji">
                                        <?php echo ($item["item_type"] === "lost") ? "🔍" : "🫡"; ?>
                                    </span>

                                    <?php if ($item["moderation_status"] === "visible"): ?>
                                        <span class="badge badge-approved">Visible</span>
                                    <?php else: ?>
                                        <span class="badge badge-rejected">Hidden</span>
                                    <?php endif; ?>
                                </div>

                            <?php endif; ?>

                            <h3><?php echo htmlspecialchars($item["title"]); ?></h3>

                            <p class="item-desc">
                                <?php echo nl2br(htmlspecialchars($item["description"])); ?>
                            </p>

                            <dl class="item-details">
                                <div>
                                    <dt>Reported by</dt>
                                    <dd><?php echo htmlspecialchars($item["full_name"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Type</dt>
                                    <dd><?php echo htmlspecialchars(ucfirst($item["item_type"])); ?></dd>
                                </div>
                                <div>
                                    <dt>Category</dt>
                                    <dd><?php echo htmlspecialchars($item["category"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Location</dt>
                                    <dd><?php echo htmlspecialchars($item["location"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Item status</dt>
                                    <dd><?php echo htmlspecialchars(ucfirst($item["status"])); ?></dd>
                                </div>
                                <div>
                                    <dt>Moderation</dt>
                                    <dd><?php echo htmlspecialchars(ucfirst($item["moderation_status"])); ?></dd>
                                </div>
                            </dl>

                            <form method="POST" action="admin-moderation-action.php" class="report-actions">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                                <input type="hidden" name="item_id"
                                       value="<?php echo (int)$item["id"]; ?>">

                                <?php if ($item["moderation_status"] === "visible"): ?>

                                    <button type="submit" name="action" value="hide"
                                            class="btn btn-danger">
                                        Hide report
                                    </button>

                                <?php else: ?>

                                    <button type="submit" name="action" value="restore"
                                            class="btn btn-success">
                                        Restore report
                                    </button>

                                <?php endif; ?>

                            </form>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-state">
                        <span>📋</span>
                        <h3>No reports yet</h3>
                        <p>No reports have been submitted.</p>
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