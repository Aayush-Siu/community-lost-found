<?php

session_start();

require_once "config/db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    if ($email == "" || $password == "") {

        $message = "Please enter your email and password.";

    } else {

        // Find user using email
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password, role
             FROM users
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows == 1) {

            $user = $result->fetch_assoc();

            // Verify password against stored hash
            if (password_verify($password, $user["password"])) {

                // Save user information in session
                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["role"] = $user["role"];

                // Redirect to homepage
                header("Location: index.php");
                exit();

            } else {

                $message = "Invalid email or password.";

            }

        } else {

            $message = "Invalid email or password.";

        }

        $stmt->close();
    }
}

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Community Lost & Found</title>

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


<main class="auth-page">

    <div class="auth-card">

        <div class="auth-heading">
            <span class="eyebrow">Welcome back</span>
            <h1>Login to your account</h1>
            <p>Access your Community Lost &amp; Found account.</p>
        </div>

        <?php if ($message != ""): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="form">

            <div class="field">
                <label for="email">Email address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email"
                    required
                >
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >
                <div style="text-align: right;">
                    <a href="forgot-password.php" id="forgotLink"
                       style="font-size: 14px; font-weight: 600; color: var(--emerald);">
                        Forgot password?
                    </a>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">
                Login
            </button>

        </form>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

    </div>

</main>


<!-- FOOTER -->
<footer class="site-footer">
    <div class="container">
        <p class="copyright">Â© 2026 Community Lost &amp; Found. All rights reserved.</p>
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

    // "Forgot password?" carries the typed email to the next page
    (function () {
        var link = document.getElementById("forgotLink");
        var email = document.getElementById("email");
        if (!link || !email) return;

        link.addEventListener("click", function (e) {
            var value = email.value.trim();

            // Nothing typed: just open the page normally
            if (value === "") return;

            e.preventDefault();

            var form = document.createElement("form");
            form.method = "POST";
            form.action = "forgot-password.php";

            var action = document.createElement("input");
            action.type = "hidden";
            action.name = "action";
            action.value = "prefill";

            var mail = document.createElement("input");
            mail.type = "hidden";
            mail.name = "email";
            mail.value = value;

            form.appendChild(action);
            form.appendChild(mail);
            document.body.appendChild(form);
            form.submit();
        });
    })();
</script>

</body>
</html>
