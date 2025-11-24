<?php
// admin/partials/sidebar.php - FIXED: konsultasi_approval di /admin/

$__CURRENT = basename($_SERVER['PHP_SELF']);
$__is = function ($needles) use ($__CURRENT) {
  foreach ((array)$needles as $n) {
    if (strpos($__CURRENT, $n) !== false) return ' active';
  }
  return '';
};

// Tentukan base path
$adminBasePath = '';
$currentPath = $_SERVER['PHP_SELF'];

if (strpos($currentPath, '/seminar_module_integrated/') !== false) {
  $adminBasePath = '../../admin/';
} else {
  $adminBasePath = '';
}

// Hitung pending konsultasi
$pendingCount = 0;
if (isset($mysqli) && $mysqli instanceof mysqli) {
  try {
    $result = @$mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='pending'");
    if ($result) {
      $pendingCount = (int)$result->fetch_assoc()['cnt'];
    }
  } catch (Exception $e) {}
} elseif (isset($conn) && $conn instanceof mysqli) {
  try {
    $result = @$conn->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='pending'");
    if ($result) {
      $pendingCount = (int)$result->fetch_assoc()['cnt'];
    }
  } catch (Exception $e) {}
}
?>
<div class="sidebar" id="sidebarNav">
  <h2><i class="fas fa-tachometer-alt"></i> Admin Panel</h2>

  <nav class="nav-menu">
    <!-- Dashboard -->
    <a href="<?= $adminBasePath ?>dashboard.php" class="home-btn<?= $__is(['dashboard.php']) ?>" id="goDashboard">
      <i class="fas fa-house"></i><span>Dashboard</span>
    </a>

    <!-- Penambahan Konten -->
    <div class="dropdown<?= $__is(['tambah_event.php','tambah_berita.php','tambah_career.php','tambah_video.php']) ?>">
      <button class="dropdown-toggle" type="button">
        <div class="dropdown-icon"><i class="fas fa-plus-circle"></i><span>Penambahan Konten</span></div>
        <i class="fas fa-chevron-down dropdown-arrow"></i>
      </button>
      <div class="dropdown-content">
        <a href="<?= $adminBasePath ?>tambah_event.php"  class="dropdown-item<?= $__is(['tambah_event.php'])  ?>"><i class="fas fa-calendar-plus"></i><span>Tambah Events</span></a>
        <a href="<?= $adminBasePath ?>tambah_berita.php" class="dropdown-item<?= $__is(['tambah_berita.php']) ?>"><i class="fas fa-newspaper"></i><span>Tambah Berita</span></a>
        <a href="<?= $adminBasePath ?>tambah_career.php" class="dropdown-item<?= $__is(['tambah_career.php']) ?>"><i class="fas fa-briefcase"></i><span>Tambah Career</span></a>
        <a href="<?= $adminBasePath ?>tambah_video.php"  class="dropdown-item<?= $__is(['tambah_video.php'])  ?>"><i class="fas fa-video"></i><span>Tambah Video</span></a>
      </div>
    </div>

    <!-- Pengelolaan Konten -->
    <div class="dropdown<?= $__is(['semua_event.php','semua_berita.php','semua_career.php','semua_video.php','dashboard_softskill.php','konsultasi_approval.php']) ?>">
      <button class="dropdown-toggle" type="button">
        <div class="dropdown-icon"><i class="fas fa-cogs"></i><span>Pengelolaan Konten</span></div>
        <i class="fas fa-chevron-down dropdown-arrow"></i>
      </button>
      <div class="dropdown-content">
        <a href="<?= $adminBasePath ?>semua_event.php"  class="dropdown-item<?= $__is(['semua_event.php'])  ?>"><i class="fas fa-calendar"></i><span>Pengelolaan Events</span></a>
        <a href="<?= $adminBasePath ?>semua_berita.php" class="dropdown-item<?= $__is(['semua_berita.php']) ?>"><i class="fas fa-newspaper"></i><span>Pengelolaan Berita</span></a>
        <a href="<?= $adminBasePath ?>semua_career.php" class="dropdown-item<?= $__is(['semua_career.php']) ?>"><i class="fas fa-briefcase"></i><span>Pengelolaan Career</span></a>
        <a href="<?= $adminBasePath ?>semua_video.php"  class="dropdown-item<?= $__is(['semua_video.php'])  ?>"><i class="fas fa-play-circle"></i><span>Pengelolaan Video</span></a>
        <a href="<?= $adminBasePath ?>dashboard_softskill.php" class="dropdown-item<?= $__is(['dashboard_softskill.php']) ?>"><i class="fas fa-chalkboard-teacher"></i><span>Dashboard Softskill</span></a>
        
        <!-- ✅ FIX: konsultasi_approval.php ada di folder /admin/ yang sama -->
        <a href="<?= $adminBasePath ?>konsultasi_approval.php" class="dropdown-item<?= $__is(['konsultasi_approval.php']) ?>">
          <i class="fas fa-clipboard-check"></i><span>Approval Konsultasi Career</span>
          <?php if ($pendingCount > 0): ?>
            <span class="badge badge-warning"><?= $pendingCount ?></span>
          <?php endif; ?>
        </a>
      </div>
    </div>

    <!-- Pengelolaan Media -->
    <div class="dropdown<?= $__is(['slider_manage.php','org_manage.php','desc_images_manage.php']) ?>">
      <button class="dropdown-toggle" type="button">
        <div class="dropdown-icon"><i class="fas fa-photo-video"></i><span>Pengelolaan Media</span></div>
        <i class="fas fa-chevron-down dropdown-arrow"></i>
      </button>
      <div class="dropdown-content">
        <a href="<?= $adminBasePath ?>slider_manage.php"      class="dropdown-item<?= $__is(['slider_manage.php'])      ?>"><i class="fas fa-images"></i><span>Kelola Slider</span></a>
        <a href="<?= $adminBasePath ?>org_manage.php"         class="dropdown-item<?= $__is(['org_manage.php'])         ?>"><i class="fas fa-sitemap"></i><span>Kelola Struktur Organisasi</span></a>
        <a href="<?= $adminBasePath ?>desc_images_manage.php" class="dropdown-item<?= $__is(['desc_images_manage.php']) ?>"><i class="fas fa-image"></i><span>Kelola Foto Deskripsi</span></a>
      </div>
    </div>
    
    <!-- Footer Sidebar -->
    <div class="sidebar-footer">
      <a href="/" class="exit-btn">
        <i class="fas fa-door-open"></i><span>Kembali ke Website</span>
      </a>
      <a href="/logout.php" class="logout-btn">
        <i class="fas fa-sign-out-alt"></i><span>Logout</span>
      </a>
    </div>
  </nav>
</div>

<style>
.dropdown-item {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.badge-warning {
  background: #fbbf24;
  color: #78350f;
  padding: 0.25rem 0.5rem;
  border-radius: 999px;
  font-size: 0.75rem;
  margin-left: auto;
  font-weight: 700;
  animation: pulse 2s infinite;
}

@keyframes pulse {
  0%, 100% {
    opacity: 1;
    transform: scale(1);
  }
  50% {
    opacity: 0.8;
    transform: scale(1.05);
  }
}
</style>