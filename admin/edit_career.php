<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit; }

// === CSRF token ===
if (empty($_SESSION['career_csrf'])) $_SESSION['career_csrf'] = bin2hex(random_bytes(16));
$CSRF = $_SESSION['career_csrf'];

// === helper aman ===
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ensure_upload_dir($sub=''){
  $base = dirname(__DIR__).'/uploads';
  if (!is_dir($base)) @mkdir($base, 0777, true);
  if ($sub) {
    $dir = $base.'/'.$sub;
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
  }
}
function unlink_if_local($rel){
  if (!$rel) return;
  $abs = realpath(dirname(__DIR__).'/uploads/'.basename($rel));
  $base = realpath(dirname(__DIR__).'/uploads');
  if ($abs && $base && str_starts_with($abs, $base)) @unlink($abs);
}
function upload_image($field){
  if (empty($_FILES[$field]['name']) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return [true, null]; // no new file
  $f = $_FILES[$field];
  if ($f['error'] !== UPLOAD_ERR_OK) return [false, 'Upload gagal (kode '.$f['error'].').'];
  if ($f['size'] > 5*1024*1024) return [false, 'Ukuran maks 5MB.'];
  $fi = finfo_open(FILEINFO_MIME_TYPE); $mime = finfo_file($fi, $f['tmp_name']); finfo_close($fi);
  $allow = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if (!isset($allow[$mime]) || @getimagesize($f['tmp_name'])===false) return [false,'Format harus JPG/PNG/WebP.'];
  $ext = $allow[$mime];
  ensure_upload_dir();
  $name = time().'_'.bin2hex(random_bytes(3)).'.'.$ext;
  $dest = dirname(__DIR__).'/uploads/'.$name;
  if (!move_uploaded_file($f['tmp_name'], $dest)) return [false, 'Gagal menyimpan file.'];
  return [true, $name];
}

// === Ambil data career ===
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id<=0){ http_response_code(400); die('ID tidak valid.'); }

