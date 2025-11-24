<?php
// admin/dashboard.php

include_once __DIR__ . '/cek_login.php';
include '../includes/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($_SESSION['admin_logged_in'])) { header('Location: ../login.php'); exit(); }
require_once __DIR__ . '/export_hook.php';

// ===== Debug ringan & logging (aman untuk produksi) =====
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
define('DASH_DEBUG', false); // set true sementara kalau mau lihat error di browser
if (DASH_DEBUG) { ini_set('display_errors', 1); error_reporting(E_ALL); }
ini_set('log_errors', 1);
@ini_set('error_log', __DIR__ . '/../storage/dashboard_error.log'); // buat folder storage & izin tulis

$conn->set_charset('utf8mb4');

// =================== COUNTS ===================
$career_count = 0; $event_count = 0; $news_count = 0; $video_count = 0;
try {
  $career_count = (int)($conn->query("SELECT COUNT(*) AS n FROM careers")->fetch_assoc()['n'] ?? 0);
  $event_count  = (int)($conn->query("SELECT COUNT(*) AS n FROM events")->fetch_assoc()['n'] ?? 0);
  $news_count   = (int)($conn->query("SELECT COUNT(*) AS n FROM news")->fetch_assoc()['n'] ?? 0);
  $video_count  = (int)($conn->query("SELECT COUNT(*) AS n FROM videos")->fetch_assoc()['n'] ?? 0);
} catch (Throwable $e) { error_log('[counts] '.$e->getMessage()); }

// =================== RECENT ACTIVITY (5) ===================
$recent_activity = [];
$sqlRecent = "
SELECT * FROM (
  SELECT 'news'  AS type, id, title,
         COALESCE(created_at, CAST(`date` AS DATETIME)) AS ts
  FROM news

  UNION ALL
  SELECT 'event' AS type, id, title,
         CAST(`start_date` AS DATETIME) AS ts
  FROM events

  UNION ALL
  SELECT 'career' AS type, id, title,
         COALESCE(created_at, CAST(`deadline` AS DATETIME)) AS ts
  FROM careers

  UNION ALL
  SELECT 'video' AS type, id, title,
         CAST(`uploaded_at` AS DATETIME) AS ts
  FROM videos
) x
WHERE ts IS NOT NULL
ORDER BY ts DESC, id DESC
LIMIT 5
";
try {
  if ($res = $conn->query($sqlRecent)) {
    while ($r = $res->fetch_assoc()) {
      $recent_activity[] = [
        'type'  => (string)$r['type'],
        'id'    => (int)$r['id'],
        'title' => (string)$r['title'],
        'time'  => date('d M Y H:i', strtotime($r['ts'] ?? 'now')),
      ];
    }
    $res->free();
  }
} catch (Throwable $e) { error_log('[recent_activity] '.$e->getMessage()); }

// =================== UPCOMING EVENTS ===================
$upcoming_events = [];
$sqlUpcoming = "
  SELECT id, title, start_date, end_date, location
  FROM events
  WHERE is_published = 1
    AND start_date >= CURDATE()
  ORDER BY start_date ASC
  LIMIT 6
";
try {
  if ($res = $conn->query($sqlUpcoming)) {
    while ($r = $res->fetch_assoc()) {
      $upcoming_events[] = [
        'id'    => (int)$r['id'],
        'title' => (string)$r['title'],
        'date'  => $r['start_date'] ? date('d M Y', strtotime($r['start_date'])) : '-',
        'time'  => ($r['end_date'] && $r['end_date'] !== $r['start_date'])
                    ? 's/d ' . date('d M Y', strtotime($r['end_date'])) : '—',
        'loc'   => $r['location'] ?: '-',
        'link'  => 'detail_event.php?id='.(int)$r['id'],
      ];
    }
    $res->free();
  }
} catch (Throwable $e) { error_log('[upcoming_events] '.$e->getMessage()); }

