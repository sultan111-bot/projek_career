<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

require_once __DIR__ . '/../includes/db.php';

function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function short($s,$n=160){ $t = trim(strip_tags($s ?? '')); return mb_strlen($t) > $n ? mb_substr($t,0,$n).'…' : $t; }
function fmtDate($s){
  if (!$s) return '-';
  try { $d = new DateTime($s); return $d->format('d M Y'); } catch(Exception $e){ return h($s); }
}

$events = $conn->query("SELECT id, title, content, image, location, start_date, end_date FROM events ORDER BY start_date DESC");
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Daftar Event</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama (selaras dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    /* Sentuhan kecil untuk tabel & gambar biar enak dilihat */
    .table-wrap { overflow:auto; border-radius:16px; border:1px solid rgba(226,232,240,.9); background:#fff; }
    table.pretty { width:100%; border-collapse:separate; border-spacing:0; }
    table.pretty thead th{
      text-align:left; font-weight:800; font-size:.9rem; color:#475569;
      background: linear-gradient(135deg, rgba(102,126,234,.10), rgba(118,75,162,.08));
      padding:.9rem 1rem; position:sticky; top:0; z-index:1;
    }
    table.pretty tbody td{ padding:.8rem 1rem; border-top:1px solid rgba(226,232,240,.8); color:#0f172a; vertical-align: top; }
    table.pretty tbody tr:hover{ background: rgba(102,126,234,.04); }
    .thumb { width:120px; height:76px; object-fit:cover; border-radius:12px; box-shadow:0 4px 14px rgba(0,0,0,.08); }
    .muted{ color:#64748b; }
    .row-actions{ display:flex; gap:.45rem; flex-wrap:wrap; }
    .toolbar{ display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin-bottom:1rem; }
    .input-soft {
      width:320px; max-width:100%;
      padding:.7rem .9rem; border-radius:12px; border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03); transition:border-color .2s ease, box-shadow .2s ease;
    }
    .input-soft:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
    .date-chip{ display:inline-flex; align-items:center; gap:.4rem; background:#f1f5f9; color:#0f172a; padding:.25rem .55rem; border-radius:999px; font-size:.82rem; font-weight:700; }
    .btn-danger-soft{ background:linear-gradient(135deg,#ef4444,#dc2626)!important; }
    @media (max-width: 700px){
      .thumb{ width:100px; height:64px; }
    }
  </style>
</head>
<body>
  <!-- SIDEBAR (persis snippet yang kamu minta) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>


  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-calendar"></i> Daftar Event</h1>
      <a href="tambah_event.php" class="btn-primary"><i class="fas fa-plus"></i> Tambah Event</a>
    </div>

    <div class="panel fade-in">
      <h3><i class="fas fa-list"></i> Semua Event</h3>

      <div class="toolbar">
        <input id="filterInput" class="input-soft" type="text" placeholder="Cari judul / lokasi / konten…">
      </div>

      <div class="table-wrap">
        <table class="pretty" id="eventTable">
          <thead>
            <tr>
              <th style="width:140px">Gambar</th>
              <th>Judul & Konten</th>
              <th style="width:160px">Lokasi</th>
              <th style="width:190px">Tanggal</th>
              <th style="width:220px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($events && $events->num_rows): ?>
              <?php while($e = $events->fetch_assoc()): ?>
                <tr>
                  <td>
                    <?php if (!empty($e['image'])): ?>
                      <img class="thumb" src="<?= h('../uploads/'. $e['image']) ?>" alt="">
                    <?php else: ?>
                      <div class="muted">(Tidak ada gambar)</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="font-weight:800; margin-bottom:.35rem;"><?= h($e['title']) ?></div>
                    <div class="muted"><?= h(short($e['content'], 140)) ?></div>
                  </td>
                  <td><?= $e['location'] ? h($e['location']) : '<span class="muted">-</span>' ?></td>
                  <td>
                    <div class="date-chip"><i class="fas fa-play"></i> <?= h(fmtDate($e['start_date'])) ?></div>
                    <?php if (!empty($e['end_date'])): ?>
                      <div class="date-chip" style="margin-top:.35rem;"><i class="fas fa-flag-checkered"></i> <?= h(fmtDate($e['end_date'])) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="row-actions">
                      <a class="btn-primary" href="edit_event.php?id=<?= (int)$e['id'] ?>">
                        <i class="fas fa-pen-to-square"></i> Edit
                      </a>
                      <a class="btn-yellow btn-danger-soft"
                         href="hapus_event.php?id=<?= (int)$e['id'] ?>"
                         onclick="return confirm('Yakin ingin hapus event ini?');">
                        <i class="fas fa-trash"></i> Hapus
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5" class="muted">Belum ada event.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Script global dropdown/hover dkk -->
  <script src="dashboard.js" defer></script>
  <script>
    // Filter cepat (judul / lokasi / konten)
    const filterInput = document.getElementById('filterInput');
    const table = document.getElementById('eventTable');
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
