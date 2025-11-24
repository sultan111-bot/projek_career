<?php 
// ====== Perbaikan 1: Gunakan path relatif yang sama dengan dashboard_softskill.php ======
include_once __DIR__ . '/cek_login.php';

date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Jakarta');

// ====== Perbaikan 2: Session handling yang sama dengan dashboard_softskill.php ======
if (session_status() !== PHP_SESSION_ACTIVE) { 
  session_start(); 
}

// ====== Perbaikan 3: Redirect logic yang konsisten ======
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { 
  header('Location: login.php');
  exit; 
}

// ====== Load dependencies ======
require_once __DIR__ . '/../includes/db.php';

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
  require_once __DIR__ . '/../vendor/autoload.php';
}

if (file_exists(__DIR__ . '/../../seminar_module_integrated/module_includes/config.php')) {
  require_once __DIR__ . '/../../seminar_module_integrated/module_includes/config.php';
}

// ====== Load Mailer - FIXED ======
// ====== Load Mailer - FIXED untuk /admin/ folder ======
$mailerLoaded = false;
$mailer_paths = [
    __DIR__ . '/../seminar_module_integrated/module_includes/mailer.php',  // ✅ Path utama
    __DIR__ . '/../../seminar_module_integrated/module_includes/mailer.php' // Alternatif
];

foreach ($mailer_paths as $mailer_path) {
    if (is_file($mailer_path)) { 
        require_once $mailer_path;
        if (function_exists('send_mail')) {
            $mailerLoaded = true;
            error_log("✅ Mailer loaded successfully from: " . $mailer_path);
            break;
        }
    }
}

// Fallback jika mailer tidak ditemukan
if (!$mailerLoaded) {
    error_log("⚠️ WARNING: Mailer not found! Checked paths: " . implode(', ', $mailer_paths));
    
    // EMERGENCY FALLBACK: Definisikan send_mail() menggunakan PHPMailer langsung
    if (!function_exists('send_mail')) {
        function send_mail($to, $name, $subject, $html) {
            error_log("⚠️ Using fallback send_mail() for: " . $to);
            
            if (!class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
                error_log("❌ PHPMailer class not found!");
                return false;
            }
            
            try {
                $m = new \PHPMailer\PHPMailer\PHPMailer(true);
                $m->isSMTP();
                $m->Host = defined('MAIL_HOST') ? MAIL_HOST : 'smtp.gmail.com';
                $m->SMTPAuth = true;
                $m->Username = defined('MAIL_SENDER_EMAIL') ? MAIL_SENDER_EMAIL : '';
                $m->Password = defined('MAIL_APP_PASSWORD') ? MAIL_APP_PASSWORD : '';
                $m->SMTPSecure = defined('MAIL_SECURE') ? MAIL_SECURE : 'tls';
                $m->Port = defined('MAIL_PORT') ? MAIL_PORT : 587;
                $m->CharSet = 'UTF-8';
                
                $m->setFrom(
                    defined('MAIL_SENDER_EMAIL') ? MAIL_SENDER_EMAIL : 'noreply@example.com',
                    defined('MAIL_SENDER_NAME') ? MAIL_SENDER_NAME : 'Career Center'
                );
                $m->addAddress($to, $name);
                $m->isHTML(true);
                $m->Subject = $subject;
                $m->Body = $html;
                
                $m->send();
                error_log("✅ Fallback email sent to: " . $to);
                return true;
                
            } catch (\Throwable $e) {
                error_log("❌ Fallback email failed: " . $e->getMessage());
                return false;
            }
        }
    }
}

// ====== Perbaikan 4: Database connection FIXED untuk Production ======
if (isset($conn) && $conn instanceof mysqli) {
    $mysqli = $conn;
} else {
    // ✅ FIXED: Gunakan kredensial production YANG BENAR
    $mysqli = new mysqli(
        'localhost',
        'UPTICCA_usrcarercenter',
        'c4r3rc3nt3r123**',
        'UPTICCA_careercenter'
    );
    
    if ($mysqli->connect_errno) {
        error_log("DB Connection Error in konsultasi_approval.php: " . $mysqli->connect_error);
        die("Gagal koneksi database. Silakan hubungi administrator.");
    }
    
    // Set charset untuk keamanan
    $mysqli->set_charset("utf8mb4");
}

// Compatibility
$conn = $mysqli;

// ====== Environment Setup ======
if (class_exists(\Dotenv\Dotenv::class) && file_exists(__DIR__ . '/../.env')) {
  \Dotenv\Dotenv::createMutable(__DIR__ . '/..')->load();
}

$isProd = (($_ENV['APP_ENV'] ?? 'development') === 'production');
ini_set('display_errors', $isProd ? '0' : '1');
error_reporting($isProd ? 0 : E_ALL);

$adminName = $_SESSION['admin_name'] ?? 'Admin';

// ====== Pastikan konstanta email terdefinisi ======
if (!defined('MAIL_HOST')) {
  define('MAIL_HOST', 'smtp.gmail.com'); // Sesuaikan dengan SMTP Anda
}
if (!defined('MAIL_PORT')) {
  define('MAIL_PORT', 587);
}
if (!defined('MAIL_SECURE')) {
  define('MAIL_SECURE', 'tls');
}
if (!defined('MAIL_SENDER_EMAIL')) {
  define('MAIL_SENDER_EMAIL', 'careercenter@darmajaya.ac.id'); // Sesuaikan
}
if (!defined('MAIL_SENDER_NAME')) {
  define('MAIL_SENDER_NAME', 'Career Center Darmajaya');
}
if (!defined('MAIL_APP_PASSWORD')) {
  define('MAIL_APP_PASSWORD', 'qiycdqkzythvubdg'); // GANTI dengan app password yang benar
}

