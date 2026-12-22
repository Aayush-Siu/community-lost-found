<?php

session_start();

require_once "config/db.php";
require_once "config/mail.php";

$message = "";
$messageType = "";
$done = false;

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");

// Security token for the forms on this page
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Shows an email like pâ€¢â€¢â€¢â€¢@gmail.com
function maskEmail(string $email): string
{
    $parts = explode("@", $email, 2);
    $name = $parts[0];
    $domain = $parts[1] ?? "";

    $first = mb_substr($name, 0, 1);
    $dots = str_repeat("â€¢", max(2, min(6, mb_strlen($name) - 1)));

    return $first . $dots . "@" . $domain;
}

/**
 * Creates a reset link and emails it.
 * Returns "sent", "failed" or "too_soon".
 * (If the account does not exist it also returns "sent", so strangers learn nothing.)
 */
function sendResetLink(mysqli $conn, string $email): string
{
    $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return "sent";
    }

    // Only one reset request every 5 minutes per account
    $recent = $conn->prepare(
        "SELECT id FROM password_resets
         WHERE user_id = ?
         AND created_at > (NOW() - INTERVAL 5 MINUTE)
         LIMIT 1"
    );
    $recent->bind_param("i", $user["id"]);
    $recent->execute();
    $tooSoon = $recent->get_result()->num_rows > 0;
    $recent->close();

    if ($tooSoon) {
        return "too_soon";
    }

    // Secret token: only its hash is saved in the database
    $resetToken = bin2hex(random_bytes(32));
    $tokenHash = hash("sha256", $resetToken);

    // Cancel older unused links for this user
    $cancel = $conn->prepare(
        "UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0"
    );
    $cancel->bind_param("i", $user["id"]);
    $cancel->execute();
    $cancel->close();

    // Save the new token (valid for 1 hour)
    $insert = $conn->prepare(
        "INSERT INTO password_resets (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    );
    $insert->bind_param("is", $user["id"], $tokenHash);
    $insert->execute();
    $insert->close();

    // Build the reset link
    $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
    $host = $_SERVER["HTTP_HOST"] ?? "localhost:8000";

    if (!preg_match('/^[A-Za-z0-9.\-]+(:[0-9]+)?$/', $host)) {
        $host = "localhost:8000";
    }

    $folder = rtrim(dirname($_SERVER["SCRIPT_NAME"]), "/\\");
    $link = $scheme . "://" . $host . $folder . "/reset-password.php?token=" . $resetToken;

    $html =
        '<div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; color: #163A2E;">' .
        '<h2>Reset your password</h2>' .
        '<p>Hi ' . htmlspecialchars($user["full_name"]) . ',</p>' .
        '<p>We received a request to reset your Community Lost &amp; Found password. ' .
        'Click the button below to choose a new one. The link works for 1 hour and can be used only once.</p>' .
        '<p style="margin: 28px 0;"><a href="' . $link . '" style="background: #0F5C45; color: #ffffff; padding: 14px 28px; border-radius: 9999px; text-decoration: none; font-weight: bold;">Reset password</a></p>' .
        '<p>If the button does not work, copy this link into your browser:<br>' . $link . '</p>' .
        '<p style="color: #5F6F67; font-size: 13px;">If you did not ask for this, you can ignore this email. Your password will not change.</p>' .
        '</div>';

    [$sent, $reason] = sendMail(
        $email,
        $user["full_name"],
        "Reset your Community Lost & Found password",
        $html
    );

    return $sent ? "sent" : "failed";
}

// ---------- Which email will receive the link? ----------
$targetEmail = "";

if ($isLoggedIn) {

    // Logged-in users: use the email of their own account
    $own = $conn->prepare("SELECT email FROM users WHERE id = ?");
    $own->bind_param("i", $_SESSION["user_id"]);
    $own->execute();
    $ownRow = $own->get_result()->fetch_assoc();
    $own->close();

    $targetEmail = $ownRow["email"] ?? "";

} elseif (!empty($_SESSION["reset_email"])) {

    // The email typed on the login page
    $targetEmail = $_SESSION["reset_email"];
}

