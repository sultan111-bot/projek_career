<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
// ====== bootstrap ======
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

$error = null;

// Helper: ambil YouTube ID
function extract_youtube_id($url) {
  // Coba tangkap v=, youtu.be, embed, /v/, /shorts/
  if (preg_match('~(?:v=|/v/|/embed/|youtu\.be/|/shorts/)([A-Za-z0-9_-]{11})~', $url, $m)) {
    return $m[1];
  }
  // Fallback parse query ?v=
  $parts = parse_url($url);
  if (!empty($parts['query'])) {
    parse_str($parts['query'], $q);
    if (!empty($q['v']) && preg_match('~^[A-Za-z0-9_-]{11}$~', $q['v'])) return $q['v'];
  }
  return null;
}

// Helper: ambil judul via oEmbed (robust pakai cURL)
function fetch_youtube_title($id) {
  $endpoint = "https://www.youtube.com/oembed?url=https://www.youtube.com/watch?v={$id}&format=json";
  if (function_exists('curl_init')) {
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 4,
      CURLOPT_SSL_VERIFYPEER => true,
      CURLOPT_USERAGENT => 'Mozilla/5.0'
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
  } else {
    // fallback
    $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
    $resp = @file_get_contents($endpoint, false, $ctx);
  }
  if ($resp) {
    $json = json_decode($resp, true);
    if (!empty($json['title'])) return $json['title'];
  }
  return null;
}

// ====== handle submit ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $youtube_url = trim($_POST['youtube_url'] ?? '');
  if ($youtube_url === '') {
    $error = "URL tidak boleh kosong.";
  }

  $youtube_id = $error ? null : extract_youtube_id($youtube_url);
  if (!$error && !$youtube_id) {
    $error = "❌ URL tidak valid. Masukkan link YouTube yang benar.";
  }

  if (!$error) {
    $title = fetch_youtube_title($youtube_id) ?? "YouTube Video";
    $uploaded = date("Y-m-d");

    $sql  = "INSERT INTO videos (youtube_id, title, uploaded_at) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $youtube_id, $title, $uploaded);

    if ($stmt->execute()) {
      header("Location: semua_video.php?added=1");
      exit();
    } else {
      $error = "Gagal menambahkan video: " . $stmt->error;
    }
    $stmt->close();
  }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Tambah Video YouTube</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <!-- Core Style (match dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <!-- Form skin tipis biar nyatu -->
  <style>
    .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap: 1rem 1.25rem; }
    .form-grid .full { grid-column: 1 / -1; }
    .form-grid label { display:block; font-weight:700; color:#1e293b; margin-bottom:.4rem; letter-spacing:.2px; }
    .form-grid input[type="text"] {
      width:100%; padding:.75rem .9rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      transition:border-color .2s ease, box-shadow .2s ease, transform .06s ease;
      box-shadow: 0 2px 10px rgba(0,0,0,.03);
    }
    .form-grid input[type="text"]:focus {
      border-color:#667eea; outline:none;
      box-shadow: 0 0 0 4px rgba(102,126,234,.18);
    }
    .form-actions { display:flex; gap:.6rem; justify-content:flex-end; margin-top:.5rem; }
    .hint { color:#64748b; font-size:.9rem; }
    .alert-error {
      padding: 1rem 1.25rem; border-radius: 12px; font-weight: 600; margin-bottom: 1rem;
      background: linear-gradient(135deg,#fee2e2,#fecaca); color:#991b1b; border:1px solid #fca5a5;
    }
    @media (max-width: 900px){ .form-grid { grid-template-columns:1fr; } }
    .yt-preview { aspect-ratio: 16/9; width:100%; border-radius:12px; border:1px solid rgba(226,232,240,.9); overflow:hidden; background:#fafafa; }
    .yt-preview iframe { width:100%; height:100%; border:0; display:block; }
  </style>
</head>
<body>
  <!-- SIDEBAR (pakai snippet yang kamu minta) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-video"></i> Tambah Video YouTube</h1>
      <a href="semua_video.php" class="btn-primary"><i class="fas fa-list"></i> Lihat Semua Video</a>
    </div>

    <div class="panel fade-in">
      <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>

      <form method="post" class="form-grid" autocomplete="off">
        <div class="full">
          <label for="youtube_url">Tempel Link Video YouTube</label>
          <input type="text" name="youtube_url" id="youtube_url" placeholder="https://www.youtube.com/watch?v=XXXXXXXXXXX" required>
          <div class="hint">Dukung format: youtube.com/watch?v=, youtu.be/, /embed/, /shorts/</div>
        </div>

        <div class="full" id="previewWrap" style="display:none;">
          <div class="yt-preview">
            <iframe id="ytFrame" allowfullscreen></iframe>
          </div>
        </div>

        <div class="form-actions full">
          <a href="semua_video.php" class="btn-yellow"><i class="fas fa-arrow-left"></i> Batal</a>
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Simpan Video</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Script interaksi (dropdown, animasi, dsb) -->
  <script src="dashboard.js" defer></script>
  <script>
    // Preview YouTube otomatis pas ketik
    (function(){
      const urlInput = document.getElementById('youtube_url');
      const frame = document.getElementById('ytFrame');
      const wrap = document.getElementById('previewWrap');
      const rx = /(?:v=|\/v\/|\/embed\/|youtu\.be\/|\/shorts\/)([A-Za-z0-9_-]{11})/;

      const setPreview = (val) => {
        const m = val.match(rx);
        if (m && m[1]) {
          frame.src = 'https://www.youtube.com/embed/' + m[1];
          wrap.style.display = '';
        } else {
          frame.src = '';
          wrap.style.display = 'none';
        }
      };

      urlInput.addEventListener('input', () => setPreview(urlInput.value.trim()));
      // init if prefilled
      setPreview(urlInput.value.trim());
    })();
  </script>
</body>
</html>
