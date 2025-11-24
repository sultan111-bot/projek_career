<?php

/**
 * Pelatihan Soft Skill
 * - Register + OTP email + verifikasi admin
 * - Pilih sesi dua hari terdekat yang BELUM dimulai (pagi/siang)
 * - Mockup: wajib pilih Seminar dulu; opsi Mockup hanya H+1 & H+2 dari tanggal Seminar
 * - Lupa sandi + reset password via email (OTP)
 * - Fallback blocklist & password_resets
 */

date_default_timezone_set('Asia/Jakarta');

/* ==================== KONFIG DB ==================== */
// === DB: gunakan koneksi server dari includes/db.php
require_once __DIR__.'/includes/db.php'; // ini harus set $conn (mysqli) ATAU variabel $db_host, $db_user, $db_pass, $db_name

if (!defined('OTP_COOLDOWN_SECONDS')) define('OTP_COOLDOWN_SECONDS', 60);
if (!defined('OTP_EXPIRY_MINUTES')) define('OTP_EXPIRY_MINUTES', 15);


// Ambil koneksi
if (isset($conn) && $conn instanceof mysqli) {
  $mysqli = $conn;
} else {
  // fallback kalau includes/db.php isinya credential
  $mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name);
  if ($mysqli->connect_errno) {
    die("Gagal konek DB: " . $mysqli->connect_error);
  }
}

$upload_dir = __DIR__ . "/uploads";
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

// === Admin email untuk notifikasi verifikasi pendaftaran
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', 'careercenter@darmajaya.ac.id'); // <-- GANTI
if (!defined('ADMIN_NAME'))  define('ADMIN_NAME',  'Admin Career Center');
// Fallback WhatsApp admin (kalau tidak didefinisikan di file lain)


/* ==================== LIB ==================== */
require_once __DIR__ . '/seminar_module_integrated/module_includes/mailer.php';
$bl_file = __DIR__ . '/seminar_module_integrated/module_includes/blocklist.php';
if (is_file($bl_file)) require_once $bl_file;

// helper safe-require agar gak bikin 500 kalau file belum ada
// helper safe-require agar gak bikin 500 kalau file belum ada
function try_require(string $rel, ?callable $fallback = null): void {
  $abs = __DIR__.'/'.$rel;
  if (is_file($abs)) { require_once $abs; return; }
  if ($fallback) { $fallback(); }
}

// ✅ TAMBAHAN: Load export hook
try_require('admin/export_hook.php', function() {
  if (!function_exists('cc_trigger_export_excel')) {
    function cc_trigger_export_excel(): void { /* stub */ }
  }
});

try_require('includes/wa_helper.php', function () {
  // Fallback WA helper supaya tidak fatal kalau file tidak ada
  if (!function_exists('cc_wa_norm')) {
    function cc_wa_norm($hp){ return preg_replace('/\D+/', '', (string)$hp); }
  }
  if (!function_exists('cc_wa_link')) {
    function cc_wa_link($hp, $unused = null, $text = '') {
      $hp = cc_wa_norm($hp);
      return 'https://wa.me/'.$hp.($text !== '' ? ('?text='.rawurlencode($text)) : '');
    }
  }
});
try_require('components/admin_wa_footer.php');



