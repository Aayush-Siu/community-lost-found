<?php

session_start();

require_once "config/db.php";
require_once "config/mail.php";

$message = "";
$messageType = "";

// Keep what the person typed if something goes wrong
$old_name = "";
$old_email = "";
$old_phone = "";

// Allowed email providers
$allowedDomains = [
    // Google
    "gmail.com",
    "googlemail.com",

    // Yahoo
    "yahoo.com",
    "yahoo.co.in",
    "yahoo.co.uk",
    "yahoo.ca",
    "yahoo.com.au",

    // Microsoft Outlook
    "outlook.com",
    "outlook.in",
    "hotmail.com",
    "hotmail.co.uk",
    "live.com",
    "msn.com"
];

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    $old_name = $full_name;
    $old_email = $email;

    // Get the email domain
    $emailDomain = strtolower(substr(strrchr($email, "@") ?: "", 1));

    // Clean the phone number: remove spaces/dashes, and a typed +977
    $cleanPhone = preg_replace('/[\s-]/', '', $phone);

    if (strpos($cleanPhone, '+977') === 0) {
        $cleanPhone = substr($cleanPhone, 4);
    }

    $old_phone = $cleanPhone;

    if (
        $full_name == "" ||
        $email == "" ||
        $cleanPhone == "" ||
        $password == "" ||
        $confirm_password == ""
    ) {

        $message = "Please fill in all required fields.";
        $messageType = "error";

    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($emailDomain, $allowedDomains, true)
    ) {

        $message = "Please register using a valid Gmail, Yahoo, or Outlook email address.";
        $messageType = "error";

    } elseif (!preg_match('/^9[6-8][0-9]{8}$/', $cleanPhone)) {

        // Exactly 10 digits, starting with 96, 97 or 98
        $message = "Phone number must be exactly 10 digits and start with 96, 97 or 98.";
        $messageType = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $messageType = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $messageType = "error";

    } else {

        // Check whether email already exists
        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();
        $alreadyRegistered = $result->num_rows > 0;
        $check->close();

        if ($alreadyRegistered) {

            $message = "This email is already registered.";
            $messageType = "error";

        } else {

            // Stop people from requesting codes again and again
            $recent = $conn->prepare(
                "SELECT id FROM email_verifications
                 WHERE email = ?
                 AND created_at > (NOW() - INTERVAL 1 MINUTE)
                 LIMIT 1"
            );

            $recent->bind_param("s", $email);
            $recent->execute();
            $tooSoon = $recent->get_result()->num_rows > 0;
            $recent->close();

            if ($tooSoon) {

                $message = "A code was sent a moment ago. Please wait one minute before trying again.";
                $messageType = "error";

            } else {

                // Remove old unfinished registrations for this email and any expired ones
                $clean = $conn->prepare(
                    "DELETE FROM email_verifications
                     WHERE email = ? OR expires_at < NOW()"
                );

                $clean->bind_param("s", $email);
                $clean->execute();
                $clean->close();

                // Create a 6-digit code and scramble everything that must stay secret
                $otp = str_pad((string)random_int(0, 999999), 6, "0", STR_PAD_LEFT);
                $otpHash = password_hash($otp, PASSWORD_DEFAULT);
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                // Save the phone number with +977 in front
                $savedPhone = "+977" . $cleanPhone;

                // Save the pending registration (valid for 10 minutes)
                $stmt = $conn->prepare(
                    "INSERT INTO email_verifications
                     (full_name, email, phone, password_hash, otp_hash, expires_at)
                     VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
                );

                $stmt->bind_param(
                    "sssss",
                    $full_name,
                    $email,
                    $savedPhone,
                    $passwordHash,
                    $otpHash
                );

                if ($stmt->execute()) {

                    $pendingId = $conn->insert_id;
                    $stmt->close();

                    // The email with the code
                    $html =
                        '<div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; color: #163A2E;">' .
                        '<h2>Verify your email</h2>' .
                        '<p>Hi ' . htmlspecialchars($full_name) . ',</p>' .
                        '<p>Use this code to finish creating your Community Lost &amp; Found account:</p>' .
                        '<p style="margin: 28px 0; font-size: 36px; font-weight: bold; letter-spacing: 10px; color: #0F5C45;">' . $otp . '</p>' .
                        '<p>The code works for 10 minutes.</p>' .
                        '<p style="color: #5F6F67; font-size: 13px;">If you did not try to register, you can ignore this email.</p>' .
                        '</div>';

                    [$sent, $reason] = sendMail(
                        $email,
                        $full_name,
                        "Your verification code: " . $otp,
                        $html
                    );

                    if ($sent) {

                        // Remember which registration is waiting for its code
                        $_SESSION["pending_verification_id"] = $pendingId;

                        header("Location: verify-email.php");
                        exit();

                    } else {

                        // The email could not be sent, so remove the pending registration
                        $undo = $conn->prepare("DELETE FROM email_verifications WHERE id = ?");
                        $undo->bind_param("i", $pendingId);
                        $undo->execute();
                        $undo->close();

                        $message = "We could not send the verification email right now. Please try again in a few minutes.";
                        $messageType = "error";
                    }

                } else {

                    $stmt->close();

                    $message = "Something went wrong. Please try again.";
                    $messageType = "error";
                }
            }
        }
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

    <title>Register | Community Lost & Found</title>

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
            <span class="eyebrow">Join our community</span>
            <h1>Create your account</h1>
            <p>We will email you a 6-digit code to verify your address.</p>
        </div>

        <?php if ($message != ""): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" class="form">

            <div class="field">
                <label for="full_name">Full name *</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter your full name"
                    maxlength="100"
                    value="<?php echo htmlspecialchars($old_name); ?>"
                    required
                >
            </div>

            <div class="field">
                <label for="email">Email address *</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Gmail, Yahoo or Outlook address"
                    maxlength="150"
                    pattern="[A-Za-z0-9._%+\-]+@(gmail\.com|googlemail\.com|yahoo\.com|yahoo\.co\.in|yahoo\.co\.uk|yahoo\.ca|yahoo\.com\.au|outlook\.com|outlook\.in|hotmail\.com|hotmail\.co\.uk|live\.com|msn\.com)"
                    title="Use a Gmail, Yahoo or Outlook email address"
                    value="<?php echo htmlspecialchars($old_email); ?>"
                    required
                >
            </div>

            <div class="field">
                <label for="phone">Phone number *</label>
                <div class="phone-field">
                    <span class="phone-prefix">+977</span>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        placeholder="98XXXXXXXX"
                        inputmode="numeric"
                        maxlength="10"
                        pattern="9[678][0-9]{8}"
                        title="10 digits, starting with 96, 97 or 98"
                        value="<?php echo htmlspecialchars($old_phone); ?>"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                        required
                    >
                </div>
            </div>

            <div class="field">
                <label for="password">Password *</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 8 characters"
                    minlength="8"
                    required
                >
            </div>

            <div class="field">
                <label for="confirm_password">Confirm password *</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Enter password again"
                    minlength="8"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">
                Send verification code
            </button>

        </form>

        <p class="auth-switch">
            Already have an account?
            <a href="login.php">Login here</a>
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
</script>

</body>
</html>
