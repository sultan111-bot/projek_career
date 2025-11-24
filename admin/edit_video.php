<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit; }

// CSRF token
if (empty($_SESSION['vid_csrf'])) $_SESSION['vid_csrf'] = bin2hex(random_bytes(16));
$CSRF = $_SESSION['vid_csrf'];

// Ambil ID & data video
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); die('ID tidak valid.'); }

$stmt = $conn->prepare("SELECT id, youtube_id, title, uploaded_at FROM videos WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$video = $res->fetch_assoc();
$stmt->close();

if (!$video) { http_response_code(404); die('Data video tidak ditemukan.'); }

// Helper: ambil ID dari URL/ID
function yt_id_from_input($str) {
  $str = trim($str);
  // Jika sudah 11 char dan alnum/underscore/hyphen, anggap ID
  if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $str)) return $str;
  // Coba regex URL umum
  if (preg_match('/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:watch\?v=|embed\/|v\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i', $str, $m)) {
    return $m[1];
  }
  return null;
}

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF
    $t = $_POST['vid_csrf'] ?? '';
    if (!hash_equals($CSRF, $t)) {
      $error = "CSRF token tidak valid.";
    } else {
      $input = $_POST['youtube_input'] ?? '';
      $newId = yt_id_from_input($input);
      if (!$newId) {
        $error = "URL/ID YouTube tidak valid.";
      } else {
        // Optional: ambil judul dari oEmbed (kalau gagal, tetap update ID saja)
        $newTitle = $video['title'] ?? '';
        $oembedUrl = "https://www.youtube.com/oembed?url=https://www.youtube.com/watch?v=".$newId."&format=json";
        $ctx = stream_context_create(['http' => ['timeout' => 4]]);
        $raw = @file_get_contents($oembedUrl, false, $ctx);
        if ($raw !== false) {
          $info = json_decode($raw, true);
          if (!empty($info['title'])) $newTitle = $info['title'];
        }

        $upd = $conn->prepare("UPDATE videos SET youtube_id = ?, title = ? WHERE id = ?");
        $upd->bind_param("ssi", $newId, $newTitle, $id);
        if ($upd->execute()) {
          $success = "Video berhasil diupdate.";
          $video['youtube_id'] = $newId;
          $video['title'] = $newTitle;
        } else {
          $error = "Gagal update video: ".$conn->error;
        }
        $upd->close();
      }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Video YouTube</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    /* Sedikit bumbu biar rapi */
    .soft-input{
      width:100%; padding:.9rem 1rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03);
      transition:border-color .2s ease, box-shadow .2s ease;
      font-size: .95rem;
    }
    .soft-input:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
    .hint{ font-size:.85rem; color:#64748b; margin-top:.4rem; }
    .preview{
      background:#0b1022; border-radius:16px; overflow:hidden;
      border:1px solid rgba(226,232,240,.5);
    }
    .badge-soft{
      display:inline-flex; align-items:center; gap:.4rem;
      padding:.35rem .6rem; border-radius:999px; font-size:.8rem; font-weight:700;
      background:linear-gradient(135deg,#eef2ff,#f5f3ff); color:#4f46e5; border:1px solid #e5e7eb;
    }
    .msg{ padding:.8rem 1rem; border-radius:12px; font-weight:600; }
    .msg-ok{ background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
    .msg-err{ background:#fdecea; border:1px solid #f5c2c7; color:#842029; }
    .row{ display:grid; grid-template-columns:1.2fr .8fr; gap:1rem; }
    @media (max-width: 900px){ .row{ grid-template-columns:1fr; } }
  </style>
</head>
<body>

<!-- SIDEBAR (sesuai snippet sidebar kamu) -->
<?php include __DIR__ . '/partials/sidebar.php'; ?>


<!-- MAIN CONTENT -->
<div class="main-content">
  <div class="header">
    <h1><i class="fab fa-youtube"></i> Edit Video YouTube</h1>
    <a href="semua_video.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali ke Daftar</a>
  </div>

  <?php if ($success): ?>
    <div class="panel fade-in"><div class="msg msg-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="panel fade-in"><div class="msg msg-err"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div></div>
  <?php endif; ?>

  <div class="panel fade-in">
    <div class="row">
      <form method="post" class="form-col" style="display:flex;flex-direction:column;gap:.9rem;">
        <input type="hidden" name="vid_csrf" value="<?= htmlspecialchars($CSRF, ENT_QUOTES, 'UTF-8') ?>">
        <label for="youtube_input" style="font-weight:700;color:#334155;">YouTube URL / ID</label>
        <input
          id="youtube_input"
          class="soft-input"
          type="text"
          name="youtube_input"
          placeholder="Tempel URL (https://youtu.be/xxxx) atau ID 11 karakter"
          value="<?= htmlspecialchars($video['youtube_id'], ENT_QUOTES, 'UTF-8') ?>"
        >
        <div class="hint">
          Format yang didukung: <span class="badge-soft"><i class="fas fa-link"></i> watch?v=</span>,
          <span class="badge-soft">youtu.be/</span>, <span class="badge-soft">embed/</span>, atau langsung 11 char ID.
        </div>

        <?php if (!empty($video['title'])): ?>
          <div class="hint" style="margin-top:.2rem;">Judul saat ini: <b><?= htmlspecialchars($video['title'], ENT_QUOTES, 'UTF-8') ?></b></div>
        <?php endif; ?>

        <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:.5rem;">
          <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Update</button>
          <a class="btn-yellow" href="semua_video.php"><i class="fas fa-list-ul"></i> Daftar Video</a>
        </div>
      </form>

      <div class="preview">
        <iframe id="ytPreview"
          style="width:100%;aspect-ratio:16/9;border:0;"
          src="https://www.youtube.com/embed/<?= htmlspecialchars($video['youtube_id'], ENT_QUOTES, 'UTF-8') ?>"
          allowfullscreen>
        </iframe>
      </div>
    </div>
  </div>
</div>

<!-- JS: Dropdown sidebar (scoped) + live preview -->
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
