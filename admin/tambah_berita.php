<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
// ====== bootstrap ======
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

$error = null;

// ====== handle submit ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title'] ?? '');
    $date    = trim($_POST['date'] ?? '');
    $content = trim($_POST['content'] ?? '');

    if ($title === '' || $date === '' || $content === '') {
        $error = "Semua field wajib diisi (kecuali gambar).";
    }

    // upload gambar (opsional) dengan whitelist ekstensi + nama acak
    $image = null;
    if (!$error && !empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $dir = __DIR__ . '/../uploads/news/';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $ok  = ['jpg','jpeg','png','webp','gif'];
        if (in_array($ext, $ok, true)) {
            $image = time() . '_news_' . bin2hex(random_bytes(4)) . '.' . $ext;
            @move_uploaded_file($_FILES['image']['tmp_name'], $dir . $image);
        }
    }

    if (!$error) {
        // kolom `date` dipagari backtick biar aman
        $sql  = "INSERT INTO news (title, `date`, content, image) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $title, $date, $content, $image);
        if ($stmt->execute()) {
            header("Location: semua_berita.php?added=1");
            exit();
        } else {
            $error = "Gagal menambahkan berita: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Tambah Berita</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Core Style (match dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <!-- Form skin tipis -->
  <style>
    .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap: 1rem 1.25rem; }
    .form-grid .full { grid-column: 1 / -1; }
    .form-grid label { display:block; font-weight:700; color:#1e293b; margin-bottom:.4rem; letter-spacing:.2px; }
    .form-grid input[type="text"],
    .form-grid input[type="date"],
    .form-grid input[type="file"],
    .form-grid textarea {
      width:100%; padding:.75rem .9rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      transition:border-color .2s ease, box-shadow .2s ease, transform .06s ease;
      box-shadow: 0 2px 10px rgba(0,0,0,.03);
    }
    .form-grid textarea { min-height: 160px; resize: vertical; }
    .form-grid input:focus,
    .form-grid textarea:focus {
      border-color:#667eea; outline:none;
      box-shadow: 0 0 0 4px rgba(102,126,234,.18);
    }
    .form-actions { display:flex; gap:.6rem; justify-content:flex-end; margin-top:.5rem; }
    .alert-error {
      padding: 1rem 1.25rem; border-radius: 12px; font-weight: 600; margin-bottom: 1rem;
      background: linear-gradient(135deg,#fee2e2,#fecaca); color:#991b1b; border:1px solid #fca5a5;
    }
    @media (max-width: 900px){ .form-grid { grid-template-columns:1fr; } }
  </style>
</head>
<body>
  <!-- SIDEBAR (pakai snippet persis) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>


  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-newspaper"></i> Tambah Berita</h1>
      <a href="semua_berita.php" class="btn-primary"><i class="fas fa-list"></i> Lihat Semua Berita</a>
    </div>

    <div class="panel fade-in">
      <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>

      <form method="POST" enctype="multipart/form-data" class="form-grid" autocomplete="off">
        <div class="full">
          <label for="title">Judul</label>
          <input type="text" name="title" id="title" placeholder="Contoh: Peluncuran Program Softskill 2025" required>
        </div>

        <div>
          <label for="date">Tanggal</label>
          <input type="date" name="date" id="date" required>
        </div>

        <div>
          <label for="image">Gambar (opsional)</label>
          <input type="file" name="image" id="image" accept="image/*">
        </div>

        <div class="full">
          <label for="content">Konten</label>
          <textarea name="content" id="content" placeholder="Tulis konten berita di sini..." required></textarea>
        </div>

        <div class="form-actions full">
          <a href="semua_berita.php" class="btn-yellow"><i class="fas fa-arrow-left"></i> Batal</a>
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Simpan Berita</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Script interaksi (dropdown, animasi, dsb) sama dengan dashboard_softskill -->
  <script src="dashboard.js" defer></script>
</body>
</html>