// ===== DEBUG: Test Email System =====
// Akses: konsultasi_approval.php?test_konsul_email=1
if (isset($_GET['test_konsul_email']) && $_GET['test_konsul_email'] === '1') {
  echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Email Test</title></head><body>';
  echo '<div style="padding:20px;background:#f0f9ff;margin:20px;border-radius:8px;font-family:monospace;max-width:800px">';
  echo '<h2>🔍 Email System Debug - Konsultasi Approval</h2>';
  
  // Check mailer status
  echo '<p><strong>Mailer Loaded:</strong> ';
  echo $mailerLoaded ? '<span style="color:green">✅ Yes</span>' : '<span style="color:red">❌ No (using fallback)</span>';
  echo '</p>';
  
  // Check function
  echo '<p><strong>send_mail() exists:</strong> ';
  echo function_exists('send_mail') ? '<span style="color:green">✅ Yes</span>' : '<span style="color:red">❌ No</span>';
  echo '</p>';
  
  // Check PHPMailer
  echo '<p><strong>PHPMailer available:</strong> ';
  echo class_exists('\PHPMailer\PHPMailer\PHPMailer') ? '<span style="color:green">✅ Yes</span>' : '<span style="color:red">❌ No</span>';
  echo '</p>';
  
  // Check paths
  echo '<p><strong>Checked paths:</strong></p><ul>';
  foreach ($mailer_paths as $p) {
      $exists = file_exists($p);
      echo '<li>' . htmlspecialchars($p) . ' - ' . ($exists ? '<span style="color:green">✅ EXISTS</span>' : '<span style="color:red">❌ NOT FOUND</span>') . '</li>';
  }
  echo '</ul>';
  
  // Check email constants
  echo '<p><strong>Email Configuration:</strong></p><ul>';
  echo '<li>MAIL_HOST: ' . (defined('MAIL_HOST') ? MAIL_HOST : '<span style="color:red">NOT DEFINED</span>') . '</li>';
  echo '<li>MAIL_SENDER_EMAIL: ' . (defined('MAIL_SENDER_EMAIL') ? MAIL_SENDER_EMAIL : '<span style="color:red">NOT DEFINED</span>') . '</li>';
  echo '<li>MAIL_APP_PASSWORD: ' . (defined('MAIL_APP_PASSWORD') && !empty(MAIL_APP_PASSWORD) ? '<span style="color:green">SET</span>' : '<span style="color:red">NOT SET</span>') . '</li>';
  echo '</ul>';
  
  // Send test email
  echo '<hr><h3>📧 Sending Test Email...</h3>';
  
  $test_email = 'careercenter@darmajaya.ac.id'; // ⚠️ GANTI dengan email admin yang valid
  $result = send_mail(
      $test_email,
      'Test Admin',
      '🧪 Test Email dari Konsultasi Approval - ' . date('Y-m-d H:i:s'),
      '<div style="padding:20px;background:#d1fae5;border:2px solid #10b981;border-radius:8px">
          <h2 style="color:#065f46">✅ Test Email Berhasil!</h2>
          <p>Sistem email konsultasi approval berfungsi dengan baik.</p>
          <p><small>Sent: ' . date('Y-m-d H:i:s') . ' WIB</small></p>
      </div>'
  );
  
  echo '<div style="padding:15px;margin:10px 0;border-radius:8px;background:' . ($result ? '#d1fae5' : '#fee2e2') . ';border:2px solid ' . ($result ? '#10b981' : '#ef4444') . '">';
  echo '<h3 style="margin:0">' . ($result ? '✅ EMAIL TEST BERHASIL!' : '❌ EMAIL TEST GAGAL') . '</h3>';
  echo '</div>';
  
  echo '<p><strong>Langkah Selanjutnya:</strong></p>';
  echo '<ol>';
  echo '<li>Cek email: <strong>' . htmlspecialchars($test_email) . '</strong></li>';
  echo '<li>Cek folder spam jika tidak ada di inbox</li>';
  echo '<li>Cek server log: <code>tail -f /var/log/apache2/error.log</code></li>';
  echo '<li>Jika gagal, cek konfigurasi SMTP di file ini</li>';
  echo '</ol>';
  
  echo '<hr><p><a href="konsultasi_approval.php" style="padding:10px 20px;background:#667eea;color:#fff;text-decoration:none;border-radius:8px">← Kembali ke Dashboard</a></p>';
  echo '</div></body></html>';
  exit;
}