/* ==================== CORE TABLE ENSURERS (fallback) ==================== */
function ensure_core_tables(mysqli $db): void {
  // seminar_users
  $db->query("
    CREATE TABLE IF NOT EXISTS seminar_users (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(191) NOT NULL,
      npm VARCHAR(32) NOT NULL UNIQUE,
      email VARCHAR(191) NOT NULL UNIQUE,
      program_studi VARCHAR(191) NOT NULL,
      status_perkuliahan ENUM('Reguler','Karyawan','RPL') NOT NULL DEFAULT 'Reguler',
      no_hp VARCHAR(64) NOT NULL,
      bukti_pembayaran VARCHAR(255) NULL,
      password VARCHAR(255) NOT NULL,
      is_verified TINYINT(1) NOT NULL DEFAULT 0,
      email_verified_at DATETIME NULL,
      status VARCHAR(32) NOT NULL DEFAULT 'otp_pending',
      re_enroll_from_noshow TINYINT(1) NOT NULL DEFAULT 0,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX(status_perkuliahan),
      INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");

  // seminar_verifications
  $db->query("
    CREATE TABLE IF NOT EXISTS seminar_verifications (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      otp_code VARCHAR(6) NOT NULL,
      expires_at DATETIME NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX(user_id),
      FOREIGN KEY (user_id) REFERENCES seminar_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");

  // training_schedules
  $db->query("
    CREATE TABLE IF NOT EXISTS training_schedules (
      id INT AUTO_INCREMENT PRIMARY KEY,
      kegiatan ENUM('seminar','mockup') NOT NULL,
      tanggal DATE NOT NULL,
      sesi ENUM('pagi','siang') NOT NULL,
      kuota INT NOT NULL DEFAULT 0,
      UNIQUE KEY uniq_sched (kegiatan, tanggal, sesi),
      INDEX(kegiatan), INDEX(tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");

  // training_participants
  $db->query("
    CREATE TABLE IF NOT EXISTS training_participants (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      schedule_id INT NOT NULL,
      kegiatan ENUM('seminar','mockup') NOT NULL,
      hadir TINYINT(1) NOT NULL DEFAULT 0,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX(user_id), INDEX(schedule_id), INDEX(kegiatan),
      UNIQUE KEY uniq_user_kegiatan (user_id, kegiatan),
      FOREIGN KEY (user_id) REFERENCES seminar_users(id) ON DELETE CASCADE,
      FOREIGN KEY (schedule_id) REFERENCES training_schedules(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");

  // ✅ PENTING: Jangan tambahkan cleanup query di sini!
  // Cleanup OTP expired harus dijalankan via cron job terpisah
}

/* ==================== CLEANUP EXPIRED OTP ==================== */
/**
 * Fungsi untuk membersihkan akun yang OTP-nya expired.
 * JANGAN dipanggil di setiap page load!
 * Jalankan via cron job atau manual trigger saja.
 */
function cleanup_expired_otp_accounts(mysqli $db): int {
  // Hapus akun yang:
  // 1. Status = 'otp_pending'
  // 2. is_verified = 0
  // 3. Semua OTP yang ada sudah expired (tidak ada OTP valid)
  
  $query = "
    DELETE u FROM seminar_users u
    WHERE u.status = 'otp_pending'
      AND u.is_verified = 0
      AND NOT EXISTS (
        SELECT 1 FROM seminar_verifications v
        WHERE v.user_id = u.id
        AND v.expires_at >= NOW()
      )
      AND EXISTS (
        SELECT 1 FROM seminar_verifications v2
        WHERE v2.user_id = u.id
      )
  ";
  
  $result = $db->query($query);
  return $result ? $db->affected_rows : 0;
}

// ✅ Inisialisasi tabel (hanya CREATE TABLE, tidak ada DELETE)
ensure_core_tables($mysqli);

// ✅ OPSIONAL: Auto-cleanup hanya jika dipanggil explicit via parameter
// Contoh: ?cleanup_otp=1 (untuk testing manual)
// Di production, gunakan cron job!
if (isset($_GET['cleanup_otp']) && $_GET['cleanup_otp'] === '1') {
  $deleted = cleanup_expired_otp_accounts($mysqli);
  if (isset($_GET['debug'])) {
    echo "Cleanup: $deleted akun dihapus.<br>";
  }
}
/* ==================== No-Show helpers: pastikan tabel & cegah daftar ulang ==================== */
function ns_ensure(mysqli $db): void
{
  $db->query("
    CREATE TABLE IF NOT EXISTS seminar_noshow(
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NULL,
      name VARCHAR(191) NULL,
      npm VARCHAR(32) NULL,
      email VARCHAR(191) NULL,
      whatsapp VARCHAR(64) NULL,
      note VARCHAR(255) DEFAULT 'Tidak mengikuti pelatihan',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX(npm), INDEX(email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");
  $cols = [];
  if ($res = $db->query("SHOW COLUMNS FROM seminar_noshow")) {
    while ($c = $res->fetch_assoc()) $cols[] = $c['Field'];
    $res->close();
  }
  foreach ([['name', 'VARCHAR(191) NULL'], ['npm', 'VARCHAR(32) NULL'], ['email', 'VARCHAR(191) NULL'], ['whatsapp', 'VARCHAR(64) NULL']] as [$c, $def]) {
    if (!in_array($c, $cols, true)) $db->query("ALTER TABLE seminar_noshow ADD COLUMN $c $def");
  }
}/* ✅ UPDATED: Cek apakah user terblokir (cek status di seminar_users) *//* ✅ UPDATED: Cek apakah user terblokir (cek status di seminar_users DAN seminar_noshow) */
function ns_blocked(mysqli $db, string $npm, string $email): bool
{
  ns_ensure($db);
  
  // ✅ CEK 1: Cek di tabel seminar_users dengan status 'noshow'
  if (!empty($npm)) {
    $st = $db->prepare("SELECT 1 FROM seminar_users WHERE npm=? AND status='noshow' LIMIT 1");
    $st->bind_param("s", $npm);
    $st->execute();
    $hit = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($hit) return true;
  }
  
  if (!empty($email)) {
    $st = $db->prepare("SELECT 1 FROM seminar_users WHERE email=? AND status='noshow' LIMIT 1");
    $st->bind_param("s", $email);
    $st->execute();
    $hit = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($hit) return true;
  }
  
  // ✅ CEK 2: Cek di tabel seminar_noshow (BLOKIR PERMANENT)
  if (!empty($npm)) {
    $st = $db->prepare("SELECT 1 FROM seminar_noshow WHERE npm=? LIMIT 1");
    $st->bind_param("s", $npm);
    $st->execute();
    $hit = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($hit) return true;
  }
  
  if (!empty($email)) {
    $st = $db->prepare("SELECT 1 FROM seminar_noshow WHERE email=? LIMIT 1");
    $st->bind_param("s", $email);
    $st->execute();
    $hit = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($hit) return true;
  }
  
  return false;
}/* ✅ UPDATED: Aktifkan kembali akun no-show (ubah status ke otp_pending) *//* ✅ UPDATED: ns_clear() - TIDAK LAGI MENGHAPUS dari seminar_noshow */
function ns_clear(mysqli $db, ?int $uid = null, string $npm = '', string $email = ''): void
{
  ns_ensure($db);
  
  // ✅ UPDATE STATUS di seminar_users kembali ke 'otp_pending'
  if (!empty($uid)) {
    $st = $db->prepare("UPDATE seminar_users SET status='otp_pending', is_verified=0 WHERE id=? AND status='noshow'");
    $st->bind_param("i", $uid);
    $st->execute();
    $st->close();
  }
  
  if (!empty($npm)) {
    $st = $db->prepare("UPDATE seminar_users SET status='otp_pending', is_verified=0 WHERE npm=? AND status='noshow'");
    $st->bind_param("s", $npm);
    $st->execute();
    $st->close();
  }
  
  if (!empty($email)) {
    $st = $db->prepare("UPDATE seminar_users SET status='otp_pending', is_verified=0 WHERE email=? AND status='noshow'");
    $st->bind_param("s", $email);
    $st->execute();
    $st->close();
  }
  
  
}
/* Hapus semua pilihan jadwal (seminar & mockup) milik user */
function tp_clear_user_picks(mysqli $db, int $uid): void
{
  $st = $db->prepare("DELETE FROM training_participants WHERE user_id=?");
  $st->bind_param("i", $uid);
  $st->execute();
  $st->close();
}
/* Tambah entri No-Show (hindari duplikat by npm/email) */
/* ✅ UPDATED: Tandai user sebagai no-show (update status saja, TIDAK DELETE data) */
function ns_add(mysqli $db, ?int $uid = null, string $name = '', string $npm = '', string $email = '', string $wa = '', string $note = 'Tidak mengikuti pelatihan'): void
{
  ns_ensure($db);
  
  // ✅ HANYA UPDATE STATUS ke 'noshow' di seminar_users
  if (!empty($uid)) {
    $st = $db->prepare("UPDATE seminar_users SET status='noshow' WHERE id=?");
    $st->bind_param("i", $uid);
    $st->execute();
    $st->close();
  } elseif (!empty($npm)) {
    $st = $db->prepare("UPDATE seminar_users SET status='noshow' WHERE npm=?");
    $st->bind_param("s", $npm);
    $st->execute();
    $st->close();
  } elseif (!empty($email)) {
    $st = $db->prepare("UPDATE seminar_users SET status='noshow' WHERE email=?");
    $st->bind_param("s", $email);
    $st->execute();
    $st->close();
  }
  
  // ✅ OPSIONAL: Simpan ke tabel seminar_noshow untuk tracking/reporting
  $exists = false;
  if (!empty($npm)) {
    $st = $db->prepare("SELECT 1 FROM seminar_noshow WHERE npm=? LIMIT 1");
    $st->bind_param("s", $npm);
    $st->execute();
    $exists = (bool)$st->get_result()->fetch_row();
    $st->close();
  }
  
  if (!$exists && !empty($email)) {
    $st = $db->prepare("SELECT 1 FROM seminar_noshow WHERE email=? LIMIT 1");
    $st->bind_param("s", $email);
    $st->execute();
    $exists = (bool)$st->get_result()->fetch_row();
    $st->close();
  }
  
  if (!$exists) {
    $st = $db->prepare("INSERT INTO seminar_noshow (user_id,name,npm,email,whatsapp,note) VALUES (?,?,?,?,?,?)");
    $st->bind_param("isssss", $uid, $name, $npm, $email, $wa, $note);
    $st->execute();
    $st->close();
  }
}

// mailer (wajib ada send_mail, tapi kalau belum ada, stub aja biar gak fatal)
try_require('seminar_module_integrated/module_includes/mailer.php', function () {
  if (!function_exists('send_mail')) {
    function send_mail($to, $name, $subj, $html) { return false; }
  }
});

/* ✅ UPDATED: Tandai user sebagai rejected (update status saja) */
function ns_mark_rejected(mysqli $db, int $uid, string $note = 'Ditolak verifikasi admin'): void
{
  ns_ensure($db);
  
  $st = $db->prepare("SELECT id,name,npm,email,no_hp FROM seminar_users WHERE id=? LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  $st->close();
  
  if (!$u) return;
  
  // ✅ UPDATE STATUS ke 'rejected' (atau 'noshow' tergantung kasus)
  $st = $db->prepare("UPDATE seminar_users SET status='rejected' WHERE id=?");
  $st->bind_param("i", $uid);
  $st->execute();
  $st->close();
  
  // ✅ OPSIONAL: Simpan ke seminar_noshow untuk tracking
  ns_add($db, (int)$u['id'], $u['name'] ?? '', $u['npm'] ?? '', $u['email'] ?? '', $u['no_hp'] ?? '', $note);
}


/* ===== Fallback blocklist (jika module_includes/blocklist.php tidak ada) ===== */
if (!function_exists('bl_ensure_table')) {
  function bl_ensure_table(mysqli $db): void
  {
    $db->query("
      CREATE TABLE IF NOT EXISTS seminar_cert_blocklist (
        id INT AUTO_INCREMENT PRIMARY KEY,
        npm VARCHAR(32) NOT NULL UNIQUE,
        email VARCHAR(191) NULL,
        name VARCHAR(255) NULL,
        whatsapp VARCHAR(64) NULL,
        note VARCHAR(255) DEFAULT 'certificate issued',
        issued_at DATETIME DEFAULT CURRENT_TIMESTAMP
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
  }
}
if (!function_exists('bl_has_npm')) {
  function bl_has_npm(mysqli $db, string $npm): bool
  {
    $st = $db->prepare("SELECT 1 FROM seminar_cert_blocklist WHERE npm=? LIMIT 1");
    $st->bind_param("s", $npm);
    $st->execute();
    $ok = (bool)$st->get_result()->fetch_row();
    $st->close();
    return $ok;
  }
}
if (!function_exists('bl_has_email')) {
  function bl_has_email(mysqli $db, string $email): bool
  {
    $st = $db->prepare("SELECT 1 FROM seminar_cert_blocklist WHERE email=? LIMIT 1");
    $st->bind_param("s", $email);
    $st->execute();
    $exists = (bool)$st->get_result()->fetch_row();
    $st->close();
    return $exists;
  }
}
if (!function_exists('bl_add')) {
  function bl_add(mysqli $db, string $npm, ?string $email = null, string $reason = '', ?string $name = null, ?string $wa = null): void
  {
    $st = $db->prepare("INSERT IGNORE INTO seminar_cert_blocklist (npm,email,name,whatsapp,note) VALUES (?,?,?,?,?)");
    $st->bind_param("sssss", $npm, $email, $name, $wa, $reason);
    $st->execute();
    $st->close();
  }
}

/* ===== Helper table password_resets ===== */
function pr_ensure_table(mysqli $db): void
{
  $db->query("
    CREATE TABLE IF NOT EXISTS password_resets (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      otp_code VARCHAR(6) NOT NULL,
      expires_at DATETIME NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX(user_id),
      FOREIGN KEY (user_id) REFERENCES seminar_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");
}

function ensure_user_flags(mysqli $db): void {
  $cols = [];
  if ($res = $db->query("SHOW COLUMNS FROM seminar_users")) {
    while ($c = $res->fetch_assoc()) $cols[] = $c['Field'];
    $res->close();
  }
  if (!in_array('re_enroll_from_noshow', $cols, true)) {
    $db->query("ALTER TABLE seminar_users ADD COLUMN re_enroll_from_noshow TINYINT(1) NOT NULL DEFAULT 0");
  }
}



/* ==================== BOOT ==================== */
if (session_status() === PHP_SESSION_NONE) session_start();

// Pastikan seluruh tabel yang dibutuhkan ada (aman dipanggil berkali-kali)
ensure_core_tables($mysqli);
bl_ensure_table($mysqli);
pr_ensure_table($mysqli);
ensure_user_flags($mysqli);


/* ==================== AUTO-SKIP LOGIN JIKA SUDAH LOGIN ==================== */
/* Tentukan landing yang tepat (pilih sesi vs. detail peserta) */
function pss_compute_landing(mysqli $db, int $uid): string
{
  // ambil status akademik
  $st = $db->prepare("SELECT status_perkuliahan FROM seminar_users WHERE id=? LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $row = $st->get_result()->fetch_assoc();
  $st->close();
  $status = $row['status_perkuliahan'] ?? 'RPL';

  // helper: sudah pernah pilih jadwal untuk kegiatan X?
  $has = function (string $kg) use ($db, $uid): bool {
    $q = $db->prepare("SELECT 1
                       FROM training_participants tp
                       JOIN training_schedules ts ON ts.id=tp.schedule_id
                       WHERE tp.user_id=? AND ts.kegiatan=? LIMIT 1");
    $q->bind_param("is", $uid, $kg);
    $q->execute();
    $ok = (bool)$q->get_result()->fetch_row();
    $q->close();
    return $ok;
  };

  $pickSem  = $has('seminar');
  $pickMock = $has('mockup');

  // Aturan landing:
  // Reguler  -> tetap di pilih-sesi sampai Seminar+Mockup lengkap
  // Karyawan -> tetap di pilih-sesi sampai Seminar ada (Mockup opsional)
  // RPL      -> tidak dipaksa lengkap, tetap diarahkan ke pilih-sesi (opsional, ada tombol Lanjut)
  if ($status === 'Reguler') {
    $goPick = !($pickSem && $pickMock);
  } elseif ($status === 'Karyawan') {
    $goPick = !$pickSem; // wajib seminarnya saja
  } else { // RPL
    $goPick = true; // tampilkan halaman pilih-sesi, tapi nanti tombol Lanjut selalu tersedia
  }

  return $goPick
    ? 'pelatihan_softskill.php?page=pilih-sesi'
    : 'pelatihan_softskill.php?page=peserta-softskill';
}

/* ==================== PERBAIKAN: UTIL FUNCTIONS ==================== */

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function nowStr(){ return date('Y-m-d H:i:s'); }

function is_logged_in(){ 
  if (session_status() === PHP_SESSION_NONE) session_start();
  return isset($_SESSION['user_id']); 
}

function user(){ 
  if (session_status() === PHP_SESSION_NONE) session_start();
  return $_SESSION['user'] ?? null; 
}

function flash($k, $v = null){
  if (session_status() === PHP_SESSION_NONE) session_start();
  if ($v !== null) { $_SESSION['flash'][$k] = $v; return; }
  $m = $_SESSION['flash'][$k] ?? null;
  if ($m) unset($_SESSION['flash'][$k]);
  return $m;
}

function header_html($title = 'Pelatihan Soft Skill')
{
  echo "<!doctype html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>";
  echo "<title>" . e($title) . "</title>";
  echo "<link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'>";
  echo "</head><body class='bg-light'>";
  echo "<nav class='navbar navbar-expand-lg navbar-dark bg-primary'><div class='container-fluid'>
          <a class='navbar-brand' href='?page=login'>Pelatihan Soft Skill</a>
          <div class='d-flex'>" . (is_logged_in() ? ("<span class='navbar-text me-3'>" . e(user()['name']) . "</span>") : "") . "</div>
        </div></nav><div class='container py-4'>";
}

function footer_html(){ echo "</div></body></html>"; }

function alert_html(){
  foreach (['error'=>'danger','success'=>'success','info'=>'info','warning'=>'warning'] as $k=>$cls) {
    $m = flash($k);
    if ($m) echo "<div class='alert alert-$cls'>$m</div>";
  }
}

function redirect($u){ header("Location: $u"); exit; }

/* ✅ PERBAIKAN: Fungsi OTP cooldown yang BENAR (hanya 1 definisi) */
/**
 * Cek apakah OTP bisa di-resend (cooldown mechanism)
 * @param array|null $ver - Data OTP terakhir dari database (harus ada field 'created_at')
 * @param int $cooldown - Cooldown dalam detik (default 60)
 * @return array [$canResend, $waitTime]
 */
function otp_can_resend(?array $ver, int $cooldown = 60): array {
  if (!$ver || empty($ver['created_at'])) {
    return [true, 0]; // Tidak ada OTP sebelumnya, boleh kirim
  }

  $lastSent = strtotime($ver['created_at']);
  $now = time();
  $elapsed = $now - $lastSent;

  if ($elapsed >= $cooldown) {
    return [true, 0]; // Sudah lewat cooldown, boleh kirim
  }

  $wait = $cooldown - $elapsed;
  return [false, $wait]; // Masih dalam cooldown
}

/* ✅ HAPUS fungsi otp_last_sent_ts() yang salah - tidak dipakai lagi */

/* ==================== UPLOAD HELPERS ==================== */
function handle_bukti_upload($field, $upload_dir)
{
  if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
    flash('error', 'Bukti pembayaran wajib diunggah (JPG/PNG/WebP, maks 5MB).');
    redirect('?page=register');
  }
  $f = $_FILES[$field];
  if ($f['error'] !== UPLOAD_ERR_OK) {
    flash('error', 'Upload bukti gagal (kode ' . $f['error'] . ').');
    redirect('?page=register');
  }
  if ($f['size'] > 5 * 1024 * 1024) {
    flash('error', 'Ukuran bukti maksimal 5MB.');
    redirect('?page=register');
  }
  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $mime = finfo_file($finfo, $f['tmp_name']);
  finfo_close($finfo);
  $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
  if (!isset($allowed[$mime])) {
    flash('error', 'Bukti harus JPG/PNG/WebP.');
    redirect('?page=register');
  }
  if (@getimagesize($f['tmp_name']) === false) {
    flash('error', 'File tidak valid (bukan gambar).');
    redirect('?page=register');
  }
  $ext = $allowed[$mime];
  $fname = 'bukti_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
  $dest = rtrim($upload_dir, '/') . '/' . $fname;
  if (!move_uploaded_file($f['tmp_name'], $dest)) {
    flash('error', 'Gagal menyimpan bukti.');
    redirect('?page=register');
  }
  return 'uploads/' . $fname;
}

/* ==================== SCHEDULE HELPERS ==================== */
/* Status mulai sesi (WIB) */
/* Status mulai sesi berdasarkan jam_mulai (bukan lagi sesi pagi/siang) */
function session_started(string $tanggal, ?string $jam_mulai): bool
{
  if (empty($jam_mulai)) {
    // Fallback: jika jam_mulai kosong, anggap belum mulai
    return false;
  }
  
  $tz = new DateTimeZone('Asia/Jakarta');
  $now = new DateTime('now', $tz);
  $dtStart = DateTime::createFromFormat('Y-m-d H:i:s', $tanggal . ' ' . $jam_mulai, $tz);
  
  if (!$dtStart) return false;
  return $now >= $dtStart;
}


/* Ambil N hari kerja mulai hari ini (default 2) */

/* Ambil N hari kerja setelah sebuah tanggal (lewati Sabtu/Minggu) */

/* ✅ FLEXIBLE: Ambil SEMUA jadwal yang belum mulai (tanpa batasan tanggal) */
function fetch_schedules(mysqli $db, string $kegiatan): array
{
  $today = date('Y-m-d');
  $now = date('H:i:s');
  
  $sql = "SELECT s.*,
              (SELECT COUNT(*) FROM training_participants tp WHERE tp.schedule_id=s.id) AS terdaftar
          FROM training_schedules s
          WHERE s.kegiatan=?
            AND (
              s.tanggal > ? 
              OR (s.tanggal = ? AND s.jam_mulai > ?)
            )
          ORDER BY s.tanggal ASC, s.jam_mulai ASC";
  
  $st = $db->prepare($sql);
  $st->bind_param('ssss', $kegiatan, $today, $today, $now);
  $st->execute();
  $rs = $st->get_result();
  
  $out = [];
  while ($row = $rs->fetch_assoc()) {
    $out[] = $row;
  }
  $st->close();
  
  return $out;
}

/* Boleh pilih? (belum mulai & belum penuh) */
function can_select(array $row): bool
{
  if (session_started($row['tanggal'], $row['jam_mulai'] ?? null)) return false;
  if ((int)$row['terdaftar'] >= (int)$row['kuota']) return false;
  return true;
}

/* Format waktu untuk ditampilkan */
function format_time_range(?string $jam_mulai, ?string $jam_selesai): string
{
  if (empty($jam_mulai)) return '-';
  
  $mulai = substr($jam_mulai, 0, 5); // HH:MM
  
  if (!empty($jam_selesai)) {
    $selesai = substr($jam_selesai, 0, 5);
    return $mulai . ' - ' . $selesai;
  }
  
  return $mulai;
}

/* Helper: cek bentrok waktu pada tanggal yang sama */
function check_time_conflict(mysqli $db, int $uid, string $tanggal, string $kegiatan, ?string $jam_mulai, ?string $jam_selesai): bool
{
  if (empty($jam_mulai)) return false;
  
  // Ambil semua jadwal user di tanggal yang sama (kegiatan lain)
  $other = ($kegiatan === 'seminar') ? 'mockup' : 'seminar';
  
  $st = $db->prepare("
    SELECT ts.jam_mulai, ts.jam_selesai
    FROM training_participants tp
    JOIN training_schedules ts ON ts.id = tp.schedule_id
    WHERE tp.user_id = ? AND ts.tanggal = ? AND ts.kegiatan = ?
    LIMIT 1
  ");
  $st->bind_param("iss", $uid, $tanggal, $other);
  $st->execute();
  $existing = $st->get_result()->fetch_assoc();
  $st->close();
  
  if (!$existing || empty($existing['jam_mulai'])) return false;
  
  // Cek overlap waktu
  $new_start = strtotime($jam_mulai);
  $new_end = !empty($jam_selesai) ? strtotime($jam_selesai) : ($new_start + 3600); // default +1 jam
  
  $exist_start = strtotime($existing['jam_mulai']);
  $exist_end = !empty($existing['jam_selesai']) ? strtotime($existing['jam_selesai']) : ($exist_start + 3600);
  
  // Ada overlap jika: new_start < exist_end DAN new_end > exist_start
  return ($new_start < $exist_end && $new_end > $exist_start);
}

/* Helper: nama hari dalam Bahasa Indonesia */
function get_day_name(string $date): string {
  $hari_map = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu'
  ];
  
  $day_en = date('l', strtotime($date));
  return $hari_map[$day_en] ?? $day_en;
}


/* ==================== ROUTING ==================== */
$page = $_GET['page'] ?? 'login';


/* ---------- REGISTER (POST) ---------- */
if ($page === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $name = trim($_POST['name'] ?? '');
  $npm  = trim($_POST['npm'] ?? '');
  $email= trim($_POST['email'] ?? '');
  $prodi= trim($_POST['program_studi'] ?? '');
  $jenis= trim($_POST['status_perkuliahan'] ?? '');
  $nohp = trim($_POST['no_hp'] ?? '');
  $nohp = preg_replace('/\D/', '', $nohp);
  $pwd  = $_POST['password'] ?? '';
  $pwd2 = $_POST['password_confirmation'] ?? '';

  if ($pwd !== $pwd2) {
    flash('error', 'Konfirmasi password tidak cocok.');
    redirect('?page=register');
  }

  // ✅ PENTING: CEK BLOCKLIST SERTIFIKAT (permanent block)
  if (bl_has_npm($mysqli, $npm) || bl_has_email($mysqli, $email)) {
    flash('error', 'NPM/Email ini sudah pernah menerima sertifikat. Tidak dapat mendaftar kembali. Hubungi admin jika ada pertanyaan.');
    redirect('?page=register');
  }

  // ✅ CRITICAL: CEK NO-SHOW BLOCKLIST (permanent block - TIDAK BISA RE-REGISTER)
  if (ns_blocked($mysqli, $npm, $email)) {
    $msg = '<strong>Pendaftaran Ditolak</strong><br>'
         . 'NPM/Email Anda tercatat <b>tidak mengikuti pelatihan</b> sebelumnya dan <b>tidak dapat mendaftar kembali</b>.<br><br>'
         . '<b>Untuk informasi lebih lanjut, silakan hubungi admin dengan menyertakan:</b><br>'
         . '• Nama Lengkap<br>'
         . '• NPM<br>'
         . '• Email yang digunakan saat pendaftaran<br>'
         . '• Alasan ketidakhadiran (jika ada)<br><br>'
         . '<small class="text-muted">Admin akan meninjau kasus Anda dan memberikan keputusan.</small>';
    flash('error', $msg);
    redirect('?page=register');
  }

  // Cek akun lama (berdasarkan NPM/Email)
  $st = $mysqli->prepare("SELECT * FROM seminar_users WHERE npm=? OR email=? LIMIT 1");
  $st->bind_param("ss",$npm,$email);
  $st->execute();
  $existing = $st->get_result()->fetch_assoc();
  $st->close();

  // Upload bukti + hash password
  $bukti_path = handle_bukti_upload('bukti_pembayaran', $upload_dir);
  $hash = password_hash($pwd, PASSWORD_BCRYPT);
  $now  = nowStr();

  if ($existing) {
    // ✅ HANYA izinkan update jika status BUKAN 'noshow'
    $existingStatus = $existing['status'] ?? '';
    
    if ($existingStatus === 'noshow') {
      // Double-check: seharusnya sudah terblokir di atas, tapi untuk safety
      flash('error', 'Akun Anda tidak aktif karena tidak mengikuti pelatihan. Hubungi admin untuk informasi lebih lanjut.');
      redirect('?page=register');
    }
    
    if ($existingStatus === 'rejected') {
      $uid = (int)$existing['id'];

      $sql = "UPDATE seminar_users
              SET name=?, npm=?, email=?, program_studi=?, status_perkuliahan=?, no_hp=?,
                  bukti_pembayaran=?, password=?, is_verified=0, email_verified_at=NULL, 
                  status='otp_pending'
              WHERE id=? LIMIT 1";
      $st = $mysqli->prepare($sql);
      $st->bind_param("ssssssssi", $name,$npm,$email,$prodi,$jenis,$nohp,$bukti_path,$hash,$uid);
      if(!$st->execute()){
        flash('error','Gagal memperbarui pendaftaran: '.$st->error);
        redirect('?page=register');
      }
      $st->close();

      tp_clear_user_picks($mysqli, $uid);

      // Reset & kirim OTP baru
      $mysqli->query("DELETE FROM seminar_verifications WHERE user_id=".$uid);
      $otp = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
      $exp = date('Y-m-d H:i:s', time()+15*60);
      $st  = $mysqli->prepare("INSERT INTO seminar_verifications (user_id,otp_code,expires_at) VALUES (?,?,?)");
      $st->bind_param("iss",$uid,$otp,$exp);
      $st->execute();
      $st->close();

      send_mail($email,$name,"Kode OTP Verifikasi Akun - Pelatihan Soft Skill",
        "<p>Halo <b>".e($name)."</b>,</p><p>Kode OTP:</p>
         <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
         <p>Berlaku 15 menit.</p>");

      setcookie("otp_uid", $uid, [
        'expires' => time() + 900,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
      ]);

      flash('info','Pendaftaran diperbarui. OTP telah dikirim ke email.');
      cc_trigger_export_excel();
      redirect("?page=verify&uid=".$uid);

    } elseif (in_array($existingStatus, ['otp_pending','pending_admin','approved'], true)) {
      flash('error','NPM atau Email ini sudah pernah mendaftar sebelumnya. Silakan login dengan akun lama atau hubungi admin.');
      redirect('?page=register');
    } else {
      flash('error','Status akun lama tidak dikenali. Hubungi admin.');
      redirect('?page=register');
    }

  } else {
    // ==== insert akun baru ====
    $st = $mysqli->prepare("INSERT INTO seminar_users
        (name,npm,email,program_studi,status_perkuliahan,no_hp,bukti_pembayaran,password,is_verified,status,created_at)
        VALUES (?,?,?,?,?,?,?,?,0,'otp_pending',?)");
    $st->bind_param("sssssssss", $name,$npm,$email,$prodi,$jenis,$nohp,$bukti_path,$hash,$now);
    if(!$st->execute()){
      flash('error','Gagal register: '.$st->error);
      redirect('?page=register');
    }
    $user_id = $st->insert_id;
    $st->close();

    // Buat OTP
    $otp = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
    $exp = date('Y-m-d H:i:s', time()+15*60);
    $st  = $mysqli->prepare("INSERT INTO seminar_verifications (user_id,otp_code,expires_at) VALUES (?,?,?)");
    $st->bind_param("iss",$user_id,$otp,$exp);
    $st->execute();
    $st->close();

    send_mail($email,$name,"Kode OTP Verifikasi Akun - Pelatihan Soft Skill",
      "<p>Halo <b>".e($name)."</b>,</p><p>Kode OTP:</p>
       <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
       <p>Berlaku 15 menit.</p>");

    setcookie("otp_uid", $user_id, [
      'expires' => time() + 900,
      'path' => '/',
      'secure' => true,
      'httponly' => true,
      'samesite' => 'Strict'
    ]);

    flash('info','Akun dibuat. OTP telah dikirim ke email Anda.');
    cc_trigger_export_excel();
    redirect("?page=verify&uid=".$user_id);
  }
}

/* ---------- VERIFY (POST) - Handle Form Submission ---------- */
if ($page === 'verify' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $uid = intval($_POST['uid'] ?? $_COOKIE['otp_uid'] ?? 0);

  // Handle resend OTP request
  if (isset($_POST['resend'])) {
    if ($uid <= 0) {
      flash('error', 'Session tidak valid.');
      redirect('?page=register');
    }
    $st = $mysqli->prepare("SELECT otp_code, expires_at, created_at FROM seminar_verifications WHERE user_id=? ORDER BY id DESC LIMIT 1");
if (!$st) {
  flash('error', 'Database error: ' . $mysqli->error);
  redirect('?page=verify&uid=' . $uid);
}
$st->bind_param("i", $uid);
$st->execute();
$ver = $st->get_result()->fetch_assoc();
$st->close();
    // ... rest of code
    [$canResend, $wait] = otp_can_resend($ver, 60);
    if (!$canResend) {
      flash('error', 'Tunggu ' . (int)$wait . ' detik untuk kirim ulang.');
      redirect("?page=verify&uid=" . $uid);
    }

    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $exp = date('Y-m-d H:i:s', time() + 15 * 60);
    $st  = $mysqli->prepare("INSERT INTO seminar_verifications (user_id,otp_code,expires_at) VALUES (?,?,?)");
    $st->bind_param("iss", $uid, $otp, $exp);
    $st->execute();
    $st->close();

    $st = $mysqli->prepare("SELECT name,email FROM seminar_users WHERE id=? LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();

    $html = "<p>Halo <b>" . e($u['name'] ?? 'Peserta') . "</b>,</p><p>Kode OTP:</p>
             <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
             <p>Berlaku 15 menit.</p>";
    send_mail($u['email'] ?? '', $u['name'] ?? 'Peserta', "Kode OTP Verifikasi Akun - Pelatihan Soft Skill", $html);

    flash('success', 'OTP baru telah dikirim ke email.');
    redirect("?page=verify&uid=" . $uid);
  }

  // Handle OTP verification
  $otp = trim($_POST['otp'] ?? '');
  $st = $mysqli->prepare("SELECT otp_code,expires_at FROM seminar_verifications WHERE user_id=? ORDER BY id DESC LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $ver = $st->get_result()->fetch_assoc();
  $st->close();

  if (!$ver) {
    flash('error', 'OTP tidak ditemukan.');
    redirect("?page=verify&uid=" . $uid);
  }
  if ($ver['otp_code'] !== $otp) {
    flash('error', 'OTP salah.');
    redirect("?page=verify&uid=" . $uid);
  }
  if (strtotime($ver['expires_at']) < time()) {
    flash('error', 'OTP kadaluarsa.');
    redirect("?page=verify&uid=" . $uid);
  }

  $now = nowStr();
  $st = $mysqli->prepare("UPDATE seminar_users SET is_verified=1, email_verified_at=?, status='pending_admin' WHERE id=? LIMIT 1");
  $st->bind_param("si", $now, $uid);
  $st->execute();
  $updated = $st->affected_rows > 0;
  $st->close();
  
  /* === Notifikasi ke admin: ada pendaftar menunggu verifikasi === */
  if ($updated && defined('ADMIN_EMAIL') && filter_var(ADMIN_EMAIL, FILTER_VALIDATE_EMAIL)) {
    $st = $mysqli->prepare("SELECT name,npm,email,program_studi,status_perkuliahan,no_hp FROM seminar_users WHERE id=? LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $uinfo = $st->get_result()->fetch_assoc();
    $st->close();
  
    $subj = 'Menunggu Verifikasi Pendaftaran: ' .
            ($uinfo['name'] ?? 'Peserta') . ' - ' . ($uinfo['npm'] ?? '');
  
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '-';
    $ua  = $_SERVER['HTTP_USER_AGENT'] ?? '-';
    $wib = date('Y-m-d H:i:s');
  
    $body = '
      <p>Halo ' . e(defined('ADMIN_NAME') ? ADMIN_NAME : 'Admin') . ',</p>
      <p>Ada pendaftar <b>menunggu verifikasi</b>.</p>
      <table style="border-collapse:collapse">
        <tr><td style="padding:2px 6px">Nama</td><td>:</td><td>' . e($uinfo['name'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">NPM</td><td>:</td><td>' . e($uinfo['npm'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">Email</td><td>:</td><td>' . e($uinfo['email'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">Program Studi</td><td>:</td><td>' . e($uinfo['program_studi'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">Status Perkuliahan</td><td>:</td><td>' . e($uinfo['status_perkuliahan'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">No. WhatsApp</td><td>:</td><td>' . e($uinfo['no_hp'] ?? '-') . '</td></tr>
        <tr><td style="padding:2px 6px">Waktu</td><td>:</td><td>' . e($wib) . ' WIB</td></tr>
        <tr><td style="padding:2px 6px">IP</td><td>:</td><td>' . e($ip) . '</td></tr>
        <tr><td style="padding:2px 6px">UA</td><td>:</td><td>' . e($ua) . '</td></tr>
      </table>
      <p>Silakan lakukan verifikasi melalui panel admin.</p>';
  
    @send_mail(ADMIN_EMAIL, defined('ADMIN_NAME') ? ADMIN_NAME : 'Admin', $subj, $body);
  }
  
// ✅ Hapus cookie setelah verifikasi berhasil
setcookie("otp_uid", "", time() - 3600, "/");

flash('success', 'Email terverifikasi. Menunggu persetujuan admin.');
cc_trigger_export_excel(); // ✅ TRIGGER EXCEL UPDATE
redirect('?page=login');
}

/* ---------- VERIFY (GET) - Display Form ---------- */
if ($page === 'verify' && $_SERVER['REQUEST_METHOD'] === 'GET') {
  // ✅ FIX: Ambil UID dari URL atau cookie
  $uid = intval($_GET['uid'] ?? $_COOKIE['otp_uid'] ?? 0);

  if ($uid === 0) {
    flash('error', 'Sesi verifikasi tidak ditemukan. Silakan daftar ulang.');
    redirect('?page=register');
  }

  // Ambil OTP terakhir
// ✅ PERBAIKAN: Tambahkan created_at
$st = $mysqli->prepare("SELECT otp_code, expires_at, created_at FROM seminar_verifications WHERE user_id=? ORDER BY id DESC LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $ver = $st->get_result()->fetch_assoc();
  $st->close();

  // Jika tidak ada OTP atau sudah expired
  if (!$ver) {
    flash('error', 'OTP tidak ditemukan atau sudah kadaluarsa. Silakan daftar ulang.');
    setcookie("otp_uid", "", time() - 3600, "/");
    redirect('?page=register');
  }

  // ✅ TAMBAHAN: Cek apakah OTP sudah expired
  if (strtotime($ver['expires_at']) < time()) {
    // Hapus akun yang OTP-nya expired (opsional, tergantung kebijakan)
    $st = $mysqli->prepare("DELETE FROM seminar_users WHERE id=? AND status='otp_pending'");
$st->bind_param("i", $uid);
$st->execute();
$st->close();
    flash('error', 'OTP sudah kadaluarsa. Silakan daftar ulang.');
    setcookie("otp_uid", "", time() - 3600, "/");
    redirect('?page=register');
  }

  [$canResend, $wait] = otp_can_resend($ver, 60);
  header_html('Verifikasi Email');
  alert_html();
  echo "<div class='row justify-content-center'><div class='col-md-6'>
    <div class='card shadow-sm'><div class='card-body'>
      <h5 class='card-title'>Verifikasi Email</h5>

      <form method='post' action='?page=verify' class='mb-3'>
        <input type='hidden' name='uid' value='" . e($uid) . "'>
        <div class='mb-3'>
          <label class='form-label'>Masukkan Kode OTP</label>
          <input name='otp' class='form-control' required maxlength='6' pattern='[0-9]{6}' placeholder='Contoh: 123456'>
        </div>
        <button class='btn btn-primary w-100'>Verifikasi</button>
      </form>

      <form method='post' action='?page=verify' class='d-grid'>
        <input type='hidden' name='uid' value='" . e($uid) . "'>
        <input type='hidden' name='resend' value='1'>
        <button id='resendBtn' class='btn btn-outline-secondary' " . ($canResend ? "" : "disabled") . " data-wait='" . (int)$wait . "'>
          " . ($canResend ? "Kirim Ulang OTP" : "Kirim Ulang OTP (tunggu " . (int)$wait . " dtk)") . "
        </button>
      </form>

      <p class='text-muted mt-3'><small>OTP berlaku 15 menit. Kirim ulang dapat dilakukan setiap 60 detik.</small></p>
    </div></div></div></div>";

  echo "<script>
  (function(){
    var btn = document.getElementById('resendBtn');
    if (!btn) return;
    var wait = parseInt(btn.getAttribute('data-wait')||'0',10);
    var base = 'Kirim Ulang OTP';
    if (isNaN(wait) || wait <= 0) return;
    function tick(){
      if (wait <= 0){ btn.disabled=false; btn.textContent=base; clearInterval(t); return; }
      btn.disabled=true; btn.textContent = base + ' (tunggu ' + wait + ' dtk)'; wait--;
    }
    tick(); var t=setInterval(tick,1000);
  })();
  </script>";
  footer_html();
  exit;
}
/* ---------- LUPA SANDI (OTP SAJA) ---------- */
// STEP A (GET)
if ($page === 'forgot' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  header_html('Lupa Sandi');
  alert_html();
  $uid  = isset($_GET['uid'])  ? (int)$_GET['uid'] : 0;
  $sent = isset($_GET['sent']) ? (int)$_GET['sent'] : 0;

  echo '<div class="row justify-content-center"><div class="col-md-6"><div class="card shadow-sm"><div class="card-body">';

  if (!$uid || !$sent) {
    echo '
      <h5 class="card-title">Lupa sandi</h5>
      <p class="text-muted">Masukkan <b>email</b> yang terdaftar. Kami akan kirimkan <b>kode OTP 6 digit</b> ke email Anda.</p>
      <form method="post" action="?page=forgot">
        <input type="hidden" name="action" value="send">
        <div class="mb-3">
          <label class="form-label">Email atau NPM</label>
          <input name="email_or_npm" class="form-control" required>
        </div>
        <button class="btn btn-primary w-100">Kirim Kode OTP</button>
      </form>
      <div class="text-center mt-3">
      <a href="?page=login">&larr; Kembali ke Login</a> | 

    </div>';
  } else {
    $st = $mysqli->prepare("SELECT name,email FROM seminar_users WHERE id=? LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();

    $st = $mysqli->prepare("SELECT otp_code,expires_at,created_at FROM password_resets WHERE user_id=? ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $ver = $st->get_result()->fetch_assoc();
    $st->close();

    $lastSent = $ver ? strtotime($ver['created_at']) : 0;
    $elapsed  = time() - $lastSent;
    $canResend = $elapsed >= 60;
    $wait = $canResend ? 0 : (60 - $elapsed);

    echo '
      <h5 class="card-title">Masukkan Kode OTP</h5>
      <p class="text-muted">Kami telah mengirimkan kode ke: <b>' . e($u['email'] ?? '') . '</b></p>

      <form method="post" action="?page=forgot" class="mb-3">
        <input type="hidden" name="action" value="reset">
        <input type="hidden" name="uid" value="' . (int)$uid . '">
        <div class="mb-3">
          <label class="form-label">Kode OTP (6 digit)</label>
          <input name="otp" class="form-control" maxlength="6" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Password baru</label>
          <input type="password" name="password" class="form-control" required minlength="6">
        </div>
        <div class="mb-3">
          <label class="form-label">Ulangi password baru</label>
          <input type="password" name="password_confirmation" class="form-control" required minlength="6">
        </div>
        <button class="btn btn-success w-100">Simpan Password</button>
      </form>

      <form method="post" action="?page=forgot" class="d-grid">
        <input type="hidden" name="action" value="resend">
        <input type="hidden" name="uid" value="' . (int)$uid . '">
        <button id="resendBtn" class="btn btn-outline-secondary" ' . ($canResend ? '' : "disabled data-wait='$wait'") . '>
          ' . ($canResend ? 'Kirim Ulang OTP' : 'Kirim Ulang OTP (tunggu ' . (int)$wait . ' dtk)') . '
        </button>
      </form>

      <p class="text-muted mt-3"><small>OTP berlaku 15 menit. Pengiriman ulang tersedia setiap 60 detik.</small></p>

      <div class="text-center mt-3">
      <a href="?page=login">&larr; Kembali ke Login</a> | 
    </div>

      <script>
        (function(){
          var btn = document.getElementById("resendBtn");
          if (!btn) return;
          var wait = parseInt(btn.getAttribute("data-wait") || "0", 10);
          var base = "Kirim Ulang OTP";
          if (!wait) return;
          function tick(){
            if (wait <= 0){ btn.disabled=false; btn.textContent=base; clearInterval(t); return; }
            btn.disabled=true; btn.textContent = base + " (tunggu " + wait + " dtk)"; wait--;
          }
          tick(); var t=setInterval(tick,1000);
        })();
      </script>
    ';
  }

  echo '</div></div></div></div>';
  footer_html();
  exit;
}
// STEP B (POST)
if ($page === 'forgot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  if ($action === 'send') {
    $u = trim($_POST['email_or_npm'] ?? '');
    $st = $mysqli->prepare("SELECT id,name,email,is_verified FROM seminar_users WHERE email=? OR npm=? LIMIT 1");
    $st->bind_param("ss", $u, $u);
    $st->execute();
    $usr = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$usr || (int)$usr['is_verified'] !== 1 || empty($usr['email'])) {
      flash('success', 'Jika data cocok, kode OTP telah dikirim ke email terdaftar.');
      redirect('?page=forgot');
    }

    $uid = (int)$usr['id'];
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $exp = date('Y-m-d H:i:s', time() + 15 * 60);

    $st = $mysqli->prepare("INSERT INTO password_resets (user_id,otp_code,expires_at) VALUES (?,?,?)");
    $st->bind_param("iss", $uid, $otp, $exp);
    $st->execute();
    $st->close();

    $html = "<p>Halo <b>" . e($usr['name']) . "</b>,</p>
             <p>Kode OTP reset sandi Anda:</p>
             <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
             <p>Berlaku 15 menit.</p>";
    @send_mail($usr['email'], $usr['name'], 'Kode OTP Reset Sandi - Pelatihan Soft Skill', $html);

    flash('success', 'Kode OTP telah dikirim ke email.');
    redirect('?page=forgot&uid=' . $uid . '&sent=1');
  }
  if ($action === 'resend') {
    $uid = (int)($_POST['uid'] ?? 0);
    $st = $mysqli->prepare("SELECT created_at FROM password_resets WHERE user_id=? ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $last = $st->get_result()->fetch_assoc();
    $st->close();
    $elapsed = $last ? time() - strtotime($last['created_at']) : 999;
    if ($elapsed < 60) {
      flash('error', 'Tunggu ' . (60 - $elapsed) . ' detik untuk kirim ulang.');
      redirect('?page=forgot&uid=' . $uid . '&sent=1');
    }
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $exp = date('Y-m-d H:i:s', time() + 15 * 60);
    $st = $mysqli->prepare("INSERT INTO password_resets (user_id,otp_code,expires_at) VALUES (?,?,?)");
    $st->bind_param("iss", $uid, $otp, $exp);
    $st->execute();
    $st->close();

    $st = $mysqli->prepare("SELECT name,email FROM seminar_users WHERE id=? LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $usr = $st->get_result()->fetch_assoc();
    $st->close();

    $html = "<p>Halo <b>" . e($usr['name']) . "</b>,</p>
             <p>Kode OTP reset sandi Anda:</p>
             <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
             <p>Berlaku 15 menit.</p>";
    @send_mail($usr['email'], $usr['name'], 'Kode OTP Reset Sandi - Pelatihan Soft Skill', $html);

    flash('success', 'OTP baru telah dikirim.');
    redirect('?page=forgot&uid=' . $uid . '&sent=1');
  }
  if ($action === 'reset') {
    $uid = (int)($_POST['uid'] ?? 0);
    $otp = trim($_POST['otp'] ?? '');
    $pwd = $_POST['password'] ?? '';
    $pwd2 = $_POST['password_confirmation'] ?? '';

    if ($pwd !== $pwd2) {
      flash('error', 'Konfirmasi password tidak cocok.');
      redirect('?page=forgot&uid=' . $uid . '&sent=1');
    }

    $st = $mysqli->prepare("SELECT otp_code,expires_at FROM password_resets WHERE user_id=? ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $uid);
    $st->execute();
    $ver = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$ver) {
      flash('error', 'OTP tidak ditemukan.');
      redirect('?page=forgot&uid=' . $uid . '&sent=1');
    }
    if ($ver['otp_code'] !== $otp) {
      flash('error', 'OTP salah.');
      redirect('?page=forgot&uid=' . $uid . '&sent=1');
    }
    if (strtotime($ver['expires_at']) < time()) {
      flash('error', 'OTP kadaluarsa.');
      redirect('?page=forgot&uid=' . $uid . '&sent=1');
    }

    $hash = password_hash($pwd, PASSWORD_BCRYPT);
    $st = $mysqli->prepare("UPDATE seminar_users SET password=? WHERE id=? LIMIT 1");
    $st->bind_param("si", $hash, $uid);
    $st->execute();
    $st->close();

    $st = $mysqli->prepare("DELETE FROM password_resets WHERE user_id=?");
    $st->bind_param("i", $uid);
    $st->execute();
    $st->close();

    flash('success', 'Password berhasil diubah. Silakan login.');
    redirect('?page=login');
  }
  redirect('?page=forgot');
}
/* ---------- LOGIN (POST) ---------- */
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $u   = trim($_POST['email_or_npm'] ?? '');
  $pwd = $_POST['password'] ?? '';

  // Validasi input
  if (empty($u) || empty($pwd)) {
    flash('error', 'Email/NPM dan Password harus diisi.');
    redirect('?page=login');
  }

  // Cari user berdasarkan email atau NPM
  $st = $mysqli->prepare("SELECT * FROM seminar_users WHERE (email=? OR npm=?) LIMIT 1");
  $st->bind_param("ss", $u, $u);
  $st->execute();
  $usr = $st->get_result()->fetch_assoc();
  $st->close();

  // Validasi user & password
  if (!$usr || !password_verify($pwd, $usr['password'])) {
    flash('error', 'Email/NPM atau Password salah.');
    redirect('?page=login');
  }

  // ✅ CRITICAL: CEK NO-SHOW BLOCKLIST TERLEBIH DAHULU (sebelum cek status lain)
  if (ns_blocked($mysqli, $usr['npm'] ?? '', $usr['email'] ?? '')) {
    // Pastikan tidak ada sesi login yang aktif
    if (session_status() === PHP_SESSION_NONE) {
      session_start();
    }
    unset($_SESSION['user_id'], $_SESSION['user']);

    $msg = '<strong>Login Ditolak</strong><br>'
         . 'Akun Anda <b>tidak aktif</b> karena tercatat <b>tidak mengikuti pelatihan</b> sebelumnya.<br><br>'
         . '<b>Akun Anda tidak dapat diaktifkan kembali secara otomatis.</b><br><br>'
         . '<b>Untuk informasi lebih lanjut, silakan hubungi admin dengan menyertakan:</b><br>'
         . '• Nama: <b>' . e($usr['name']) . '</b><br>'
         . '• NPM: <b>' . e($usr['npm']) . '</b><br>'
         . '• Email: <b>' . e($usr['email']) . '</b><br>'
         . '• Alasan ketidakhadiran (jika ada)<br><br>'
         . '<small class="text-muted">Admin akan meninjau kasus Anda dan memberikan keputusan.</small>';
    flash('error', $msg);
    redirect('?page=login');
  }

  // ✅ Cek status dalam urutan prioritas
  $status = $usr['status'] ?? '';

  // 1️⃣ CEK OTP PENDING (prioritas pertama)
  if ($status === 'otp_pending' && (int)$usr['is_verified'] === 0) {
    // Cek apakah OTP masih valid
    $st = $mysqli->prepare("SELECT otp_code, expires_at, created_at FROM seminar_verifications WHERE user_id=? ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $usr['id']);
    $st->execute();
    $otp_data = $st->get_result()->fetch_assoc();
    $st->close();

    if ($otp_data && strtotime($otp_data['expires_at']) >= time()) {
      // OTP masih valid - redirect ke halaman verifikasi
      setcookie("otp_uid", $usr['id'], time() + 900, "/");
      flash('info', 'Anda belum verifikasi email. Silakan masukkan kode OTP yang telah dikirim ke email Anda.');
      redirect('?page=verify&uid=' . $usr['id']);
    } else {
      // OTP sudah expired
      flash('error', 'Kode OTP Anda sudah kadaluarsa. Silakan <a href="?page=resend_otp" class="alert-link">kirim ulang kode OTP</a> atau <a href="?page=register" class="alert-link">daftar ulang</a>.');
      redirect('?page=login');
    }
  }

  // 2️⃣ CEK STATUS NO-SHOW (double-check, seharusnya sudah terblokir di atas)
  if ($status === 'noshow') {
    if (session_status() === PHP_SESSION_NONE) {
      session_start();
    }
    unset($_SESSION['user_id'], $_SESSION['user']);

    $msg = 'Akun Anda tidak aktif karena tidak mengikuti pelatihan. Hubungi admin untuk informasi lebih lanjut.';
    flash('error', $msg);
    redirect('?page=login');
  }

  // 3️⃣ CEK STATUS LAINNYA
  if ((int)$usr['is_verified'] !== 1) {
    flash('error', 'Email belum terverifikasi. Silakan <a href="?page=resend_otp" class="alert-link">kirim ulang kode OTP</a> atau hubungi admin.');
    redirect('?page=login');
  }

  if ($status === 'pending_admin') {
    flash('warning', 'Akun Anda sedang menunggu persetujuan admin. Harap bersabar, Anda akan menerima notifikasi email setelah disetujui.');
    redirect('?page=login');
  }
  
  if ($status === 'rejected') {
    flash('error', 'Pendaftaran Anda ditolak oleh admin. Silakan <a href="?page=register" class="alert-link">daftar ulang</a> atau hubungi admin untuk informasi lebih lanjut.');
    redirect('?page=login');
  }
  
  if ($status !== 'approved') {
    flash('error', 'Status akun tidak valid. Silakan hubungi admin.');
    redirect('?page=login');
  }

  // ✅ Sukses login - mulai session
  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
  
  $_SESSION['user_id'] = (int)$usr['id'];
  $_SESSION['user']    = $usr;

  // Regenerate session ID untuk keamanan
  session_regenerate_id(true);

  // Compute landing page
  $dest = pss_compute_landing($mysqli, (int)$usr['id']);
  
  flash('success', 'Selamat datang kembali, ' . htmlspecialchars($usr['name']) . '!');
  redirect($dest);
}


/* ==================== HALAMAN RESEND OTP ==================== */

/* ---------- RESEND OTP (GET) - Form Input ---------- */
if ($page === 'resend_otp' && $_SERVER['REQUEST_METHOD'] === 'GET') {
  header_html('Kirim Ulang Kode OTP');
  alert_html();
?>
  <div class="row justify-content-center mt-5">
    <div class="col-md-5">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title text-center mb-4">
            <i class="bi bi-envelope-check"></i> Kirim Ulang Kode OTP
          </h5>
          <p class="text-muted text-center mb-4">
            Masukkan NPM atau Email yang Anda gunakan saat pendaftaran
          </p>
          
          <form method="post" action="?page=resend_otp">
            <div class="mb-3">
              <label class="form-label">NPM / Email</label>
              <input type="text" name="npm_or_email" class="form-control" 
                     placeholder="Contoh: 2141010xxx atau email@example.com" required>
              <small class="text-muted">Kode OTP baru akan dikirim ke email terdaftar</small>
            </div>
            
            <button type="submit" class="btn btn-primary w-100">
              <i class="bi bi-send"></i> Kirim Kode OTP
            </button>
          </form>

          <div class="text-center mt-4">
            <hr>
            <small class="text-muted">
              <a href="?page=login">
                <i class="bi bi-arrow-left"></i> Kembali ke Login
              </a> | 
             
            </small>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php
  footer_html();
  exit;
}

/* ---------- RESEND OTP (POST) - Proses Kirim Ulang ---------- */
if ($page === 'resend_otp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $npm_or_email = trim($_POST['npm_or_email'] ?? '');

  if (empty($npm_or_email)) {
    flash('error', 'NPM/Email harus diisi.');
    redirect('?page=resend_otp');
  }

  // Cari user berdasarkan NPM atau Email
  $st = $mysqli->prepare("SELECT id, name, email, npm, status, is_verified FROM seminar_users WHERE npm=? OR email=? LIMIT 1");
  $st->bind_param("ss", $npm_or_email, $npm_or_email);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  $st->close();

  if (!$user) {
    flash('error', 'NPM/Email tidak ditemukan. Silakan <a href="?page=register" class="alert-link">daftar terlebih dahulu</a>.');
    redirect('?page=resend_otp');
  }

  // Cek status akun
  if ($user['status'] !== 'otp_pending' || (int)$user['is_verified'] === 1) {
    if ($user['status'] === 'pending_admin') {
      flash('info', 'Akun Anda sudah terverifikasi dan sedang menunggu persetujuan admin. Silakan <a href="?page=login" class="alert-link">login</a>.');
    } elseif ($user['status'] === 'approved') {
      flash('success', 'Akun Anda sudah aktif. Silakan <a href="?page=login" class="alert-link">login</a>.');
    } else {
      flash('error', 'Status akun tidak memerlukan verifikasi OTP. Silakan <a href="?page=login" class="alert-link">login</a> atau hubungi admin.');
    }
    redirect('?page=resend_otp');
  }

  $uid = (int)$user['id'];

  // Cek apakah ada OTP yang masih valid
  $st = $mysqli->prepare("SELECT otp_code, expires_at, created_at FROM seminar_verifications WHERE user_id=? ORDER BY id DESC LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $ver = $st->get_result()->fetch_assoc();
  $st->close();

  // Cek cooldown resend (60 detik)
  if ($ver) {
    [$canResend, $wait] = otp_can_resend($ver, 60);
    if (!$canResend) {
      flash('error', 'Tunggu ' . (int)$wait . ' detik untuk kirim ulang OTP.');
      redirect('?page=resend_otp');
    }
  }

  // Generate OTP baru
  $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $exp = date('Y-m-d H:i:s', time() + 15 * 60);
  $st = $mysqli->prepare("INSERT INTO seminar_verifications (user_id,otp_code,expires_at) VALUES (?,?,?)");
  $st->bind_param("iss", $uid, $otp, $exp);
  $st->execute();
  $st->close();

  // Kirim email
  $html = "<p>Halo <b>" . htmlspecialchars($user['name']) . "</b>,</p>
           <p>Anda meminta pengiriman ulang kode OTP untuk verifikasi akun:</p>
           <h2 style='letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;'>$otp</h2>
           <p><small>Berlaku hingga: " . date('d M Y H:i', strtotime($exp)) . " WIB</small></p>
           <p>Abaikan email ini jika Anda tidak merasa meminta pengiriman ulang.</p>";
  send_mail($user['email'], $user['name'], "Kode OTP Verifikasi Akun - Pelatihan Soft Skill", $html);

  // Set cookie dan redirect
  setcookie("otp_uid", $uid, [
    'expires' => time() + 900,
    'path' => '/',
    'secure' => true,      // HTTPS only
    'httponly' => true,    // Prevent XSS
    'samesite' => 'Strict' // CSRF protection
  ]);
  flash('success', 'Kode OTP baru telah dikirim ke email <b>' . htmlspecialchars($user['email']) . '</b>. Silakan cek inbox atau folder spam.');
  redirect('?page=verify&uid=' . $uid);
}

/* ---------- PILIH SESI (POST) ---------- */
if ($page === 'pilih-sesi' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
  }
  if (!is_logged_in()) {
    flash('error', 'Sesi berakhir. Silakan login lagi.');
    redirect('?page=login');
  }
  $uid = (int)($_SESSION['user_id'] ?? 0);
  if ($uid <= 0) {
    flash('error', 'Sesi login tidak valid.');
    redirect('?page=login');
  }

  $kg_in = strtolower(trim($_POST['kegiatan'] ?? ''));
  $kg    = ($kg_in === 'mockup') ? 'mockup' : 'seminar';
  $sid   = (int)($_POST['schedule_id'] ?? 0);
  
  if ($sid <= 0) {
    flash('error', 'Pilih salah satu jadwal.');
    redirect('?page=pilih-sesi');
  }

  // Ambil detail jadwal yang dipilih
  $st = $mysqli->prepare("
    SELECT s.id, s.kegiatan, s.tanggal, s.jam_mulai, s.jam_selesai, s.kuota,
           (SELECT COUNT(*) FROM training_participants tp WHERE tp.schedule_id=s.id) AS terdaftar
    FROM training_schedules s
    WHERE s.id=? LIMIT 1
  ");
  $st->bind_param("i", $sid);
  $st->execute();
  $slot = $st->get_result()->fetch_assoc();
  $st->close();

  if (!$slot) {
    flash('error', 'Jadwal tidak ditemukan.');
    redirect('?page=pilih-sesi');
  }
  
  if (($slot['kegiatan'] ?? '') !== $kg) {
    flash('error', 'Kegiatan pada jadwal tidak sesuai.');
    redirect('?page=pilih-sesi');
  }
  
  if (!can_select($slot)) {
    flash('error', 'Sesi sudah mulai atau kuota penuh.');
    redirect('?page=pilih-sesi');
  }



  // ❌ HAPUS VALIDASI LAMA INI (baris 1128-1140)
  // Karena sudah diganti dengan check_time_conflict() di atas

  // Helper: ambil tanggal kegiatan tertentu
  // Upsert: cek apakah sudah pernah pilih kegiatan ini
  $st = $mysqli->prepare("SELECT id FROM training_participants WHERE user_id=? AND kegiatan=? LIMIT 1");
  $st->bind_param("is", $uid, $kg);
  $st->execute();
  $prev = $st->get_result()->fetch_assoc();
  $st->close();

  if ($prev) {
    // Update pilihan
    $st = $mysqli->prepare("UPDATE training_participants SET schedule_id=? WHERE id=?");
    $st->bind_param("ii", $sid, $prev['id']);
    $ok = $st->execute();
    $st->close();
    if ($ok) {
      flash('success', 'Pilihan sesi diperbarui.');
      cc_trigger_export_excel(); // ✅ TRIGGER EXCEL UPDATE
    } else {
      flash('error', 'Gagal memperbarui pilihan.');
    }
  } else {
    // Insert baru
    $kg_db = $slot['kegiatan'];
    $st = $mysqli->prepare("INSERT INTO training_participants (user_id, schedule_id, kegiatan, hadir) VALUES (?,?,?,0)");
    $st->bind_param("iis", $uid, $sid, $kg_db);
    $ok = $st->execute();
    $st->close();
    if ($ok) {
      flash('success', 'Pilihan sesi disimpan.');
      cc_trigger_export_excel(); // ✅ TRIGGER EXCEL UPDATE
    } else {
      flash('error', 'Gagal menyimpan pilihan.');
    }
  }

  redirect('?page=pilih-sesi');
}


/* ---------- RENDER PAGES ---------- */
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  // ✅ AUTO-SKIP: Jika sudah login, langsung ke halaman yang sesuai
  if (is_logged_in()) {
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid > 0) {
      $dest = pss_compute_landing($mysqli, $uid);
      redirect($dest);
    }
  }
  
  header_html('Login');
  alert_html();
  echo '<div class="row justify-content-center"><div class="col-md-5"><div class="card shadow-sm"><div class="card-body">
        <h5 class="card-title mb-3">Login</h5>
        <form method="post" action="?page=login">
          <div class="mb-3"><label class="form-label">Email atau NPM</label><input name="email_or_npm" class="form-control" required></div>
          <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
          <button class="btn btn-primary w-100">Masuk</button>
        </form>
        <p class="mt-2 text-center"><a href="?page=forgot">Lupa sandi?</a></p>
        <hr>
        <p class="mb-0 text-center">Belum punya akun? <a href="?page=register">Register</a></p>
        <div class="text-center mt-3">
          <a href="index.php" class="btn btn-outline-secondary btn-sm">← Kembali ke Halaman Awal</a>
        </div>
      </div></div></div></div>';
  footer_html();
  exit;
}

if ($page === 'register' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  header_html('Register');
  alert_html();
  
  // ✅ Daftar Program Studi (bisa disesuaikan dengan kebutuhan kampus)
  $program_studi_list = [
    'Teknik Informatika',
    'Sistem Informasi',
    'Manajemen Informatika',
    'Akuntansi',
    'Manajemen',
    'Ilmu Komunikasi',
    'Teknik Elektro',
    'Teknik Komputer',
    'Desain Komunikasi Visual',
    'Sistem Komputer'
  ];
  
  echo '<div class="row justify-content-center"><div class="col-md-8 col-lg-7"><div class="card shadow-sm"><div class="card-body">
        <h5 class="card-title mb-3">Register</h5>
        <form method="post" action="?page=register" enctype="multipart/form-data">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Nama</label>
              <input name="name" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">NPM</label>
              <input name="npm" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Program Studi</label>
              <select name="program_studi" class="form-select" required>
                <option value="" selected disabled>-- Pilih Program Studi --</option>';
  
  // Generate options dari array
  foreach ($program_studi_list as $prodi) {
    echo '<option value="' . e($prodi) . '">' . e($prodi) . '</option>';
  }
  
  echo '      </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select name="status_perkuliahan" class="form-select" required>
                <option value="" selected disabled>-- Pilih Status --</option>
                <option value="Reguler">Reguler</option>
                <option value="Karyawan">Karyawan</option>
                <option value="RPL">RPL</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">No Whatsapp</label>
              <input name="no_hp" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bukti Pembayaran (JPG/PNG/WebP, maks 5MB)</label>
              <input type="file" name="bukti_pembayaran" class="form-control" accept="image/png, image/jpeg, image/webp" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Password</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Konfirmasi Password</label>
              <input type="password" name="password_confirmation" class="form-control" required>
            </div>
          </div>
          <div class="mt-3 d-grid">
            <button class="btn btn-success">Daftar</button>
          </div>
        </form>
        <hr>
        <p class="mb-0 text-center">Sudah punya akun? <a href="?page=login">Kembali ke Login</a></p>

      </div></div></div></div>';
  footer_html();
  exit;
}

if ($page === 'pilih-sesi' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  if (!is_logged_in()) redirect('?page=login');



  $uid = (int)$_SESSION['user_id'];
  $st = $mysqli->prepare("SELECT status,status_perkuliahan,npm,email FROM seminar_users WHERE id=? LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (ns_blocked($mysqli, $u['npm'] ?? '', $u['email'] ?? '')) {
    session_destroy();
    flash('error','Akun Anda sedang dibekukan karena tidak mengikuti pelatihan. Daftar ulang untuk aktif kembali.');
    redirect('?page=register');
  }
  $st->close();

  if (!$u || ($u['status'] ?? '') !== 'approved') {
    session_destroy();
    redirect('?page=login');
  }

  $status = $u['status_perkuliahan'];

  // Ambil pilihan yang sudah ada
  $getPick = function ($kg) use ($mysqli, $uid) {
    $q = $mysqli->prepare("
      SELECT ts.*
      FROM training_participants tp
      JOIN training_schedules ts ON ts.id=tp.schedule_id
      WHERE tp.user_id=? AND tp.kegiatan=? LIMIT 1
    ");
    $q->bind_param("is", $uid, $kg);
    $q->execute();
    $r = $q->get_result()->fetch_assoc();
    $q->close();
    return $r;
  };
  $pickSem = $getPick('seminar');
  $pickMock = $getPick('mockup');

  // === Auto-redirect ke peserta detail kalau syarat sesi SUDAH terpenuhi ===
  // Reguler: butuh Seminar & Mockup
  // Karyawan: butuh Seminar
  // RPL: opsional => redirect HANYA kalau sudah milih minimal 1 sesi
  $canRedirect = ($status === 'Reguler') ? (bool)($pickSem && $pickMock) : false;
  if ($canRedirect) {
    redirect('?page=peserta-softskill');
  }

  // ✅ FLEXIBLE: Ambil semua jadwal yang tersedia
$seminar = fetch_schedules($mysqli, 'seminar');
$mockup = fetch_schedules($mysqli, 'mockup');

  $count = $mysqli->query("SELECT COUNT(*) as total FROM training_schedules")->fetch_assoc()['total'];
if ($count == 0) {
    echo '<div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> 
            <strong>Belum ada jadwal!</strong> Peserta tidak dapat memilih sesi. Silakan tambahkan jadwal di bawah.
          </div>';
}

if (empty($seminar)) {
  echo '<div class="alert alert-info">
          <i class="fas fa-info-circle"></i> 
          Belum ada jadwal seminar tersedia. Silakan cek kembali nanti atau hubungi admin.
        </div>';
}



  header_html('Pilih Sesi');
  alert_html();

  echo '<div class="mb-2 text-muted" style="font-size:13px">
  <i class="bi bi-info-circle"></i> Anda dapat memilih jadwal Seminar dan Mockup Interview secara fleksibel.
</div>';

  echo '<div class="mb-3">
          <span class="badge bg-secondary">Status Akademik: ' . e($status) . '</span>
          &nbsp; <span class="badge bg-success">Akun Disetujui Admin</span>
        </div>';

  echo '<div class="row g-4">';

  // ===== SEMINAR =====
  echo '<div class="col-md-6"><div class="card shadow-sm"><div class="card-body">
          <h5 class="card-title">Seminar ' . ($status !== 'RPL'
    ? '<span class="badge bg-danger">Wajib</span>'
    : '<span class="badge bg-info">Opsional</span>') . '</h5>';

    if ($pickSem) {
      $waktu = format_time_range($pickSem['jam_mulai'], $pickSem['jam_selesai']);
      echo '<div class="alert alert-success">
              <strong>Terpilih:</strong><br>
              📅 ' . e($pickSem['tanggal']) . '<br>
              🕐 ' . e($waktu) . '
            </div>';
    } else {
    echo '<form method="post" class="row row-cols-1 g-2" action="?page=pilih-sesi">
            <input type="hidden" name="kegiatan" value="seminar">';
            foreach ($seminar as $s) {
              $sudahMulai = session_started($s['tanggal'], $s['jam_mulai']);
              $penuh = ((int)$s['terdaftar'] >= (int)$s['kuota']);
              $disabled = ($sudahMulai || $penuh) ? 'disabled' : '';
              $waktu = format_time_range($s['jam_mulai'], $s['jam_selesai']);
              
              $hari = get_day_name($s['tanggal']);
              $label = '<strong>' . e($s['tanggal']) . '</strong> (' . e($hari) . ')<br>'
                     . '🕐 ' . e($waktu) . '<br>'
                     . '👥 Kuota: ' . (int)$s['terdaftar'] . '/' . (int)$s['kuota']
                     . ($sudahMulai ? ' <em class="text-danger">- SUDAH MULAI</em>' : '')
                     . ($penuh ? ' <em class="text-warning">- PENUH</em>' : '');
            
              echo '<div class="col"><div class="form-check">
                      <input class="form-check-input" type="radio" name="schedule_id" value="' . (int)$s['id'] . '" id="sem_' . (int)$s['id'] . '" ' . $disabled . '>
                      <label class="form-check-label" for="sem_' . (int)$s['id'] . '">' . $label . '</label>
                    </div></div>';
            }
    echo '<div class="col mt-2"><button class="btn btn-primary" ' . (empty($seminar) ? 'disabled' : '') . '>Simpan Pilihan Seminar</button></div>
          </form>';
  }
  echo '</div></div></div>';

  // ===== MOCKUP =====
// ===== MOCKUP INTERVIEW SECTION (FLEXIBLE) =====
echo '<div class="col-md-6"><div class="card shadow-sm"><div class="card-body">
<h5 class="card-title">Mockup Interview ' . ($status === 'Reguler'
? '<span class="badge bg-danger">Wajib</span>'
: '<span class="badge bg-info">Opsional</span>') . '</h5>';

if ($pickMock) {
  $waktu = format_time_range($pickMock['jam_mulai'], $pickMock['jam_selesai']);
  echo '<div class="alert alert-success">
    <strong>Terpilih:</strong><br>
    📅 ' . e($pickMock['tanggal']) . '<br>
    🕐 ' . e($waktu) . '
  </div>';
}
echo '<form method="post" class="row row-cols-1 g-2" action="?page=pilih-sesi">
  <input type="hidden" name="kegiatan" value="mockup">';

if (empty($mockup)) {
  echo '<div class="col"><div class="alert alert-info mb-0">
  <i class="bi bi-info-circle"></i> Belum ada jadwal Mockup Interview tersedia.
</div></div>';
} else {
// ✅ PERBAIKAN: Ganti semua $s menjadi $m
foreach ($mockup as $m) {
$sudahMulai = session_started($m['tanggal'], $m['jam_mulai']);  // ✅ BENAR: $m
$penuh = ((int)$m['terdaftar'] >= (int)$m['kuota']);             // ✅ BENAR: $m

$disabled = ($sudahMulai || $penuh) ? 'disabled' : '';
$waktu = format_time_range($m['jam_mulai'], $m['jam_selesai']);

$hari = get_day_name($m['tanggal']);
$label = '<strong>' . e($m['tanggal']) . '</strong> (' . e($hari) . ')<br>'
     . '🕐 ' . e($waktu) . '<br>'
     . '👥 Kuota: ' . (int)$m['terdaftar'] . '/' . (int)$m['kuota']
     . ($sudahMulai ? ' <em class="text-danger">- SUDAH MULAI</em>' : '')
     . ($penuh ? ' <em class="text-warning">- PENUH</em>' : '');

echo '<div class="col"><div class="form-check">
      <input class="form-check-input" type="radio" name="schedule_id" value="' . (int)$m['id'] . '" id="mock_' . (int)$m['id'] . '" ' . $disabled . '>
      <label class="form-check-label" for="mock_' . (int)$m['id'] . '">' . $label . '</label>
    </div></div>';
}
echo '<div class="col mt-2"><button class="btn btn-primary">Simpan Pilihan Mockup</button></div>';
}
echo '</form>';
}
echo '</div></div></div>';
  echo '</div>'; // row

// ✅ FLEXIBLE: Tombol lanjut tanpa batasan ketat
$hasAnySchedule = ($pickSem || $pickMock);

if ($hasAnySchedule) {
  echo '<div class="mt-4">
          <a class="btn btn-success" href="?page=peserta-softskill">
            <i class="bi bi-arrow-right-circle"></i> Lanjut ke Detail Peserta
          </a>
        </div>';
} else {
  echo '<div class="mt-4">
          <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> 
            Silakan pilih minimal 1 jadwal (Seminar atau Mockup Interview) untuk melanjutkan.
          </div>
        </div>';
}

  footer_html();
  exit;


if ($page === 'peserta-softskill') {
  if (!is_logged_in()) redirect('?page=login');
  $uid = (int)$_SESSION['user_id'];

  // DB fetch
  $st = $mysqli->prepare("SELECT * FROM seminar_users WHERE id=? LIMIT 1");
  $st->bind_param("i", $uid);
  $st->execute();
  $usr = $st->get_result()->fetch_assoc();
  if (ns_blocked($mysqli, $usr['npm'] ?? '', $usr['email'] ?? '')) {
    session_destroy();
    flash('error','Akun Anda sedang dibekukan karena tidak mengikuti pelatihan. Daftar ulang untuk aktif kembali.');
    redirect('?page=register');
  }
  $st->close();

  if (!$usr || ($usr['status'] ?? '') !== 'approved') {
    session_destroy();
    redirect('?page=login');
  }

  // Helpers (sudah ada fallback di atas kalau file tidak ada)
  require_once __DIR__ . '/includes/wa_helper.php';
  require_once(__DIR__ . '/components/admin_wa_footer.php');

  header_html('Detail Peserta');
  alert_html();

  // tempel setelah header_html(...); alert_html();
  echo <<<CSS
<style>
:root { color-scheme: light dark; }
.cc-card { border: 1px solid rgba(0,0,0,.06); border-radius: .75rem; }
.cc-card .card-title { font-weight: 600; }
.cc-kv { display: grid; gap: .75rem 1.25rem; grid-template-columns: repeat(12, 1fr); }
.cc-kv .kv-item { grid-column: span 6; }
.cc-kv .kv-label { font-size: .8rem; color: #6c757d; }
.cc-kv .kv-value { font-weight: 600; word-break: break-word; }
@media (max-width: 768px) { .cc-kv .kv-item { grid-column: span 12; } }
.cc-table th { white-space: nowrap; }
.cc-table td, .cc-table th { vertical-align: middle; }
.cc-ol li { margin-bottom: .35rem; }
.cc-copy { font-weight: 600; color: inherit; }
.cc-copy:hover, .cc-copy:focus { text-decoration: underline; }
.cc-sticky-contact {
  position: sticky; bottom: 0; z-index: 1020;
  padding: .75rem; background: linear-gradient(to top, rgba(255,255,255,.95), rgba(255,255,255,.7));
  backdrop-filter: blur(4px);
  border-top: 1px solid rgba(0,0,0,.08);
}
@media (prefers-color-scheme: dark) {
  .cc-sticky-contact { background: linear-gradient(to top, rgba(20,20,20,.85), rgba(20,20,20,.6)); }
}
</style>
CSS;

  // ====== HEADER + BREADCRUMB ======
  echo '
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="index.php">Beranda</a></li>
        <li class="breadcrumb-item active" aria-current="page">Detail Peserta</li>
      </ol>
    </nav>
    <div class="d-flex gap-2">
      <a href="index.php" class="btn btn-outline-secondary btn-sm" aria-label="Kembali">← Beranda</a>
      <span class="badge bg-success align-self-center">Akun Aktif</span>
      <a class="btn btn-outline-danger btn-sm" href="?page=logout" onclick="return confirm(\'Keluar dari akun?\')" aria-label="Logout">Keluar</a>
    </div>
  </div>';

  // ====== DATA PESERTA (key–value responsive) ======
  echo '<div class="card cc-card mb-4"><div class="card-body">
        <h5 class="card-title mb-3">Data Peserta</h5>
        <div class="cc-kv">
          <div class="kv-item"><div class="kv-label">Nama</div><div class="kv-value">' . e($usr['name']) . '</div></div>
          <div class="kv-item"><div class="kv-label">NPM</div><div class="kv-value"><button class="btn btn-link p-0 cc-copy" data-copy="' . e($usr['npm']) . '" title="Salin NPM">' . e($usr['npm']) . '</button></div></div>
          <div class="kv-item"><div class="kv-label">Status</div><div class="kv-value">' . e($usr['status_perkuliahan']) . '</div></div>
          <div class="kv-item"><div class="kv-label">Email</div><div class="kv-value"><button class="btn btn-link p-0 cc-copy" data-copy="' . e($usr['email']) . '" title="Salin Email">' . e($usr['email']) . '</button></div></div>
          <div class="kv-item"><div class="kv-label">Program Studi</div><div class="kv-value">' . e($usr['program_studi']) . '</div></div>
          <div class="kv-item">
            <div class="kv-label">No. WhatsApp</div>
            <div class="kv-value">' 
              . e($usr['no_hp']) . ' 
           
            </div>
          </div>
        </div>
      </div></div>';

  // ====== KETENTUAN ======
  echo '<div class="card cc-card mb-4"><div class="card-body">
          <h5 class="card-title mb-3">Ketentuan Pelatihan</h5>
          <ol class="mb-0 cc-ol">
            <li><strong>Follow Instagram Career Center</strong> & cek rutin pengumuman/jadwal.</li>
            <li>Berpakaian sopan, rapi, <strong>office look</strong>.</li>
            <li>Membawa <strong>alat tulis</strong>.</li>
            <li>Datang <strong>15 menit</strong> sebelum mulai.</li>
            <li>Terlambat saat mulai? <strong>Tidak diperkenankan masuk</strong> & <strong>Wajib daftar ulang</strong>.</li>
            <li>Mockup Interview: bawa <strong>CV</strong> & <strong>berkas lamaran</strong>.</li>
            <li><strong>Presensi kehadiran</strong> di setiap sesi.</li>
            <li>Pastikan <strong>Email aktif</strong> untuk pengiriman sertifikat.</li>
          </ol>
        </div></div>';

  // ====== DETAIL KEGIATAN (PERBAIKAN) ======
  $st = $mysqli->prepare("SELECT ts.kegiatan, ts.tanggal, ts.jam_mulai, ts.jam_selesai
                        FROM training_participants tp
                        JOIN training_schedules ts ON ts.id=tp.schedule_id
                        WHERE tp.user_id=?
                        ORDER BY FIELD(ts.kegiatan,'seminar','mockup'), ts.tanggal, ts.jam_mulai ASC");
  $st->bind_param("i", $uid);
  $st->execute();
  $res = $st->get_result();
  $picks = [];
  while ($r = $res->fetch_assoc()) $picks[$r['kegiatan']] = $r;
  $st->close();

  $prefillBase = "Halo Admin, saya " . ($usr['name'] ?? '') . " (NPM " . ($usr['npm'] ?? '') . "). Ingin konfirmasi pelatihan yang saya ikuti.";
  $waNum = ADMIN_WHATSAPP;

  echo '<div class="card cc-card mb-4"><div class="card-body">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
            <h5 class="card-title mb-0">Detail Kegiatan yang Diikuti</h5>
            <a class="btn btn-success btn-sm" href="' . htmlspecialchars(cc_wa_link($waNum, null, $prefillBase), ENT_QUOTES, 'UTF-8') . '" onclick="return false" aria-label="Kontak Admin via WhatsApp" id="cc-wa-top">📞 Hubungi Admin</a>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 cc-table">
              <thead>
                <tr>
                  <th style="width:180px">Kegiatan</th>
                  <th>Tanggal</th>
                  <th>Hari</th>
                  <th>Waktu</th>
                </tr>
              </thead>
              <tbody>';

  // ✅ SEMINAR
  if (isset($picks['seminar'])) {
    $s = $picks['seminar'];
    $waktu = format_time_range($s['jam_mulai'], $s['jam_selesai']);
    $hari = get_day_name($s['tanggal']);
    echo '<tr>
            <td><span class="badge bg-primary">Seminar</span></td>
            <td>' . e($s['tanggal']) . '</td>
            <td>' . e($hari) . '</td>
            <td>' . e($waktu) . '</td>
          </tr>';
  }

  // ✅ MOCKUP (PERBAIKAN)
  if (isset($picks['mockup'])) {
    $m = $picks['mockup'];
    $waktu = format_time_range($m['jam_mulai'], $m['jam_selesai']);
    $hari = get_day_name($m['tanggal']);
    echo '<tr>
            <td><span class="badge bg-info text-dark">Mockup Interview</span></td>
            <td>' . e($m['tanggal']) . '</td>
            <td>' . e($hari) . '</td>
            <td>' . e($waktu) . '</td>
          </tr>';
  }

  if (!isset($picks['seminar']) && !isset($picks['mockup'])) {
    echo '<tr><td colspan="4"><em>Tidak ada kegiatan yang dipilih.</em></td></tr>';
  }

  echo '   </tbody>
          </table>
        </div>
      </div></div>';
      
  // Sticky contact bar (mobile)
  echo '<div class="cc-sticky-contact d-md-none">
          <a class="btn btn-success w-100" href="https://wa.me/' . cc_wa_norm($waNum) . '?text=' . rawurlencode($prefillBase) . '" target="_blank" rel="noopener" aria-label="Kontak Admin WhatsApp">
            📞 Kontak Admin
          </a>
        </div>';

  // === JS (UX helpers: tap-to-copy + tombol WA header) ===
  echo <<<HTML
<script>
(function(){
  // Tap-to-copy (NPM / Email)
  document.querySelectorAll('.cc-copy').forEach(function(btn){
    btn.addEventListener('click', async function(){
      try{
        var txt = btn.dataset.copy || (btn.textContent || '').trim();
        await navigator.clipboard.writeText(txt);
        var old = btn.textContent;
        btn.blur();
        btn.textContent = '✅ Disalin';
        setTimeout(function(){ btn.textContent = old; }, 1200);
      }catch(e){}
    });
  });

  // Tombol "Hubungi Admin" di header card
  var waTop = document.getElementById('cc-wa-top');
  if (waTop) {
    waTop.addEventListener('click', function(ev){
      ev.preventDefault();
      var url = waTop.getAttribute('data-href');
      if (!url) {
        var waFooter = document.querySelector('table a[href^="https://wa.me/"]');
        if (waFooter) url = waFooter.getAttribute('href');
      }
      if (!url) {
        var sticky = document.querySelector('.cc-sticky-contact a[href^="https://wa.me/"]');
        if (sticky) url = sticky.getAttribute('href');
      }
      if (url) window.open(url, '_blank', 'noopener');
    });
  }
})();
</script>
HTML;

  footer_html();
  exit;
}

if ($page === 'logout') {
  session_destroy();
  redirect('?page=login');
}

redirect('?page=login');
?>