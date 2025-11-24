<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit; }

// === CSRF token ===
if (empty($_SESSION['evt_csrf'])) $_SESSION['evt_csrf'] = bin2hex(random_bytes(16));
$CSRF = $_SESSION['evt_csrf'];

// === Ambil data event ===
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); die('ID tidak valid.'); }

$stmt = $conn->prepare("SELECT id, title, content, image, location, start_date, end_date FROM events WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$event = $res->fetch_assoc();
$stmt->close();

if (!$event) { http_response_code(404); die('Event tidak ditemukan.'); }

// === helper aman ===
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function unlink_if_uploads($name){
  if (!$name) return;
  $base = realpath(dirname(__DIR__).'/uploads');
  $target = realpath(dirname(__DIR__).'/uploads/'.basename($name));
  if ($target && $base && str_starts_with($target, $base)) @unlink($target);
}

// === handle submit ===
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // CSRF
  $t = $_POST['evt_csrf'] ?? '';
  if (!hash_equals($CSRF, $t)) {
    $error = "CSRF token tidak valid.";
  } else {
    // Ambil input
    $title      = trim($_POST['title'] ?? '');
    $content    = trim($_POST['content'] ?? '');
    $location   = trim($_POST['location'] ?? '');
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date   = trim($_POST['end_date'] ?? '');
    $remove_img = !empty($_POST['remove_image']);

    // Validasi minimal
    if ($title === '' || $start_date === '') {
      $error = "Judul dan Tanggal Mulai wajib diisi.";
    } else {
      // siapkan image baru (optional)
      $newImageName = null;
      if (!$remove_img && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['image'];
        if ($f['error'] === UPLOAD_ERR_OK) {
          if ($f['size'] > 3*1024*1024) {
            $error = "Ukuran gambar maksimal 3MB.";
          } else {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($fi, $f['tmp_name']);
            finfo_close($fi);
            $allow = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            if (!isset($allow[$mime]) || @getimagesize($f['tmp_name']) === false) {
              $error = "Format gambar harus JPG/PNG/WebP.";
            } else {
              $ext = $allow[$mime];
              if (!is_dir(dirname(__DIR__).'/uploads')) @mkdir(dirname(__DIR__).'/uploads', 0777, true);
              $newImageName = time().'_'.bin2hex(random_bytes(3)).'.'.$ext;
              $dest = dirname(__DIR__).'/uploads/'.$newImageName;
              if (!move_uploaded_file($f['tmp_name'], $dest)) {
                $error = "Gagal menyimpan file gambar.";
              }
            }
          }
        } else {
          $error = "Upload gambar gagal (kode ".$f['error'].").";
        }
      }

      // Jika valid, rakit UPDATE dinamis (handle NULL & image)
      if ($error === '') {
        $fields = "title=?, content=?, location=?, start_date=?";
        $params = [$title, $content, $location, $start_date];
        $types  = "ssss";

        // end_date bisa null
        if ($end_date === '') {
          $fields .= ", end_date=NULL";
        } else {
          $fields .= ", end_date=?";
          $params[] = $end_date;
          $types   .= "s";
        }

        // image: hapus / ganti / tetap
        if ($remove_img) {
          $fields .= ", image=''";
        } elseif ($newImageName !== null) {
          $fields .= ", image=?";
          $params[] = $newImageName;
          $types   .= "s";
        }

        $params[] = $id;
        $types   .= "i";

        $sql = "UPDATE events SET $fields WHERE id=?";
        $upd = $conn->prepare($sql);
        $upd->bind_param($types, ...$params);
        $ok = $upd->execute();
        $err = $upd->error;
        $upd->close();

        if ($ok) {
          // bersihkan file lama jika perlu
          if ($remove_img && !empty($event['image'])) unlink_if_uploads($event['image']);
          if ($newImageName !== null && !empty($event['image'])) unlink_if_uploads($event['image']);

          // refresh data untuk tampilan
          $stmt = $conn->prepare("SELECT id, title, content, image, location, start_date, end_date FROM events WHERE id = ?");
          $stmt->bind_param("i", $id);
          $stmt->execute();
          $event = $stmt->get_result()->fetch_assoc();
          $stmt->close();

          $success = "Event berhasil diupdate.";
        } else {
          $error = "Gagal update event: ".$err;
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
  <title>Edit Event</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    .soft-input{
      width:100%; padding:.9rem 1rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03);
      transition:border-color .2s ease, box-shadow .2s ease;
      font-size:.95rem;
    }
    .soft-input:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
    textarea.soft-input{ min-height:140px; resize:vertical; }
    .grid{ display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
    @media (max-width: 980px){ .grid{ grid-template-columns:1fr; } }
    .msg{ padding:.9rem 1rem; border-radius:12px; font-weight:600; }
    .msg-ok{ background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .msg-err{ background:#fdecea; border:1px solid #f5c2c7; color:#842029; }
    .preview{ background:#0b1022; border-radius:16px; overflow:hidden; border:1px solid rgba(226,232,240,.5); display:flex; align-items:center; justify-content:center; aspect-ratio:16/9; }
    .preview img{ width:100%; height:100%; object-fit:cover; display:block; }
    .hint{ font-size:.85rem; color:#64748b; margin-top:.35rem; }
    .form-row{ display:flex; flex-direction:column; gap:.8rem; }
    .checkline{ display:flex; align-items:center; gap:.5rem; margin-top:.3rem; }
  </style>
</head>
<body>

<!-- SIDEBAR (pakai snippet yang kamu minta) -->
<?php include __DIR__ . '/partials/sidebar.php'; ?>


<!-- MAIN CONTENT -->
<div class="main-content">
  <div class="header">
    <h1><i class="fas fa-pen-to-square"></i> Edit Event</h1>
    <a href="semua_event.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali ke Daftar</a>
  </div>

  <?php if ($success): ?>
    <div class="panel fade-in"><div class="msg msg-ok"><i class="fas fa-check-circle"></i> <?= h($success) ?></div></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="panel fade-in"><div class="msg msg-err"><i class="fas fa-exclamation-triangle"></i> <?= h($error) ?></div></div>
  <?php endif; ?>

  <div class="panel fade-in">
    <form method="post" enctype="multipart/form-data" class="form-row">
      <input type="hidden" name="evt_csrf" value="<?= h($CSRF) ?>">

      <label for="title" style="font-weight:700;color:#334155;">Judul</label>
      <input id="title" name="title" type="text" class="soft-input" required value="<?= h($event['title']) ?>">

      <label for="content" style="font-weight:700;color:#334155;">Konten</label>
      <textarea id="content" name="content" class="soft-input" required><?= h($event['content']) ?></textarea>

      <div class="grid">
        <div>
          <label for="location" style="font-weight:700;color:#334155;">Lokasi</label>
          <input id="location" name="location" type="text" class="soft-input" required value="<?= h($event['location']) ?>">
        </div>
        <div>
          <label for="start_date" style="font-weight:700;color:#334155;">Tanggal Mulai</label>
          <input id="start_date" name="start_date" type="date" class="soft-input" required value="<?= h($event['start_date']) ?>">
        </div>
      </div>

      <div class="grid">
        <div>
          <label for="end_date" style="font-weight:700;color:#334155;">Tanggal Selesai (opsional)</label>
          <input id="end_date" name="end_date" type="date" class="soft-input" value="<?= h((string)$event['end_date']) ?>">
          <div class="hint">Kosongkan jika hanya 1 hari.</div>
        </div>

        <div>
          <label style="font-weight:700;color:#334155;">Gambar</label>
          <div class="grid" style="grid-template-columns:1fr;gap:.6rem;">
            <div class="preview" id="imgPreviewBox">
              <?php if (!empty($event['image'])): ?>
                <img id="imgPreview" src="../uploads/<?= h($event['image']) ?>" alt="preview">
              <?php else: ?>
                <img id="imgPreview" src="" alt="preview" style="display:none;">
                <span style="color:#cbd5e1">Belum ada gambar</span>
              <?php endif; ?>
            </div>
            <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" class="soft-input">
            <?php if (!empty($event['image'])): ?>
              <label class="checkline"><input type="checkbox" name="remove_image" value="1"> Hapus gambar saat ini</label>
            <?php endif; ?>
            <div class="hint">Maks 3MB, format JPG/PNG/WebP.</div>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:.6rem;">
        <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Simpan Perubahan</button>
        <a class="btn-yellow" href="semua_event.php"><i class="fas fa-list-ul"></i> Kembali</a>
      </div>
    </form>
  </div>
</div>

<!-- JS: Dropdown sidebar (scoped) + preview gambar -->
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
