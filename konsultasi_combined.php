<?php
/**
 * KONSULTASI CAREER — APPROVAL SYSTEM (UPDATED)
 * - Sistem sesi dinamis dari database
 * - Peserta menunggu approval dari admin
 * - Email notifikasi saat approval/reject
 */

date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Jakarta');

/* ==================== KONFIG DB ==================== */
require_once __DIR__ . '/includes/db.php';
@require_once __DIR__ . '/vendor/autoload.php';
@require_once __DIR__ . '/seminar_module_integrated/module_includes/config.php';

foreach ([
  __DIR__ . '/seminar_module_integrated/module_includes/mailer.php',
  __DIR__ . '/module_includes/mailer.php',
  __DIR__ . '/includes/mailer.php'
] as $mailer_path) {
  if (is_file($mailer_path)) {
    require_once $mailer_path;
    break;
  }
}

// Ambil koneksi
if (isset($conn) && $conn instanceof mysqli) {
  $mysqli = $conn;
} else {
  $mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name);
  if ($mysqli->connect_errno) {
    die("Gagal konek DB: " . $mysqli->connect_error);
  }
}

/* ==================== ENV SETUP ==================== */
if (class_exists(\Dotenv\Dotenv::class)) {
  if (file_exists(__DIR__ . '/.env')) {
    \Dotenv\Dotenv::createMutable(__DIR__)->load();
  }
}
$isProd = (($_ENV['APP_ENV'] ?? 'development') === 'production');
ini_set('display_errors', $isProd ? '0' : '1');
error_reporting($isProd ? 0 : E_ALL);

/* ==================== SESSION ==================== */
if (!function_exists('cc_safe_session_start')) {
  function cc_safe_session_start() {
    if (session_status() === PHP_SESSION_NONE) session_start();
  }
}
cc_safe_session_start();