// ====== Create Table if Not Exists ======
$mysqli->query("CREATE TABLE IF NOT EXISTS career_consult_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY, 
  day_of_week TINYINT NOT NULL, 
  start_time TIME NOT NULL, 
  end_time TIME NOT NULL, 
  is_active TINYINT(1) NOT NULL DEFAULT 1, 
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, 
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, 
  created_by VARCHAR(100) DEFAULT NULL, 
  updated_by VARCHAR(100) DEFAULT NULL, 
  INDEX idx_day_active (day_of_week, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ====== Insert Default Sessions ======
$checkSessions = $mysqli->query("SELECT COUNT(*) as cnt FROM career_consult_sessions");
$sessCount = $checkSessions->fetch_assoc()['cnt'];
if ($sessCount == 0) {
  $mysqli->query("INSERT INTO career_consult_sessions (day_of_week, start_time, end_time, is_active, created_by) VALUES 
    (1, '13:00:00', '15:00:00', 1, 'System'), 
    (4, '13:00:00', '15:00:00', 1, 'System')");
}

// ====== Helper Functions ======
function e($s) { 
  return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

function nowStr() { 
  return date('Y-m-d H:i:s'); 
}

function flash($k, $v = null) {
  if (session_status() === PHP_SESSION_NONE) session_start();
  if ($v !== null) { 
    $_SESSION['flash'][$k] = $v; 
    return; 
  }
  $m = $_SESSION['flash'][$k] ?? null;
  if ($m) unset($_SESSION['flash'][$k]);
  return $m;
}

function redirect($u) { 
  if (!headers_sent()) {
    header("Location: $u"); 
  } else {
    echo "<script>location.href='" . e($u) . "';</script>"; 
  }
  exit; 
}

function getDayName($dayNum) { 
  $days = [
    1 => 'Senin', 
    2 => 'Selasa', 
    3 => 'Rabu', 
    4 => 'Kamis', 
    5 => 'Jumat', 
    6 => 'Sabtu', 
    7 => 'Minggu'
  ]; 
  return $days[$dayNum] ?? ''; 
}

// ✅ FIXED: Email function dengan PHPMailer langsung (seperti validasi_absen_embed.php)
function sendApprovalEmail($email, $nama, $status, $jadwal, $layanan, $rejectReason = null) {
  // Validasi email
  if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      error_log("❌ Email tidak valid: " . $email);
      return false;
  }
  
  // Cek apakah PHPMailer tersedia
  if (!class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
      error_log("❌ PHPMailer class tidak ditemukan!");
      return false;
  }
  
  // Cek konstanta email
  if (!defined('MAIL_HOST') || !defined('MAIL_SENDER_EMAIL') || !defined('MAIL_APP_PASSWORD')) {
      error_log("❌ Konstanta email belum didefinisikan!");
      return false;
  }
  
  // Siapkan konten email
  if ($status === 'approved') {
      $subject = "✅ Konsultasi Career Kamu Disetujui!";
      $html = "
      <div style='font-family:system-ui,sans-serif;max-width:600px;margin:0 auto'>
        <div style='background:linear-gradient(135deg,#10b981,#059669);color:#fff;padding:20px;border-radius:12px 12px 0 0'>
          <h2 style='margin:0'>✅ Konsultasi Disetujui!</h2>
        </div>
        
        <div style='background:#fff;padding:24px;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>
          <p style='font-size:16px;margin-bottom:20px'>
            Halo <b>" . htmlspecialchars($nama) . "</b>,
          </p>
          
          <div style='background:#d1fae5;border:1px solid #a7f3d0;padding:16px;border-radius:8px;margin-bottom:20px'>
            <p style='margin:0;color:#065f46'>
              Selamat! Pendaftaran konsultasi career kamu telah <b>DISETUJUI</b> oleh admin.
            </p>
          </div>
          
          <div style='background:#f9fafb;border:1px solid #e5e7eb;padding:16px;border-radius:8px;margin-bottom:20px'>
            <h3 style='margin:0 0 12px;font-size:16px;color:#1f2937'>Detail Konsultasi:</h3>
            <table style='width:100%;border-collapse:collapse'>
              <tr><td style='padding:4px 0;color:#6b7280'>Layanan:</td><td style='padding:4px 0;font-weight:600'>" . htmlspecialchars($layanan) . "</td></tr>
              <tr><td style='padding:4px 0;color:#6b7280'>Jadwal:</td><td style='padding:4px 0;font-weight:600'>" . htmlspecialchars($jadwal) . "</td></tr>
            </table>
          </div>
          
          <div style='background:#fef3c7;border:1px solid #fde68a;padding:16px;border-radius:8px'>
            <p style='margin:0;color:#92400e'>
              <strong>⚠️ Penting:</strong> Harap datang tepat waktu sesuai jadwal yang tertera di atas.
            </p>
          </div>
        </div>
      </div>";
  } else {
      $subject = "❌ Konsultasi Career Tidak Dapat Disetujui";
      $html = "
      <div style='font-family:system-ui,sans-serif;max-width:600px;margin:0 auto'>
        <div style='background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;padding:20px;border-radius:12px 12px 0 0'>
          <h2 style='margin:0'>❌ Pendaftaran Ditolak</h2>
        </div>
        
        <div style='background:#fff;padding:24px;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>
          <p style='font-size:16px;margin-bottom:20px'>
            Halo <b>" . htmlspecialchars($nama) . "</b>,
          </p>
          
          <div style='background:#fee2e2;border:1px solid #fecaca;padding:16px;border-radius:8px;margin-bottom:20px'>
            <p style='margin:0;color:#991b1b'>
              Mohon maaf, pendaftaran konsultasi career kamu <b>tidak dapat disetujui</b>.
            </p>
          </div>";
      
      if ($rejectReason) {
          $html .= "
          <div style='background:#f9fafb;border:1px solid #e5e7eb;padding:16px;border-radius:8px;margin-bottom:20px'>
            <h3 style='margin:0 0 8px;font-size:16px;color:#1f2937'>Alasan:</h3>
            <p style='margin:0;color:#4b5563'>" . htmlspecialchars($rejectReason) . "</p>
          </div>";
      }
      
      $html .= "
          <div style='background:#dbeafe;border:1px solid #93c5fd;padding:16px;border-radius:8px'>
            <p style='margin:0;color:#1e40af'>
              Kamu dapat mendaftar kembali dengan jadwal lain atau menghubungi admin untuk informasi lebih lanjut.
            </p>
          </div>
        </div>
      </div>";
  }
  
  // ✅ KIRIM LANGSUNG DENGAN PHPMailer (seperti validasi_absen_embed.php)
  try {
      error_log("📧 Mengirim email ke: " . $email . " | Subject: " . $subject);
      
      $m = new \PHPMailer\PHPMailer\PHPMailer(true);
      $m->isSMTP();
      $m->Host = MAIL_HOST;
      $m->SMTPAuth = true;
      $m->Username = MAIL_SENDER_EMAIL;
      $m->Password = MAIL_APP_PASSWORD;
      $m->SMTPSecure = MAIL_SECURE;
      $m->Port = MAIL_PORT;
      $m->CharSet = 'UTF-8';
      
      $m->setFrom(MAIL_SENDER_EMAIL, MAIL_SENDER_NAME ?? 'Career Center');
      $m->addAddress($email, $nama);
      $m->isHTML(true);
      $m->Subject = $subject;
      $m->Body = $html;
      
      $m->send();
      
      error_log("✅ Email berhasil dikirim ke: " . $email);
      return true;
      
  } catch (\Throwable $e) {
      error_log("❌ Exception saat kirim email: " . $e->getMessage());
      error_log("Stack trace: " . $e->getTraceAsString());
      return false;
  }
}

// ✅ FUNGSI BARU: Kirim notifikasi ke admin saat ada pendaftaran baru
function sendAdminNotification($consultData) {
  if (!function_exists('send_mail')) return;
  
  $adminEmail = 'careercenter@darmajaya.ac.id'; // Ganti dengan email admin
  $adminName = 'Admin Career Center';
  
  $subject = "🔔 Pendaftaran Konsultasi Baru (#" . $consultData['id'] . ")";
  
  $html = "
  <div style='font-family:system-ui,sans-serif;max-width:600px;margin:0 auto'>
    <div style='background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;padding:20px;border-radius:12px 12px 0 0'>
      <h2 style='margin:0'>🔔 Pendaftaran Konsultasi Baru</h2>
    </div>
    
    <div style='background:#fff;padding:24px;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>
      <p style='font-size:16px;margin-bottom:20px'>
        Halo <b>" . e($adminName) . "</b>,
      </p>
      
      <p style='margin-bottom:20px'>
        Ada pendaftaran konsultasi career baru yang menunggu approval dari Anda.
      </p>
      
      <div style='background:#f9fafb;border:1px solid #e5e7eb;padding:16px;border-radius:8px;margin-bottom:20px'>
        <h3 style='margin:0 0 12px;font-size:16px;color:#1f2937'>Detail Pendaftar:</h3>
        <table style='width:100%;border-collapse:collapse'>
          <tr><td style='padding:4px 0;color:#6b7280'>ID:</td><td style='padding:4px 0;font-weight:600'>#" . e($consultData['id']) . "</td></tr>
          <tr><td style='padding:4px 0;color:#6b7280'>Nama:</td><td style='padding:4px 0;font-weight:600'>" . e($consultData['name']) . "</td></tr>
          <tr><td style='padding:4px 0;color:#6b7280'>Email:</td><td style='padding:4px 0'>" . e($consultData['email']) . "</td></tr>
          <tr><td style='padding:4px 0;color:#6b7280'>WhatsApp:</td><td style='padding:4px 0'>" . e($consultData['whatsapp']) . "</td></tr>
          <tr><td style='padding:4px 0;color:#6b7280'>Prodi:</td><td style='padding:4px 0'>" . e($consultData['major']) . "</td></tr>
          <tr><td style='padding:4px 0;color:#6b7280'>Status:</td><td style='padding:4px 0'>" . ucfirst(e($consultData['status_type'])) . "</td></tr>";
  
  if ($consultData['status_type'] === 'mahasiswa' && !empty($consultData['npm'])) {
    $html .= "<tr><td style='padding:4px 0;color:#6b7280'>NPM:</td><td style='padding:4px 0'>" . e($consultData['npm']) . "</td></tr>";
  }
  
  if ($consultData['status_type'] === 'alumni' && !empty($consultData['grad_year'])) {
    $html .= "<tr><td style='padding:4px 0;color:#6b7280'>Tahun Lulus:</td><td style='padding:4px 0'>" . e($consultData['grad_year']) . "</td></tr>";
  }
  
  $html .= "
        </table>
      </div>
      
      <div style='background:#fef3c7;border:1px solid #fde68a;padding:16px;border-radius:8px;margin-bottom:20px'>
        <h3 style='margin:0 0 12px;font-size:16px;color:#92400e'>Layanan yang Dipilih:</h3>
        <p style='margin:0;font-weight:600;color:#78350f'>" . e($consultData['service']) . "</p>
        <p style='margin:8px 0 0;color:#92400e'><strong>Jadwal:</strong> " . e($consultData['schedule']) . "</p>
      </div>
      
      <div style='background:#dbeafe;border:1px solid #93c5fd;padding:16px;border-radius:8px'>
        <p style='margin:0;color:#1e40af'>
          <strong>Waktu Pendaftaran:</strong> " . date('d M Y H:i', strtotime($consultData['created_at'])) . " WIB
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
  </div>";
  
  try {
    @send_mail($adminEmail, $adminName, $subject, $html);
  } catch (\Throwable $e) {
    error_log("Admin notification email error: " . $e->getMessage());
  }
}
// ====== Request Handling ======
$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$tab = $_GET['tab'] ?? 'approvals';

if (empty($_SESSION['csrf_approval'])) {
  $_SESSION['csrf_approval'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_approval'];

// ====== Action: Approve - ✅ ENHANCED LOGGING ======
if ($action === 'approve' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
      error_log("❌ CSRF token mismatch");
      exit('Bad request');
  }
  
  $stmt = $mysqli->prepare("SELECT * FROM career_consults WHERE id = ? AND approval_status = 'pending'");
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $consult = $stmt->get_result()->fetch_assoc();
  
  if ($consult) {
      error_log("📝 Processing approval for ID: " . $id . " | Email: " . $consult['email']);
      
      $now = nowStr();
      $stmt = $mysqli->prepare("UPDATE career_consults SET approval_status = 'approved', approved_at = ?, approved_by = ? WHERE id = ?");
      $stmt->bind_param('ssi', $now, $adminName, $id);
      
      if ($stmt->execute()) {
          error_log("✅ Database updated successfully for ID: " . $id);
          
          // Kirim email
          $emailSent = sendApprovalEmail(
              $consult['email'], 
              $consult['name'], 
              'approved', 
              $consult['schedule'], 
              $consult['service']
          );
          
          if ($emailSent) {
              error_log("✅ Email berhasil dikirim untuk approval ID: " . $id);
              flash('success', '✅ Pendaftaran berhasil disetujui dan email notifikasi telah dikirim ke ' . $consult['email']);
          } else {
              error_log("⚠️ Email GAGAL dikirim untuk approval ID: " . $id);
              flash('success', '✅ Pendaftaran berhasil disetujui, tetapi email notifikasi GAGAL dikirim ke ' . $consult['email'] . '. Silakan hubungi peserta secara manual.');
          }
      } else {
          error_log("❌ Database update failed for ID: " . $id);
          flash('error', 'Gagal menyetujui pendaftaran.');
      }
  } else {
      error_log("❌ Data not found or already processed for ID: " . $id);
      flash('error', 'Data tidak ditemukan atau sudah diproses.');
  }
  
  redirect('konsultasi_approval.php?tab=approvals');
}
// ====== Action: Reject - ✅ ENHANCED LOGGING ======
if ($action === 'reject' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
      error_log("❌ CSRF token mismatch");
      exit('Bad request');
  }
  
  $rejectReason = trim($_POST['reject_reason'] ?? '');
  $stmt = $mysqli->prepare("SELECT * FROM career_consults WHERE id = ? AND approval_status = 'pending'");
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $consult = $stmt->get_result()->fetch_assoc();
  
  if ($consult) {
      error_log("📝 Processing rejection for ID: " . $id . " | Email: " . $consult['email']);
      
      $now = nowStr();
      $stmt = $mysqli->prepare("UPDATE career_consults SET approval_status = 'rejected', rejected_at = ?, rejected_by = ?, reject_reason = ? WHERE id = ?");
      $stmt->bind_param('sssi', $now, $adminName, $rejectReason, $id);
      
      if ($stmt->execute()) {
          error_log("✅ Database updated successfully for ID: " . $id);
          
          // Kirim email
          $emailSent = sendApprovalEmail(
              $consult['email'], 
              $consult['name'], 
              'rejected', 
              $consult['schedule'], 
              $consult['service'], 
              $rejectReason
          );
          
          if ($emailSent) {
              error_log("✅ Email berhasil dikirim untuk rejection ID: " . $id);
              flash('success', '✅ Pendaftaran berhasil ditolak dan email notifikasi telah dikirim ke ' . $consult['email']);
          } else {
              error_log("⚠️ Email GAGAL dikirim untuk rejection ID: " . $id);
              flash('success', '✅ Pendaftaran berhasil ditolak, tetapi email notifikasi GAGAL dikirim ke ' . $consult['email']);
          }
      } else {
          error_log("❌ Database update failed for ID: " . $id);
          flash('error', 'Gagal menolak pendaftaran.');
      }
  } else {
      error_log("❌ Data not found or already processed for ID: " . $id);
      flash('error', 'Data tidak ditemukan atau sudah diproses.');
  }
  
  redirect('konsultasi_approval.php?tab=approvals');
}

// ====== Action: Add Session ======
if ($action === 'add_session' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) exit('Bad request');
  
  $dayOfWeek = (int)($_POST['day_of_week'] ?? 0);
  $startTime = trim($_POST['start_time'] ?? '');
  $endTime = trim($_POST['end_time'] ?? '');
  
  if ($dayOfWeek < 1 || $dayOfWeek > 7) { 
    flash('error', 'Hari tidak valid'); 
    redirect('konsultasi_approval.php?tab=sessions'); 
  }
  
  $stmt = $mysqli->prepare("INSERT INTO career_consult_sessions (day_of_week, start_time, end_time, is_active, created_by) VALUES (?, ?, ?, 1, ?)");
  $stmt->bind_param('isss', $dayOfWeek, $startTime, $endTime, $adminName);
  
  if ($stmt->execute()) {
    flash('success', 'Sesi berhasil ditambahkan');
  } else {
    flash('error', 'Gagal menambahkan sesi');
  }
  
  redirect('konsultasi_approval.php?tab=sessions');
}

// ====== Action: Update Session ======
if ($action === 'update_session' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) exit('Bad request');
  
  $dayOfWeek = (int)($_POST['day_of_week'] ?? 0);
  $startTime = trim($_POST['start_time'] ?? '');
  $endTime = trim($_POST['end_time'] ?? '');
  
  $stmt = $mysqli->prepare("UPDATE career_consult_sessions SET day_of_week = ?, start_time = ?, end_time = ?, updated_by = ? WHERE id = ?");
  $stmt->bind_param('isssi', $dayOfWeek, $startTime, $endTime, $adminName, $id);
  
  if ($stmt->execute()) {
    flash('success', 'Sesi berhasil diperbarui');
  } else {
    flash('error', 'Gagal memperbarui sesi');
  }
  
  redirect('konsultasi_approval.php?tab=sessions');
}

// ====== Action: Toggle Session ======
if ($action === 'toggle_session' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) exit('Bad request');
  
  $stmt = $mysqli->prepare("SELECT is_active FROM career_consult_sessions WHERE id = ?");
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  
  if ($row) {
    $newStatus = $row['is_active'] ? 0 : 1;
    $stmt = $mysqli->prepare("UPDATE career_consult_sessions SET is_active = ?, updated_by = ? WHERE id = ?");
    $stmt->bind_param('isi', $newStatus, $adminName, $id);
    
    if ($stmt->execute()) {
      flash('success', 'Status sesi berhasil diubah');
    } else {
      flash('error', 'Gagal mengubah status');
    }
  }
  
  redirect('konsultasi_approval.php?tab=sessions');
}

