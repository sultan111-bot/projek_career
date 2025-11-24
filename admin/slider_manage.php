<?php
// admin/slider_manage.php
@include_once __DIR__ . '/cek_login.php';

// ====== bootstrap & DB ======
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . '/../includes/db.php'; // pastikan $conn ada

// Pakai koneksi global $conn kalau ada, fallback ke mysqli manual
if (isset($conn) && $conn instanceof mysqli) {
  $db = $conn;
} else {
  $db = @new mysqli('localhost','UPTICCA_usrcarercenter','c4r3rc3nt3r123**','UPTICCA_careercenter');
  if ($db->connect_errno) { die('DB error: '.$db->connect_error); }
}

// ====== CSRF ======
if (empty($_SESSION['sl_csrf'])) $_SESSION['sl_csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['sl_csrf'];

// ====== UPLOAD PATH ======
$rootPath     = realpath(__DIR__ . '/../');               // .../root
$uploadDir    = $rootPath . '/uploads/sliders';
$publicPrefix = 'uploads/sliders/'; // path publik relatif root web
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

// ====== TABLE ENSURE ======
$db->query("
  CREATE TABLE IF NOT EXISTS sliders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(191) NULL,
    img VARCHAR(255) NOT NULL,
    link VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$db->query("UPDATE sliders SET sort_order = id WHERE sort_order = 0");

// ====== HELPERS ======
function sl_e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function sl_flash($k,$v=null){
  if($v!==null){ $_SESSION['sl_flash'][$k]=$v; return; }
  $m=$_SESSION['sl_flash'][$k]??null; if($m) unset($_SESSION['sl_flash'][$k]); return $m;
}
function sl_redirect($u){ header('Location: '.$u); exit; }
function norm_link($url){
  $url = trim($url);
  if ($url === '') return '';
  if (!preg_match('~^https?://~i',$url)) $url = 'https://'.$url;
  return $url;
}

// ====== ACTIONS ======
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if (!hash_equals($csrf, (string)($_POST['sl_csrf'] ?? ''))) {
    sl_flash('error', 'CSRF token tidak valid'); sl_redirect('slider_manage.php');
  }

  $act = $_POST['act'] ?? '';

  // Tambah slider
  if ($act === 'add') {
    $title = trim($_POST['title'] ?? '');
    $link  = norm_link($_POST['link'] ?? '');

    // Validasi file
    if (empty($_FILES['image']['name']) || $_FILES['image']['error']===UPLOAD_ERR_NO_FILE) {
      sl_flash('error','Pilih gambar slider (JPG/PNG/WebP).'); sl_redirect('slider_manage.php');
    }
    $f = $_FILES['image'];
    if ($f['error'] !== UPLOAD_ERR_OK) { sl_flash('error','Upload gagal ('.$f['error'].').'); sl_redirect('slider_manage.php'); }

    $finfo = finfo_open(FILEINFO_MIME_TYPE); $mime = finfo_file($finfo,$f['tmp_name']); finfo_close($finfo);
    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($allowed[$mime])) { sl_flash('error','Format harus JPG/PNG/WebP.'); sl_redirect('slider_manage.php'); }
    if (@getimagesize($f['tmp_name'])===false) { sl_flash('error','File bukan gambar.'); sl_redirect('slider_manage.php'); }

    $ext   = $allowed[$mime];
    $fname = 'slide_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.'.$ext;
    $dest  = rtrim($uploadDir,'/').'/'.$fname;
    if (!move_uploaded_file($f['tmp_name'], $dest)) { sl_flash('error','Gagal menyimpan file.'); sl_redirect('slider_manage.php'); }

    // sort_order: paling bawah (loncat 10 biar aman di swap)
    $mx = $db->query("SELECT COALESCE(MAX(sort_order),0) mx FROM sliders")->fetch_assoc();
    $sort = (int)$mx['mx'] + 10;

    $st = $db->prepare("INSERT INTO sliders (title,img,link,is_active,sort_order) VALUES (?,?,?,?,?)");
    $imgPath = $publicPrefix.$fname; $isActive = 1;
    $st->bind_param("sssii",$title,$imgPath,$link,$isActive,$sort);
    $ok = $st->execute(); $st->close();

    sl_flash($ok?'success':'error', $ok?'Slide ditambahkan.':'Gagal menambah slide.');
    sl_redirect('slider_manage.php');
  }

  // Toggle active
  if ($act === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);
    $db->query("UPDATE sliders SET is_active = 1 - is_active WHERE id=".$id);
    sl_flash('success','Status diperbarui.'); sl_redirect('slider_manage.php');
  }

  // Hapus
  if ($act === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $r  = $db->query("SELECT img FROM sliders WHERE id=".$id)->fetch_assoc();
    $db->query("DELETE FROM sliders WHERE id=".$id);
    // hapus file (opsional)
    if ($r && !empty($r['img'])) {
      $full = $rootPath.'/'.$r['img'];
      @unlink($full);
    }
    sl_flash('success','Slide dihapus.'); sl_redirect('slider_manage.php');
  }

  // Urut: up/down
  if ($act === 'move') {
    $id  = (int)($_POST['id'] ?? 0);
    $dir = ($_POST['dir'] ?? '')==='up' ? 'up' : 'down';
    $me  = $db->query("SELECT id,sort_order FROM sliders WHERE id=".$id)->fetch_assoc();
    if ($me) {
      if ($dir==='up') {
        $ne = $db->query("SELECT id,sort_order FROM sliders WHERE sort_order < ".$me['sort_order']." ORDER BY sort_order DESC LIMIT 1")->fetch_assoc();
      } else {
        $ne = $db->query("SELECT id,sort_order FROM sliders WHERE sort_order > ".$me['sort_order']." ORDER BY sort_order ASC LIMIT 1")->fetch_assoc();
      }
      if ($ne) {
        $db->begin_transaction();
        $db->query("UPDATE sliders SET sort_order=".$ne['sort_order']." WHERE id=".$me['id']);
        $db->query("UPDATE sliders SET sort_order=".$me['sort_order']." WHERE id=".$ne['id']);
        $db->commit();
      }
    }
    sl_flash('success','Urutan diperbarui.'); sl_redirect('slider_manage.php');
  }
}