/* ==================== CORE TABLE ENSURERS ==================== */
function ensure_consult_tables(mysqli $db): void {
  // Tabel konsultasi
  $db->query("
    CREATE TABLE IF NOT EXISTS career_consults (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(100) NOT NULL,
      whatsapp VARCHAR(20) NOT NULL,
      major VARCHAR(100) NOT NULL,
      email VARCHAR(100) NOT NULL,
      status_type ENUM('mahasiswa','alumni') NOT NULL,
      npm VARCHAR(20) DEFAULT NULL,
      grad_year INT(4) DEFAULT NULL,
      service VARCHAR(100) NOT NULL,
      schedule VARCHAR(50) NOT NULL,
      approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
      approved_at DATETIME DEFAULT NULL,
      approved_by VARCHAR(100) DEFAULT NULL,
      rejected_at DATETIME DEFAULT NULL,
      rejected_by VARCHAR(100) DEFAULT NULL,
      reject_reason TEXT DEFAULT NULL,
      ip_addr VARCHAR(45) DEFAULT NULL,
      user_agent VARCHAR(255) DEFAULT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_approval_status (approval_status),
      INDEX idx_approved_at (approved_at),
      INDEX idx_rejected_at (rejected_at),
      INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ");
  
  // Tabel sesi konsultasi
  $db->query("
    CREATE TABLE IF NOT EXISTS career_consult_sessions (
      id INT AUTO_INCREMENT PRIMARY KEY,
      day_of_week TINYINT NOT NULL COMMENT '1=Senin, 2=Selasa, ..., 7=Minggu',
      start_time TIME NOT NULL,
      end_time TIME NOT NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      created_by VARCHAR(100) DEFAULT NULL,
      updated_by VARCHAR(100) DEFAULT NULL,
      INDEX idx_day_active (day_of_week, is_active),
      INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ");
  
  // Insert default sessions jika tabel kosong
  $checkSessions = $db->query("SELECT COUNT(*) as cnt FROM career_consult_sessions");
  $count = $checkSessions->fetch_assoc()['cnt'];
  
  if ($count == 0) {
    $db->query("
      INSERT INTO career_consult_sessions (day_of_week, start_time, end_time, is_active, created_by) 
      VALUES 
        (1, '13:00:00', '15:00:00', 1, 'System'),
        (4, '13:00:00', '15:00:00', 1, 'System')
    ");
  }
}

ensure_consult_tables($mysqli);

/* ==================== UTIL FUNCTIONS ==================== */
function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function nowStr() { return date('Y-m-d H:i:s'); }

function flash($k, $v = null) {
  if (session_status() === PHP_SESSION_NONE) session_start();
  if ($v !== null) { $_SESSION['flash'][$k] = $v; return; }
  $m = $_SESSION['flash'][$k] ?? null;
  if ($m) unset($_SESSION['flash'][$k]);
  return $m;
}

function redirect($u) { header("Location: $u"); exit; }

function header_html($title = 'Konsultasi Career') {
  echo "<!doctype html><html lang='id'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>";
  echo "<title>" . e($title) . "</title>";
  echo "<link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'>";
  echo "<style>
    :root{--line:#2b3957;--ring:#FDE68A;--text:#1F2937;--space:clamp(12px,2vw,22px);--wrap:clamp(92%,90vw,1100px);--radius:16px}
    body{font-family:system-ui,Segoe UI,Roboto,Arial;background:#F9FAFB;color:var(--text);min-height:100vh}
    .cc-header{padding:clamp(16px,3vw,28px) var(--space);background:linear-gradient(135deg,rgba(79,70,229,.95),rgba(250,204,21,.95));box-shadow:0 4px 12px rgba(0,0,0,.1)}
    .cc-header .navbar-brand{color:#fff;font-weight:800;font-size:clamp(18px,2.2vw,22px)}
    .cc-card{background:#fff;border:1px solid #E5E7EB;border-radius:var(--radius);box-shadow:0 2px 8px rgba(0,0,0,.06)}
    .cc-card-head{padding:16px var(--space);border-bottom:1px solid #E5E7EB;font-weight:800}
    .cc-card-body{padding:var(--space)}
  </style>";
  echo "</head><body>";
  echo "<nav class='navbar cc-header'><div class='container-fluid'><a class='navbar-brand' href='?step=1'>Konsultasi Career</a></div></nav>";
  echo "<div class='container py-4'>";
}

function footer_html() { 
  echo "</div>";
  echo "<script src='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js'></script>";
  echo "</body></html>"; 
}

function alert_html() {
  foreach (['error'=>'danger','success'=>'success','info'=>'info','warning'=>'warning'] as $k=>$cls) {
    $m = flash($k);
    if ($m) echo "<div class='alert alert-$cls'>$m</div>";
  }
}

/* ==================== SCHEDULE HELPERS (UPDATED) ==================== */

/**
 * Format tanggal Indonesia dengan jam custom
 */
function idTanggalDenganJam(\DateTimeInterface $dt, $startTime = null, $endTime = null) {
  static $bulan = [
    1=>'Januari','Februari','Maret','April','Mei','Juni',
    'Juli','Agustus','September','Oktober','November','Desember'
  ];
  static $hari = [
    1=>'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'
  ];
  
  $n = (int)$dt->format('N'); 
  $d = (int)$dt->format('j'); 
  $m = (int)$dt->format('n'); 
  $y = $dt->format('Y');
  
  $bulanLower = mb_strtolower($bulan[$m], 'UTF-8');
  
  // Format jam
  $jamStr = '';
  if ($startTime && $endTime) {
    $jamStr = ' (' . substr($startTime, 0, 5) . '-' . substr($endTime, 0, 5) . ')';
  } else {
    $jamStr = ' (13.00-15.00)'; // Default fallback
  }
  
  return $hari[$n] . ", {$d} {$bulanLower} {$y}{$jamStr}";
}

/**
 * Ambil jadwal yang tersedia dari database sesi
 */
function get_available_schedules() {
  global $mysqli;
  
  $tz = new DateTimeZone('Asia/Jakarta');
  $now = new DateTime('now', $tz);
  
  // Ambil sesi aktif dari database, urutkan berdasarkan hari
  $result = $mysqli->query("
    SELECT day_of_week, start_time, end_time 
    FROM career_consult_sessions 
    WHERE is_active = 1 
    ORDER BY day_of_week ASC, start_time ASC
  ");
  
  if (!$result || $result->num_rows === 0) {
    // Fallback ke default jika tidak ada sesi
    return [];
  }
  
  $sessions = [];
  while ($row = $result->fetch_assoc()) {
    $sessions[] = $row;
  }
  
  $options = [];
  
  // Tentukan minggu awal (minggu ini atau minggu depan)
  $currentWeek = new DateTime('monday this week', $tz);
  $nextWeek = (clone $currentWeek)->modify('+1 week');
  
  // Proses untuk 2 minggu ke depan
  $weeks = [$currentWeek, $nextWeek];
  
  foreach ($weeks as $weekStart) {
    foreach ($sessions as $session) {
      $dayOfWeek = (int)$session['day_of_week'];
      $startTime = $session['start_time'];
      $endTime = $session['end_time'];
      
      // Hitung tanggal untuk hari tersebut di minggu ini
      // day_of_week: 1=Senin, 2=Selasa, dst
      $daysToAdd = $dayOfWeek - 1; // Senin = 0 hari dari monday
      $sessionDate = (clone $weekStart)->modify("+{$daysToAdd} days");
      
      // Set waktu selesai untuk pengecekan
      $sessionEndTime = (clone $sessionDate);
      $endTimeParts = explode(':', $endTime);
      $sessionEndTime->setTime((int)$endTimeParts[0], (int)$endTimeParts[1], 0);
      
      // Hanya tampilkan jika belum lewat
      if ($sessionEndTime > $now) {
        // Set waktu mulai
        $startTimeParts = explode(':', $startTime);
        $sessionDate->setTime((int)$startTimeParts[0], (int)$startTimeParts[1], 0);
        
        $options[] = [
          'value' => $sessionDate->format('Y-m-d') . ' ' . 
                     substr($startTime, 0, 5) . '-' . substr($endTime, 0, 5),
          'label' => idTanggalDenganJam($sessionDate, $startTime, $endTime),
          'timestamp' => $sessionDate->getTimestamp()
        ];
      }
    }
  }
  
  // Urutkan berdasarkan timestamp agar kronologis
  usort($options, function($a, $b) {
    return $a['timestamp'] <=> $b['timestamp'];
  });
  
  // Hapus timestamp dari hasil akhir (hanya untuk sorting)
  foreach ($options as &$opt) {
    unset($opt['timestamp']);
  }
  
  return $options;
}

/* ==================== ROUTING ==================== */
$step = $_GET['step'] ?? '1';
if (!in_array($step, ['1','2','success'], true)) $step = '1';

/* ============================================================
   STEP 1 — Data Diri (POST)
   ============================================================ */
if ($step === '1' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    http_response_code(400);
    exit('Bad request');
  }

  $name   = trim($_POST['name'] ?? '');
  $wa     = trim($_POST['whatsapp'] ?? '');
  $major  = trim($_POST['major'] ?? '');
  $email  = trim($_POST['email'] ?? '');
  $status = $_POST['status_type'] ?? '';
  $npm    = trim($_POST['npm'] ?? '');
  $grad   = trim($_POST['grad_year'] ?? '');

  $errors = [];
  if ($name === '') $errors[] = 'Nama wajib diisi';
  if (!preg_match('/^0[0-9]{8,15}$/', $wa)) $errors[] = 'No. Whatsapp tidak valid (format 08...)';
  if ($major === '') $errors[] = 'Prodi wajib diisi';
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid';
  if (!in_array($status, ['mahasiswa','alumni'], true)) $errors[] = 'Pilih status Mahasiswa/Alumni';
  if ($status === 'mahasiswa' && $npm === '') $errors[] = 'NPM wajib diisi';
  if ($status === 'alumni' && !preg_match('/^(19|20)\d{2}$/', $grad)) $errors[] = 'Tahun lulus tidak valid';

  if ($errors) {
    foreach ($errors as $err) flash('error', $err);
    redirect('?step=1');
  }

  $_SESSION['consult_step1'] = [
    'name'       => $name,
    'whatsapp'   => $wa,
    'major'      => $major,
    'email'      => $email,
    'status_type'=> $status,
    'npm'        => $status === 'mahasiswa' ? $npm : null,
    'grad_year'  => $status === 'alumni' ? (int)$grad : null,
  ];
  
  redirect('?step=2');
}

/* ============================================================
   STEP 1 — Data Diri (GET)
   ============================================================ */
if ($step === '1' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  $csrf = $_SESSION['csrf'];
  $st = $_POST['status_type'] ?? '';

  header_html('Konsultasi Career — Data Diri');
  alert_html();
  ?>
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <div class="cc-card">
        <div class="cc-card-head">Register</div>
        <div class="cc-card-body">
          <form method="post" action="?step=1" novalidate>
            <input type="hidden" name="csrf" value="<?=e($csrf)?>">
            
            <div class="row g-3">
              <div class="col-md-6">
                <label for="name" class="form-label">Nama <span class="text-danger">*</span></label>
                <input id="name" name="name" class="form-control" value="<?=e($_POST['name']??'')?>" required>
              </div>
              
              <div class="col-md-6">
                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                <input id="email" type="email" name="email" class="form-control" value="<?=e($_POST['email']??'')?>" required>
              </div>
              
              <div class="col-md-6">
                <label for="major" class="form-label">Program Studi <span class="text-danger">*</span></label>
                <select id="major" name="major" class="form-select" required>
                  <option value="">-- Pilih Program Studi --</option>
                  <option value="Teknik Informatika" <?=($_POST['major']??'')==='Teknik Informatika'?'selected':''?>>Teknik Informatika</option>
                  <option value="Sistem Informasi" <?=($_POST['major']??'')==='Sistem Informasi'?'selected':''?>>Sistem Informasi</option>
                  <option value="Manajemen Informatika" <?=($_POST['major']??'')==='Manajemen Informatika'?'selected':''?>>Manajemen Informatika</option>
                  <option value="Komputerisasi Akuntansi" <?=($_POST['major']??'')==='Komputerisasi Akuntansi'?'selected':''?>>Komputerisasi Akuntansi</option>
                  <option value="Teknik Komputer" <?=($_POST['major']??'')==='Teknik Komputer'?'selected':''?>>Teknik Komputer</option>
                  <option value="Bisnis Digital" <?=($_POST['major']??'')==='Bisnis Digital'?'selected':''?>>Bisnis Digital</option>
                  <option value="Akuntansi" <?=($_POST['major']??'')==='Akuntansi'?'selected':''?>>Akuntansi</option>
                  <option value="Manajemen" <?=($_POST['major']??'')==='Manajemen'?'selected':''?>>Manajemen</option>
                  <option value="Desain Komunikasi Visual" <?=($_POST['major']??'')==='Desain Komunikasi Visual'?'selected':''?>>Desain Komunikasi Visual</option>
                  <option value="Ilmu Komunikasi" <?=($_POST['major']??'')==='Ilmu Komunikasi'?'selected':''?>>Ilmu Komunikasi</option>
                </select>
              </div>
              
              <div class="col-md-6">
                <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                <select id="status" name="status_type" class="form-select" onchange="syncStatus()" required>
                  <option value="">Pilih status</option>
                  <option value="mahasiswa" <?=($st==='mahasiswa'?'selected':'')?>>Mahasiswa</option>
                  <option value="alumni" <?=($st==='alumni'?'selected':'')?>>Alumni</option>
                </select>
              </div>
              
              <div class="col-md-6">
                <label for="whatsapp" class="form-label">No Whatsapp <span class="text-danger">*</span></label>
                <input id="whatsapp" name="whatsapp" class="form-control" inputmode="tel" 
                       placeholder="08xxxxxxxxxx" pattern="0[0-9]{8,15}" 
                       value="<?=e($_POST['whatsapp']??'')?>" required>
                <small class="text-muted">Format 08xxxxxxxx (tanpa +62)</small>
              </div>
              
              <div id="npmWrap" class="col-md-6 <?=($st==='mahasiswa'?'':'d-none')?>">
                <label for="npm" class="form-label">NPM <span class="text-danger">*</span></label>
                <input id="npm" name="npm" class="form-control" inputmode="numeric" 
                       maxlength="20" value="<?=e($_POST['npm']??'')?>">
              </div>
              
              <div id="gradWrap" class="col-md-6 <?=($st==='alumni'?'':'d-none')?>">
                <label for="grad_year" class="form-label">Lulusan tahun berapa <span class="text-danger">*</span></label>
                <input id="grad_year" name="grad_year" class="form-control" inputmode="numeric" 
                       placeholder="2023" value="<?=e($_POST['grad_year']??'')?>">
              </div>
            </div>
            
            <hr class="my-4">
            <button class="btn btn-primary w-100" type="submit">Lanjut ke Pilih Layanan</button>
          </form>
          <div class="text-center mt-3">
            <a href="index.php" class="btn btn-outline-secondary btn-sm">← Kembali ke Halaman Awal</a>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    function syncStatus() {
      const s = document.getElementById('status')?.value || '';
      const npmW = document.getElementById('npmWrap');
      const gradW = document.getElementById('gradWrap');
      if (npmW) npmW.classList.toggle('d-none', s !== 'mahasiswa');
      if (gradW) gradW.classList.toggle('d-none', s !== 'alumni');
    }
    document.addEventListener('DOMContentLoaded', syncStatus);
  </script>
  <?php
  footer_html();
  exit;
}
/* ============================================================
   STEP 2 — Pilih Layanan & Jadwal (POST)
   ============================================================ */
   if ($step === '2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['consult_step1'])) redirect('?step=1');
    if (empty($_SESSION['csrf2'])) $_SESSION['csrf2'] = bin2hex(random_bytes(16));
    
    if (!hash_equals($_SESSION['csrf2'] ?? '', $_POST['csrf'] ?? '')) {
      http_response_code(400);
      exit('Bad request');
    }
  
    $service  = trim($_POST['service'] ?? '');
    $schedule = trim($_POST['schedule'] ?? '');
    $options  = get_available_schedules();
    $allowedValues = array_column($options, 'value');
  
    $errors = [];
    if ($service === '') $errors[] = 'Pilih layanan';
    if ($schedule === '') $errors[] = 'Pilih jadwal';
    if ($schedule && !in_array($schedule, $allowedValues, true)) {
      $errors[] = 'Jadwal tidak tersedia atau sudah lewat.';
    }
  
    if ($errors) {
      foreach ($errors as $err) flash('error', $err);
      redirect('?step=2');
    }
  
    $s1 = $_SESSION['consult_step1'];
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
  
    // Simpan ke DB dengan status 'pending'
    $stmt = $mysqli->prepare("INSERT INTO career_consults
      (name,whatsapp,major,email,status_type,npm,grad_year,service,schedule,approval_status,ip_addr,user_agent)
      VALUES (?,?,?,?,?,?,?,?,?,'pending',?,?)");
    $stmt->bind_param(
      'sssssssssss',
      $s1['name'], $s1['whatsapp'], $s1['major'], $s1['email'],
      $s1['status_type'], $s1['npm'], $s1['grad_year'],
      $service, $schedule, $ip, $ua
    );
    
    // ✅ EXECUTE HANYA SEKALI
    if (!$stmt->execute()) {
      flash('error', 'Gagal menyimpan, coba lagi.');
      redirect('?step=2');
    }
  
    // ✅ Ambil Insert ID setelah execute berhasil
    $insertId = $mysqli->insert_id;
    $stmt->close();
  
    // ✅ Kirim email ke admin dengan template yang SUDAH ADA di kode lama
    try {
      if (function_exists('send_mail') && $insertId > 0) {
        $nama   = $s1['name'];
        $email  = $s1['email'];
        $wa     = $s1['whatsapp'];
        $prodi  = $s1['major'];
        $status = $s1['status_type'];
        $npm    = $s1['npm'];
        $lulus  = $s1['grad_year'];
  
        $toAdmin = 'careercenter@darmajaya.ac.id';
        $subjectAdmin = "⏳ Pendaftaran Konsultasi Career Menunggu Approval (#$insertId)";
        
        $bodyHtml = "
          <div style='font-family:system-ui,sans-serif;max-width:600px;margin:0 auto'>
            <div style='background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;padding:20px;border-radius:12px 12px 0 0'>
              <h2 style='margin:0'>⏳ Pendaftaran Konsultasi Baru</h2>
            </div>
            
            <div style='background:#fff;padding:24px;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>
              <p style='font-size:16px;margin-bottom:20px'>
                Ada pendaftaran konsultasi career baru yang <strong>menunggu approval</strong> dari Anda.
              </p>
              
              <div style='background:#f9fafb;border:1px solid #e5e7eb;padding:16px;border-radius:8px;margin-bottom:20px'>
                <h3 style='margin:0 0 12px;font-size:16px;color:#1f2937'>Detail Pendaftar:</h3>
                <table style='width:100%;border-collapse:collapse'>
                  <tr><td style='padding:4px 0;color:#6b7280'>Nama:</td><td style='padding:4px 0;font-weight:600'>" . e($nama) . "</td></tr>
                  <tr><td style='padding:4px 0;color:#6b7280'>Email:</td><td style='padding:4px 0'>" . e($email) . "</td></tr>
                  <tr><td style='padding:4px 0;color:#6b7280'>WhatsApp:</td><td style='padding:4px 0'>" . e($wa) . "</td></tr>
                  <tr><td style='padding:4px 0;color:#6b7280'>Prodi:</td><td style='padding:4px 0'>" . e($prodi) . "</td></tr>
                  <tr><td style='padding:4px 0;color:#6b7280'>Status:</td><td style='padding:4px 0'>" . ucfirst(e($status)) . "</td></tr>
                  " . ($status === 'mahasiswa' ? "<tr><td style='padding:4px 0;color:#6b7280'>NPM:</td><td style='padding:4px 0'>" . e($npm) . "</td></tr>" : "") . "
                  " . ($status === 'alumni' ? "<tr><td style='padding:4px 0;color:#6b7280'>Tahun Lulus:</td><td style='padding:4px 0'>" . e($lulus) . "</td></tr>" : "") . "
                </table>
              </div>
              
              <div style='background:#fef3c7;border:1px solid #fde68a;padding:16px;border-radius:8px;margin-bottom:20px'>
                <h3 style='margin:0 0 12px;font-size:16px;color:#92400e'>Layanan yang Dipilih:</h3>
                <p style='margin:0;font-weight:600;color:#78350f'>" . e($service) . "</p>
                <p style='margin:8px 0 0;color:#92400e'><strong>Jadwal:</strong> " . e($schedule) . "</p>
              </div>
              
              <div style='background:#dbeafe;border:1px solid #93c5fd;padding:16px;border-radius:8px'>
                <p style='margin:0;color:#1e40af'>
                  <strong>Waktu Pendaftaran:</strong> " . date('d M Y H:i') . " WIB
                </p>
              </div>
              
              <div style='margin-top:20px;text-align:center'>
                <a href='https://careercenter.darmajaya.ac.id/admin/konsultasi_approval.php' 
                   style='display:inline-block;background:#667eea;color:#fff;padding:12px 24px;text-decoration:none;border-radius:8px;font-weight:600'>
                  Buka Dashboard Admin
                </a>
              </div>
            </div>
            
            <div style='text-align:center;padding:16px;color:#9ca3af;font-size:12px'>
              Email ini dikirim otomatis oleh sistem Career Center Darmajaya
            </div>
          </div>
        ";
  
        @send_mail($toAdmin, 'Career Center Admin', $subjectAdmin, $bodyHtml);
      }
    } catch (\Throwable $e) {
      @error_log('[Konsultasi] Email error: ' . $e->getMessage());
    }
  
    unset($_SESSION['consult_step1']);
    redirect('?step=success');
  }

/* ============================================================
   STEP 2 — Pilih Layanan & Jadwal (GET)
   ============================================================ */
if ($step === '2' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  if (empty($_SESSION['consult_step1'])) redirect('?step=1');
  if (empty($_SESSION['csrf2'])) $_SESSION['csrf2'] = bin2hex(random_bytes(16));
  $csrf = $_SESSION['csrf2'];
  $options = get_available_schedules();

  header_html('Konsultasi Career — Pilih Layanan');
  alert_html();
  ?>
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <div class="cc-card">
        <div class="cc-card-head">Pilih Layanan & Jadwal</div>
        <div class="cc-card-body">
          <p class="text-muted mb-4">
            Atas nama: <strong><?=e($_SESSION['consult_step1']['name'])?></strong>
          </p>

          <?php if (empty($options)): ?>
            <div class="alert alert-warning">
              <i class="bi bi-exclamation-triangle"></i>
              <strong>Tidak ada jadwal tersedia saat ini.</strong>
              <p class="mb-0 mt-2">Silakan hubungi admin untuk informasi lebih lanjut.</p>
            </div>
            <div class="d-flex gap-2 justify-content-center">
              <a href="?step=1" class="btn btn-outline-primary">← Kembali</a>

            </div>
          <?php else: ?>
            <form method="post" action="?step=2" novalidate>
              <input type="hidden" name="csrf" value="<?=e($csrf)?>">

              <div class="mb-3">
                <label for="service" class="form-label">Pilih layanan <span class="text-danger">*</span></label>
                <select id="service" name="service" class="form-select" required>
                  <option value="">-- Pilih --</option>
                  <option <?=($_POST['service']??'')==='Review CV/LinkedIn'?'selected':''?>>Review CV/LinkedIn</option>
                  <option <?=($_POST['service']??'')==='Latihan Interview'?'selected':''?>>Latihan Interview</option>
                  <option <?=($_POST['service']??'')==='Konsultasi Magang/PKL'?'selected':''?>>Konsultasi Magang/PKL</option>
                  <option <?=($_POST['service']??'')==='Job Matching'?'selected':''?>>Job Matching</option>
                  <option <?=($_POST['service']??'')==='Perencanaan Karier'?'selected':''?>>Perencanaan Karier</option>
                </select>
              </div>

              <div class="mb-3">
                <label for="schedule" class="form-label">Pilih jadwal <span class="text-danger">*</span></label>
                <select id="schedule" name="schedule" class="form-select" required>
                  <option value="">-- Pilih jadwal --</option>
                  <?php foreach ($options as $opt):
                    $sel = (isset($_POST['schedule']) && $_POST['schedule']===$opt['value']) ? 'selected' : ''; ?>
                    <option value="<?=e($opt['value'])?>" <?=$sel?>><?=e($opt['label'])?></option>
                  <?php endforeach; ?>
                </select>
                <small class="text-muted">
                  <i class="bi bi-info-circle"></i> Jadwal ditampilkan berdasarkan konfigurasi admin
                </small>
              </div>

              <hr class="my-4">
              <button class="btn btn-success w-100" type="submit">Kirim Pendaftaran</button>
            </form>

          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <?php
  footer_html();
  exit;
}

/* ============================================================
   SUCCESS
   ============================================================ */
if ($step === 'success') {
  header_html('Menunggu Approval');
  ?>
  <div class="row justify-content-center">
    <div class="col-lg-7">
      <div class="cc-card">
        <div class="cc-card-body text-center py-5">
          <div class="mb-4">
            <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" fill="currentColor" class="text-warning" viewBox="0 0 16 16">
              <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767L8.982 1.566zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5zm.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
            </svg>
          </div>
          
          <h3 class="mb-3">⏳ Pendaftaran Terkirim</h3>
          <p class="lead">Permintaan konsultasi kamu sudah kami terima dan sedang menunggu <strong>persetujuan dari admin</strong>.</p>
          
          <div class="alert alert-info text-start mt-4">
            <h6 class="alert-heading"><i class="bi bi-info-circle"></i> Proses Selanjutnya:</h6>
            <ul class="mb-0">
              <li>Admin akan mereview pendaftaran kamu</li>
              <li>Kamu akan menerima email notifikasi mengenai status persetujuan</li>
              <li>Silakan cek email secara berkala untuk update terbaru</li>
            </ul>
          </div>

          <div class="mt-4">
            <a href="index.php" class="btn btn-outline-primary">← Kembali ke Beranda</a>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php
  footer_html();
  exit;
}

// Default redirect
redirect('?step=1');