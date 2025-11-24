<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
session_destroy();
header("Location: ../login.php");
exit();
?>