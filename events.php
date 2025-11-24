<?php
include 'includes/db.php';

$limit  = 6;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

/* Ambil data event (pakai * agar fleksibel jika kolom bertambah) */
$stmt = $conn->prepare("SELECT * FROM events ORDER BY start_date DESC LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

/* Total untuk navigasi */
$totRes = $conn->query("SELECT COUNT(*) AS total FROM events");
$total  = (int)($totRes->fetch_assoc()['total'] ?? 0);

/* Helper status event */
function event_status($start, $end): array
{
  $now = time();
  $s   = $start ? strtotime($start) : null;
  $e   = $end   ? strtotime($end)   : null;

  if ($s && $e && $now >= $s && $now <= $e) return ['Ongoing', 'ongoing'];
  if ($s && $now < $s)                     return ['Upcoming', 'upcoming'];
  if ($e && $now > $e)                     return ['Ended', 'ended'];
  if ($s && !$e && $now >= $s)             return ['Ongoing', 'ongoing'];
  return ['Upcoming', 'upcoming'];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Events</title>
  <link rel="stylesheet" href="events.css" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">

</head>

<body>

  <!-- HERO / TOPBAR -->
  <nav class="topbar">
    <div>
      <h2>Event Calendar</h2>
      <p class="subheading"></p>
    </div>
    <div class="topbar-right">
      <a href="index.php" class="logout-btn">← Kembali ke Beranda</a>
    </div>
  </nav>

  <!-- KONTEN -->
  <section class="all-event-section">
    <div class="event-grid">
      <?php while ($row = $result->fetch_assoc()):
        $id     = (int)$row['id'];
        $href   = "event_detail.php?id=" . $id;

        $title  = htmlspecialchars($row['title'] ?? 'Event', ENT_QUOTES, 'UTF-8');
        $img    = !empty($row['image']) ? "uploads/" . htmlspecialchars($row['image'], ENT_QUOTES, 'UTF-8')
          : "images/event-placeholder.jpg";

        $start  = !empty($row['start_date']) ? date("j F Y", strtotime($row['start_date'])) : "-";
        $end    = !empty($row['end_date'])   ? date("j F Y", strtotime($row['end_date']))   : "";
        $range  = $start . ($end && $end !== $start ? " – " . $end : "");

        $loc    = (isset($row['location']) && trim((string)$row['location']) !== '')
          ? htmlspecialchars($row['location'], ENT_QUOTES, 'UTF-8')
          : 'Tidak diketahui';

        $sum    = htmlspecialchars(mb_strimwidth(strip_tags($row['content'] ?? ''), 0, 120, '…', 'UTF-8'), ENT_QUOTES, 'UTF-8');

        [$badgeText, $badgeClass] = event_status($row['start_date'] ?? null, $row['end_date'] ?? null);
      ?>
        <div class="event-card" role="link" tabindex="0" data-href="<?= $href ?>">
          <!-- badge status -->
          <div class="badge <?= $badgeClass ?>"><?= $badgeText ?></div>

          <a class="event-img-wrap" href="<?= $href ?>" aria-label="Buka: <?= $title ?>">
            <img src="<?= $img ?>" alt="<?= $title ?>" loading="lazy">
          </a>

          <div class="event-info">
            <p class="event-date"><?= $range ?></p>
            <h4 class="event-title"><a href="<?= $href ?>"><?= $title ?></a></h4>
            <p class="event-location"><?= $loc ?></p>
            <p class="event-summary"><?= $sum ?></p>
            <a class="read-more-btn" href="<?= $href ?>">Lihat Detail →</a>
          </div>
        </div>
      <?php endwhile; ?>
    </div>

    <!-- Pager -->
    <div class="pager-wrap">
      <?php if ($page > 1): ?>
        <a class="btn-prev" href="events.php?page=<?= $page - 1 ?>">← Halaman Sebelumnya</a>
      <?php endif; ?>
      <?php if ($offset + $limit < $total): ?>
        <a href="events.php?page=<?= $page + 1 ?>" class="load-more">Load More</a>
      <?php endif; ?>
    </div>
  </section>

  <script>
    // Kartu klik-able + akses keyboard
    document.addEventListener('click', function(e) {
      const card = e.target.closest('.event-card');
      if (card && !e.target.closest('a')) window.location.href = card.dataset.href;
    });
    document.addEventListener('keydown', function(e) {
      const el = document.activeElement;
      if (el && el.classList.contains('event-card') && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault();
        window.location.href = el.dataset.href;
      }
    });
  </script>
</body>

</html>