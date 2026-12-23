<?php
session_start();

require_once "config/db.php";

$statsQuery = "
    SELECT
        (SELECT COUNT(*) FROM users WHERE role = 'user') AS total_users,
        (SELECT COUNT(*) FROM items WHERE item_type = 'lost') AS total_lost,
        (SELECT COUNT(*) FROM items WHERE item_type = 'found') AS total_found,
        (SELECT COUNT(*) FROM items WHERE status = 'returned') AS total_returned
";

$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Get the latest 3 real community reports
$recentQuery = "
    SELECT id, title, category, location, item_type, status, created_at, image
    FROM items
    WHERE moderation_status = 'visible'
    ORDER BY created_at DESC
    LIMIT 3
";
$recentResult = $conn->query($recentQuery);

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Community Lost & Found Platform</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body class="hero-page">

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

            <a href="index.php" class="sn-link is-active">Home</a>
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

    <!-- HERO SECTION -->
    <section class="hero">
        <div class="hero-overlay" aria-hidden="true"></div>
        <div class="container hero-inner">

            <p class="hero-kicker">A community that looks out for each other</p>

            <h1 class="hero-title">
                <span class="hero-title-line">Lost something?</span>
                <span class="hero-title-line hero-title-line-soft">Found something?</span>
            </h1>

            <p class="hero-subtitle">
                Every lost item has a story. Let's bring your belongings
                back home with the power of community.
            </p>

            <div class="hero-actions">
                <a href="report-lost.php" class="btn btn-primary btn-lg">Report a lost item</a>
                <a href="report-found.php" class="btn btn-outline-light btn-lg">Report a found item</a>
            </div>

            <div class="hero-cards" aria-label="Examples of community reports">
                <div class="hero-float-card">
                    <span class="hero-float-icon">🎒</span>
                    <div class="hero-float-body">
                        <strong>Lost backpack</strong>
                        <small>Looking for its owner</small>
                    </div>
                </div>

                <div class="hero-float-card">
                    <span class="hero-float-icon">💳</span>
                    <div class="hero-float-body">
                        <strong>Found wallet</strong>
                        <small>Ready to be returned</small>
                    </div>
                </div>
            </div>

        </div>
    </section>


    <!-- STATISTICS SECTION -->
    <section class="section section-gray">
        <div class="container">

            <div class="section-head">
                <span class="eyebrow">Our impact</span>
                <h2 class="title">A community that gives back.</h2>
            </div>

            <div class="bento">

                <div class="bento-card">
                    <span class="bento-icon">📦</span>
                    <h3><?= (int)$stats["total_lost"] ?></h3>
                    <p>Items Lost</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">🔎</span>
                    <h3><?= (int)$stats["total_found"] ?></h3>
                    <p>Items Found</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">🤝</span>
                    <h3><?= (int)$stats["total_returned"] ?></h3>
                    <p>Items Reunited</p>
                </div>

                <div class="bento-card">
                    <span class="bento-icon">👥</span>
                    <h3><?= (int)$stats["total_users"] ?></h3>
                    <p>Community Members</p>
                </div>

            </div>

        </div>
    </section>


    <!-- SEARCH SECTION -->
    <section class="section">
        <div class="container container-narrow">

            <div class="section-head section-head-center">
                <span class="eyebrow">Quick search</span>
                <h2 class="title">Find lost &amp; found items in your community.</h2>
                <p class="lead">Helping people reunite with their belongings.</p>
            </div>

            <form action="search.php" method="GET" class="search-bar">

                <input
                    type="text"
                    name="search"
                    placeholder="Search for lost and found items..."
                >

                <button type="submit" class="btn btn-primary">Search</button>

            </form>

        </div>
    </section>


    <!-- RECENT ITEMS SECTION -->
    <section class="section section-gray">
        <div class="container">

            <div class="section-head">
                <span class="eyebrow">Community updates</span>
                <h2 class="title">Recently reported items.</h2>
                <p class="lead">Take a look at the latest lost and found reports.</p>
            </div>

            <div class="card-grid">

                <?php if ($recentResult && $recentResult->num_rows > 0): ?>

                    <?php while ($item = $recentResult->fetch_assoc()): ?>

                        <?php
                        $isLost = ($item["item_type"] === "lost");
                        $badgeClass = $isLost ? "badge-lost" : "badge-found";
                        $badgeText = $isLost ? "Lost" : "Found";
                        ?>

                        <article class="item-card">

                            <?php if (!empty($item["image"])): ?>

                                <!-- Photo of the item -->
                                <div class="item-photo">
                                    <img src="uploads/<?php echo htmlspecialchars(basename($item["image"])); ?>"
                                         alt="<?php echo htmlspecialchars($item["title"]); ?>"
                                         loading="lazy">
                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                                </div>

                            <?php else: ?>

                                <!-- No photo: show the emoji -->
                                <div class="item-card-top">
                                    <span class="item-emoji">
                                        <?php echo $isLost ? "🔍" : "🫡"; ?>
                                    </span>
                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                                </div>

                            <?php endif; ?>

                            <h3><?php echo htmlspecialchars($item["title"]); ?></h3>

                            <p class="item-meta">
                                📍 <?php echo htmlspecialchars($item["location"]); ?>
                            </p>

                            <p class="item-meta">
                                Category: <?php echo htmlspecialchars($item["category"]); ?>
                            </p>

                            <p class="item-meta">
                                Status: <?php echo htmlspecialchars(ucfirst($item["status"])); ?>
                            </p>

                            <a class="text-link" href="<?php echo $isLost ? "lost-items.php" : "found-items.php"; ?>">
                                View items →
                            </a>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="empty-note">
                        No community updates yet. Be the first to report a lost or found item!
                    </p>

                <?php endif; ?>

            </div>

        </div>
    </section>


    <!-- CALL TO ACTION -->
    <section class="section">
        <div class="container">

            <div class="cta-card">
                <h2>Have you found something?</h2>

                <p>
                    Your small action could make someone's day.
                    Report a found item and help return it to its owner.
                </p>

                <a href="report-found.php" class="btn btn-light btn-lg">Report a found item →</a>
            </div>

        </div>
    </section>

</main>


<!-- FOOTER -->
<footer class="site-footer">
    <div class="container">
        <strong>Community Lost &amp; Found</strong>
        <p>Bringing lost belongings back to their owners.</p>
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