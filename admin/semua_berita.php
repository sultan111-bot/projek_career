<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../login.php"); exit(); }

require_once __DIR__ . '/../includes/db.php';

function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function fmtDate($s){
  if (!$s) return '-';
  try { $d = new DateTime($s); return $d->format('d M Y'); } catch(Exception $e){ return h($s); }
}

// Query langsung seperti di semua_event.php
$news = $conn->query("SELECT id, title, date, image FROM news ORDER BY date DESC");
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Daftar Berita</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">

  <style>
    .news-toolbar{ 
      display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; margin-bottom:1.5rem; 
    }
    
    .input-soft {
      width:320px; max-width:100%;
      padding:.7rem .9rem; border-radius:12px; border:1px solid rgba(226,232,240,.9); 
      background:#fff; color:#0f172a;
      box-shadow:0 2px 10px rgba(0,0,0,.03); 
      transition:border-color .2s ease, box-shadow .2s ease;
    }
    
    .input-soft:focus{ 
      outline:none; border-color:#667eea; 
      box-shadow:0 0 0 4px rgba(102,126,234,.18); 
    }

    .news-grid{
      display: grid;
      gap: 1.5rem;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      margin-top: 1.5rem;
    }
    
    .news-card{
      background: #fff; 
      border: 1px solid rgba(226,232,240,.9); 
      border-radius: 16px; 
      overflow: hidden;
      box-shadow: 0 8px 24px rgba(0,0,0,.06); 
      transition: transform .2s ease, box-shadow .2s ease;
      display: flex;
      flex-direction: column;
    }
    
    .news-card:hover{ 
      transform: translateY(-4px); 
      box-shadow: 0 18px 42px rgba(0,0,0,.10); 
    }
    
    .news-thumb{ 
      width: 100%; 
      aspect-ratio: 16/9; 
      object-fit: cover; 
      background: #f1f5f9; 
      display: block;
    }

    .news-body{ 
      padding: 1.25rem; 
      display: flex;
      flex-direction: column; 
      gap: .75rem; 
    }
    
    .date-chip{ 
      display: inline-flex; 
      align-items: center; 
      gap: .4rem; 
      background: #f1f5f9; 
      color: #0f172a; 
      padding: .3rem .6rem; 
      border-radius: 999px; 
      font-size: .82rem; 
      font-weight: 600; 
      width: fit-content;
    }
    
    .news-title{ 
      font-size: 1.05rem; 
      font-weight: 700; 
      color: #0f172a; 
      line-height: 1.4; 
      min-height: 2.8em;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .news-actions{ 
      display: flex;
      gap: .5rem; 
      flex-wrap: wrap; 
      margin-top: auto;
      padding-top: .5rem;
    }
    
    .btn-danger-soft{ 
      background: linear-gradient(135deg,#ef4444,#dc2626) !important; 
    }

    .muted{ 
      color: #64748b; 
      font-size: 0.9rem; 
    }
    
    .empty-state {
      text-align: center;
      padding: 3rem 1rem;
      color: #94a3b8;
      grid-column: 1/-1;
    }
    
    .empty-state i {
      font-size: 3rem;
      margin-bottom: 1rem;
      opacity: 0.5;
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-newspaper"></i> Daftar Berita</h1>
      <a href="tambah_berita.php" class="btn-primary">
        <i class="fas fa-plus"></i> Tambah Berita Baru
      </a>
    </div>

    <div class="panel fade-in">
      <h3><i class="fas fa-list"></i> Semua Berita</h3>

      <div class="news-toolbar">
        <input id="filterInput" class="input-soft" type="text" placeholder="🔍 Cari judul berita...">
        <span class="muted">Total: <strong><?= $news ? $news->num_rows : 0 ?></strong> berita</span>
      </div>

      <div class="news-grid" id="newsGrid">
        <?php if ($news && $news->num_rows): ?>
          <?php while($row = $news->fetch_assoc()): ?>
            <div class="news-card" data-title="<?= h(mb_strtolower($row['title'] ?? '')) ?>">
              <?php if (!empty($row['image']) && file_exists(__DIR__ . '/../uploads/news/' . $row['image'])): ?>
                <img class="news-thumb" 
                     src="<?= h('../uploads/news/'.$row['image']) ?>" 
                     alt="<?= h($row['title']) ?>"
                     loading="lazy">
              <?php else: ?>
                <div class="news-thumb" style="display:grid;place-items:center;color:#94a3b8;">
                  <i class="fas fa-image fa-3x"></i>
                </div>
              <?php endif; ?>
              
              <div class="news-body">
                <span class="date-chip">
                  <i class="fas fa-calendar"></i> 
                  <?= fmtDate($row['date']) ?>
                </span>
                
                <div class="news-title" title="<?= h($row['title']) ?>">
                  <?= h($row['title']) ?>
                </div>

                <div class="news-actions">
                  <a class="btn-primary" href="edit_berita.php?id=<?= (int)$row['id'] ?>">
                    <i class="fas fa-pen-to-square"></i> Edit
                  </a>
                  <a class="btn-yellow btn-danger-soft"
                     href="hapus_berita.php?id=<?= (int)$row['id'] ?>"
                     onclick="return confirm('Yakin ingin menghapus berita ini?');">
                    <i class="fas fa-trash"></i> Hapus
                  </a>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p><strong>Belum ada berita</strong></p>
            <p class="muted">Klik tombol "Tambah Berita Baru" untuk membuat berita pertama</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <script src="dashboard.js" defer></script>
  
  <script>
    // Filter cepat
    const filterInput = document.getElementById('filterInput');
    const grid = document.getElementById('newsGrid');
    
    if (filterInput && grid) {
      filterInput.addEventListener('input', () => {
        const query = filterInput.value.toLowerCase().trim();
        const cards = grid.querySelectorAll('.news-card');
        let visibleCount = 0;

        cards.forEach(card => {
          const title = (card.getAttribute('data-title') || '').toLowerCase();
          const isVisible = title.includes(query);
          card.style.display = isVisible ? '' : 'none';
          if (isVisible) visibleCount++;
        });

        const emptyState = grid.querySelector('.empty-state');
        if (emptyState) {
          emptyState.style.display = visibleCount === 0 ? '' : 'none';
        }
      });
    }
  </script>
</body>
</html>