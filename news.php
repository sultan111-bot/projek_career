<?php
include 'includes/db.php';

$limit  = 6;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

/* Pakai SELECT * supaya kalau suatu saat ada kolom tambahan (mis. location) tidak error */
$stmt = $conn->prepare("SELECT * FROM news ORDER BY date DESC LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

/* Hitung total baris untuk navigasi */
$totRes = $conn->query("SELECT COUNT(*) AS total FROM news");
$total  = (int)($totRes->fetch_assoc()['total'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>News Update</title>
  <link rel="stylesheet" href="news.css" />
</head>
<body>

  <!-- HERO / TOPBAR -->
  <nav class="topbar">
    <div>
      <h2> News Update</h2>
      <p class="subheading"></p>
    </div>
    <div class="topbar-right">
      <a href="index.php" class="logout-btn">← Kembali ke Beranda</a>
    </div>
  </nav>

  <!-- KONTEN -->
  <div class="container">
    <div class="news-grid">
      <?php while ($row = $result->fetch_assoc()):
        $id     = (int)$row['id'];
        $href   = "news_detail.php?id=" . $id;

        $title  = htmlspecialchars($row['title'] ?? 'Berita', ENT_QUOTES, 'UTF-8');
        $date   = !empty($row['date']) ? date("j F Y, H:i", strtotime($row['date'])) . " WIB" : "-";
        $img    = !empty($row['image']) ? "uploads/news/" . htmlspecialchars($row['image'], ENT_QUOTES, 'UTF-8')
                                        : "images/news-placeholder.jpg";

        // Lokasi opsional: tampil 'Tidak diketahui' bila kolom tidak ada / kosong
        $loc    = (isset($row['location']) && trim((string)$row['location']) !== '')
                    ? htmlspecialchars($row['location'], ENT_QUOTES, 'UTF-8')
                    : 'Tidak diketahui';

        // Ringkasan aman (±120 char)
        $sum    = htmlspecialchars(mb_strimwidth(strip_tags($row['content'] ?? ''), 0, 120, '…', 'UTF-8'), ENT_QUOTES, 'UTF-8');
      ?>
        <div class="news-card" role="link" tabindex="0" data-href="<?= $href ?>">
          <a class="thumb-link" href="<?= $href ?>" aria-label="Buka: <?= $title ?>">
            <div class="thumb">
              <img src="<?= $img ?>" alt="<?= $title ?>" loading="lazy" />
            </div>
          </a>

          <div class="news-body">
            <p class="news-date"><?= $date ?></p>
            <a class="news-title" href="<?= $href ?>"><?= $title ?></a>

            <!-- Lokasi (opsional) -->
            <p class="news-location">📍 <?= $loc ?></p>

            <p class="news-summary"><?= $sum ?></p>
            <a href="<?= $href ?>" class="news-link">Lihat Detail →</a>
          </div>
        </div>
      <?php endwhile; ?>
    </div>

    <!-- Navigasi: Prev + Load More -->
    <div class="pager-wrap">
      <?php if ($page > 1): ?>
        <a class="btn-prev" href="news.php?page=<?= $page - 1 ?>">← Halaman Sebelumnya</a>
      <?php endif; ?>
      <?php if ($offset + $limit < $total): ?>
        <a href="news.php?page=<?= $page + 1 ?>" class="load-more">Load More</a>
      <?php endif; ?>
    </div>
  </div>

  <script>
    // Seluruh kartu klik-able + akses keyboard
    document.addEventListener('click', function(e){
      const card = e.target.closest('.news-card');
      if (card && !e.target.closest('a')) window.location.href = card.dataset.href;
    });
    document.addEventListener('keydown', function(e){
      const el = document.activeElement;
      if (el && el.classList.contains('news-card') && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault(); window.location.href = el.dataset.href;
      }
    });
  </script>
</body>
</html>
