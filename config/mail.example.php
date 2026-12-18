<?php
// ==========================================================
// Email settings (Brevo) - EXAMPLE FILE
//
// How to use:
// 1. Make a copy of this file and name the copy mail.php
// 2. Put your own Brevo API key and verified sender email below
// 3. Never upload mail.php to GitHub (it is listed in .gitignore)
// ==========================================================

// 1) Paste your Brevo API key between the quotes
define("BREVO_API_KEY", "PASTE_YOUR_API_KEY_HERE");

// 2) Your verified sender address (exactly as shown in Brevo > Senders)
define("MAIL_FROM_EMAIL", "yourgmail@gmail.com");

// The name people see in their inbox
define("MAIL_FROM_NAME", "Community Lost & Found");


/**
 * Sends one email through Brevo.
 * Returns [true, ""] on success, or [false, "reason"] on failure.
 */
function sendMail(string $toEmail, string $toName, string $subject, string $htmlBody): array
{
    if (!function_exists("curl_init")) {
        return [false, "cURL is not enabled in PHP."];
    }

    if (BREVO_API_KEY === "PASTE_YOUR_API_KEY_HERE" || BREVO_API_KEY === "") {
        return [false, "The Brevo API key has not been added to config/mail.php."];
    }

    $payload = json_encode([
        "sender" => [
            "name"  => MAIL_FROM_NAME,
            "email" => MAIL_FROM_EMAIL
        ],
        "to" => [
            ["email" => $toEmail, "name" => $toName]
        ],
        "subject"     => $subject,
        "htmlContent" => $htmlBody
    ]);

    $ch = curl_init("https://api.brevo.com/v3/smtp/email");

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            "accept: application/json",
            "content-type: application/json",
            "api-key: " . BREVO_API_KEY
        ]
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // The request did not even reach Brevo (for example an SSL or internet problem)
    if ($response === false) {
        error_log("Brevo cURL error: " . $curlError);
        return [false, "Could not connect to Brevo: " . $curlError];
    }

    // Brevo answers 201 when the email is accepted
    if ($httpCode >= 200 && $httpCode < 300) {
        return [true, ""];
    }

    $data = json_decode($response, true);
    $reason = $data["message"] ?? $response;

    error_log("Brevo error " . $httpCode . ": " . $reason);

    return [false, "Brevo error " . $httpCode . ": " . $reason];
}
?>