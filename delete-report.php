<?php
require_once "config/auth.php";
require_once "config/db.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: my-reports.php");
    exit();
}

// Verify CSRF token
$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    die("Invalid request. Please return to My Reports and try again.");
}

$user_id = (int)$_SESSION["user_id"];
$report_id = (int)($_POST["report_id"] ?? 0);

if ($report_id <= 0) {
    die("Invalid report.");
}

// Find the photo name first (only for this user's report), so we can remove the file later
$imageName = null;

$find = $conn->prepare(
    "SELECT image
     FROM items
     WHERE id = ? AND user_id = ?"
);

$find->bind_param("ii", $report_id, $user_id);
$find->execute();
$row = $find->get_result()->fetch_assoc();
$find->close();

if ($row && !empty($row["image"])) {
    $imageName = basename($row["image"]);
}

// Delete only this user's active report if no claims exist
$stmt = $conn->prepare(
    "DELETE FROM items
     WHERE id = ?
       AND user_id = ?
       AND status = 'active'
       AND NOT EXISTS (
           SELECT 1 FROM claims WHERE claims.item_id = items.id
       )"
);

$stmt->bind_param("ii", $report_id, $user_id);
$stmt->execute();

$deleted = $stmt->affected_rows;
$stmt->close();

if ($deleted === 1) {

    // The report is gone, so remove its photo file too
    if ($imageName !== null) {
        $photoPath = __DIR__ . "/uploads/" . $imageName;

        if (is_file($photoPath)) {
            unlink($photoPath);
        }
    }

    header("Location: my-reports.php");
    exit();
}

die("This report cannot be deleted. It may have ownership claims or may no longer be active.");
?>