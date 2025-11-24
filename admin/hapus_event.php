<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) header("Location: ../login.php");

$id = $_GET['id'];
$conn->query("DELETE FROM events WHERE id=$id");
header("Location: semua_event.php");
exit();