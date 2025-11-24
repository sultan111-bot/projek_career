<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit; }

// ===== CSRF =====
if (empty($_SESSION['news_csrf'])) $_SESSION['news_csrf'] = bin2hex(random_bytes(16));
$CSRF = $_SESSION['news_csrf'];

// ===== Helpers =====
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ensure_news_dir(){
  $dir = dirname(__DIR__) . '/uploads/news';
  if (!is_dir($dir)) @mkdir($dir, 0777, true);
  return $dir;
}
function upload_news_image($field){
  if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return [true, null]; // optional
  $f = $_FILES[$field];
  if ($f['error'] !== UPLOAD_ERR_OK) return [false, 'Upload gagal (kode '.$f['error'].').'];
  if ($f['size'] > 5*1024*1024)     return [false, 'Ukuran maksimum 5MB.'];

  $fi = finfo_open(FILEINFO_MIME_TYPE);
  $mime = finfo_file($fi, $f['tmp_name']);
  finfo_close($fi);

  $map = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if (!isset($map[$mime]) || @getimagesize($f['tmp_name'])===false) return [false,'Format harus JPG/PNG/WebP.'];

  $ext = $map[$mime];
  $name = 'news_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.'.$ext;

  $dir = ensure_news_dir();
  $dest = rtrim($dir,'/').'/'.$name;
  if (!move_uploaded_file($f['tmp_name'], $dest)) return [false,'Gagal menyimpan file.'];

  // kita simpan di DB hanya filename (biar konsisten dengan halaman list)
  return [true, $name];
}
function delete_if_exists($filename){
  if (!$filename) return;
  $file = ensure_news_dir().'/'.$filename;
  if (is_file($file)) @unlink($file);
}

// ===== Ambil data =====
if (!isset($_GET['id'])) { http_response_code(400); die('ID berita tidak ditemukan.'); }
$id = (int)$_GET['id'];
$stmt = $conn->prepare("SELECT id, title, date, content, image FROM news WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$news = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$news) { http_response_code(404); die('Berita tidak ditemukan.'); }

$success = $error = '';

// ===== Update =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // CSRF
  if (!hash_equals($CSRF, (string)($_POST['news_csrf'] ?? ''))) {
    $error = 'CSRF token tidak valid.';
  } else {
    $title   = trim($_POST['title']   ?? '');
    $date    = trim($_POST['date']    ?? '');
    $content = trim($_POST['content'] ?? '');
    $remove  = !empty($_POST['remove_image']);

    if ($title === '' || $date === '' || $content === '') {
      $error = 'Judul, Tanggal, dan Konten wajib diisi.';
    } else {
      [$ok,$newImg] = upload_news_image('image');
      if (!$ok) {
        $error = $newImg;
      } else {
        // jika centang hapus, atau upload gambar baru -> hapus lama
        $finalImg = $news['image'];
        if ($remove) {
          delete_if_exists($news['image']);
          $finalImg = '';
        }
        if ($newImg !== null) {
          delete_if_exists($news['image']);
          $finalImg = $newImg;
        }

        $stmt = $conn->prepare("UPDATE news SET title=?, date=?, content=?, image=? WHERE id=?");
        $stmt->bind_param("ssssi", $title, $date, $content, $finalImg, $id);
        $ok = $stmt->execute();
        $err= $stmt->error;
        $stmt->close();

        if ($ok) {
          // refresh data
          $stmt = $conn->prepare("SELECT id, title, date, content, image FROM news WHERE id=?");
          $stmt->bind_param("i", $id);
          $stmt->execute();
          $news = $stmt->get_result()->fetch_assoc();
          $stmt->close();
          $success = 'Berita berhasil diperbarui.';
        } else {
          $error = 'Gagal memperbarui: '.$err;
        }
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Edit Berita</title>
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
    textarea.soft-input{min-height:160px;resize:vertical}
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
    <h1><i class="fas fa-newspaper"></i> Edit Berita</h1>
    <a href="semua_berita.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali ke Daftar</a>
  </div>

  <?php if ($success): ?><div class="panel fade-in"><div class="msg msg-ok"><i class="fas fa-check-circle"></i> <?= h($success) ?></div></div><?php endif; ?>
  <?php if ($error):   ?><div class="panel fade-in"><div class="msg msg-err"><i class="fas fa-exclamation-triangle"></i> <?= h($error) ?></div></div><?php endif; ?>

  <div class="panel fade-in">
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="news_csrf" value="<?= h($CSRF) ?>">

      <label style="font-weight:700;color:#334155;">Judul</label>
      <input class="soft-input" type="text" name="title" value="<?= h($news['title']) ?>" required>

      <div class="grid">
        <div>
          <label style="font-weight:700;color:#334155;">Tanggal</label>
          <input class="soft-input" type="date" name="date" value="<?= h($news['date']) ?>" required>
        </div>
      </div>

      <label style="font-weight:700;color:#334155;">Konten</label>
      <textarea class="soft-input" name="content" required><?= h($news['content']) ?></textarea>

      <div class="grid" style="margin-top:.5rem">
        <div>
          <label style="font-weight:700;color:#334155;">Gambar Berita</label>
          <div class="preview" id="imgBox">
            <?php if (!empty($news['image'])): ?>
              <img id="imgPreview" src="../uploads/news/<?= h($news['image']) ?>" alt="gambar">
            <?php else: ?>
              <img id="imgPreview" src="" alt="gambar" style="display:none;">
              <span style="color:#cbd5e1">Belum ada gambar</span>
            <?php endif; ?>
          </div>
          <input class="soft-input" type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp">
          <?php if (!empty($news['image'])): ?>
            <label class="checkline"><input type="checkbox" name="remove_image" value="1"> Hapus gambar saat ini</label>
          <?php endif; ?>
          <div class="hint">JPG/PNG/WebP, maks 5MB.</div>
        </div>
      </div>

      <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:1rem;">
        <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Simpan Perubahan</button>
        <a class="btn-yellow" href="semua_berita.php"><i class="fas fa-list-ul"></i> Kembali</a>
      </div>
    </form>
  </div>
</div>

<!-- JS: Sidebar dropdown + preview -->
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
