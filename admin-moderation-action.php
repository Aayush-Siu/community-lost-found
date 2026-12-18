
<?php
require_once "config/admin-auth.php";
require_once "config/db.php";

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: admin-reports.php");
    exit();
}

// Verify CSRF token
if (
    empty($_POST["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
) {
    die("Invalid security token. Please go back and try again.");
}

// Get submitted values
$item_id = filter_input(INPUT_POST, "item_id", FILTER_VALIDATE_INT);
$action = $_POST["action"] ?? "";

// Validate item ID
if (!$item_id || $item_id < 1) {
    die("Invalid report ID.");
}

// Choose moderation status
if ($action === "hide") {
    $new_status = "hidden";
} elseif ($action === "restore") {
    $new_status = "visible";
} else {
    die("Invalid moderation action.");
}

// Update report
$sql = "UPDATE items SET moderation_status = ? WHERE id = ?";
$stmt = $conn->prepare($sql);

$stmt->bind_param("si", $new_status, $item_id);

if ($stmt->execute()) {
    $stmt->close();
    header("Location: admin-reports.php");
    exit();
} else {
    $stmt->close();
    die("Something went wrong. Please try again.");
}
?>
