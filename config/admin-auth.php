<?php
require_once "auth.php";

// Only administrators can access admin pages
if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "admin") {
    header("Location: index.php");
    exit();
}
?>