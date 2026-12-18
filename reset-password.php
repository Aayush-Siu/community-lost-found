<?php

session_start();

require_once "config/db.php";

$message = "";
$messageType = "";
$success = false;

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");

// Security token for the form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// The secret token from the email link (or from the form after it is sent)
$token = $_GET["token"] ?? ($_POST["token"] ?? "");
$resetRow = null;

// A real token is exactly 64 letters/numbers
if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {

    $tokenHash = hash("sha256", $token);

    // The link must exist, be unused and not expired
    $stmt = $conn->prepare(
        "SELECT id, user_id
         FROM password_resets
         WHERE token_hash = ?
         AND used = 0
         AND expires_at > NOW()
         LIMIT 1"
    );
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $resetRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$validLink = ($resetRow !== null);

if ($validLink && $_SERVER["REQUEST_METHOD"] === "POST") {

    $csrf = $_POST["csrf_token"] ?? "";
    $password = $_POST["password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrf)) {

        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $messageType = "error";

    } elseif ($password !== $confirm) {

        $message = "Passwords do not match.";
        $messageType = "error";

    } else {

        try {

            $conn->begin_transaction();

            // Use up this link (it can only be used once)
            $use = $conn->prepare(
                "UPDATE password_resets
                 SET used = 1
                 WHERE id = ? AND used = 0 AND expires_at > NOW()"
            );
            $use->bind_param("i", $resetRow["id"]);
            $use->execute();
            $usedNow = ($use->affected_rows === 1);
            $use->close();

            if (!$usedNow) {

                $conn->rollback();

                $validLink = false;

            } else {

                // Save the new password (scrambled)
                $newHash = password_hash($password, PASSWORD_DEFAULT);

                $update = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $update->bind_param("si", $newHash, $resetRow["user_id"]);
                $update->execute();
                $update->close();

                // Cancel any other reset links for this user
                $cancel = $conn->prepare(
                    "UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0"
                );
                $cancel->bind_param("i", $resetRow["user_id"]);
                $cancel->execute();
                $cancel->close();

                $conn->commit();

                $success = true;
            }

        } catch (Throwable $e) {

            $conn->rollback();

            $message = "Something went wrong. Please try again.";
            $messageType = "error";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password | Community Lost & Found</title>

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

        <?php if ($success): ?>

            <!-- PASSWORD CHANGED -->
            <div class="auth-heading">
                <span class="eyebrow">All done</span>
                <h1>Password changed!</h1>
                <p>Your password has been updated. You can now log in with your new password.</p>
            </div>

            <a href="login.php" class="btn btn-primary btn-block btn-lg">Go to login</a>

        <?php elseif (!$validLink): ?>

            <!-- BAD, USED OR EXPIRED LINK -->
            <div class="auth-heading">
                <span class="eyebrow">Link problem</span>
                <h1>This link is not valid</h1>
                <p>The link may have expired (links work for 1 hour) or may already have been used.</p>
            </div>

            <a href="forgot-password.php" class="btn btn-primary btn-block btn-lg">Get a new link</a>

        <?php else: ?>

            <!-- CHOOSE A NEW PASSWORD -->
            <div class="auth-heading">
                <span class="eyebrow">Account recovery</span>
                <h1>Choose a new password</h1>
                <p>Your new password must have at least 8 characters.</p>
            </div>

            <?php if ($message != ""): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="reset-password.php" class="form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="token"
                       value="<?php echo htmlspecialchars($token); ?>">

                <div class="field">
                    <label for="password">New password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="At least 8 characters"
                        minlength="8"
                        required
                        autofocus
                    >
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm new password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Enter the password again"
                        minlength="8"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Save new password
                </button>

            </form>

        <?php endif; ?>

    </div>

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