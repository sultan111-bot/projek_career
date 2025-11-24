<?php include 'includes/db.php'; ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Video IIB Darmajaya</title>
  <link rel="stylesheet" href="videos.css" />
</head>
<body>

  <!-- HERO / TOPBAR -->
  <nav class="topbar">
    <div>
      <h2>Video IIB Darmajaya</h2>
      <p class="subheading"></p>
    </div>
    <div class="topbar-right">
      <a href="index.php" class="logout-btn">← Kembali ke Beranda</a>
    </div>
  </nav>

  <!-- KONTEN -->
  <div class="container">
    <div class="video-grid">
      <?php
      $videos = $conn->query("SELECT * FROM videos ORDER BY uploaded_at DESC");
      while($v = $videos->fetch_assoc()) {
        $youtube_id = htmlspecialchars($v['youtube_id'], ENT_QUOTES, 'UTF-8');
        $thumbnail = "https://img.youtube.com/vi/{$youtube_id}/hqdefault.jpg";
        $title = htmlspecialchars($v['title'], ENT_QUOTES, 'UTF-8');
        $date = date("j F Y", strtotime($v['uploaded_at']));
        $youtube_url = "https://www.youtube.com/watch?v={$youtube_id}";
      ?>
        <div class="video-card" role="link" tabindex="0" data-href="<?= $youtube_url ?>">
          <a class="thumb-link" href="<?= $youtube_url ?>" target="_blank" rel="noopener noreferrer" aria-label="Tonton: <?= $title ?>">
            <div class="video-thumbnail-wrap">
              <img src="<?= $thumbnail ?>" alt="<?= $title ?>" class="video-thumbnail" loading="lazy" />
            </div>
          </a>

          <div class="video-card-content">
            <p class="video-date">📅 <?= $date ?></p>
            <div class="video-title"><?= $title ?></div>
            <a href="<?= $youtube_url ?>" target="_blank" rel="noopener noreferrer" class="video-link">Tonton di YouTube →</a>
          </div>
        </div>
      <?php } ?>
    </div>
  </div>

  <script>
    // Seluruh kartu klik-able + akses keyboard
    document.addEventListener('click', function(e){
      const card = e.target.closest('.video-card');
      if (card && !e.target.closest('a')) window.open(card.dataset.href, '_blank');
    });
    document.addEventListener('keydown', function(e){
      const el = document.activeElement;
      if (el && el.classList.contains('video-card') && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault(); window.open(el.dataset.href, '_blank');
      }
    });
  </script>
</body>
</html>