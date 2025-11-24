<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

require_once __DIR__ . '/../includes/db.php';
$videos = $conn->query("SELECT id, youtube_id, title, uploaded_at FROM videos ORDER BY uploaded_at DESC");
function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Daftar Video YouTube</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

  <!-- Theme utama (selaras dashboard_softskill) -->
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


  <style>
    /* Tambahan mini biar tabel dan filter makin rapih (tetep nyatu sama dashboard.css) */
    .table-wrap { overflow:auto; border-radius:16px; border:1px solid rgba(226,232,240,.9); background:#fff; }
    table.pretty { width:100%; border-collapse:separate; border-spacing:0; }
    table.pretty thead th{
      text-align:left; font-weight:800; font-size:.9rem; color:#475569;
      background: linear-gradient(135deg, rgba(102,126,234,.10), rgba(118,75,162,.08));
      padding:.9rem 1rem; position:sticky; top:0;
    }
    table.pretty tbody td{ padding:.8rem 1rem; border-top:1px solid rgba(226,232,240,.8); color:#0f172a; vertical-align: middle; }
    table.pretty tbody tr:hover{ background: rgba(102,126,234,.04); }
    .video-iframe{ width:260px; height:146px; border:0; border-radius:12px; box-shadow:0 4px 14px rgba(0,0,0,.08); }
    .toolbar{ display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin-bottom:1rem; }
    .input-soft {
      width:280px; max-width:100%;
      padding:.7rem .9rem; border-radius:12px; border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03); transition:border-color .2s ease, box-shadow .2s ease;
    }
    .input-soft:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
    .row-actions{ display:flex; gap:.45rem; flex-wrap:wrap; }
    .badge-soft{ background:#e2e8f0; color:#334155; padding:.3rem .55rem; border-radius:8px; font-weight:700; font-size:.8rem; }
    @media (max-width: 900px){
      .video-iframe{ width:220px; height:124px; }
    }
    @media (max-width: 600px){
      .video-iframe{ width:180px; height:102px; }
    }
  </style>
</head>
<body>
  <!-- SIDEBAR (pakai snippet yang sama seperti yang kamu minta) -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-play-circle"></i> Daftar Video YouTube</h1>
      <a href="tambah_video.php" class="btn-primary"><i class="fas fa-plus"></i> Tambah Video</a>
    </div>

    <div class="panel fade-in">
      <h3><i class="fas fa-list"></i> Semua Video</h3>

      <div class="toolbar">
        <input id="filterInput" class="input-soft" type="text" placeholder="Cari judul / ID YouTube…">
        <span class="badge-soft">Total: 
          <?php
            $count = 0; if ($videos) { $videos->data_seek(0); while($videos->fetch_assoc()) $count++; $videos->data_seek(0); }
            echo (int)$count;
          ?>
        </span>
      </div>

      <div class="table-wrap">
        <table class="pretty" id="videoTable">
          <thead>
            <tr>
              <th style="width:110px">Video ID</th>
              <th>Judul</th>
              <th style="width:160px">Tanggal Upload</th>
              <th style="width:280px">Preview</th>
              <th style="width:260px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($videos && $videos->num_rows): ?>
              <?php $videos->data_seek(0); while($v = $videos->fetch_assoc()): ?>
                <tr>
                  <td><code><?= h($v['youtube_id']) ?></code></td>
                  <td><?= $v['title'] ? h($v['title']) : '<span class="muted">Tanpa judul</span>' ?></td>
                  <td><?= h($v['uploaded_at']) ?></td>
                  <td>
                    <iframe
                      class="video-iframe"
                      src="https://www.youtube.com/embed/<?= h($v['youtube_id']) ?>"
                      title="Preview video"
                      allowfullscreen
                      loading="lazy"></iframe>
                  </td>
                  <td>
                    <div class="row-actions">
                      <a class="btn-yellow" href="https://youtu.be/<?= h($v['youtube_id']) ?>" target="_blank">
                        <i class="fas fa-external-link-alt"></i> Buka YouTube
                      </a>
                      <a class="btn-primary" href="edit_video.php?id=<?= (int)$v['id'] ?>">
                        <i class="fas fa-pen-to-square"></i> Edit
                      </a>
                      <a class="btn-yellow" style="background:linear-gradient(135deg,#ef4444,#dc2626)"
                         href="hapus_video.php?id=<?= (int)$v['id'] ?>"
                         onclick="return confirm('Yakin mau hapus video ini?');">
                        <i class="fas fa-trash"></i> Hapus
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5" class="muted">Belum ada video.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Script global dropdown/hover dkk -->
  <script src="dashboard.js" defer></script>
  <script>
    // Filter sederhana by judul/ID
    const filterInput = document.getElementById('filterInput');
    const table = document.getElementById('videoTable');
    if (filterInput && table) {
      filterInput.addEventListener('input', () => {
        const q = filterInput.value.toLowerCase().trim();
        table.querySelectorAll('tbody tr').forEach(tr => {
          const tds = tr.querySelectorAll('td');
          const hay = (tds[0]?.innerText + ' ' + tds[1]?.innerText).toLowerCase();
          tr.style.display = hay.includes(q) ? '' : 'none';
        });
      });
    }
  </script>
</body>
</html>