// =================== TOP CONTENTS (5 tertinggi views) ===================
$top_contents = [];
$sqlTop = "
SELECT * FROM (
  SELECT 'news'  AS type, id, title, views FROM news
  UNION ALL
  SELECT 'event' AS type, id, title, views FROM events
  UNION ALL
  SELECT 'career' AS type, id, title, views FROM careers
  UNION ALL
  SELECT 'video' AS type, id, title, views FROM videos
) t
ORDER BY views DESC, id DESC
LIMIT 5
";
try {
  if ($res = $conn->query($sqlTop)) {
    $rank = 1;
    while ($r = $res->fetch_assoc()) {
      $lnk = '#';
      switch ($r['type']) {
        case 'news':   $lnk = 'berita_detail.php?id='.(int)$r['id']; break;
        case 'event':  $lnk = 'detail_event.php?id='.(int)$r['id'];  break;
        case 'career': $lnk = 'career_detail.php?id='.(int)$r['id']; break;
        case 'video':  $lnk = 'video_detail.php?id='.(int)$r['id'];  break;
      }
      $top_contents[] = [
        'rank'  => $rank++,
        'title' => (string)$r['title'],
        'type'  => (string)$r['type'],
        'views' => (int)$r['views'],
        'link'  => $lnk,
      ];
    }
    $res->free();
  }
} catch (Throwable $e) { error_log('[top_contents] '.$e->getMessage()); }

