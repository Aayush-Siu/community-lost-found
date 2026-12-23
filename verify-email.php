<?php

session_start();

require_once "config/db.php";
require_once "config/mail.php";

$message = "";
$messageType = "";
$verified = false;
$expired = false;

// Security token for the forms on this page
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Which registration is waiting for its code?
$pendingId = (int)($_SESSION["pending_verification_id"] ?? 0);

if ($pendingId <= 0) {
    header("Location: register.php");
    exit();
}

// Shows an email like abc....@gmail.com (first 3 letters, then dots)
function maskEmail(string $email): string
{
    $parts = explode("@", $email, 2);
    $name = $parts[0];
    $domain = $parts[1] ?? "";

    $length = mb_strlen($name);

    // Show up to 3 letters (fewer for very short names), always hide the rest
    $visible = min(3, max(1, $length - 1));
    $shown = mb_substr($name, 0, $visible);

    // "\u{2022}" is the dot character, written so the file never breaks
    return $shown . str_repeat("\u{2022}", 4) . "@" . $domain;
}

// Loads the waiting registration from the database
function loadPending(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, full_name, email, phone, password_hash, otp_hash, attempts,
                (expires_at < NOW()) AS is_expired
         FROM email_verifications
         WHERE id = ?"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

// Removes a waiting registration
function deletePending(mysqli $conn, int $id): void
{
    $stmt = $conn->prepare("DELETE FROM email_verifications WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}

$pending = loadPending($conn, $pendingId);

// The code has expired or the registration no longer exists
if (!$pending || (int)$pending["is_expired"] === 1) {

    if ($pending) {
        deletePending($conn, $pendingId);
    }

    unset($_SESSION["pending_verification_id"]);

    $expired = true;
    $message = "This code has expired. Please register again to get a new one.";
    $messageType = "error";
}

if (!$expired && $_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $action = $_POST["action"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } elseif ($action === "verify") {

        $code = preg_replace('/\D/', '', $_POST["code"] ?? "");

        if (strlen($code) !== 6) {

            $message = "Please enter the 6-digit code.";
            $messageType = "error";

        } else {

            // Count this try first (maximum 5 tries per code)
            $try = $conn->prepare(
                "UPDATE email_verifications
                 SET attempts = attempts + 1
                 WHERE id = ? AND attempts < 5"
            );
            $try->bind_param("i", $pendingId);
            $try->execute();
            $allowed = ($try->affected_rows === 1);
            $try->close();

            if (!$allowed) {

                deletePending($conn, $pendingId);
                unset($_SESSION["pending_verification_id"]);

                $expired = true;
                $message = "Too many wrong tries. Please register again.";
                $messageType = "error";

            } elseif (password_verify($code, $pending["otp_hash"])) {

                // Correct code: create the real account
                try {

                    $conn->begin_transaction();

                    $exists = $conn->prepare("SELECT id FROM users WHERE email = ?");
                    $exists->bind_param("s", $pending["email"]);
                    $exists->execute();
                    $already = $exists->get_result()->num_rows > 0;
                    $exists->close();

                    if ($already) {

                        $conn->rollback();

                        deletePending($conn, $pendingId);
                        unset($_SESSION["pending_verification_id"]);

                        $expired = true;
                        $message = "This email is already registered. Please log in.";
                        $messageType = "error";

                    } else {

                        $insert = $conn->prepare(
                            "INSERT INTO users (full_name, email, password, phone)
                             VALUES (?, ?, ?, ?)"
                        );

                        $insert->bind_param(
                            "ssss",
                            $pending["full_name"],
                            $pending["email"],
                            $pending["password_hash"],
                            $pending["phone"]
                        );
                        $insert->execute();
                        $insert->close();

                        deletePending($conn, $pendingId);

                        $conn->commit();

                        unset($_SESSION["pending_verification_id"]);

                        $verified = true;
                    }

                } catch (Throwable $e) {

                    $conn->rollback();

                    $message = "Something went wrong. Please try again.";
                    $messageType = "error";
                }

            } else {

                $left = 5 - ((int)$pending["attempts"] + 1);

                if ($left <= 0) {

                    deletePending($conn, $pendingId);
                    unset($_SESSION["pending_verification_id"]);

                    $expired = true;
                    $message = "Too many wrong tries. Please register again.";
                    $messageType = "error";

                } else {

                    $message = "That code is not correct. You have " . $left . " more " . ($left === 1 ? "try" : "tries") . ".";
                    $messageType = "error";
                }
            }
        }

    } elseif ($action === "resend") {

        $otp = str_pad((string)random_int(0, 999999), 6, "0", STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);

        // A new code can be requested only once a minute
        $update = $conn->prepare(
            "UPDATE email_verifications
             SET otp_hash = ?, attempts = 0,
                 expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
                 created_at = NOW()
             WHERE id = ?
             AND created_at < (NOW() - INTERVAL 1 MINUTE)"
        );
        $update->bind_param("si", $otpHash, $pendingId);
        $update->execute();
        $changed = ($update->affected_rows === 1);
        $update->close();

        if (!$changed) {

            $message = "Please wait one minute before asking for a new code.";
            $messageType = "error";

        } else {

            $html =
                '<div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; color: #163A2E;">' .
                '<h2>Verify your email</h2>' .
                '<p>Hi ' . htmlspecialchars($pending["full_name"]) . ',</p>' .
                '<p>Use this code to finish creating your Community Lost &amp; Found account:</p>' .
                '<p style="margin: 28px 0; font-size: 36px; font-weight: bold; letter-spacing: 10px; color: #0F5C45;">' . $otp . '</p>' .
                '<p>The code works for 10 minutes.</p>' .
                '<p style="color: #5F6F67; font-size: 13px;">If you did not try to register, you can ignore this email.</p>' .
                '</div>';

            [$sent, $reason] = sendMail(
                $pending["email"],
                $pending["full_name"],
                "Your verification code: " . $otp,
                $html
            );

            if ($sent) {
                $message = "A new code has been sent. Please check your inbox and Spam folder.";
                $messageType = "success";
            } else {
                $message = "We could not send the email right now. Please try again in a few minutes.";
                $messageType = "error";
            }
        }
    }
}

$maskedEmail = (!$expired && !$verified && $pending) ? maskEmail($pending["email"]) : "";

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && (($_SESSION["role"] ?? "") === "admin");

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Verify Email | Community Lost & Found</title>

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

        <?php if ($verified): ?>

            <!-- SUCCESS -->
            <div class="auth-heading">
                <span class="eyebrow">All done</span>
                <h1>Email verified!</h1>
                <p>Your account has been created. You can log in now.</p>
            </div>

            <a href="login.php" class="btn btn-primary btn-block btn-lg">Go to login</a>

        <?php elseif ($expired): ?>

            <!-- EXPIRED / TOO MANY TRIES -->
            <div class="auth-heading">
                <span class="eyebrow">Verification</span>
                <h1>Start again</h1>
            </div>

            <?php if ($message != ""): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <a href="register.php" class="btn btn-primary btn-block btn-lg">Back to register</a>

        <?php else: ?>

            <!-- ENTER THE CODE -->
            <div class="auth-heading">
                <span class="eyebrow">Verify your email</span>
                <h1>Enter your code</h1>
                <p>
                    We sent a 6-digit code to
                    <strong><?php echo htmlspecialchars($maskedEmail); ?></strong>.
                    It works for 10 minutes.
                </p>
            </div>

            <?php if ($message != ""): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="verify-email.php" class="form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="action" value="verify">

                <div class="field">
                    <label for="code">6-digit code</label>
                    <input
                        type="text"
                        id="code"
                        name="code"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        placeholder="000000"
                        title="Enter the 6-digit code from your email"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                        style="text-align: center; font-size: 28px; font-weight: 700; letter-spacing: 10px;"
                        required
                        autofocus
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Verify and create account
                </button>

            </form>

            <form method="POST" action="verify-email.php" class="form" style="margin-top: 14px;">

                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">
                <input type="hidden" name="action" value="resend">

                <button type="submit" class="btn btn-ghost btn-block">
                    Send a new code
                </button>

            </form>

            <p class="auth-switch">
                Wrong email?
                <a href="register.php">Register again</a>
            </p>

        <?php endif; ?>

    </div>

</main>


<!-- FOOTER -->
<footer class="site-footer">
    <div class="container">
        <p class="copyright">&copy; 2026 Community Lost &amp; Found. All rights reserved.</p>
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