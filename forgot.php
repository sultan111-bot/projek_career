<?php
// File: forgot.php — Reset sandi via OTP (tanpa link email). 3 tahap: email -> OTP -> sandi baru.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Jakarta');

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/seminar_module_integrated/module_includes/mailer.php';

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function rand_otp6(){ return str_pad((string)random_int(0,999999), 6, '0', STR_PAD_LEFT); }
function rand_token64(){ return bin2hex(random_bytes(32)); }
function alert($msg,$type='danger'){ return "<div class='alert alert-$type'>$msg</div>"; }

$step  = $_SESSION['fp_step']    ?? 'email';   // email | otp | newpass | done
$uid   = $_SESSION['fp_user_id'] ?? null;
$pr_id = $_SESSION['fp_reset_id']?? null;
$msg   = '';

// Housekeeping
@$conn->query("DELETE FROM password_resets WHERE expires_at < NOW() OR used_at IS NOT NULL");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // STEP 1 — Request OTP
  if ($action === 'request') {
    $email = trim($_POST['email'] ?? '');
    if ($email === '') {
      $msg = alert('Masukkan email.'); $step = 'email';
    } else {
      $st = $conn->prepare("SELECT id, name, email FROM seminar_users WHERE email=? LIMIT 1");
      $st->bind_param('s', $email);
      $st->execute(); $user = $st->get_result()->fetch_assoc(); $st->close();

      if (!$user) {
        $msg = alert('Akun dengan email tersebut tidak ditemukan.', 'danger');
        $step = 'email';
      } else {
        // Throttle 1 menit
        $st = $conn->prepare("SELECT id, otp, expires_at, created_at FROM password_resets WHERE user_id=? AND used_at IS NULL ORDER BY id DESC LIMIT 1");
        $st->bind_param('i', $user['id']);
        $st->execute(); $last = $st->get_result()->fetch_assoc(); $st->close();

        $reuse = false;
        if ($last) {
          $sec = 9999;
          if (!empty($last['created_at'])) {
            $q = $conn->query("SELECT TIMESTAMPDIFF(SECOND, '".$conn->real_escape_string($last['created_at'])."', NOW()) AS sec");
            if ($q && $q->num_rows) $sec = (int)$q->fetch_assoc()['sec'];
          }
          if ($sec < 60 && strtotime($last['expires_at']) > time()) {
            $reuse = true;
            $pr_id = (int)$last['id'];
            $otp   = $last['otp'];
          }
        }

        if (!$reuse) {
          $otp     = rand_otp6();
          $token   = rand_token64();
          $expires = date('Y-m-d H:i:s', time()+30*60);
          $ip      = $_SERVER['REMOTE_ADDR'] ?? null;

          $ins = $conn->prepare("INSERT INTO password_resets (user_id, token, otp, expires_at, requester_ip) VALUES (?,?,?,?,?)");
          $ins->bind_param('issss', $user['id'], $token, $otp, $expires, $ip);
          $ins->execute(); $pr_id = $ins->insert_id; $ins->close();
        }

        // Kirim OTP
        $html = '<p>Halo <b>'.esc($user['name']).'</b>,</p>'
              . '<p>Kode OTP reset kata sandi Anda:</p>'
              . '<h2 style="letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;">'.esc($otp).'</h2>'
              . '<p>Berlaku 30 menit.</p>';
        @send_mail($user['email'], $user['name'], 'OTP Reset Kata Sandi', $html);

        $_SESSION['fp_step']     = 'otp';
        $_SESSION['fp_user_id']  = (int)$user['id'];
        $_SESSION['fp_reset_id'] = (int)$pr_id;

        $step = 'otp';
        $msg  = alert('OTP telah dikirim ke email Anda.', 'success');
      }
    }
  }

  // STEP 2 — Verify OTP
  elseif ($action === 'verify_otp') {
    $otp_in = trim($_POST['otp'] ?? '');
    if (!$uid || !$pr_id) { $step='email'; $msg=alert('Sesi reset tidak valid. Mulai ulang.'); }
    else {
      $st = $conn->prepare("SELECT id, otp, expires_at, used_at FROM password_resets WHERE id=? AND user_id=? LIMIT 1");
      $st->bind_param('ii', $pr_id, $uid);
      $st->execute(); $pr = $st->get_result()->fetch_assoc(); $st->close();

      if (!$pr || $pr['used_at'] !== null || strtotime($pr['expires_at']) < time()) {
        $step='email'; $msg=alert('OTP kadaluarsa atau tidak valid. Silakan minta ulang.');
      } elseif (!hash_equals($pr['otp'], $otp_in)) {
        $step='otp'; $msg=alert('OTP salah.');
      } else {
        $_SESSION['fp_step'] = 'newpass';
        $step='newpass'; $msg=alert('OTP valid. Silakan buat kata sandi baru.', 'success');
      }
    }
  }

  // STEP 2B — Resend OTP
  elseif ($action === 'resend_otp') {
    if (!$uid) { $step='email'; $msg=alert('Sesi reset tidak valid. Mulai ulang.'); }
    else {
      $otp     = rand_otp6();
      $token   = rand_token64();
      $expires = date('Y-m-d H:i:s', time()+30*60);
      $ip      = $_SERVER['REMOTE_ADDR'] ?? null;

      $ins = $conn->prepare("INSERT INTO password_resets (user_id, token, otp, expires_at, requester_ip) VALUES (?,?,?,?,?)");
      $ins->bind_param('issss', $uid, $token, $otp, $expires, $ip);
      $ins->execute(); $pr_id = $ins->insert_id; $ins->close();
      $_SESSION['fp_reset_id'] = (int)$pr_id;

      $st = $conn->prepare("SELECT name, email FROM seminar_users WHERE id=? LIMIT 1");
      $st->bind_param('i', $uid); $st->execute(); $u = $st->get_result()->fetch_assoc(); $st->close();

      $html = '<p>Halo <b>'.esc($u['name']).'</b>,</p>'
            . '<p>Kode OTP reset kata sandi Anda:</p>'
            . '<h2 style="letter-spacing:3px;background:#f6f6f6;padding:10px 14px;display:inline-block;border-radius:6px;">'.esc($otp).'</h2>'
            . '<p>Berlaku 30 menit.</p>';
      @send_mail($u['email'], $u['name'], 'OTP Reset Kata Sandi', $html);

      $step='otp'; $msg=alert('OTP baru telah dikirim ulang.', 'success');
    }
  }

  // STEP 3 — Change password
  elseif ($action === 'change_pass') {
    $pass = $_POST['password'] ?? '';
    $conf = $_POST['confirm']  ?? '';
    if (!$uid || !$pr_id) { $step='email'; $msg=alert('Sesi reset tidak valid. Mulai ulang.'); }
    elseif (strlen($pass) < 6) { $step='newpass'; $msg=alert('Minimal 6 karakter.'); }
    elseif ($pass !== $conf)   { $step='newpass'; $msg=alert('Konfirmasi sandi tidak cocok.'); }
    else {
      $st = $conn->prepare("SELECT id, expires_at, used_at FROM password_resets WHERE id=? AND user_id=? LIMIT 1");
      $st->bind_param('ii', $pr_id, $uid);
      $st->execute(); $pr = $st->get_result()->fetch_assoc(); $st->close();

      if (!$pr || $pr['used_at'] !== null || strtotime($pr['expires_at']) < time()) {
        $step='email'; $msg=alert('OTP kadaluarsa atau tidak valid. Mulai ulang.');
      } else {
        $hash = password_hash($pass, PASSWORD_BCRYPT);
        $u = $conn->prepare("UPDATE seminar_users SET password=? WHERE id=? LIMIT 1");
        $u->bind_param('si', $hash, $uid); $u->execute(); $u->close();

        $p = $conn->prepare("UPDATE password_resets SET used_at=NOW() WHERE id=? LIMIT 1");
        $p->bind_param('i', $pr_id); $p->execute(); $p->close();

        $_SESSION['fp_step'] = 'done';
        unset($_SESSION['fp_user_id'], $_SESSION['fp_reset_id']);

        $step='done'; $msg=alert('Kata sandi berhasil diubah. Silakan login.', 'success');
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Lupa Sandi</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-6">
      <?= $msg ?>
      <div class="card shadow-sm">
        <div class="card-body">
          <h4 class="mb-3">Lupa Sandi</h4>

          <?php if ($step === 'email'): ?>
            <form method="post" class="mb-0">
              <input type="hidden" name="action" value="request">
              <div class="mb-3">
                <label class="form-label">Email</label>
                <input name="email" type="email" class="form-control" required autofocus>
              </div>
              <button class="btn btn-primary w-100" type="submit">Kirim OTP</button>
            </form>

          <?php elseif ($step === 'otp'): ?>
            <!-- Form VERIFIKASI OTP (solo form, tidak ada form bersarang) -->
            <form method="post" class="mb-2">
              <input type="hidden" name="action" value="verify_otp">
              <div class="mb-3">
                <label class="form-label">Masukkan OTP (6 digit)</label>
                <input name="otp" maxlength="6" autocomplete="one-time-code" class="form-control" required autofocus>
              </div>
              <button class="btn btn-primary w-100" type="submit">Verifikasi OTP</button>
            </form>
            <!-- Form KIRIM ULANG OTP (dipisah) -->
            <form method="post">
              <input type="hidden" name="action" value="resend_otp">
              <button class="btn btn-link p-0" type="submit">Kirim ulang OTP</button>
            </form>

          <?php elseif ($step === 'newpass'): ?>
            <form method="post">
              <input type="hidden" name="action" value="change_pass">
              <div class="mb-3">
                <label class="form-label">Sandi baru</label>
                <input name="password" type="password" class="form-control" required autofocus>
              </div>
              <div class="mb-3">
                <label class="form-label">Konfirmasi sandi baru</label>
                <input name="confirm" type="password" class="form-control" required>
              </div>
              <button class="btn btn-success w-100" type="submit">Ubah Sandi</button>
            </form>

          <?php else: /* done */ ?>
            <a class="btn btn-success w-100" href="pelatihan_softskill.php?page=login">Kembali ke Login</a>
          <?php endif; ?>

          <div class="text-center mt-3">
            <a href="pelatihan_softskill.php?page=login">Kembali ke Login</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
