<?php 
/**
 * SIMPLE DEBUG VERSION - konsultasi_approval.php
 * Tanpa JavaScript, tanpa CSS kompleks
 * Untuk testing apakah data muncul
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// ====== Session ======
if (session_status() !== PHP_SESSION_ACTIVE) { 
  session_start(); 
}

// ====== Auth Check (COMMENTED untuk testing - UNCOMMENT di production) ======
// if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { 
//   header('Location: login.php');
//   exit; 
// }

// ====== Database Connection ======
$mysqli = new mysqli(
    'localhost',
    'UPTICCA_usrcarercenter',
    'c4r3rc3nt3r123**',
    'UPTICCA_careercenter'
);

if ($mysqli->connect_errno) {
    die("<h1>Database Error</h1><p>" . $mysqli->connect_error . "</p>");
}

$mysqli->set_charset("utf8mb4");

echo "<h1>DEBUG: Konsultasi Approval - Simple Version</h1>";
echo "<p>Jika tabel muncul di sini, berarti masalahnya di JavaScript/CSS halaman utama.</p>";
echo "<hr>";

// ====== Get Parameters ======
$filter = $_GET['filter'] ?? 'pending';
$search = trim($_GET['search'] ?? '');

$allowedFilters = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($filter, $allowedFilters)) {
    $filter = 'pending';
}

echo "<p><strong>Filter Active:</strong> {$filter}</p>";

// ====== Build Query ======
$whereClause = $filter === 'all' ? '' : "approval_status = '{$filter}'";

if ($search !== '') {
  $searchLike = '%' . $search . '%';
  $searchCondition = "(name LIKE ? OR email LIKE ? OR npm LIKE ? OR whatsapp LIKE ?)";
  $whereClause = $whereClause ? "$whereClause AND $searchCondition" : $searchCondition;
}

$query = "SELECT * FROM career_consults " . ($whereClause ? "WHERE $whereClause" : "") . " ORDER BY created_at DESC";

echo "<p><strong>Query:</strong> <code>{$query}</code></p>";

// ====== Execute Query ======
if ($search !== '') {
  $stmt = $mysqli->prepare($query);
  $stmt->bind_param('ssss', $searchLike, $searchLike, $searchLike, $searchLike);
  $stmt->execute();
  $result = $stmt->get_result();
} else {
  $result = $mysqli->query($query);
}

if (!$result) {
    die("<p style='color: red;'><strong>Query Error:</strong> " . $mysqli->error . "</p>");
}

echo "<p><strong>Jumlah Data:</strong> {$result->num_rows}</p>";
echo "<hr>";

// ====== Statistics ======
$stats = [
  'pending' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='pending'")->fetch_assoc()['cnt'],
  'approved' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='approved'")->fetch_assoc()['cnt'],
  'rejected' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='rejected'")->fetch_assoc()['cnt'],
  'all' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults")->fetch_assoc()['cnt']
];

echo "<h2>Statistik:</h2>";
echo "<ul>";
echo "<li><a href='?filter=pending'>Pending: {$stats['pending']}</a></li>";
echo "<li><a href='?filter=approved'>Approved: {$stats['approved']}</a></li>";
echo "<li><a href='?filter=rejected'>Rejected: {$stats['rejected']}</a></li>";
echo "<li><a href='?filter=all'>All: {$stats['all']}</a></li>";
echo "</ul>";

// ====== Display Table ======
echo "<h2>Data Table:</h2>";

if ($result->num_rows === 0) {
    echo "<p style='color: red;'><strong>TIDAK ADA DATA UNTUK FILTER: {$filter}</strong></p>";
    echo "<p>Coba filter lain: <a href='?filter=all'>Show All</a></p>";
} else {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<thead style='background: #667eea; color: white;'>";
    echo "<tr>";
    echo "<th>ID</th>";
    echo "<th>Nama</th>";
    echo "<th>Email</th>";
    echo "<th>WhatsApp</th>";
    echo "<th>Prodi</th>";
    echo "<th>Status Type</th>";
    echo "<th>Service</th>";
    echo "<th>Schedule</th>";
    echo "<th>Approval Status</th>";
    echo "<th>Created At</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";
    
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td><strong>#{$row['id']}</strong></td>";
        echo "<td>{$row['name']}</td>";
        echo "<td>{$row['email']}</td>";
        echo "<td>{$row['whatsapp']}</td>";
        echo "<td>{$row['major']}</td>";
        echo "<td>{$row['status_type']}</td>";
        echo "<td>{$row['service']}</td>";
        echo "<td>{$row['schedule']}</td>";
        echo "<td><strong>{$row['approval_status']}</strong></td>";
        echo "<td>{$row['created_at']}</td>";
        echo "</tr>";
    }
    
    echo "</tbody>";
    echo "</table>";
}

$mysqli->close();
?>

<hr>
<h3>Next Steps:</h3>
<ol>
    <li>Jika tabel MUNCUL di sini → masalahnya di JavaScript/CSS halaman utama</li>
    <li>Jika tabel TIDAK MUNCUL → masalahnya di query/database</li>
    <li>Cek browser console (F12) untuk error JavaScript</li>
</ol>