<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
// ====== bootstrap ======
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

// Proses submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title     = trim($_POST['title'] ?? '');
    $content   = trim($_POST['content'] ?? '');
    $location  = trim($_POST['location'] ?? '');
    $start_date= trim($_POST['start_date'] ?? '');
    // Kosongkan => biar masuk NULL dengan NULLIF
    $end_date  = isset($_POST['end_date']) && $_POST['end_date'] !== '' ? $_POST['end_date'] : '';

    // Upload gambar (opsional)
    $image_name = null;
    if (!empty($_FILES['image']['name']) && isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . "/../uploads/";
        if (!is_dir($upload_dir)) { @mkdir($upload_dir, 0775, true); }

        $orig = $_FILES['image']['name'];
        $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $ok   = ['jpg','jpeg','png','webp','gif'];
        if (in_array($ext, $ok, true)) {
            $image_name = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $target     = $upload_dir . $image_name;
            @move_uploaded_file($_FILES['image']['tmp_name'], $target);
        }
    }

    // Simpan (end_date NULL kalau kosong)
    $sql  = "INSERT INTO events (title, content, image, location, start_date, end_date)
             VALUES (?, ?, ?, ?, ?, NULLIF(?, ''))";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssss", $title, $content, $image_name, $location, $start_date, $end_date);
    $stmt->execute();

    header("Location: semua_event.php?added=1");
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Tambah Event</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Pakai style & layout yang sama persis -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">

  <style>
    /* Form styling biar nyatu sama panel & theme dashboard */
    .form-card { display:block; }
    .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap: 1rem 1.25rem; }
    .form-grid .full { grid-column: 1 / -1; }
    .form-grid label {
      display:block; font-weight:700; color:#1e293b; margin-bottom:.4rem; letter-spacing:.2px;
    }
    .form-grid input[type="text"],
    .form-grid input[type="date"],
    .form-grid input[type="file"],
    .form-grid textarea {
      width:100%; padding:.75rem .9rem; border-radius:12px;
      border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      transition:border-color .2s ease, box-shadow .2s ease, transform .06s ease;
      box-shadow: 0 2px 10px rgba(0,0,0,.03);
    }
    .form-grid textarea { min-height: 130px; resize: vertical; }
    .form-grid input:focus,
    .form-grid textarea:focus {
      border-color:#667eea; outline:none;
      box-shadow: 0 0 0 4px rgba(102,126,234,.18);
    }
    .form-actions {
      display:flex; gap:.6rem; justify-content:flex-end; margin-top:.5rem;
    }
    .hint { color:#64748b; font-size:.9rem; }
    @media (max-width: 900px){ .form-grid { grid-template-columns:1fr; } }
  </style>
</head>
<body>
  <!-- SIDEBAR (sama persis layout dashboard_softskill) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-calendar-plus"></i> Tambah Event</h1>
      <a href="semua_event.php" class="btn-primary"><i class="fas fa-list"></i> Lihat Semua Event</a>
    </div>

    <div class="panel fade-in form-card">
      <form method="post" enctype="multipart/form-data" class="form-grid" autocomplete="off">
        <div class="full">
          <label for="title">Judul</label>
          <input type="text" name="title" id="title" placeholder="Contoh: Seminar Softskill Mahasiswa 2025" required>
        </div>

        <div class="full">
          <label for="content">Deskripsi / Isi</label>
          <textarea name="content" id="content" placeholder="Tulis deskripsi event di sini..." required></textarea>
          <div class="hint">Gunakan bahasa informatif & singkat.</div>
        </div>

        <div>
          <label for="location">Lokasi</label>
          <input type="text" name="location" id="location" placeholder="Aula Gedung A / Zoom / dll" required>
        </div>

        <div>
          <label for="image">Poster / Gambar (opsional)</label>
          <input type="file" name="image" id="image" accept="image/*">
        </div>

        <div>
          <label for="start_date">Tanggal Mulai</label>
          <input type="date" name="start_date" id="start_date" required>
        </div>

        <div>
          <label for="end_date">Tanggal Selesai (opsional)</label>
          <input type="date" name="end_date" id="end_date">
        </div>

        <div class="form-actions full">
          <a href="semua_event.php" class="btn-yellow"><i class="fas fa-arrow-left"></i> Batal</a>
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Simpan Event</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Script layout sama dengan dashboard_softskill -->
  <script src="dashboard.js" defer></script>
</body>
</html>