// ====== FETCH DATA ======
$res = $db->query("SELECT * FROM sliders ORDER BY sort_order, id");
$rows = []; while($r = $res->fetch_assoc()) $rows[] = $r; $res->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Kelola Slider</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Core Style (selaras dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    /* Tambahan kecil untuk tabel & form di panel */
    .table-wrap { overflow:auto; border-radius:16px; border:1px solid rgba(226,232,240,.9); background:#fff; }
    table.pretty { width:100%; border-collapse:separate; border-spacing:0; }
    table.pretty thead th{
      text-align:left; font-weight:800; font-size:.9rem; color:#475569;
      background: linear-gradient(135deg, rgba(102,126,234,.10), rgba(118,75,162,.08));
      padding:.9rem 1rem; position:sticky; top:0;
    }
    table.pretty tbody td{ padding:.8rem 1rem; border-top:1px solid rgba(226,232,240,.8); color:#0f172a; }
    table.pretty tbody tr:hover{ background: rgba(102,126,234,.04); }
    .thumb{height:60px;max-width:160px;border:1px solid #e5e7eb;border-radius:10px;object-fit:cover; box-shadow: 0 2px 10px rgba(0,0,0,.04);}
    .row-actions{ display:flex; gap:.4rem; flex-wrap:wrap; }
    .grid-2 { display:grid; grid-template-columns: 2fr 1fr; gap:1rem; }
    @media (max-width: 900px){ .grid-2{ grid-template-columns:1fr; } }
    .form-soft label{ font-weight:700; color:#1e293b; margin-bottom:.4rem; display:block; }
    .form-soft input[type="text"],
    .form-soft input[type="url"],
    .form-soft input[type="file"]{
      width:100%; padding:.75rem .9rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      transition:border-color .2s ease, box-shadow .2s ease, transform .06s ease;
      box-shadow: 0 2px 10px rgba(0,0,0,.03);
    }
    .form-soft input:focus{
      border-color:#667eea; outline:none; box-shadow:0 0 0 4px rgba(102,126,234,.18);
    }
    .preview-box{ aspect-ratio: 16/6; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:14px;
      display:flex; align-items:center; justify-content:center; overflow:hidden; }
    .preview-box img{ width:100%; height:100%; object-fit:cover; display:none; }
    .alert-success, .alert-error {
      padding: 1rem 1.25rem; border-radius: 12px; font-weight: 600; margin-bottom: 1rem;
    }
    .alert-success { background: linear-gradient(135deg,#dcfce7,#bbf7d0); color:#065f46; border:1px solid #86efac; }
    .alert-error   { background: linear-gradient(135deg,#fee2e2,#fecaca); color:#991b1b; border:1px solid #fca5a5; }
    .muted{ color:#64748b; }
    .nowrap{ white-space:nowrap; }
  </style>
</head>
<body>
  <!-- SIDEBAR (pakai snippet yang sama) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-images"></i> Kelola Slider Beranda</h1>
      <a class="btn-primary" href="dashboard.php"><i class="fas fa-home"></i> Kembali Dashboard</a>
    </div>

    <?php if ($m=sl_flash('success')): ?>
      <div class="alert-success"><?= sl_e($m) ?></div>
    <?php endif; ?>
    <?php if ($m=sl_flash('error')): ?>
      <div class="alert-error"><?= sl_e($m) ?></div>
    <?php endif; ?>

    <!-- Panel Tambah Slide -->
    <div class="panel fade-in">
      <h3><i class="fas fa-plus-circle"></i> Tambah Slide</h3>
      <div class="grid-2">
        <form method="post" enctype="multipart/form-data" class="form-soft">
          <input type="hidden" name="sl_csrf" value="<?= sl_e($csrf) ?>">
          <input type="hidden" name="act" value="add">

          <label>Judul (opsional)</label>
          <input type="text" name="title" placeholder="Contoh: Banner Seminar Softskill">

          <label>Link (opsional)</label>
          <input type="text" name="link" placeholder="https://domain.com/halaman">

          <label>Gambar (JPG/PNG/WebP)</label>
          <input type="file" name="image" id="imgInput" accept="image/png,image/jpeg,image/webp" required>

          <div style="margin-top: .75rem; display:flex; gap:.6rem; justify-content:flex-end;">
            <button class="btn-yellow" type="reset"><i class="fas fa-rotate-left"></i> Reset</button>
            <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Tambahkan</button>
          </div>
        </form>

        <div>
          <div class="preview-box" id="previewBox">
            <img id="previewImg" alt="Preview">
            <div class="muted" id="previewHint"><i class="fas fa-image"></i> Preview gambar akan muncul di sini</div>
          </div>
          <div class="muted" style="margin-top:.6rem">Tips: ukuran lebar 1600–1920px biar tajam.</div>
        </div>
      </div>
    </div>

    <!-- Panel Daftar Slide -->
    <div class="panel fade-in">
      <h3><i class="fas fa-list"></i> Daftar Slide</h3>
      <div class="table-wrap">
        <table class="pretty">
          <thead>
            <tr>
              <th style="width:90px">Preview</th>
              <th>Judul</th>
              <th>Link</th>
              <th>Status</th>
              <th class="nowrap" style="width:160px">Urutan</th>
              <th class="nowrap" style="width:260px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)): ?>
              <tr><td colspan="6" class="muted">Belum ada slide.</td></tr>
            <?php else: foreach($rows as $r): ?>
              <tr>
                <td><img class="thumb" src="<?= sl_e('../'.$r['img']) ?>" alt="slide"></td>
                <td><?= $r['title'] ? sl_e($r['title']) : '<span class="muted">-</span>' ?></td>
                <td>
                  <?php if ($r['link']): ?>
                    <a target="_blank" href="<?= sl_e($r['link']) ?>"><?= sl_e($r['link']) ?></a>
                  <?php else: ?>
                    <span class="muted">-</span>
                  <?php endif; ?>
                </td>
                <td><?= $r['is_active'] ? '<span class="badge" style="background:#10b981;color:#fff;padding:.35rem .6rem;border-radius:8px;font-weight:700">Aktif</span>' : '<span class="badge" style="background:#94a3b8;color:#fff;padding:.35rem .6rem;border-radius:8px;font-weight:700">Nonaktif</span>' ?></td>
                <td class="nowrap">
                  <form method="post" class="d-inline" style="display:inline">
                    <input type="hidden" name="sl_csrf" value="<?= sl_e($csrf) ?>">
                    <input type="hidden" name="act" value="move">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="dir" value="up">
                    <button class="btn-yellow" title="Naikkan urutan" style="padding:.4rem .6rem"><i class="fas fa-arrow-up"></i></button>
                  </form>
                  <form method="post" class="d-inline" style="display:inline">
                    <input type="hidden" name="sl_csrf" value="<?= sl_e($csrf) ?>">
                    <input type="hidden" name="act" value="move">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="dir" value="down">
                    <button class="btn-yellow" title="Turunkan urutan" style="padding:.4rem .6rem"><i class="fas fa-arrow-down"></i></button>
                  </form>
                </td>
                <td>
                  <div class="row-actions">
                    <form method="post" class="d-inline" style="display:inline">
                      <input type="hidden" name="sl_csrf" value="<?= sl_e($csrf) ?>">
                      <input type="hidden" name="act" value="toggle">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="btn-primary" style="padding:.5rem .7rem">
                        <i class="fas <?= $r['is_active']?'fa-ban':'fa-check' ?>"></i>
                        <?= $r['is_active']?'Nonaktifkan':'Aktifkan' ?>
                      </button>
                    </form>
                    <form method="post" class="d-inline" style="display:inline" onsubmit="return confirm('Hapus slide ini? File gambar juga akan dihapus.')">
                      <input type="hidden" name="sl_csrf" value="<?= sl_e($csrf) ?>">
                      <input type="hidden" name="act" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="btn-yellow" style="padding:.5rem .7rem; background:linear-gradient(135deg,#ef4444,#dc2626)">
                        <i class="fas fa-trash"></i> Hapus
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Script interaksi global (dropdown dsb) -->
  <script src="dashboard.js" defer></script>
  <script>
    // Preview gambar saat pilih file
    const input = document.getElementById('imgInput');
    const box = document.getElementById('previewBox');
    const img = document.getElementById('previewImg');
    const hint = document.getElementById('previewHint');

    if (input) {
      input.addEventListener('change', () => {
        const f = input.files && input.files[0];
        if (!f) { img.style.display='none'; hint.style.display=''; img.src=''; return; }
        const url = URL.createObjectURL(f);
        img.src = url; img.onload = () => URL.revokeObjectURL(url);
        img.style.display='block'; if (hint) hint.style.display='none';
      });
    }
  </script>
</body>
</html>
