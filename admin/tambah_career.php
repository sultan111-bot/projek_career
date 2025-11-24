<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
// ====== bootstrap ======
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

$error = null;

// ====== handle submit ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title         = trim($_POST['title'] ?? '');
    $description   = trim($_POST['description'] ?? '');
    $deadline      = trim($_POST['deadline'] ?? '');   // kosong => NULL
    $contact_email = trim($_POST['contact_email'] ?? '');
    $wa            = trim($_POST['wa'] ?? '');

    // Validasi simple
    if (!filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    }

    // Upload util
    function upload_image($field, $prefix) {
        if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
        $dir = __DIR__ . '/../uploads/';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
        $ok  = ['jpg','jpeg','png','webp','gif'];
        if (!in_array($ext, $ok, true)) return null;
        $name = time() . '_' . $prefix . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $okmv = @move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $name);
        return $okmv ? $name : null;
    }

    $logo_name  = upload_image('logo',  'logo');
    $image_name = upload_image('image', 'img');

    if (!$error) {
        $sql = "INSERT INTO careers (title, description, deadline, contact_email, wa, logo, image)
                VALUES (?, ?, NULLIF(?, ''), ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssss", $title, $description, $deadline, $contact_email, $wa, $logo_name, $image_name);

        if ($stmt->execute()) {
            // Berhasil → balik ke list
            header("Location: semua_career.php?added=1");
            exit();
        } else {
            $error = "Gagal menambahkan career: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Tambah Career</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Core Style (sama persis dengan dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <!-- Form skin tipis biar nyatu dengan panel -->
  <style>
    .form-grid { display:grid; grid-template-columns: 1fr 1fr; gap: 1rem 1.25rem; }
    .form-grid .full { grid-column: 1 / -1; }
    .form-grid label { display:block; font-weight:700; color:#1e293b; margin-bottom:.4rem; letter-spacing:.2px; }
    .form-grid input[type="text"],
    .form-grid input[type="email"],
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
    .hint { color:#64748b; font-size:.9rem; }
    .form-actions { display:flex; gap:.6rem; justify-content:flex-end; margin-top:.5rem; }
    @media (max-width: 900px){ .form-grid { grid-template-columns:1fr; } }

    /* Alerts biar match panel look */
    .alert-success, .alert-error {
      padding: 1rem 1.25rem; border-radius: 12px; font-weight: 600; margin-bottom: 1rem;
    }
    .alert-success { background: linear-gradient(135deg,#dcfce7,#bbf7d0); color:#065f46; border:1px solid #86efac; }
    .alert-error   { background: linear-gradient(135deg,#fee2e2,#fecaca); color:#991b1b; border:1px solid #fca5a5; }
  </style>
</head>
<body>
  <!-- SIDEBAR -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-briefcase"></i> Tambah Career</h1>
      <a href="semua_career.php" class="btn-primary"><i class="fas fa-list"></i> Lihat Semua Career</a>
    </div>

    <div class="panel fade-in">
      <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>

      <form method="POST" enctype="multipart/form-data" class="form-grid" autocomplete="off">
        <div class="full">
          <label for="title">Judul</label>
          <input type="text" name="title" id="title" placeholder="Contoh: Frontend Engineer (Intern)" required>
        </div>

        <div class="full">
          <label for="description">Deskripsi</label>
          <textarea name="description" id="description" placeholder="Tuliskan deskripsi pekerjaan, kualifikasi, dsb." required></textarea>
          <div class="hint">Tip: jelaskan singkat, kelebihan, dan persyaratan kunci.</div>
        </div>

        <div>
          <label for="deadline">Deadline (opsional)</label>
          <input type="date" name="deadline" id="deadline">
        </div>

        <div>
          <label for="contact_email">Email untuk Apply</label>
          <input type="email" name="contact_email" id="contact_email" placeholder="hr@perusahaan.com" required>
        </div>

        <div>
          <label for="wa">Nomor WhatsApp (opsional)</label>
          <input type="text" name="wa" id="wa" placeholder="+62xxxxxxxxxxx">
        </div>

        <div>
          <label for="logo">Logo Perusahaan (jpg/png/webp/gif)</label>
          <input type="file" name="logo" id="logo" accept="image/*">
        </div>

        <div class="full">
          <label for="image">Gambar Detail (jpg/png/webp/gif)</label>
          <input type="file" name="image" id="image" accept="image/*">
        </div>

        <div class="form-actions full">
          <a href="semua_career.php" class="btn-yellow"><i class="fas fa-arrow-left"></i> Batal</a>
          <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Simpan Career</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Script interaksi (dropdown, animasi, dsb) sama dengan dashboard_softskill -->
  <script src="dashboard.js" defer></script>
</body>
</html>