// ====== Action: Delete Session ======
if ($action === 'delete_session' && $id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, $_POST['csrf'] ?? '')) exit('Bad request');
  
  $stmt = $mysqli->prepare("DELETE FROM career_consult_sessions WHERE id = ?");
  $stmt->bind_param('i', $id);
  
  if ($stmt->execute()) {
    flash('success', 'Sesi berhasil dihapus');
  } else {
    flash('error', 'Gagal menghapus sesi');
  }
  
  redirect('konsultasi_approval.php?tab=sessions');
}

// ====== Data Fetching - FIXED ======
$filter = $_GET['filter'] ?? 'pending';
$allowedFilters = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($filter, $allowedFilters)) $filter = 'pending';

$search = trim($_GET['search'] ?? '');

// Build query dengan prepared statement
$whereConditions = [];
$params = [];
$types = '';

if ($filter !== 'all') {
    $whereConditions[] = "approval_status = ?";
    $params[] = $filter;
    $types .= 's';
}

if ($search !== '') {
    $whereConditions[] = "(name LIKE ? OR email LIKE ? OR npm LIKE ? OR whatsapp LIKE ?)";
    $searchLike = '%' . $search . '%';
    $params = array_merge($params, [$searchLike, $searchLike, $searchLike, $searchLike]);
    $types .= 'ssss';
}

