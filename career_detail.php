<?php
// career_detail.php — UB-style detail page
require_once __DIR__ . '/includes/db.php';

function e($v){return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');}
function dmy($s){return $s ? date('j F Y', strtotime($s)) : null;}
function url_basename($p){return basename((string)$p);} 
function safe_html($html){
  $allowed = '<p><ul><ol><li><br><strong><em><b><i><a><h3><h4>'; 
  $html = preg_replace('/<a(?![^>]*rel=)/i','<a rel="noopener"',$html);
  $html = preg_replace('/<a(?![^>]*target=)/i','<a target="_blank"',$html);
  return strip_tags((string)$html, $allowed);
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); echo 'Permintaan tidak valid.'; exit; }

$stmt = $conn->prepare('SELECT * FROM careers WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$job = $res->fetch_assoc();
$stmt->close();
if (!$job) { http_response_code(404); echo 'Lowongan tidak ditemukan.'; exit; }

$title       = $job['title']            ?? 'Tanpa Judul';
$company     = $job['company']          ?? null;
$location    = $job['location']         ?? null;
$employment  = $job['employment_type']  ?? null;
$deadline    = $job['deadline']         ?? null;            // akan ditampilkan sebagai Max Application Date
$created_at  = $job['created_at']       ?? null;
$updated_at  = $job['updated_at']       ?? null;
$apply_url   = $job['apply_url']        ?? null;
$apply_email = $job['apply_email']      ?? null;
$website     = $job['website']          ?? null;

$logo_raw    = $job['logo'] ?? ($job['image'] ?? null);
$logo_path   = $logo_raw ? ('uploads/' . url_basename($logo_raw)) : 'default-logo.png';

$description      = $job['description']      ?? '';
$requirements     = $job['requirements']     ?? '';
$responsibilities = $job['responsibilities'] ?? '';
$benefits         = $job['benefits']         ?? '';
$about_company    = $job['about_company']    ?? '';
$attachment       = $job['attachment']       ?? ($job['file'] ?? ''); // opsional

// Share URL
$shareUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> — Career Center IIB Darmajaya</title>
  <link rel="stylesheet" href="careers.css">
  <style>
    /* UB-like layout: hero + meta-grid + content */
    .hero {max-width:1100px;margin:24px auto 0;padding:0 20px}
    .hero h1{font-size:32px;margin:0 0 6px}
    .hero .date{color:#666}
    .meta-grid{max-width:1100px;margin:16px auto;padding:0 20px;display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
    .meta-card{background:#fff;border:1px solid #e6e6e6;border-radius:12px;padding:16px;box-shadow:0 6px 16px rgba(0,0,0,.04)}
    .meta-card .label{font-size:12px;color:#666;margin-bottom:6px}
    .meta-card .value{font-weight:600}
    .apply-here .btn{display:inline-block;background:#193cb8;color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:700}

    .wrap{max-width:1100px;margin:20px auto 60px;padding:0 20px;display:grid;grid-template-columns:2fr 1fr;gap:22px}
    .content-card{background:#fff;border:1px solid #e6e6e6;border-radius:14px;padding:22px;box-shadow:0 10px 25px rgba(0,0,0,.06)}
    .content-card h3{margin-top:0}
    .company-card{position:sticky;top:20px;background:#fff;border:1px solid #e6e6e6;border-radius:14px;padding:20px;box-shadow:0 8px 20px rgba(0,0,0,.05)}
    .company-card img{width:100%;max-width:220px;height:120px;object-fit:contain;background:#fff;border:1px solid #eee;border-radius:10px;padding:8px;margin-bottom:12px}
    .kv{display:grid;grid-template-columns:110px 1fr;gap:6px;font-size:14px;margin:8px 0}
    .kv .k{color:#666}

    .share{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
    .share a{font-size:13px;border:1px solid #e6e6e6;border-radius:999px;padding:6px 10px;text-decoration:none;color:#111;background:#fafafa}

    @media(max-width:900px){.wrap{grid-template-columns:1fr}.meta-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <nav class="topbar">
    <div>
      <h2>💼 Career Detail</h2>
      <p class="subheading">Versi clean ala BCC UB.</p>
    </div>
    <div class="topbar-right">
      <a class="logout-btn" href="careers.php">← Kembali ke Semua Career</a>
    </div>
  </nav>

  <header class="hero">
    <h1><?= e($title) ?></h1>
    <div class="date"><?= e(dmy($created_at) ?: 'Tanggal tidak diketahui') ?></div>
  </header>

  <section class="meta-grid">
    <div class="meta-card">
      <div class="label">Max Application Date</div>
      <div class="value"><?= $deadline ? e(dmy($deadline)) : 'No Information' ?></div>
    </div>
    <div class="meta-card apply-here">
      <div class="label">Apply Here</div>
      <div class="value">
        <?php if ($apply_url): ?>
          <a class="btn" href="<?= e($apply_url) ?>" target="_blank" rel="noopener">Apply</a>
        <?php elseif ($apply_email): ?>
          <a class="btn" href="mailto:<?= e($apply_email) ?>">Email HR</a>
        <?php else: ?>
          <span class="muted">Belum ada tautan/email apply.</span>
        <?php endif; ?>
      </div>
    </div>
    <div class="meta-card">
      <div class="label">Kontak</div>
      <div class="value">
        <?php if ($apply_email): ?>
          <a href="mailto:<?= e($apply_email) ?>"><?= e($apply_email) ?></a>
        <?php elseif ($website): ?>
          <a href="<?= e($website) ?>" target="_blank" rel="noopener"><?= e($website) ?></a>
        <?php else: ?>
          <span class="muted">Tidak tersedia</span>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <main class="wrap">
    <article class="content-card">
      <?php if ($description): ?>
        <div class="prose"><?= safe_html($description) ?></div>
      <?php else: ?>
        <p class="muted">Belum ada deskripsi.</p>
      <?php endif; ?>

      <?php if ($requirements || $responsibilities || $benefits): ?>
        <hr>
        <?php if ($requirements): ?>
          <h3>Kualifikasi</h3>
          <div class="prose"><?= safe_html($requirements) ?></div>
        <?php endif; ?>
        <?php if ($responsibilities): ?>
          <h3>Tanggung Jawab</h3>
          <div class="prose"><?= safe_html($responsibilities) ?></div>
        <?php endif; ?>
        <?php if ($benefits): ?>
          <h3>Benefit</h3>
          <div class="prose"><?= safe_html($benefits) ?></div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($attachment): ?>
        <hr>
        <h3>Lampiran</h3>
        <?php $att = 'uploads/' . url_basename($attachment); ?>
        <p><a href="<?= e($att) ?>" target="_blank" rel="noopener">Unduh lampiran</a></p>
      <?php endif; ?>

      <div class="share">
        <a href="https://www.facebook.com/sharer/sharer.php?u=<?= e(urlencode($shareUrl)) ?>" target="_blank" rel="noopener">Bagikan Facebook</a>
        <a href="https://twitter.com/intent/tweet?url=<?= e(urlencode($shareUrl)) ?>&text=<?= e(urlencode($title)) ?>" target="_blank" rel="noopener">Bagikan X</a>
        <a href="https://api.whatsapp.com/send?text=<?= e(urlencode($title . ' ' . $shareUrl)) ?>" target="_blank" rel="noopener">Bagikan WhatsApp</a>
        <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= e(urlencode($shareUrl)) ?>" target="_blank" rel="noopener">Bagikan LinkedIn</a>
      </div>
    </article>

    <aside class="company-card">
      <img src="<?= e($logo_path) ?>" alt="Logo Perusahaan">
      <div class="kv"><div class="k">Perusahaan</div><div><?= e($company ?: '—') ?></div></div>
      <div class="kv"><div class="k">Lokasi</div><div><?= e($location ?: '—') ?></div></div>
      <div class="kv"><div class="k">Tipe</div><div><?= e($employment ?: '—') ?></div></div>
      <?php if ($website): ?><div class="kv"><div class="k">Website</div><div><a href="<?= e($website) ?>" target="_blank" rel="noopener"><?= e($website) ?></a></div></div><?php endif; ?>
      <?php if ($about_company): ?>
        <hr>
        <h4>Tentang <?= e($company ?: 'Perusahaan') ?></h4>
        <div class="prose"><?= safe_html($about_company) ?></div>
      <?php endif; ?>
    </aside>
  </main>
</body>
</html>