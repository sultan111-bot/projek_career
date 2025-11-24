<?php
// admin/desc_images_manage.php
include_once __DIR__ . '/cek_login.php';
include '../includes/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit; }

// ===== CSRF =====
if (empty($_SESSION['desc_csrf'])) $_SESSION['desc_csrf'] = bin2hex(random_bytes(16));
$CSRF = $_SESSION['desc_csrf'];

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// ==== ensure tabel + seed 2 slot ====
$conn->query("CREATE TABLE IF NOT EXISTS homepage_desc_images(
  id INT AUTO_INCREMENT PRIMARY KEY,
  slot ENUM('main','side') UNIQUE NOT NULL,
  title VARCHAR(191) NULL,
  alt_text VARCHAR(191) NULL,
  img VARCHAR(255) NOT NULL DEFAULT '',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$have = $conn->query("SELECT slot FROM homepage_desc_images")->fetch_all(MYSQLI_ASSOC);
$slots = array_column($have, 'slot');
if (!in_array('main',$slots,true))  $conn->query("INSERT IGNORE INTO homepage_desc_images(slot) VALUES('main')");
if (!in_array('side',$slots,true))  $conn->query("INSERT IGNORE INTO homepage_desc_images(slot) VALUES('side')");

// ==== upload helpers ====
$uploadDir = dirname(__DIR__).'/uploads/desc';
if (!is_dir($uploadDir)) @mkdir($uploadDir,0777,true);

function delete_rel_if_local($rel){
  if ($rel && strpos($rel,'uploads/desc/')===0){
    $abs = dirname(__DIR__).'/'.$rel;
    if (is_file($abs)) @unlink($abs);
  }
}

function handle_upload($field){
  if (empty($_FILES[$field]['name']) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) {
    return [false, 'Pilih file gambar.'];
  }
  $f = $_FILES[$field];
  if ($f['error'] !== UPLOAD_ERR_OK) return [false,'Upload gagal (kode '.$f['error'].').'];
  // Baris validasi 5MB dihapus

  $fi = finfo_open(FILEINFO_MIME_TYPE);
  $mime = finfo_file($fi,$f['tmp_name']);
  finfo_close($fi);

  $map = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if (!isset($map[$mime])) return [false,'Hanya JPG/PNG/WebP.'];
  if (!@getimagesize($f['tmp_name'])) return [false,'File bukan gambar.'];

  $ext = $map[$mime];
  $name = 'desc_'.date('Ymd_His').'_' . bin2hex(random_bytes(3)) . '.' . $ext;
  global $uploadDir;
  $dest = rtrim($uploadDir,'/').'/'.$name;

  if (!move_uploaded_file($f['tmp_name'], $dest)) return [false,'Gagal menyimpan file.'];
  return [true, 'uploads/desc/'.$name];
}

// ==== actions ====
$success = $error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {
  // CSRF
  if (!hash_equals($CSRF, (string)($_POST['desc_csrf'] ?? ''))) {
    $error = 'CSRF token tidak valid.';
  } else {
    $slot = ($_POST['slot'] ?? '') === 'side' ? 'side' : 'main';
    $escSlot = $conn->real_escape_string($slot);

    // Hapus
    if (isset($_POST['delete'])) {
      $res = $conn->query("SELECT img FROM homepage_desc_images WHERE slot='$escSlot'")->fetch_assoc();
      $old = $res['img'] ?? '';
      delete_rel_if_local($old);

      $stmt = $conn->prepare("UPDATE homepage_desc_images SET img='' WHERE slot=?");
      $stmt->bind_param('s',$slot);
      $stmt->execute(); $stmt->close();

      $success = "Gambar $slot dihapus.";
    } else {
      // Upload baru
      [$ok,$rel] = handle_upload('img');
      if (!$ok) {
        $error = $rel;
      } else {
        // hapus lama
        $row = $conn->query("SELECT img FROM homepage_desc_images WHERE slot='$escSlot'")->fetch_assoc();
        delete_rel_if_local($row['img'] ?? '');

        $stmt = $conn->prepare("UPDATE homepage_desc_images SET img=? WHERE slot=?");
        $stmt->bind_param('ss',$rel,$slot);
        $stmt->execute(); $stmt->close();

        $success = "Gambar $slot diperbarui.";
      }
    }
  }
}

// ambil data
$rows = [];
$r = $conn->query("SELECT slot,title,alt_text,img,updated_at FROM homepage_desc_images ORDER BY FIELD(slot,'main','side')");
while($x=$r->fetch_assoc()) $rows[$x['slot']]=$x;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Kelola Foto Deskripsi</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">

  <style>
    .grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(320px,1fr)); gap:1rem; }
    .card-soft {
      background: rgba(255,255,255,0.95);
      border: 1px solid rgba(226,232,240,.8);
      border-radius: 16px; padding: 1rem;
      box-shadow: 0 8px 24px rgba(2,6,23,0.06);
    }
    .preview {
      aspect-ratio: 16/9; border-radius: 12px; overflow: hidden;
      border: 1px solid rgba(226,232,240,.9);
      background: #0b1022;
      display:flex; align-items:center; justify-content:center;
      margin-bottom: .75rem;
    }
    .preview img { width:100%; height:100%; object-fit:cover; display:block; }
    .btn-outline-red {
      background: transparent;
      border:1px solid #ef4444; color:#ef4444;
      padding:.6rem .9rem; border-radius:12px; font-weight:600; cursor:pointer;
      transition: transform .15s ease, box-shadow .2s ease, background .2s ease, color .2s ease;
    }
    .btn-outline-red:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(239,68,68,.25), 0 1px 0 rgba(255,255,255,.6) inset;
      background: rgba(239,68,68,.08);
      color:#b91c1c;
    }
    .hint { font-size:.85rem; color:#64748b; }
    .actions { display:flex; gap:.6rem; flex-wrap:wrap; }
    .panel h3 { margin:0 0 .5rem; font-weight:700; color:#1e293b; }
    .slot-label { font-weight:700; color:#334155; margin-bottom:.25rem; }
  </style>
</head>
<body>
  <!-- SIDEBAR -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>


  <!-- MAIN -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-image"></i> Kelola Foto Deskripsi</h1>
      <a href="dashboard.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali Dashboard</a>
    </div>

    <?php if ($success): ?>
      <div class="panel fade-in"><div class="alert alert-warning" style="background:linear-gradient(135deg,#ecfdf5,#d1fae5);border:1px solid #a7f3d0;color:#065f46">
        <span><i class="fas fa-check-circle"></i> <?= e($success) ?></span>
      </div></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="panel fade-in"><div class="alert alert-warning" style="background:linear-gradient(135deg,#fdecea,#f8d7da);border:1px solid #f5c2c7;color:#842029">
        <span><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></span>
      </div></div>
    <?php endif; ?>

    <div class="panel fade-in">
      <div class="grid">
        <?php
          $labels = ['main'=>'Gambar Utama (kiri besar)', 'side'=>'Gambar Samping (kanan kecil)'];
          foreach ($labels as $slot => $label):
            $img = $rows[$slot]['img'] ?? '';
        ?>
          <div class="card-soft">
            <div class="slot-label"><?= e($label) ?></div>
            <div class="preview" id="preview-<?= e($slot) ?>">
              <?php if ($img): ?>
                <img src="../<?= e($img) ?>" alt="preview" id="img-<?= e($slot) ?>">
              <?php else: ?>
                <img src="" alt="preview" id="img-<?= e($slot) ?>" style="display:none;">
                <span style="color:#94a3b8">Belum ada gambar</span>
              <?php endif; ?>
            </div>

            <form method="post" enctype="multipart/form-data" class="actions">
              <input type="hidden" name="desc_csrf" value="<?= e($CSRF) ?>">
              <input type="hidden" name="slot" value="<?= e($slot) ?>">
              <input type="file" name="img" accept="image/jpeg,image/png,image/webp"
                     id="file-<?= e($slot) ?>"
                     style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:.55rem .75rem;flex:1">
              <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Simpan</button>
            </form>

            <?php if ($img): ?>
              <form method="post" class="actions" onsubmit="return confirm('Hapus gambar slot <?= e($slot) ?>?')">
                <input type="hidden" name="desc_csrf" value="<?= e($CSRF) ?>">
                <input type="hidden" name="slot" value="<?= e($slot) ?>">
                <input type="hidden" name="delete" value="1">
                <button class="btn-outline-red" type="submit"><i class="fas fa-trash"></i> Hapus</button>
              </form>
            <?php endif; ?>

            <div class="hint">Rekomendasi: 1920×1080, JPG/PNG/WebP ≤ 5MB. Slot <b><?= e($slot) ?></b> tampil di
              <?= $slot==='main' ? 'kiri besar' : 'kanan kecil' ?> pada halaman depan.</div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- JS: Sidebar dropdown + live preview -->
<!-- JS global untuk sidebar -->
<script src="dashboard.js" defer></script>

<!-- Filter judul berita (simple, tanpa regex) -->
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const filterInput = document.getElementById('filterInput');
    const grid = document.getElementById('newsGrid');
    if (!filterInput || !grid) return;

    filterInput.addEventListener('input', () => {
      const q = filterInput.value.toLowerCase().trim();
      grid.querySelectorAll('.news-card').forEach(card => {
        const title = (card.getAttribute('data-title') || '').toLowerCase();
        card.style.display = title.includes(q) ? '' : 'none';
      });
    });
  });
</script>

</body>
</html>