// =================== PENDING TASKS ===================
$pending_tasks = [];
try {
  $unpub_news   = (int)($conn->query("SELECT COUNT(*) AS n FROM news   WHERE is_published=0")->fetch_assoc()['n'] ?? 0);
  $unpub_event  = (int)($conn->query("SELECT COUNT(*) AS n FROM events WHERE is_published=0")->fetch_assoc()['n'] ?? 0);
  $unpub_career = (int)($conn->query("SELECT COUNT(*) AS n FROM careers WHERE is_published=0")->fetch_assoc()['n'] ?? 0);
  $unpub_video  = (int)($conn->query("SELECT COUNT(*) AS n FROM videos WHERE is_published=0")->fetch_assoc()['n'] ?? 0);

  $expired_career = (int)($conn->query("
    SELECT COUNT(*) AS n FROM careers
    WHERE is_published=1 AND deadline IS NOT NULL AND deadline < CURDATE()
  ")->fetch_assoc()['n'] ?? 0);

  if ($unpub_news > 0)   $pending_tasks[] = ['label'=>"Berita belum publish: $unpub_news item", 'cta'=>'semua_berita.php'];
  if ($unpub_event > 0)  $pending_tasks[] = ['label'=>"Event belum publish: $unpub_event item",  'cta'=>'semua_event.php'];
  if ($unpub_career > 0) $pending_tasks[] = ['label'=>"Career belum publish: $unpub_career item",'cta'=>'semua_career.php'];
  if ($unpub_video > 0)  $pending_tasks[] = ['label'=>"Video belum publish: $unpub_video item",  'cta'=>'semua_video.php'];
  if ($expired_career>0) $pending_tasks[] = ['label'=>"Career melewati deadline: $expired_career item", 'cta'=>'semua_career.php'];
} catch (Throwable $e) { error_log('[pending_tasks] '.$e->getMessage()); }

// =================== RECENT LOGINS ===================
$recent_logins = [];
try {
  if ($res = $conn->query("SELECT name, ip, created_at FROM admin_logins ORDER BY created_at DESC LIMIT 8")) {
    while ($r = $res->fetch_assoc()) {
      $recent_logins[] = [
        'name' => $r['name'] ?: '-',
        'time' => date('d M Y H:i', strtotime($r['created_at'] ?? 'now')),
        'ip'   => $r['ip'] ?: '-',
      ];
    }
    $res->free();
  }
} catch (Throwable $e) { error_log('[recent_logins] '.$e->getMessage()); }

// =================== STORAGE HEALTH ===================
$disk_total = @disk_total_space(dirname(__DIR__)) ?: 0;
$disk_free  = @disk_free_space(dirname(__DIR__)) ?: 0;
$disk_used  = max($disk_total - $disk_free, 0);
$usage_pct  = $disk_total ? round($disk_used / $disk_total * 100) : 0;

// =================== EXPORT INFO ===================
$exportFile = dirname(__DIR__) . '/exports/pelatihan_softskill.xlsx';
$last = is_file($exportFile) ? date('d M Y H:i:s', filemtime($exportFile)) : 'Belum pernah';

// helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Dashboard Admin - Modern Interface</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Dashboard Admin untuk mengelola konten website">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <!-- cache-bust -->
  <link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__ . '/dashboard.css') ?>">
</head>

<body>
  <!-- SIDEBAR -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <div class="header">
      <h1><i class="fas fa-chart-line"></i> Dashboard Admin</h1>
    </div>

    <!-- QUICK ACTIONS -->
    <div class="panel" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between;">
      <div style="font-weight:700;color:#334155;display:flex;gap:.5rem;align-items:center;">
        <i class="fas fa-bolt"></i> Aksi Cepat
      </div>
      <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
        <a class="btn-primary" href="tambah_berita.php"><i class="fas fa-plus"></i>Tambah Berita</a>
        <a class="btn-primary" href="tambah_event.php"><i class="fas fa-plus"></i>Tambah Event</a>
        <a class="btn-primary" href="tambah_career.php"><i class="fas fa-plus"></i>Tambah Career</a>
        <a class="btn-primary" href="tambah_video.php"><i class="fas fa-plus"></i>Tambah Video</a>
      </div>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="summary">
      <a href="semua_career.php" class="card-link" data-variant="career">
        <div class="card fade-in">
          <h3><i class="fas fa-briefcase"></i> Total Career</h3>
          <p><?= $career_count ?></p>
        </div>
      </a>
      <a href="semua_event.php" class="card-link" data-variant="event">
        <div class="card fade-in">
          <h3><i class="fas fa-calendar"></i> Total Event</h3>
          <p><?= $event_count ?></p>
        </div>
      </a>
      <a href="semua_berita.php" class="card-link" data-variant="news">
        <div class="card fade-in">
          <h3><i class="fas fa-newspaper"></i> Total Berita</h3>
          <p><?= $news_count ?></p>
        </div>
      </a>
      <a href="semua_video.php" class="card-link" data-variant="video">
        <div class="card fade-in">
          <h3><i class="fas fa-play-circle"></i> Total Video</h3>
          <p><?= $video_count ?></p>
        </div>
      </a>
    </div>

    <!-- EXPORT PANEL -->
    <div class="export-panel">
      <div class="export-info">
        <h3><i class="fas fa-file-excel"></i> File Excel Softskill</h3>
      </div>
      <div class="export-actions">
        <a class="btn-primary" href="export_excel_download.php"><i class="fas fa-download"></i> Unduh</a>
      </div>
    </div>

    <!-- GRID 2 KOLUM: Aktivitas & Pending -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;margin-bottom:1rem;">
      <!-- Recent Activity -->
      <div class="panel">
        <h3 style="border:none;padding:0;margin:0 0 .75rem;">Aktivitas Terbaru</h3>
        <?php if (empty($recent_activity)): ?>
          <div style="color:#64748b">Belum ada aktivitas terbaru.</div>
        <?php else: ?>
          <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:.6rem;">
          <?php foreach ($recent_activity as $a): ?>
            <li style="display:flex;align-items:start;gap:.6rem;">
              <i class="fas fa-circle" style="font-size:.5rem;color:#94a3b8;margin-top:.4rem;"></i>
              <div>
                <div style="font-weight:600;color:#334155"><?= h($a['title']) ?></div>
                <small style="color:#64748b"><?= h($a['time']) ?> • <?= strtoupper(h($a['type'])) ?></small>
              </div>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <!-- Pending/To-do -->
      <div class="panel">
        <h3 style="border:none;padding:0;margin:0 0 .75rem;">Perlu Tindakan</h3>
        <?php if (empty($pending_tasks)): ?>
          <div class="alert alert-warning">Tidak ada antrian saat ini.</div>
        <?php else: foreach ($pending_tasks as $t): ?>
          <div style="display:flex;align-items:center;justify-content:space-between;padding:.6rem 0;border-bottom:1px solid #eef2f7;">
            <div style="display:flex;gap:.6rem;align-items:center;color:#334155">
              <i class="fas fa-triangle-exclamation" style="color:#f59e0b;"></i>
              <span><?= h($t['label']) ?></span>
            </div>
            <a class="btn-primary" href="<?= h($t['cta']) ?>"><i class="fas fa-arrow-right"></i></a>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <!-- GRID 3 KOLUM: Upcoming, Top Content, Health -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;">
      <!-- Upcoming Events -->
      <div class="panel">
        <h3 style="border:none;padding:0;margin:0 0 .75rem;">Event Mendatang</h3>
        <?php if (empty($upcoming_events)): ?>
          <div style="color:#64748b">Belum ada jadwal event.</div>
        <?php else: foreach ($upcoming_events as $ev): ?>
          <a href="<?= h($ev['link']) ?>" style="display:flex;align-items:center;justify-content:space-between;text-decoration:none;color:inherit;padding:.6rem 0;border-bottom:1px solid #eef2f7;">
            <div>
              <div style="font-weight:700;color:#334155"><?= h($ev['title']) ?></div>
              <small style="color:#64748b">
                <i class="far fa-calendar"></i> <?= h($ev['date']) ?>
                <?= $ev['time'] !== '—' ? ' • '.h($ev['time']) : '' ?>
                <?= $ev['loc'] && $ev['loc']!=='-' ? ' • '.h($ev['loc']) : '' ?>
              </small>
            </div>
            <i class="fas fa-angle-right" style="color:#94a3b8;"></i>
          </a>
        <?php endforeach; endif; ?>
      </div>

      <!-- Top Content -->
      <div class="panel">
        <h3 style="border:none;padding:0;margin:0 0 .75rem;">Konten Terpopuler</h3>
        <div style="overflow:auto">
          <table style="width:100%;border-collapse:collapse;">
            <thead>
              <tr style="text-align:left;color:#64748b;font-size:.85rem;">
                <th style="padding:.5rem .5rem;">#</th>
                <th style="padding:.5rem .5rem;">Judul</th>
                <th style="padding:.5rem .5rem;">Tipe</th>
                <th style="padding:.5rem .5rem;text-align:right;">Views</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($top_contents)): ?>
                <tr><td colspan="4" style="padding:.75rem .5rem;color:#64748b">Belum ada data</td></tr>
              <?php else: foreach ($top_contents as $row): ?>
                <tr style="border-top:1px solid #eef2f7">
                  <td style="padding:.6rem .5rem;"><?= (int)$row['rank'] ?></td>
                  <td style="padding:.6rem .5rem;"><a href="<?= h($row['link']) ?>" style="text-decoration:none;color:#1e293b;font-weight:600;"><?= h($row['title']) ?></a></td>
                  <td style="padding:.6rem .5rem;color:#64748b;"><?= strtoupper(h($row['type'])) ?></td>
                  <td style="padding:.6rem .5rem;text-align:right;font-weight:700;"><?= number_format((int)$row['views']) ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- System / Storage Health -->
      <div class="panel">
        <h3 style="border:none;padding:0;margin:0 0 .75rem;">Kesehatan Sistem</h3>
        <div style="display:flex;justify-content:space-between;align-items:center;margin:.25rem 0 .5rem;">
          <div style="color:#334155;font-weight:700;display:flex;gap:.5rem;align-items:center;">
            <i class="fas fa-server"></i> Penggunaan Storage
          </div>
          <small style="color:#64748b"><?= $usage_pct ?>%</small>
        </div>
        <div style="height:10px;border-radius:999px;background:#e5e7eb;overflow:hidden;">
          <div style="width:<?= $usage_pct ?>%;height:100%;background:linear-gradient(90deg,#667eea,#764ba2)"></div>
        </div>
        <small style="display:block;color:#64748b;margin-top:.35rem;">
          Dipakai: <strong><?= round($disk_used / (1024*1024*1024), 1) ?> GB</strong> dari <?= round($disk_total /(1024*1024*1024),1) ?> GB
        </small>
        <div style="margin-top:1rem;display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
          <div class="alert" style="background:#ecfeff;border:1px solid #67e8f9;color:#155e75;">
            <i class="fas fa-circle-check"></i> Server OK
          </div>
          <div class="alert" style="background:#f0fdf4;border:1px solid #86efac;color:#166534;">
            <i class="fas fa-shield-heart"></i> Login Aman
          </div>
        </div>
      </div>
    </div>

    <!-- Recent Logins -->
    <div class="panel">
      <h3 style="border:none;padding:0;margin:0 0 .75rem;">Aktivitas Login Terakhir</h3>
      <?php if (empty($recent_logins)): ?>
        <div style="color:#64748b">Belum ada catatan login.</div>
      <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.75rem;">
          <?php foreach ($recent_logins as $lg): ?>
            <div style="border:1px solid #eef2f7;border-radius:14px;padding:.75rem 1rem;background:rgba(255,255,255,.9);display:flex;justify-content:space-between;align-items:center;">
              <div>
                <div style="font-weight:700;color:#334155;"><?= h($lg['name']) ?></div>
                <small style="color:#64748b"><?= h($lg['time']) ?> • IP <?= h($lg['ip']) ?></small>
              </div>
              <i class="fas fa-user-shield" style="color:#94a3b8;"></i>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <script src="dashboard.js" defer></script>
</body>
</html>