$sql = "SELECT * FROM career_consults";
if (!empty($whereConditions)) {
    $sql .= " WHERE " . implode(" AND ", $whereConditions);
}
$sql .= " ORDER BY created_at DESC";

// Execute query
$consultData = [];
try {
    if (!empty($params)) {
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $mysqli->query($sql);
    }
    
    while ($row = $result->fetch_assoc()) {
        $consultData[] = $row;
    }
} catch (Exception $e) {
    error_log("Query error: " . $e->getMessage());
}

// ====== Statistics ======
$stats = [
  'pending' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='pending'")->fetch_assoc()['cnt'], 
  'approved' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='approved'")->fetch_assoc()['cnt'], 
  'rejected' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults WHERE approval_status='rejected'")->fetch_assoc()['cnt'], 
  'all' => $mysqli->query("SELECT COUNT(*) as cnt FROM career_consults")->fetch_assoc()['cnt']
];

// ====== Session Data ======
$sessionResult = $mysqli->query("SELECT * FROM career_consult_sessions ORDER BY day_of_week ASC, start_time ASC");
$sessions = [];
while ($row = $sessionResult->fetch_assoc()) {
  $sessions[] = $row;
}

$sessionStats = [
  'total' => count($sessions), 
  'active' => count(array_filter($sessions, fn($s) => $s['is_active'] == 1)), 
  'inactive' => count(array_filter($sessions, fn($s) => $s['is_active'] == 0))
];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Konsultasi Career</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="dashboard.css?v=<?=time()?>">
<style>
.tab-navigation{display:flex;gap:0;margin-bottom:2rem;background:#fff;border-radius:12px;padding:6px;box-shadow:0 2px 8px rgba(0,0,0,.05);border:1px solid #e2e8f0}
.tab-btn{flex:1;padding:.85rem 1.5rem;border:none;background:transparent;color:#64748b;font-weight:600;font-size:.95rem;border-radius:8px;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.5rem;position:relative;z-index:1;pointer-events:auto}
.tab-btn:hover{background:#f1f5f9;color:#334155}
.tab-btn.active{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;box-shadow:0 4px 12px rgba(102,126,234,.3)}
.tab-content{display:none}.tab-content.active{display:block;animation:fadeIn .3s ease}
@keyframes fadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1.25rem;margin-bottom:2rem}
.stat-card{background:#fff;border-radius:12px;padding:1.5rem;border:2px solid #e2e8f0;transition:all .2s;cursor:pointer;text-decoration:none;color:inherit;box-shadow:0 4px 12px rgba(0,0,0,.08);display:block}
.stat-card:hover{transform:translateY(-4px);box-shadow:0 8px 20px rgba(0,0,0,.12);border-color:#cbd5e1}
.stat-card.active{border-color:#667eea;border-width:3px;box-shadow:0 8px 25px rgba(102,126,234,.25);transform:translateY(-2px)}
.stat-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem}
.stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.4rem;box-shadow:0 4px 10px rgba(0,0,0,.1)}
.stat-icon.pending{background:linear-gradient(135deg,rgba(251,191,36,.2),rgba(245,158,11,.2));color:#d97706}
.stat-icon.approved{background:linear-gradient(135deg,rgba(34,197,94,.2),rgba(16,185,129,.2));color:#059669}
.stat-icon.rejected{background:linear-gradient(135deg,rgba(239,68,68,.2),rgba(220,38,38,.2));color:#dc2626}
.stat-icon.all,.stat-icon.total{background:linear-gradient(135deg,rgba(99,102,241,.2),rgba(79,70,229,.2));color:#4f46e5}
.stat-icon.active{background:linear-gradient(135deg,rgba(34,197,94,.2),rgba(16,185,129,.2));color:#059669}
.stat-icon.inactive{background:linear-gradient(135deg,rgba(156,163,175,.2),rgba(107,114,128,.2));color:#6b7280}
.stat-label{font-size:.88rem;color:#475569;font-weight:600;margin-top:.4rem}
.stat-value{font-size:2rem;font-weight:800;color:#0f172a;line-height:1}
.filter-bar{display:flex;gap:1rem;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap}
.search-box{flex:1;min-width:250px;position:relative}
.search-box input{width:100%;padding:.75rem 1rem .75rem 2.8rem;border-radius:12px;border:1px solid rgba(226,232,240,.9);font-size:.95rem}
.search-box i{position:absolute;left:1rem;top:50%;transform:translateY(-50%);color:#94a3b8}
.table-container{background:#fff;border-radius:12px;border:1px solid rgba(226,232,240,.9);overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.05)}
.data-table{width:100%;border-collapse:collapse}
.data-table thead{background:linear-gradient(135deg,#667eea,#764ba2)}
.data-table thead th{padding:1rem;text-align:left;font-weight:700;color:#fff;font-size:.9rem}
.data-table tbody td{padding:1rem;border-top:1px solid rgba(226,232,240,.5);font-size:.9rem;color:#334155}
.data-table tbody tr:hover{background:rgba(102,126,234,.03)}
.badge{display:inline-block;padding:.35rem .75rem;border-radius:999px;font-size:.8rem;font-weight:700}
.badge.pending{background:#fef3c7;color:#92400e}.badge.approved{background:#d1fae5;color:#065f46}.badge.rejected{background:#fee2e2;color:#991b1b}
.badge.mahasiswa{background:#dbeafe;color:#1e40af}.badge.alumni{background:#e0e7ff;color:#3730a3}
.badge.active{background:#d1fae5;color:#065f46}.badge.inactive{background:#f3f4f6;color:#4b5563}
.btn-group{display:flex;gap:.5rem;flex-wrap:wrap;position:relative;z-index:2}
.btn-icon,.btn-primary,.btn-yellow,.btn-danger,.btn-success,.btn-warning,.btn-toggle{padding:.6rem .85rem;border-radius:8px;border:none;font-size:.85rem;font-weight:600;cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:.4rem;white-space:nowrap;position:relative;z-index:3;pointer-events:auto}
.btn-success{background:#10b981;color:#fff}.btn-success:hover{background:#059669;transform:translateY(-1px);box-shadow:0 4px 12px rgba(16,185,129,.3)}
.btn-danger{background:#ef4444;color:#fff}.btn-danger:hover{background:#dc2626;transform:translateY(-1px);box-shadow:0 4px 12px rgba(239,68,68,.3)}
.btn-warning{background:#f59e0b;color:#fff}.btn-warning:hover{background:#d97706;transform:translateY(-1px)}
.btn-toggle{background:#6b7280;color:#fff}.btn-toggle:hover{background:#4b5563}
.modal{display:none;position:fixed;z-index:99999;left:0;top:0;width:100%;height:100%;background:rgba(15,23,42,.75);backdrop-filter:blur(4px);pointer-events:none}
.modal.show{display:flex;align-items:center;justify-content:center;pointer-events:auto}
.modal-content{background:#fff;border-radius:16px;max-width:500px;width:90%;box-shadow:0 25px 50px rgba(0,0,0,.4);position:relative;z-index:100000;pointer-events:auto}
.modal-header{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;padding:1.2rem 1.5rem;border-radius:16px 16px 0 0;display:flex;justify-content:space-between;align-items:center}
.modal-header h3{margin:0;font-size:1.1rem}
.modal-close{background:none;border:none;color:#fff;font-size:1.5rem;cursor:pointer;opacity:.8;transition:opacity .2s;padding:.25rem .5rem}.modal-close:hover{opacity:1}
.modal-body{padding:1.5rem}.modal-footer{padding:1rem 1.5rem;border-top:1px solid rgba(226,232,240,.5);display:flex;gap:.75rem;justify-content:flex-end}
.form-group{margin-bottom:1rem}.form-label{display:block;margin-bottom:.5rem;font-weight:600;color:#334155;font-size:.9rem}
.form-control,.form-select{width:100%;padding:.75rem;border-radius:10px;border:1px solid rgba(226,232,240,.9);font-size:.9rem}
.form-control:focus,.form-select:focus{outline:none;border-color:#667eea;box-shadow:0 0 0 3px rgba(102,126,234,.1)}
.alert{padding:1rem 1.2rem;border-radius:12px;margin-bottom:1rem;display:flex;align-items:center;gap:.75rem;font-weight:600}
.alert-success{background:#d1fae5;border:1px solid #a7f3d0;color:#065f46}.alert-error{background:#fee2e2;border:1px solid #fecaca;color:#991b1b}.alert i{font-size:1.2rem}
.empty-state{text-align:center;padding:3rem 1rem;color:#94a3b8}.empty-state i{font-size:3rem;margin-bottom:1rem;opacity:.5}
@media (max-width:768px){.stats-grid{grid-template-columns:1fr 1fr}.filter-bar{flex-direction:column;align-items:stretch}.search-box{min-width:100%}.table-container{overflow-x:auto}.data-table{min-width:900px}.btn-group{flex-direction:column}.btn-icon{width:100%;justify-content:center}.tab-btn{font-size:.85rem;padding:.75rem 1rem}}
body:has(.tab-navigation) .sidebar,body:has(.tab-navigation) #sidebarNav{position:relative!important;z-index:200000!important}
body:has(.tab-navigation) .sidebar *,body:has(.tab-navigation) .sidebar .nav-menu,body:has(.tab-navigation) .sidebar .dropdown,body:has(.tab-navigation) .sidebar .dropdown-toggle,body:has(.tab-navigation) .sidebar .dropdown-content,body:has(.tab-navigation) .sidebar .dropdown-item,body:has(.tab-navigation) .sidebar .home-btn,body:has(.tab-navigation) .sidebar .exit-btn,body:has(.tab-navigation) .sidebar .logout-btn,body:has(.tab-navigation) .sidebar .sidebar-footer{position:relative!important;z-index:inherit!important;pointer-events:auto!important}
body:has(.tab-navigation) .sidebar .dropdown.active .dropdown-content{z-index:200001!important}
body:has(.tab-navigation) .modal.show{z-index:300000!important}
body:has(.tab-navigation) .modal.show .modal-content{z-index:300001!important}
body:has(.tab-navigation) .tab-btn{position:relative!important;z-index:1!important;pointer-events:auto!important}
body:has(.tab-navigation) .tab-navigation{position:relative;z-index:1}
body:has(.tab-navigation) .stats-grid,body:has(.tab-navigation) .panel,body:has(.tab-navigation) .table-container{position:relative;z-index:1}
body:has(.tab-navigation) .btn-group{position:relative!important;z-index:2!important}
body:has(.tab-navigation) .btn-icon,body:has(.tab-navigation) .btn-success,body:has(.tab-navigation) .btn-danger,body:has(.tab-navigation) .btn-warning{position:relative!important;z-index:3!important;pointer-events:auto!important}
body:has(.tab-navigation) .sidebar .dropdown-arrow{pointer-events:auto!important;position:relative;z-index:inherit}
body:has(.tab-navigation) .sidebar .dropdown-toggle:hover,body:has(.tab-navigation) .sidebar .dropdown-item:hover{cursor:pointer!important}
@media (max-width:768px){body:has(.tab-navigation) .sidebar,body:has(.tab-navigation) #sidebarNav{z-index:250000!important}}
</style>
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>
<script src="dashboard.js?v=<?=time()?>"></script>
<div class="main-content">
<div class="header"><h1><i class="fas fa-clipboard-check"></i> Manajemen Konsultasi Career</h1><a href="dashboard.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Dashboard</a></div>
<?php if ($msg = flash('success')): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i><?=e($msg)?></div><?php endif; ?>
<?php if ($msg = flash('error')): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i><?=e($msg)?></div><?php endif; ?>
<div class="tab-navigation">
<button class="tab-btn <?=$tab==='approvals'?'active':''?>" data-tab="approvals"><i class="fas fa-clipboard-check"></i>Approval Pendaftaran</button>
<button class="tab-btn <?=$tab==='sessions'?'active':''?>" data-tab="sessions"><i class="fas fa-calendar-alt"></i>Kelola Sesi</button>
</div>
<div id="tab-approvals" class="tab-content <?=$tab==='approvals'?'active':''?>">
<div class="stats-grid">
<a href="?tab=approvals&filter=pending" class="stat-card <?=$filter==='pending'?'active':''?>"><div class="stat-header"><div class="stat-icon pending"><i class="fas fa-hourglass-half"></i></div><div class="stat-value"><?=$stats['pending']?></div></div><div class="stat-label">Menunggu Approval</div></a>
<a href="?tab=approvals&filter=approved" class="stat-card <?=$filter==='approved'?'active':''?>"><div class="stat-header"><div class="stat-icon approved"><i class="fas fa-check-circle"></i></div><div class="stat-value"><?=$stats['approved']?></div></div><div class="stat-label">Disetujui</div></a>
<a href="?tab=approvals&filter=rejected" class="stat-card <?=$filter==='rejected'?'active':''?>"><div class="stat-header"><div class="stat-icon rejected"><i class="fas fa-times-circle"></i></div><div class="stat-value"><?=$stats['rejected']?></div></div><div class="stat-label">Ditolak</div></a>
<a href="?tab=approvals&filter=all" class="stat-card <?=$filter==='all'?'active':''?>"><div class="stat-header"><div class="stat-icon all"><i class="fas fa-list"></i></div><div class="stat-value"><?=$stats['all']?></div></div><div class="stat-label">Total Pendaftaran</div></a>
</div>
<div class="panel"><form method="get" class="filter-bar"><input type="hidden" name="tab" value="approvals"><input type="hidden" name="filter" value="<?=e($filter)?>"><div class="search-box"><i class="fas fa-search"></i><input type="text" name="search" placeholder="Cari nama, email, NPM, atau WhatsApp..." value="<?=e($search)?>"></div><button type="submit" class="btn-primary"><i class="fas fa-search"></i> Cari</button><?php if ($search): ?><a href="?tab=approvals&filter=<?=e($filter)?>" class="btn-yellow"><i class="fas fa-times"></i> Reset</a><?php endif; ?></form></div>
<div class="panel"><div class="table-container"><table class="data-table"><thead><tr><th>ID</th><th>Nama & Kontak</th><th>Prodi</th><th>Status</th><th>Layanan</th><th>Jadwal</th><th>Approval</th><th>Aksi</th></tr></thead>
<tbody>
<?php if (empty($consultData)): ?>
<tr><td colspan="8"><div class="empty-state"><i class="fas fa-inbox"></i><p>Tidak ada data</p></div></td></tr>
<?php else: ?>
<?php foreach ($consultData as $row): ?>
<tr>
<td><strong>#<?=e($row['id'])?></strong></td>
<td>
<div><strong><?=e($row['name'])?></strong></div>
<?php if ($row['status_type']==='mahasiswa'&&!empty($row['npm'])): ?>
<small style="color:#64748b">NPM: <?=e($row['npm'])?></small><br>
<?php elseif ($row['status_type']==='alumni'&&!empty($row['grad_year'])): ?>
<small style="color:#64748b">Lulusan: <?=e($row['grad_year'])?></small><br>
<?php endif; ?>
<small style="color:#64748b"><i class="fas fa-envelope"></i> <?=e($row['email'])?><br><i class="fab fa-whatsapp"></i> <?=e($row['whatsapp'])?></small>
</td>
<td><?=e($row['major'])?></td>
<td><span class="badge <?=e($row['status_type'])?>"><?=ucfirst(e($row['status_type']))?></span></td>
<td><?=e($row['service'])?></td>
<td><small><?=e($row['schedule'])?></small></td>
<td><span class="badge <?=e($row['approval_status'])?>"><?php $labels=['pending'=>'⏳ Pending','approved'=>'✅ Approved','rejected'=>'❌ Rejected']; echo $labels[$row['approval_status']]??$row['approval_status']; ?></span></td>
<td>
<?php if ($row['approval_status']==='pending'): ?>
<div class="btn-group">
<button type="button" class="btn-icon btn-success btn-approve" data-id="<?=$row['id']?>" data-name="<?=e($row['name'])?>"><i class="fas fa-check"></i> Setujui</button>
<button type="button" class="btn-icon btn-danger btn-reject" data-id="<?=$row['id']?>" data-name="<?=e($row['name'])?>"><i class="fas fa-times"></i> Tolak</button>
</div>
<?php else: ?>
<span style="color:#94a3b8;font-size:.85rem">Sudah diproses</span>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table></div></div>
</div>
<div id="tab-sessions" class="tab-content <?=$tab==='sessions'?'active':''?>">
<div class="stats-grid">
<div class="stat-card"><div class="stat-header"><div class="stat-icon total"><i class="fas fa-calendar"></i></div><div class="stat-value"><?=$sessionStats['total']?></div></div><div class="stat-label">Total Sesi</div></div>
<div class="stat-card"><div class="stat-header"><div class="stat-icon active"><i class="fas fa-check-circle"></i></div><div class="stat-value"><?=$sessionStats['active']?></div></div><div class="stat-label">Sesi Aktif</div></div>
<div class="stat-card"><div class="stat-header"><div class="stat-icon inactive"><i class="fas fa-pause-circle"></i></div><div class="stat-value"><?=$sessionStats['inactive']?></div></div><div class="stat-label">Sesi Nonaktif</div></div>
</div>
<div class="panel" style="background:#dbeafe;border:1px solid #93c5fd;margin-bottom:1.5rem"><p style="margin:0;color:#1e40af;font-size:.9rem"><i class="fas fa-info-circle"></i> <strong>Cara Kerja:</strong> Sesi yang aktif akan otomatis muncul di form pendaftaran untuk 2 minggu ke depan.</p></div>
<div style="margin-bottom:1.5rem"><button class="btn-primary btn-add-session"><i class="fas fa-plus"></i> Tambah Sesi Baru</button></div>
<div class="panel"><div class="table-container"><table class="data-table"><thead><tr><th>ID</th><th>Hari</th><th>Jam</th><th>Status</th><th>Terakhir Update</th><th>Aksi</th></tr></thead><tbody><?php if (count($sessions)===0): ?><tr><td colspan="6"><div class="empty-state"><i class="fas fa-calendar-times"></i><p>Belum ada sesi</p></div></td></tr><?php else: ?><?php foreach ($sessions as $session): ?><tr><td><strong>#<?=e($session['id'])?></strong></td><td><strong><?=getDayName($session['day_of_week'])?></strong></td><td><?=date('H:i',strtotime($session['start_time']))?> - <?=date('H:i',strtotime($session['end_time']))?></td><td><span class="badge <?=$session['is_active']?'active':'inactive'?>"><?=$session['is_active']?'✅ Aktif':'⏸️ Nonaktif'?></span></td><td><small style="color:#64748b"><?=date('d/m/Y H:i',strtotime($session['updated_at']))?></small></td><td><div class="btn-group"><button type="button" class="btn-icon btn-warning btn-edit-session" data-session='<?=json_encode($session)?>'><i class="fas fa-edit"></i> Edit</button><form method="post" action="?action=toggle_session&id=<?=$session['id']?>" style="display:inline"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><button type="submit" class="btn-icon btn-toggle"><i class="fas fa-toggle-<?=$session['is_active']?'on':'off'?>"></i> <?=$session['is_active']?'Nonaktifkan':'Aktifkan'?></button></form><button type="button" class="btn-icon btn-danger btn-delete-session" data-id="<?=$session['id']?>" data-name="<?=e(getDayName($session['day_of_week']))?>"><i class="fas fa-trash"></i> Hapus</button></div></td></tr><?php endforeach; ?><?php endif; ?></tbody></table></div></div>
</div>
</div>
<div class="modal" id="approveModal"><div class="modal-content"><div class="modal-header"><h3><i class="fas fa-check-circle"></i> Konfirmasi Persetujuan</h3><button type="button" class="modal-close" data-modal="approveModal">&times;</button></div><form id="approveForm" method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><div class="modal-body"><p>Apakah Anda yakin ingin menyetujui pendaftaran dari <strong id="approveName"></strong>?</p><div style="background:#dbeafe;border:1px solid#93c5fd;padding:.75rem;border-radius:8px;margin-top:1rem"><small><i class="fas fa-info-circle"></i> Email notifikasi akan dikirim ke peserta.</small></div></div><div class="modal-footer"><button type="button" class="btn-yellow btn-modal-close" data-modal="approveModal">Batal</button><button type="submit" class="btn-primary"><i class="fas fa-check"></i> Ya, Setujui</button></div></form></div></div>
<div class="modal" id="rejectModal"><div class="modal-content"><div class="modal-header" style="background:linear-gradient(135deg,#ef4444,#dc2626)"><h3><i class="fas fa-times-circle"></i> Tolak Pendaftaran</h3><button type="button" class="modal-close" data-modal="rejectModal">&times;</button></div><form id="rejectForm" method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><div class="modal-body"><p>Anda akan menolak pendaftaran dari <strong id="rejectName"></strong>.</p><div class="form-group"><label class="form-label">Alasan Penolakan (opsional)</label><textarea id="reject_reason" name="reject_reason" class="form-control" rows="3" placeholder="Contoh: Kuota sudah penuh"></textarea></div></div><div class="modal-footer"><button type="button" class="btn-yellow btn-modal-close" data-modal="rejectModal">Batal</button><button type="submit" class="btn-danger"><i class="fas fa-times"></i> Ya, Tolak</button></div></form></div></div>
<div class="modal" id="sessionModal"><div class="modal-content"><div class="modal-header"><h3 id="sessionModalTitle"><i class="fas fa-plus"></i> Tambah Sesi</h3><button type="button" class="modal-close" data-modal="sessionModal">&times;</button></div><form id="sessionForm" method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><div class="modal-body"><div class="form-group"><label class="form-label">Hari <span style="color:#ef4444">*</span></label><select name="day_of_week" class="form-select" required><option value="">-- Pilih Hari --</option><option value="1">Senin</option><option value="2">Selasa</option><option value="3">Rabu</option><option value="4">Kamis</option><option value="5">Jumat</option><option value="6">Sabtu</option><option value="7">Minggu</option></select></div><div class="form-group"><label class="form-label">Waktu Mulai <span style="color:#ef4444">*</span></label><input type="time" name="start_time" class="form-control" required></div><div class="form-group"><label class="form-label">Waktu Selesai <span style="color:#ef4444">*</span></label><input type="time" name="end_time" class="form-control" required></div></div><div class="modal-footer"><button type="button" class="btn-yellow btn-modal-close" data-modal="sessionModal">Batal</button><button type="submit" class="btn-primary"><i class="fas fa-save"></i> Simpan</button></div></form></div></div>
<div class="modal" id="deleteSessionModal"><div class="modal-content"><div class="modal-header" style="background:linear-gradient(135deg,#ef4444,#dc2626)"><h3><i class="fas fa-trash"></i> Konfirmasi Hapus</h3><button type="button" class="modal-close" data-modal="deleteSessionModal">&times;</button></div><form id="deleteSessionForm" method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><div class="modal-body"><p>Apakah Anda yakin ingin menghapus sesi <strong id="deleteSessionName"></strong>?</p></div><div class="modal-footer"><button type="button" class="btn-yellow btn-modal-close" data-modal="deleteSessionModal">Batal</button><button type="submit" class="btn-danger"><i class="fas fa-trash"></i> Ya, Hapus</button></div></form></div></div>
<script>
(function(){'use strict';
document.querySelectorAll('.tab-btn').forEach(btn=>{btn.addEventListener('click',function(){window.location.href='?tab='+this.dataset.tab})});
function openModal(modalId){const modal=document.getElementById(modalId);if(modal){modal.classList.add('show');document.body.style.overflow='hidden'}}
function closeModal(modalId){const modal=document.getElementById(modalId);if(modal){modal.classList.remove('show');document.body.style.overflow=''}}
document.querySelectorAll('.modal-close, .btn-modal-close').forEach(btn=>{btn.addEventListener('click',function(){closeModal(this.dataset.modal)})});
document.querySelectorAll('.modal').forEach(modal=>{modal.addEventListener('click',function(e){if(e.target===this)closeModal(this.id)})});
document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.modal.show').forEach(m=>closeModal(m.id))}});
document.querySelectorAll('.btn-approve').forEach(btn=>{btn.addEventListener('click',function(){const id=this.dataset.id;const name=this.dataset.name;document.getElementById('approveName').textContent=name;document.getElementById('approveForm').action='?action=approve&id='+id;openModal('approveModal')})});
document.querySelectorAll('.btn-reject').forEach(btn=>{btn.addEventListener('click',function(){const id=this.dataset.id;const name=this.dataset.name;document.getElementById('rejectName').textContent=name;document.getElementById('rejectForm').action='?action=reject&id='+id;document.getElementById('reject_reason').value='';openModal('rejectModal')})});
const btnAddSession=document.querySelector('.btn-add-session');
if(btnAddSession){btnAddSession.addEventListener('click',function(){document.getElementById('sessionModalTitle').innerHTML='<i class="fas fa-plus"></i> Tambah Sesi';document.getElementById('sessionForm').action='?action=add_session';document.getElementById('sessionForm').reset();openModal('sessionModal')})}
document.querySelectorAll('.btn-edit-session').forEach(btn=>{btn.addEventListener('click',function(){const session=JSON.parse(this.dataset.session);document.getElementById('sessionModalTitle').innerHTML='<i class="fas fa-edit"></i> Edit Sesi';document.getElementById('sessionForm').action='?action=update_session&id='+session.id;document.querySelector('[name="day_of_week"]').value=session.day_of_week;document.querySelector('[name="start_time"]').value=session.start_time.substring(0,5);document.querySelector('[name="end_time"]').value=session.end_time.substring(0,5);openModal('sessionModal')})});
document.querySelectorAll('.btn-delete-session').forEach(btn=>{btn.addEventListener('click',function(){const id=this.dataset.id;const name=this.dataset.name;document.getElementById('deleteSessionName').textContent=name;document.getElementById('deleteSessionForm').action='?action=delete_session&id='+id;openModal('deleteSessionModal')})});
setTimeout(()=>{document.querySelectorAll('.alert').forEach(alert=>{alert.style.opacity='0';alert.style.transform='translateY(-10px)';setTimeout(()=>alert.remove(),300)})},5000);
})();
</script>
</body>
</html>