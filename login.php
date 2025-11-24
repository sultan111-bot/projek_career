<?php
// ==== Login Admin (PHP) ====
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require 'includes/db.php';

if (!empty($_SESSION['admin_logged_in'])) {
  header("Location: admin/dashboard.php");
  exit();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $password = $_POST['password'] ?? '';

  $stmt = $conn->prepare("SELECT id, username, password FROM admins WHERE username = ? LIMIT 1");
  $stmt->bind_param("s", $username);
  $stmt->execute();
  $res   = $stmt->get_result();
  $admin = $res->fetch_assoc();

  if ($admin && password_verify($password, $admin['password'])) {
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_username']  = $admin['username'];
    $_SESSION['admin_id']        = $admin['id'];
    header("Location: admin/dashboard.php");
    exit();
  } else {
    $error = "Username atau password salah.";
  }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Login Admin</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">

  <style>
    :root{
      --blue: #3b82f6;          /* primary */
      --blue-dark:#1d4ed8;
      --indigo:#4f46e5;
      --bg-grad: linear-gradient(135deg,#0ea5e9 0%, #2563eb 45%, #7c3aed 100%);
      --card-bg: rgba(255,255,255,.94);
      --border: rgba(15,23,42,.08);
      --text:#0f172a;
      --muted:#64748b;
      --error:#ef4444;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0; font-family:'Inter',system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
      background: var(--bg-grad) fixed;
      display:grid; place-items:center;
      padding: 24px;
    }

    .auth{
      width:min(960px, 100%);
      display:grid;
      grid-template-columns: 1.1fr .9fr;
      gap: 0;
      background: transparent;
      border-radius: 20px;
      box-shadow: 0 30px 80px rgba(2,6,23,.35), 0 8px 24px rgba(2,6,23,.18);
      overflow: hidden;
    }

    /* Left (branding) */
    .brand{
      position:relative;
      min-height: 460px;
      background:
        radial-gradient(120% 120% at -20% -20%, rgba(255,255,255,.18), transparent 60%),
        radial-gradient(120% 120% at 120% 120%, rgba(255,255,255,.16), transparent 60%),
        linear-gradient(180deg, rgba(255,255,255,.08), rgba(255,255,255,0));
      color:#fff;
      padding: 48px 40px;
      display:flex; flex-direction:column; justify-content:space-between;
    }
    .brand h1{
      margin:0;
      font-weight:800;
      letter-spacing:.2px;
      font-size: clamp(1.6rem, 2.4vw, 2rem);
      text-shadow: 0 8px 28px rgba(0,0,0,.25);
    }
    .brand p{
      margin:.25rem 0 0;
      color: rgba(255,255,255,.9);
      font-weight:500;
    }
    .brand .illus{
      flex:1; display:flex; align-items:center; justify-content:center;
      opacity:.95;
    }
    .brand .illus svg{
      width:min(420px, 90%);
      height:auto;
      filter: drop-shadow(0 16px 40px rgba(0,0,0,.25));
    }

    /* Right (form) */
    .card{
      background: var(--card-bg);
      backdrop-filter: blur(14px);
      padding: 36px;
      border-left: 1px solid var(--border);
      display:flex; flex-direction:column; justify-content:center;
    }
    .card-header{
      margin-bottom: 20px;
    }
    .card-header h2{
      margin:0 0 6px;
      color: var(--text);
      font-size: clamp(1.25rem, 2.2vw, 1.6rem);
      font-weight:800;
      letter-spacing:.2px;
    }
    .card-header .sub{
      margin:0;
      color: var(--muted);
      font-size:.95rem;
    }

    .field{ margin: 14px 0; }
    .label{
      display:block; margin:0 0 8px;
      color: var(--muted); font-size:.9rem; font-weight:600;
    }
    .input{
      width:100%;
      padding: 12px 14px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: #fff;
      color: var(--text);
      font: inherit;
      outline: none;
      transition: box-shadow .2s ease, border-color .2s ease, transform .02s ease;
    }
    .input:focus{
      border-color: rgba(37,99,235,.55);
      box-shadow: 0 0 0 4px rgba(59,130,246,.18), 0 10px 26px rgba(2,6,23,.06);
    }

    .actions{ margin-top: 18px; display:flex; align-items:center; justify-content:space-between; gap: 10px; }
    .btn{
      appearance:none; border:none; cursor:pointer; user-select:none;
      padding: 12px 16px; border-radius: 12px; font-weight:800; letter-spacing:.2px;
      display:inline-flex; align-items:center; justify-content:center; gap:.5rem;
      color:#fff;
      background: linear-gradient(135deg, var(--blue) 0%, var(--indigo) 100%);
      box-shadow: 0 14px 30px rgba(59,130,246,.30);
      transition: transform .18s cubic-bezier(.2,.6,.2,1), box-shadow .18s, filter .18s, background-position .18s;
      background-size:130% 130%; background-position:0% 50%;
      min-width: 120px;
    }
    .btn:hover{
      transform: translateY(-2px);
      box-shadow: 0 24px 44px rgba(59,130,246,.35);
      background-position:100% 50%;
      filter: saturate(1.05);
    }
    .btn:active{ transform: translateY(0) scale(.98); }

    .error{
      background: #fee2e2;
      border: 1px solid #fecaca;
      color: #991b1b;
      padding: 10px 12px;
      border-radius: 10px;
      margin-bottom: 12px;
      font-weight: 600;
    }

    .helper{
      color: var(--muted); font-size:.85rem;
    }

    .footer{
      margin-top: 20px; color: var(--muted); font-size:.85rem; text-align:center;
    }

    /* Responsive */
    @media (max-width: 920px){
      .auth{ grid-template-columns: 1fr; max-width: 640px; }
      .brand{ display:none; }
      body{ padding:16px; }
    }
  </style>
</head>
<body>
  <main class="auth">

    <!-- Branding / Left -->
    <section class="brand">
      <div>
        <h1>Career Center Admin</h1>
        <p>Silakan login untuk mengelola konten website.</p>
      </div>
      <div class="illus" aria-hidden="true">
        <!-- Ilustrasi sederhana (SVG) -->
        <svg viewBox="0 0 260 160" fill="none" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="g1" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0" stop-color="#93c5fd"/>
              <stop offset="1" stop-color="#a78bfa"/>
            </linearGradient>
          </defs>
          <rect x="8" y="24" width="244" height="110" rx="14" fill="url(#g1)" opacity=".95"/>
          <rect x="22" y="38" width="120" height="12" rx="6" fill="#fff" opacity=".9"/>
          <rect x="22" y="60" width="180" height="12" rx="6" fill="#fff" opacity=".9"/>
          <rect x="22" y="82" width="200" height="12" rx="6" fill="#fff" opacity=".9"/>
          <rect x="22" y="104" width="140" height="12" rx="6" fill="#fff" opacity=".9"/>
        </svg>
      </div>
    </section>

    <!-- Form / Right -->
    <section class="card" role="form" aria-labelledby="loginTitle">
      <header class="card-header">
        <h2 id="loginTitle">Masuk Admin</h2>
      </header>

      <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off" novalidate>
        <div class="field">
          <label class="label" for="u">Username</label>
          <input id="u" class="input" type="text" name="username" placeholder="Masukkan username" required autofocus>
        </div>

        <div class="field">
          <label class="label" for="p">Password</label>
          <input id="p" class="input" type="password" name="password" placeholder="Masukkan password" required>
        </div>

        <div class="actions">
          
          <button class="btn" type="submit" aria-label="Login Admin">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M12 3v4M12 17v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M3 12h4M17 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83" stroke="white" stroke-width="2" stroke-linecap="round"/>
            </svg>
            Login
          </button>
        </div>
      </form>

      <p class="footer">© <?= date('Y') ?> Career Center Darmajaya</p>
    </section>

  </main>
</body>
</html>
