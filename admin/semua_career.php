<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

require_once __DIR__ . '/../includes/db.php';
date_default_timezone_set('Asia/Jakarta');

function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function short($s,$n=140){ $t = trim(strip_tags($s ?? '')); return mb_strlen($t) > $n ? mb_substr($t,0,$n).'…' : $t; }
function fmtDate($s){
  if (!$s) return '—';
  try { $d = new DateTime($s); return $d->format('d M Y'); } catch(Exception $e){ return h($s); }
}
function fmtDateTime($s){
  if (!$s) return '—';
  try { $d = new DateTime($s); return $d->format('d M Y H:i'); } catch(Exception $e){ return h($s); }
}

$careers = $conn->query("
  SELECT id, title, description, deadline, contact_email, wa, logo, image, created_at
  FROM careers
  ORDER BY created_at DESC
");
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Daftar Career Opportunities</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama (selaras dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    /* Sentuhan kecil biar tabel cakep & konsisten */
    .table-wrap { overflow:auto; border-radius:16px; border:1px solid rgba(226,232,240,.9); background:#fff; }
    table.pretty { width:100%; border-collapse:separate; border-spacing:0; }
    table.pretty thead th{
      text-align:left; font-weight:800; font-size:.9rem; color:#475569;
      background: linear-gradient(135deg, rgba(102,126,234,.10), rgba(118,75,162,.08));
      padding:.9rem 1rem; position:sticky; top:0; z-index:1;
    }
    table.pretty tbody td{ padding:.8rem 1rem; border-top:1px solid rgba(226,232,240,.8); color:#0f172a; vertical-align: top; }
    table.pretty tbody tr:hover{ background: rgba(102,126,234,.04); }
    .thumb{ width:88px; height:88px; object-fit:cover; border-radius:12px; box-shadow:0 4px 14px rgba(0,0,0,.08); background:#f1f5f9; }
    .thumb-detail{ width:140px; height:88px; object-fit:cover; border-radius:12px; box-shadow:0 4px 14px rgba(0,0,0,.08); background:#f1f5f9; }
    .muted{ color:#64748b; }
    .row-actions{ display:flex; gap:.45rem; flex-wrap:wrap; }
    .toolbar{ display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin-bottom:1rem; }
    .input-soft {
      width:360px; max-width:100%;
      padding:.7rem .9rem; border-radius:12px; border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03); transition:border-color .2s ease, box-shadow .2s ease;
    }
    .input-soft:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
    .chip{ display:inline-flex; align-items:center; gap:.4rem; padding:.25rem .6rem; border-radius:999px; font-weight:800; font-size:.8rem; }
    .chip-open{ background:#dcfce7; color:#065f46; }
    .chip-closed{ background:#fee2e2; color:#991b1b; }
    .btn-danger-soft{ background:linear-gradient(135deg,#ef4444,#dc2626)!important; }
    .w-col-logo{ width:110px; } .w-col-img{ width:160px; } .w-col-dead{ width:150px; } .w-col-created{ width:170px; } .w-col-aksi{ width:230px; }
    @media (max-width: 820px){
      .thumb{ width:72px; height:72px; } .thumb-detail{ width:120px; height:76px; }
    }
  </style>
</head>
<body>
  <!-- SIDEBAR (sesuai snippet yang kamu pakai) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>


  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-briefcase"></i> Daftar Career Opportunities</h1>
      <a href="tambah_career.php" class="btn-primary"><i class="fas fa-plus"></i> Tambah Career Baru</a>
    </div>

    <div class="panel fade-in">
      <h3><i class="fas fa-list"></i> Semua Career</h3>

      <div class="toolbar">
        <input id="filterInput" class="input-soft" type="text" placeholder="Cari judul / deskripsi / email / WA…">
      </div>

      <div class="table-wrap">
        <table class="pretty" id="careerTable">
          <thead>
            <tr>
              <th class="w-col-logo">Logo</th>
              <th class="w-col-img">Gambar</th>
              <th>Judul & Deskripsi</th>
              <th style="width:200px">Kontak</th>
              <th class="w-col-dead">Deadline</th>
              <th class="w-col-created">Dibuat</th>
              <th class="w-col-aksi">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($careers && $careers->num_rows): ?>
              <?php while($c = $careers->fetch_assoc()):
                $isOpen = true;
                if (!empty($c['deadline'])) {
                  try {
                    $today = new DateTime('today');
                    $dl = new DateTime($c['deadline']);
                    $isOpen = $dl >= $today;
                  } catch(Exception $e) { $isOpen = true; }
                }
                $wanorm = preg_replace('/\D+/', '', (string)($c['wa'] ?? ''));
                $waHref = $wanorm ? ('https://wa.me/'.$wanorm) : '#';
              ?>
                <tr>
                  <td>
                    <?php if (!empty($c['logo'])): ?>
                      <img class="thumb" src="<?= h('../uploads/'.$c['logo']) ?>" alt="logo">
                    <?php else: ?>
                      <div class="muted">(Tidak ada logo)</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($c['image'])): ?>
                      <img class="thumb-detail" src="<?= h('../uploads/'.$c['image']) ?>" alt="detail">
                    <?php else: ?>
                      <div class="muted">(Tidak ada gambar)</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="font-weight:800; margin-bottom:.35rem;"><?= h($c['title']) ?></div>
                    <div class="muted"><?= h(short($c['description'], 180)) ?></div>
                    
                  </td>
                  <td>
                    <div><i class="fas fa-envelope"></i> <a href="mailto:<?= h($c['contact_email']) ?>"><?= h($c['contact_email']) ?></a></div>
                    <div style="margin-top:.35rem;"><i class="fab fa-whatsapp"></i>
                      <?php if ($wanorm): ?>
                        <a target="_blank" href="<?= h($waHref) ?>"><?= h($c['wa']) ?></a>
                      <?php else: ?>
                        <span class="muted"><?= h($c['wa'] ?: '—') ?></span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td>
                    <div class="chip <?= $isOpen ? 'chip-open' : 'chip-closed' ?>">
                      <i class="fas <?= $isOpen ? 'fa-door-open' : 'fa-door-closed' ?>"></i>
                      <?= $isOpen ? 'Dibuka' : 'Tutup' ?>
                    </div>
                    <div style="margin-top:.35rem;"><?= fmtDate($c['deadline']) ?></div>
                  </td>
                  <td><?= fmtDateTime($c['created_at']) ?></td>
                  <td>
                    <div class="row-actions">
                      <a class="btn-primary" href="edit_career.php?id=<?= (int)$c['id'] ?>">
                        <i class="fas fa-pen-to-square"></i> Edit
                      </a>
                      <a class="btn-yellow btn-danger-soft"
                         href="hapus_career.php?id=<?= (int)$c['id'] ?>"
                         onclick="return confirm('Yakin mau hapus career ini?');">
                        <i class="fas fa-trash"></i> Hapus
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="7" class="muted">Belum ada career.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Script global dropdown/hover dkk -->
  <script src="dashboard.js" defer></script>
  <script>
    // Filter instan (judul, desc, email, wa)
    const filterInput = document.getElementById('filterInput');
    const table = document.getElementById('careerTable');
    if (filterInput && table) {
      filterInput.addEventListener('input', () => {
        const q = filterInput.value.toLowerCase().trim();
        table.querySelectorAll('tbody tr').forEach(tr => {
          const txt = tr.innerText.toLowerCase();
          tr.style.display = txt.includes(q) ? '' : 'none';
        });
      });
    }
  </script>
</body>
</html>
