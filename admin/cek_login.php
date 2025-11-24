<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . '/../includes/url_output_fix.php';
if (empty($_SESSION['admin_logged_in'])) {
  header('Location: ../login.php');
  exit();
}
