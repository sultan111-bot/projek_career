<?php
// admin/dashboard_softskill.php - PRODUCTION READY VERSION with Certificate Template Manager
// ====== Bootstrap & Security ======
include_once __DIR__ . '/cek_login.php';

// ====== Session Management ======
if (session_status() !== PHP_SESSION_ACTIVE) { 
    session_start(); 
}

// ====== Redirect jika tidak login ======
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { 
    header('Location: login.php');
    exit; 
}

// ====== Database Connection - PRODUCTION FIXED ======
$db_connected = false;

if (file_exists(__DIR__ . '/../includes/db.php')) {
    require_once __DIR__ . '/../includes/db.php';
    if (isset($conn) && $conn instanceof mysqli && $conn->ping()) {
        $db = $conn;
        $db_connected = true;
    }
}

if (!$db_connected) {
    $db = @new mysqli(
        'localhost',
        'UPTICCA_usrcarercenter',
        'c4r3rc3nt3r123**',
        'UPTICCA_careercenter'
    );
    
    if ($db->connect_errno) { 
        error_log("[dashboard_softskill.php] DB Connection Error: " . $db->connect_error);
        die('<div style="padding:2rem;background:#fee2e2;border:1px solid #fecaca;border-radius:8px;color:#991b1b;">
               <strong>âŒ Database Connection Failed</strong><br>
               <small>Error: ' . htmlspecialchars($db->connect_error) . '</small><br>
               <small>Please contact administrator.</small>
             </div>'); 
    }
    
    $db->set_charset("utf8mb4");
    $db_connected = true;
}

// ====== Compatibility: Ekspor $mysqli dan $conn untuk modul embed ======
$mysqli = $db;
$conn = $db;

// ====== Load export_hook (optional) ======
if (file_exists(__DIR__ . '/export_hook.php')) {
    require_once __DIR__ . '/export_hook.php';
}

// ====== Define Module Paths dengan Absolute Path ======
$base_dir = dirname(__DIR__);
$mod_base = $base_dir . '/seminar_module_integrated/integrations';

// Array file modul dengan path lengkap
$module_files = [
  'verifikasi' => $mod_base . '/verifikasi_embed.php',
  'validasi' => $mod_base . '/validasi_absen_embed.php',
  'tambah_sesi' => $mod_base . '/tambah_sesi_softskill.php',
  'kuota' => $mod_base . '/schedule_quota_embed.php',
  'blocklist' => $mod_base . '/blocklist_embed.php',
  'noshow' => $mod_base . '/noshow_embed.php',
  'cert_template' => $mod_base . '/cert_template_manager.php' // Ã¢Å“â€¦ TAMBAHAN BARU
];

// ====== Helper Function untuk Include Modul ======
function include_module($file_path, $module_name) {
    if (is_file($file_path) && is_readable($file_path)) {
        include_once $file_path;
        return true;
    } else {
        $status = !file_exists($file_path) ? 'tidak ditemukan' : 'tidak dapat dibaca';
        echo '<div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                  <strong>' . htmlspecialchars($module_name) . '</strong> ' . $status . '
                  <hr style="margin:0.5rem 0;border:none;border-top:1px solid rgba(0,0,0,0.1)">
                  <small style="color:#64748b">
                    <strong>Path:</strong> <code>' . htmlspecialchars($file_path) . '</code><br>
                    <strong>File exists:</strong> ' . (file_exists($file_path) ? 'âœ… Yes' : 'âŒ No') . '<br>
                    <strong>Is readable:</strong> ' . (is_readable($file_path) ? 'âœ… Yes' : 'âŒ No') . '
                  </small>
                </div>
              </div>';
        return false;
    }
}

// ====== Debug Info (Comment out di production) ======
$show_debug = false;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Dashboard Softskill</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Dashboard modul softskill">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">
  <style>
    .alert-warning {
      background: #fef3c7;
      border: 1px solid #fbbf24;
      color: #92400e;
      padding: 1rem;
      border-radius: 8px;
      margin: 1rem 0;
    }
    .alert-warning code {
      background: rgba(0,0,0,0.05);
      padding: 2px 6px;
      border-radius: 4px;
      font-size: 0.85em;
      word-break: break-all;
    }
    .alert-warning hr {
      margin: 0.5rem 0;
      border: none;
      border-top: 1px solid rgba(0,0,0,0.1);
    }
    .panel {
      margin-bottom: 2rem;
    }
  </style>
</head>
<body>
  <!-- SIDEBAR -->
  <?php 
  if (file_exists(__DIR__ . '/partials/sidebar.php')) {
      include __DIR__ . '/partials/sidebar.php';
  }
  ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-chalkboard-teacher"></i> Dashboard Softskill</h1>
      <a href="dashboard.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali ke Dashboard</a>
    </div>

    <!-- Status Koneksi Database (Hidden, untuk debug) -->
    <?php if ($show_debug): ?>
    <div class="panel fade-in" style="background:#d1fae5;border:1px solid #a7f3d0">
      <p style="margin:0;color:#065f46">
        <i class="fas fa-check-circle"></i> <strong>Database Connected:</strong> 
        <?= $db->ping() ? 'âœ… Active' : 'âŒ Failed' ?>
      </p>
    </div>
    <?php endif; ?>

    <!-- 1. Verifikasi Pendaftar -->
    <div class="panel fade-in">
      <h3><i class="fas fa-user-check"></i> Verifikasi Pendaftar</h3>
      <?php include_module($module_files['verifikasi'], 'verifikasi_embed.php'); ?>
    </div>

    <!-- 2. Validasi Kehadiran & Tindak Peserta -->
    <div class="panel fade-in">
      <h3><i class="fas fa-clipboard-check"></i> Validasi Kehadiran & Tindak Peserta</h3>
      <?php include_module($module_files['validasi'], 'validasi_absen_embed.php'); ?>
    </div>

    <!-- 3. Tambah Sesi Softskill -->
    <div class="panel fade-in">
      <h3><i class="fas fa-calendar-plus"></i> Tambah Sesi Softskill</h3>
      <?php include_module($module_files['tambah_sesi'], 'tambah_sesi_softskill.php'); ?>
    </div>


 <!-- 4. BARU: Kelola Template Sertifikat -->
<div class="panel fade-in">
  <h3><i class="fas fa-file-certificate"></i> Kelola Template Sertifikat</h3>
  <?php include_module($module_files['cert_template'], 'cert_template_manager.php'); ?>
</div>

    <!-- 5. Riwayat Sertifikat (Blocklist) -->
    <div class="panel fade-in">
      <h3><i class="fas fa-certificate"></i> Riwayat Sertifikat (Blocklist)</h3>
      <?php include_module($module_files['blocklist'], 'blocklist_embed.php'); ?>
    </div>

    <!-- 6. Peserta Tidak Ikut Pelatihan -->
    <div class="panel fade-in">
      <h3><i class="fas fa-user-times"></i> Peserta Tidak Ikut Pelatihan</h3>
      <?php
        $noshow_candidates = [
          $module_files['noshow'],
          $base_dir . '/seminar_module_integrated/integrations/noshow_embed.php',
          __DIR__ . '/../seminar_module_integrated/integrations/noshow_embed.php',
          __DIR__ . '/../../seminar_module_integrated/integrations/noshow_embed.php',
        ];
        
        $noshow_found = false;
        foreach ($noshow_candidates as $path) {
          if (is_file($path) && is_readable($path)) { 
            include_once $path; 
            $noshow_found = true; 
            break; 
          }
        }
        
        if (!$noshow_found) {
          echo '<div class="alert alert-warning">
                  <i class="fas fa-exclamation-triangle"></i>
                  <div>
                    <strong>noshow_embed.php</strong> tidak ditemukan
                    <hr>
                    <small style="color:#64748b">
                      <strong>Path yang dicek:</strong><br>';
          foreach ($noshow_candidates as $p) {
            $exists = file_exists($p) ? 'âœ…' : 'âŒ';
            echo 'â€¢ ' . $exists . ' ' . htmlspecialchars($p) . '<br>';
          }
          echo '    </small>
                  </div>
                </div>';
        }
      ?>
    </div>
  </div>

  <!-- JS -->
  <?php if (file_exists(__DIR__ . '/dashboard.js')): ?>
  <script src="dashboard.js?v=<?= filemtime(__DIR__ . '/dashboard.js') ?>" defer></script>
  <?php endif; ?>
</body>
</html>