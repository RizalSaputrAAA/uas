<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$role = $_SESSION['role'];

if ($role == 'admin') {
    header("Location: admin/dashboard.php");
} else {
    header("Location: owner/dashboard.php");
}
exit();
?>|