// ---------- Handle the forms ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "prefill";

    if ($action === "prefill" && !$isLoggedIn) {

        // Comes from the "Forgot password?" link on the login page
        $typed = trim($_POST["email"] ?? "");

        if (filter_var($typed, FILTER_VALIDATE_EMAIL)) {
            $_SESSION["reset_email"] = $typed;
            $targetEmail = $typed;
        }

    } elseif ($action === "change" && !$isLoggedIn) {

        unset($_SESSION["reset_email"]);
        $targetEmail = "";

    } elseif ($action === "send" || $action === "manual") {

        $token = $_POST["csrf_token"] ?? "";

        if (!hash_equals($_SESSION["csrf_token"], $token)) {

            $message = "Invalid request. Please refresh the page and try again.";
            $messageType = "error";

        } else {

            $emailToUse = "";

            if ($action === "send") {

                $emailToUse = $targetEmail;

            } else {

                $typed = trim($_POST["email"] ?? "");

                if (!filter_var($typed, FILTER_VALIDATE_EMAIL)) {
                    $message = "Please enter a valid email address.";
                    $messageType = "error";
                } else {
                    $emailToUse = $typed;
                }
            }

            if ($emailToUse !== "") {

                $status = sendResetLink($conn, $emailToUse);

                if ($status === "failed") {

                    $message = "We could not send the email right now. Please try again in a few minutes.";
                    $messageType = "error";

                } elseif ($status === "too_soon" && $isLoggedIn) {

                    $message = "A reset link was sent a few minutes ago. Please check your inbox and Spam folder, or try again in 5 minutes.";
                    $messageType = "error";

                } else {

                    if ($isLoggedIn) {
                        $message = "A reset link has been sent to your account email (" . maskEmail($emailToUse) . "). Please check your inbox and Spam folder. The link works for 1 hour.";
                    } else {
                        $message = "If that email is registered, we have sent a password reset link. Please check your inbox and Spam folder. The link works for 1 hour.";
                    }

                    $messageType = "success";
                    $done = true;

                    unset($_SESSION["reset_email"]);
                }
            }
        }
    }
}

$maskedTarget = ($targetEmail !== "") ? maskEmail($targetEmail) : "";

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | Community Lost & Found</title>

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
            <span class="eyebrow">Account recovery</span>
            <h1><?php echo $isLoggedIn ? "Change your password" : "Forgot your password?"; ?></h1>

            <?php if (!$done && $targetEmail !== ""): ?>
                <p>We will email you a secure link to choose a new password.</p>
            <?php elseif (!$done): ?>
                <p>Enter your email and we will send you a link to choose a new password.</p>
            <?php endif; ?>
        </div>

        <?php if ($message != ""): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($done): ?>

            <!-- LINK SENT -->
            <a href="<?php echo $isLoggedIn ? 'my-information.php' : 'login.php'; ?>"
               class="btn btn-primary btn-block btn-lg">
                <?php echo $isLoggedIn ? "Back to my information" : "Back to login"; ?>
            </a>

        <?php elseif ($targetEmail !== ""): ?>

            <!-- CONFIRM: we already know which email -->
            <p class="form-intro" style="text-align: center;">
                Send a reset link to<br>
                <strong style="font-size: 20px;"><?php echo htmlspecialchars($maskedTarget); ?></strong>
            </p>

            <form method="POST" action="forgot-password.php" class="form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="action" value="send">

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Send reset link
                </button>

            </form>

            <?php if (!$isLoggedIn): ?>

                <form method="POST" action="forgot-password.php" class="form" style="margin-top: 14px;">
                    <input type="hidden" name="action" value="change">
                    <button type="submit" class="btn btn-ghost btn-block">
                        Use a different email
                    </button>
                </form>

            <?php endif; ?>

            <p class="auth-switch">
                <a href="<?php echo $isLoggedIn ? 'my-information.php' : 'login.php'; ?>">
                    <?php echo $isLoggedIn ? "Cancel" : "Back to login"; ?>
                </a>
            </p>

        <?php else: ?>

            <!-- ASK FOR THE EMAIL -->
            <form method="POST" action="forgot-password.php" class="form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="action" value="manual">

                <div class="field">
                    <label for="email">Email address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your registered email"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Send reset link
                </button>

            </form>

            <p class="auth-switch">
                Remembered it?
                <a href="login.php">Back to login</a>
            </p>

        <?php endif; ?>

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
</script>

</body>
</html>