$stmt = $conn->prepare("SELECT id, title, description, deadline, contact_email, wa, logo, image FROM careers WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
$stmt->close();

if (!$row){ http_response_code(404); die('Data tidak ditemukan.'); }

$success = $error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {
  // CSRF
  $t = $_POST['career_csrf'] ?? '';
  if (!hash_equals($CSRF, $t)) {
    $error = 'CSRF token tidak valid.';
  } else {
    $title         = trim($_POST['title'] ?? '');
    $description   = trim($_POST['description'] ?? '');
    $deadline      = trim($_POST['deadline'] ?? '');
    $contact_email = trim($_POST['contact_email'] ?? '');
    $wa            = trim($_POST['wa'] ?? '');
    $remove_logo   = !empty($_POST['remove_logo']);
    $remove_image  = !empty($_POST['remove_image']);

    if ($title==='' || $description==='' || $contact_email==='') {
      $error = 'Judul, Deskripsi, dan Email wajib diisi.';
    } else {
      // upload baru (opsional)
      [$okL, $newLogo]   = upload_image('logo');
      [$okI, $newImage]  = upload_image('image');
      if (!$okL) $error = $newLogo;
      if (!$okI) $error = $newImage;

      if ($error==='') {
        // build UPDATE dinamis
        $fields = "title=?, description=?, contact_email=?, wa=?";
        $types  = "ssss";
        $params = [$title, $description, $contact_email, $wa];

        // deadline boleh kosong -> NULL
        if ($deadline==='') {
          $fields .= ", deadline=NULL";
        } else {
          $fields .= ", deadline=?";
          $types  .= "s";
          $params[] = $deadline;
        }

        // logo
        if ($remove_logo) {
          $fields .= ", logo=''";
        } elseif ($newLogo !== null) {
          $fields .= ", logo=?";
          $types  .= "s";
          $params[] = $newLogo;
        }

        // image
        if ($remove_image) {
          $fields .= ", image=''";
        } elseif ($newImage !== null) {
          $fields .= ", image=?";
          $types  .= "s";
          $params[] = $newImage;
        }

        $fields .= " WHERE id=?";
        $types  .= "i";
        $params[] = $id;

        $sql = "UPDATE careers SET $fields";
        $upd = $conn->prepare($sql);
        $upd->bind_param($types, ...$params);
        $ok = $upd->execute();
        $err= $upd->error;
        $upd->close();

        if ($ok) {
          // hapus file lama kalau diganti/hapus
          if (($remove_logo || $newLogo!==null) && !empty($row['logo'])) unlink_if_local($row['logo']);
          if (($remove_image|| $newImage!==null) && !empty($row['image'])) unlink_if_local($row['image']);

          // refresh data untuk tampilan
          $stmt = $conn->prepare("SELECT id, title, description, deadline, contact_email, wa, logo, image FROM careers WHERE id=?");
          $stmt->bind_param("i",$id); $stmt->execute();
          $row = $stmt->get_result()->fetch_assoc();
          $stmt->close();

          $success = 'Data berhasil diperbarui.';
        } else {
          $error = 'Gagal memperbarui: '.$err;
        }
      }
    }
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Career</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    .soft-input{width:100%;padding:.9rem 1rem;border-radius:12px;border:1px solid rgba(226,232,240,.9);background:#fff;color:#0f172a;box-shadow:0 2px 10px rgba(0,0,0,.03);transition:border-color .2s,box-shadow .2s;font-size:.95rem}
    .soft-input:focus{outline:none;border-color:#667eea;box-shadow:0 0 0 4px rgba(102,126,234,.18)}
    textarea.soft-input{min-height:140px;resize:vertical}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
    @media (max-width: 980px){.grid{grid-template-columns:1fr}}
    .msg{padding:.9rem 1rem;border-radius:12px;font-weight:600}
    .msg-ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46}
    .msg-err{background:#fdecea;border:1px solid #f5c2c7;color:#842029}
    .preview{background:#0b1022;border-radius:16px;overflow:hidden;border:1px solid rgba(226,232,240,.5);display:flex;align-items:center;justify-content:center;aspect-ratio:16/9}
    .preview img{width:100%;height:100%;object-fit:cover;display:block}
    .hint{font-size:.85rem;color:#64748b;margin-top:.35rem}
    .checkline{display:flex;align-items:center;gap:.5rem;margin-top:.3rem}
  </style>
</head>
<body>

<!-- SIDEBAR (pakai snippet yang sama) -->
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<!-- MAIN -->
<div class="main-content">
  <div class="header">
    <h1><i class="fas fa-briefcase"></i> Edit Career</h1>
    <a href="semua_career.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali ke Daftar</a>
  </div>

  <?php if ($success): ?><div class="panel fade-in"><div class="msg msg-ok"><i class="fas fa-check-circle"></i> <?= h($success) ?></div></div><?php endif; ?>
  <?php if ($error):   ?><div class="panel fade-in"><div class="msg msg-err"><i class="fas fa-exclamation-triangle"></i> <?= h($error) ?></div></div><?php endif; ?>

  <div class="panel fade-in">
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="career_csrf" value="<?= h($CSRF) ?>">

      <label style="font-weight:700;color:#334155;">Judul</label>
      <input class="soft-input" type="text" name="title" required value="<?= h($row['title']) ?>">

      <label style="font-weight:700;color:#334155;">Deskripsi</label>
      <textarea class="soft-input" name="description" required><?= h($row['description']) ?></textarea>

      <div class="grid">
        <div>
          <label style="font-weight:700;color:#334155;">Deadline (opsional)</label>
          <input class="soft-input" type="date" name="deadline" value="<?= h((string)$row['deadline']) ?>">
          <div class="hint">Kosongkan kalau tidak ada batas waktu.</div>
        </div>
        <div>
          <label style="font-weight:700;color:#334155;">Email untuk Apply</label>
          <input class="soft-input" type="email" name="contact_email" required value="<?= h($row['contact_email']) ?>">
        </div>
      </div>

      <div class="grid">
        <div>
          <label style="font-weight:700;color:#334155;">WhatsApp (opsional)</label>
          <input class="soft-input" type="text" name="wa" value="<?= h($row['wa']) ?>">
        </div>
      </div>

      <div class="grid">
        <div>
          <label style="font-weight:700;color:#334155;">Logo Perusahaan</label>
          <div class="preview" id="logoBox">
            <?php if (!empty($row['logo'])): ?>
              <img id="logoPreview" src="../uploads/<?= h($row['logo']) ?>" alt="logo">
            <?php else: ?>
              <img id="logoPreview" src="" alt="logo" style="display:none;">
              <span style="color:#cbd5e1">Belum ada logo</span>
            <?php endif; ?>
          </div>
          <input class="soft-input" type="file" name="logo" id="logo" accept="image/jpeg,image/png,image/webp">
          <?php if (!empty($row['logo'])): ?>
            <label class="checkline"><input type="checkbox" name="remove_logo" value="1"> Hapus logo saat ini</label>
          <?php endif; ?>
          <div class="hint">Maks 5MB, JPG/PNG/WebP.</div>
        </div>

        <div>
          <label style="font-weight:700;color:#334155;">Gambar Detail</label>
          <div class="preview" id="imgBox">
            <?php if (!empty($row['image'])): ?>
              <img id="imgPreview" src="../uploads/<?= h($row['image']) ?>" alt="image">
            <?php else: ?>
              <img id="imgPreview" src="" alt="image" style="display:none;">
              <span style="color:#cbd5e1">Belum ada gambar</span>
            <?php endif; ?>
          </div>
          <input class="soft-input" type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp">
          <?php if (!empty($row['image'])): ?>
            <label class="checkline"><input type="checkbox" name="remove_image" value="1"> Hapus gambar saat ini</label>
          <?php endif; ?>
          <div class="hint">Maks 5MB, JPG/PNG/WebP.</div>
        </div>
      </div>

      <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:.6rem;">
        <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Simpan Perubahan</button>
        <a class="btn-yellow" href="semua_career.php"><i class="fas fa-list-ul"></i> Kembali</a>
      </div>
    </form>
  </div>
</div>

<!-- JS: Sidebar dropdown + preview file -->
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
