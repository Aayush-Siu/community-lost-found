<?php
require_once "config/auth.php";
require_once "config/db.php";


$search = "";
$category = "";

if (isset($_GET["search"])) {
    $search = trim($_GET["search"]);
}

if (isset($_GET["category"])) {
    $category = trim($_GET["category"]);
}

$sql = "SELECT id, user_id, title, description, category, location,
               item_date, status, image
        FROM items
        WHERE item_type = 'found'
        AND moderation_status = 'visible'";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= " AND (title LIKE ? OR description LIKE ? OR location LIKE ?)";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= "sss";
}

if ($category !== "") {
    $sql .= " AND category = ?";

    $params[] = $category;
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Used for the navbar and the category dropdown
$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");

$categories = ["Electronics", "Wallet", "ID Card", "Books", "Clothing", "Other"];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Found Items | Community Lost & Found</title>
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
            <span class="eyebrow">Found items</span>
            <h1 class="title">Reported found items.</h1>
            <p class="lead">Browse items that community members have found.</p>
        </div>
    </section>


    <!-- FILTERS AND RESULTS -->
    <section class="section section-gray">
        <div class="container">

            <form method="GET" action="found-items.php" class="filter-bar">

                <input
                    type="text"
                    name="search"
                    placeholder="Search by item name, keyword or location..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>"
                            <?php echo ($category === $cat) ? "selected" : ""; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-primary">Search</button>

                <a href="found-items.php" class="btn btn-ghost">Clear filters</a>

            </form>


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
                                    <span class="badge badge-found">Found</span>
                                </div>

                            <?php else: ?>

                                <!-- No photo: show the emoji -->
                                <div class="item-card-top">
                                    <span class="item-emoji">🫡</span>
                                    <span class="badge badge-found">Found</span>
                                </div>

                            <?php endif; ?>

                            <h3><?php echo htmlspecialchars($item["title"]); ?></h3>

                            <p class="item-desc">
                                <?php echo htmlspecialchars($item["description"]); ?>
                            </p>

                            <dl class="item-details">
                                <div>
                                    <dt>Category</dt>
                                    <dd><?php echo htmlspecialchars($item["category"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Found at</dt>
                                    <dd><?php echo htmlspecialchars($item["location"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Date found</dt>
                                    <dd><?php echo htmlspecialchars($item["item_date"]); ?></dd>
                                </div>
                                <div>
                                    <dt>Status</dt>
                                    <dd><?php echo htmlspecialchars(ucfirst($item["status"])); ?></dd>
                                </div>
                            </dl>

                            <?php if (
                                (int)$item["user_id"] !== (int)$_SESSION["user_id"]
                                && $item["status"] === "active"
                            ): ?>

                                <a href="claim-item.php?id=<?php echo (int)$item["id"]; ?>"
                                   class="btn btn-primary btn-block">
                                    Claim this item
                                </a>

                            <?php elseif ((int)$item["user_id"] === (int)$_SESSION["user_id"]): ?>

                                <p class="item-note">You reported this item.</p>

                            <?php else: ?>

                                <p class="item-note">This item is no longer available.</p>

                            <?php endif; ?>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="empty-note">No found items have been reported yet.</p>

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