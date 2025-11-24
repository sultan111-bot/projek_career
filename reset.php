<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Jakarta');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/seminar_module_integrated/module_includes/mailer.php';
function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
$token = $_GET['token'] ?? '';
$msg   = '';
if ($token !== '') {
  $st = $conn->prepare("SELECT pr.id, pr.user_id, pr.otp, pr.expires_at, pr.used_at, u.name, u.email
                        FROM password_resets pr
                        JOIN seminar_users u ON u.id=pr.user_id
                        WHERE pr.token=? LIMIT 1");
  $st->bind_param('s', $token);
  $st->execute();
  $reset = $st->get_result()->fetch_assoc();
  if (!$reset) { $msg = '<div class="alert alert-danger">Token tidak valid.</div>'; $token=''; }
  elseif ($reset['used_at'] !== null || strtotime($reset['expires_at']) < time()) {
    $msg = '<div class="alert alert-danger">Token sudah digunakan atau kadaluarsa.</div>'; $token='';
  }
} else { $msg = '<div class="alert alert-danger">Token tidak ditemukan.</div>'; }
if ($token && $_SERVER['REQUEST_METHOD']==='POST') {
  $otp  = trim($_POST['otp'] ?? ''); $pass = $_POST['password'] ?? ''; $conf = $_POST['confirm'] ?? '';
  if ($otp==='' || $pass==='' || $conf==='') { $msg = '<div class="alert alert-danger">Lengkapi semua kolom.</div>'; }
  elseif (!hash_equals($reset['otp'], $otp)) { $msg = '<div class="alert alert-danger">OTP salah.</div>'; }
  elseif (strlen($pass) < 6) { $msg = '<div class="alert alert-danger">Minimal 6 karakter.</div>'; }
  elseif ($pass !== $conf) { $msg = '<div class="alert alert-danger">Konfirmasi sandi tidak cocok.</div>'; }
  else {
    $hash = password_hash($pass, PASSWORD_BCRYPT);
    $u = $conn->prepare("UPDATE seminar_users SET password=? WHERE id=? LIMIT 1");
    $u->bind_param('si', $hash, $reset['user_id']); $u->execute();
    $p = $conn->prepare("UPDATE password_resets SET used_at=NOW() WHERE id=? LIMIT 1");
    $p->bind_param('i', $reset['id']); $p->execute();
    @send_mail($reset['email'], $reset['name'], 'Kata Sandi Berhasil Diubah',
      '<p>Halo <b>'.esc($reset['name']).'</b>,</p><p>Kata sandi akun Anda telah berhasil diubah.</p>');
    header('Location: pelatihan_softskill.php?page=login&reset=ok'); exit;
  }
}
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Sandi</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-6">
      <?= $msg ?>
      <div class="card shadow-sm"><div class="card-body">
        <h4 class="mb-3">Reset Sandi</h4>
        <?php if ($token): ?>
        <form method="post">
          <div class="mb-3">
            <label class="form-label">OTP (6 digit)</label>
            <input name="otp" maxlength="6" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Sandi baru</label>
            <input name="password" type="password" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Konfirmasi sandi baru</label>
            <input name="confirm" type="password" class="form-control" required>
          </div>
          <button class="btn btn-success w-100" type="submit">Ubah Sandi</button>
        </form>
        <?php else: ?>
          <p class="text-muted mb-0">Token tidak valid/kadaluarsa. Buat permintaan baru di halaman <a href="forgot.php">Lupa Sandi</a>.</p>
        <?php endif; ?>
        <div class="text-center mt-3">
          <a href="pelatihan_softskill.php?page=login">Kembali ke Login</a>
        </div>
      </div></div>
    </div>
  </div>
</div>
</body></html>
