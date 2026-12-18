
<?php
require_once "config/admin-auth.php";
require_once "config/db.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: admin-dashboard.php");
    exit();
}

// Verify security token
$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    die("Invalid request. Please return to the dashboard and try again.");
}

$claim_id = (int)($_POST["claim_id"] ?? 0);
$action = $_POST["action"] ?? "";

if ($claim_id <= 0 || !in_array($action, ["approve", "reject"], true)) {
    die("Invalid claim action.");
}

try {
    $conn->begin_transaction();

    // Lock the claim and its item while processing
    $stmt = $conn->prepare(
        "SELECT claims.id, claims.item_id, claims.status AS claim_status,
                items.status AS item_status
         FROM claims
         INNER JOIN items ON claims.item_id = items.id
         WHERE claims.id = ?
         FOR UPDATE"
    );

    $stmt->bind_param("i", $claim_id);
    $stmt->execute();

    $claim = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$claim || $claim["claim_status"] !== "pending") {
        throw new Exception("This claim is no longer pending.");
    }

    if ($claim["item_status"] !== "active") {
        throw new Exception("This item is no longer available.");
    }

    if ($action === "approve") {

        // Approve the claim
        $stmt = $conn->prepare(
            "UPDATE claims
             SET status = 'approved',
                 admin_remarks = 'Ownership claim approved.'
             WHERE id = ? AND status = 'pending'"
        );

        $stmt->bind_param("i", $claim_id);
        $stmt->execute();
        $stmt->close();

        // Mark the item as returned
        $stmt = $conn->prepare(
            "UPDATE items
             SET status = 'returned'
             WHERE id = ? AND status = 'active'"
        );

        $stmt->bind_param("i", $claim["item_id"]);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            throw new Exception("Could not update the item status.");
        }

        $stmt->close();

        // Reject other pending claims for this item
        $stmt = $conn->prepare(
            "UPDATE claims
             SET status = 'rejected',
                 admin_remarks = 'Another ownership claim was approved.'
             WHERE item_id = ?
             AND id != ?
             AND status = 'pending'"
        );

        $stmt->bind_param("ii", $claim["item_id"], $claim_id);
        $stmt->execute();
        $stmt->close();

    } else {

        // Reject the selected claim
        $stmt = $conn->prepare(
            "UPDATE claims
             SET status = 'rejected',
                 admin_remarks = 'Ownership claim rejected.'
             WHERE id = ? AND status = 'pending'"
        );

        $stmt->bind_param("i", $claim_id);
        $stmt->execute();
        $stmt->close();
    }

    $conn->commit();

    header("Location: admin-dashboard.php");
    exit();

} catch (Throwable $e) {

    $conn->rollback();

    die("Action failed: " . htmlspecialchars($e->getMessage()));
}
?>
