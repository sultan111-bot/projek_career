<?php
include 'cek_login.php';
include '../includes/db.php';

$id = $_GET['id'];
$conn->query("DELETE FROM careers WHERE id = $id");

header("Location: semua_career.php");
exit();
