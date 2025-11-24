<?php
include 'includes/db.php';

if (!isset($_GET['id'])) { echo "Berita tidak ditemukan."; exit; }

$id   = intval($_GET['id']);
$stmt = $conn->prepare("SELECT id, title, date, image, content FROM news WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$news   = $result->fetch_assoc();
if (!$news) { echo "Berita tidak ditemukan."; exit; }

// Sanitasi & derivatif
$title    = htmlspecialchars($news['title'] ?? 'Berita', ENT_QUOTES, 'UTF-8');
$tanggal  = !empty($news['date']) ? date("j F Y", strtotime($news['date'])) : '-';
$image    = !empty($news['image']) ? 'uploads/news/' . htmlspecialchars($news['image'], ENT_QUOTES, 'UTF-8') : '';
$content  = nl2br(htmlspecialchars($news['content'] ?? '', ENT_QUOTES, 'UTF-8'));

// Estimasi waktu baca (~200 kata/menit)
$wordCount   = str_word_count(strip_tags($news['content'] ?? ''));
$readMinutes = max(1, (int)ceil($wordCount / 200));

// URL untuk share
$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$currentUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
$encodedUrl = urlencode($currentUrl);
$encodedTit = urlencode($news['title'] ?? 'Berita');

// Prev / Next berdasar tanggal
$prev = $next = null;
if (!empty($news['date'])) {
  $prevStmt = $conn->prepare("SELECT id, title FROM news WHERE date < ? ORDER BY date DESC LIMIT 1");
  $prevStmt->bind_param("s", $news['date']);
  $prevStmt->execute();
  $prev = $prevStmt->get_result()->fetch_assoc();

  $nextStmt = $conn->prepare("SELECT id, title FROM news WHERE date > ? ORDER BY date ASC LIMIT 1");
  $nextStmt->bind_param("s", $news['date']);
  $nextStmt->execute();
  $next = $nextStmt->get_result()->fetch_assoc();
}

// Berita lain (3 terbaru, exclude current)
$relRows = [];
$relStmt = $conn->prepare("SELECT id, title, image, date FROM news WHERE id <> ? ORDER BY date DESC LIMIT 3");
$relStmt->bind_param("i", $id);
$relStmt->execute();
$relRes = $relStmt->get_result();
while ($r = $relRes->fetch_assoc()) { $relRows[] = $r; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $title ?></title>
  <meta name="description" content="<?= htmlspecialchars(mb_strimwidth(strip_tags($news['content'] ?? ''), 0, 160, '…', 'UTF-8')) ?>">
  <meta property="og:title" content="<?= $title ?>">
  <meta property="og:description" content="<?= htmlspecialchars(mb_strimwidth(strip_tags($news['content'] ?? ''), 0, 160, '…', 'UTF-8')) ?>">
  <?php if ($image): ?><meta property="og:image" content="<?= $image ?>"><?php endif; ?>
  <meta property="og:type" content="article">
  <meta property="og:url" content="<?= htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8') ?>">

  <style>
    :root{
      /* PALLET CERAH: HANYA BIRU & KUNING (+ netral) */
      --blue-900:#08337c;
      --blue-700:#1363ff;
      --blue-600:#2f80ff;
      --yellow-600:#ffc400;
      --yellow-500:#ffd500;
      --yellow-400:#ffea00;
      --text:#101418;
      --muted:#f8fafc;
      --card:#ffffff;
    }
    *{box-sizing:border-box}
    html,body{margin:0;padding:0}
    body{
      font-family: system-ui,-apple-system,Segoe UI,Roboto,"Helvetica Neue",Arial,"Noto Sans",sans-serif;
      color:var(--text); background:#fff;
    }

    /* === PROGRESS BACA (biru → kuning) === */
    .read-progress{
      position:fixed; top:0; left:0; height:4px; width:0%;
      background: linear-gradient(90deg, var(--blue-700), var(--yellow-500));
      z-index:9999; transition:width .1s linear;
    }

    /* === HERO cerah biru–kuning === */
    .hero{
      background:
        radial-gradient(90rem 30rem at -10% -20%, rgba(255,212,0,.45), transparent 60%),
        radial-gradient(70rem 32rem at 120% 10%, rgba(255,234,0,.35), transparent 55%),
        linear-gradient(135deg, var(--blue-900) 0%, var(--blue-700) 50%, var(--blue-600) 100%);
      color:#fff;
      padding: 46px 20px 30px;
    }
    .hero .container{ max-width: 980px; margin:0 auto; }

    .breadcrumb{
      display:flex; gap:10px; flex-wrap:wrap; align-items:center;
      font-size:14px; color:rgba(255,255,255,.95); margin-bottom:12px;
    }
    .breadcrumb a{
      color:#fff; text-decoration:none; border-bottom:1px dotted rgba(255,255,255,.7);
    }
    .breadcrumb a:hover{ border-bottom-color:#fff; }
    .sep{ opacity:.8; }

    .article-title{
      font-size: clamp(28px, 5vw, 42px);
      line-height:1.12; margin:8px 0 10px; font-weight:900; letter-spacing:.2px;
      text-shadow: 0 1px 0 rgba(0,0,0,.18);
    }

    /* CHIP meta—kuning cerah */
    .chips{ display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:8px; }
    .chip{
      display:inline-flex; align-items:center; gap:8px;
      padding:8px 12px; border-radius:999px; font-size:13px; font-weight:800;
      color:#17213a;
      background: linear-gradient(90deg, var(--yellow-400), var(--yellow-600));
      border:1px solid #ffe867;
    }
    .chip .dot{ width:7px; height:7px; border-radius:50%; background: var(--blue-700); display:inline-block; }

    /* === WRAP & COVER === */
    .wrap{ max-width:980px; margin: 0 auto; padding: 24px 20px 64px; }
    .cover{
      margin-top:-28px;
      border-radius: 16px; overflow:hidden;
      background: #fff7cf; /* kuning lembut */
      box-shadow: 0 16px 36px rgba(0,0,0,.12);
      border: 2px solid rgba(255,213,0,.35);
    }
    .cover figure{ margin:0; aspect-ratio: 16/9; position:relative; }
    .cover img{ width:100%; height:100%; object-fit:cover; display:block; }
    .cover figcaption{
      position:absolute; right:10px; bottom:10px;
      background: rgba(0,0,0,.5); color:#fff; font-size:12px;
      padding:6px 10px; border-radius:10px;
    }

    /* === PROSE === */
    .prose{
      padding: 24px 4px 0;
      font-size: 17px; line-height:1.92; color:#20324f;
    }
    .prose p{ margin: 0 0 14px; }
    .prose p:first-of-type::first-letter{
      float:left; font-weight:900; font-size:50px; line-height:.9;
      color: var(--blue-700); padding-right:8px; padding-top:5px;
    }
    .prose a{
      color: var(--blue-700);
      text-decoration: underline; text-underline-offset: 3px;
      text-decoration-color: color-mix(in srgb, var(--blue-700) 60%, transparent);
    }
    .prose img{
      max-width:100%; height:auto; border-radius:12px;
      box-shadow: 0 10px 22px rgba(0,0,0,.08);
      border: 2px solid rgba(255,213,0,.35); /* aksen kuning */
    }

    /* === TOOLBAR: Back & Share === */
    .toolbar{
      margin-top: 26px; padding-top:16px; border-top:2px solid rgba(255,213,0,.45);
      display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;
    }
    .btn{
      display:inline-flex; align-items:center; gap:10px;
      padding:10px 14px; border-radius:12px; text-decoration:none; font-weight:800;
      transition: transform .2s ease, box-shadow .2s ease, background .2s ease, filter .2s ease;
    }
    .btn-back{
      background: linear-gradient(90deg, var(--yellow-400), var(--yellow-600));
      color:#111; box-shadow: 0 10px 22px rgba(255,212,0,.35);
      border:1px solid #ffe26b;
    }
    .btn-back:hover{ transform: translateY(-1px); filter: saturate(1.05); }
    .btn-back:active{ transform: translateY(0); }

    .share{ display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
    .share .label{ color:#405372; font-size:14px; font-weight:700; margin-right:2px; }

    /* Tombol share = BIRU; Copy Link = KUNING */
    .share .sbtn{
      background: linear-gradient(90deg, var(--blue-700), var(--blue-600));
      color:#fff; border: none;
      box-shadow: 0 8px 18px rgba(19,99,255,.35);
    }
    .share .sbtn:hover{ transform: translateY(-1px); filter: brightness(1.05); }
    #copyLinkBtn{
      background: linear-gradient(90deg, var(--yellow-400), var(--yellow-600));
      color:#121212; border: none;
      box-shadow: 0 8px 18px rgba(255,212,0,.35);
    }
    #copyLinkBtn.copy-ok{ outline: 2px solid #ffef7d; }

    /* === PAGER === */
    .pager{
      margin-top: 30px; display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap;
    }
    .pager a{
      flex:1 1 300px; display:block; padding:14px 16px; border-radius:14px;
      text-decoration:none; color:#0b1f52; background: #fff;
      border:2px solid rgba(19,99,255,.25);
      box-shadow:0 12px 24px rgba(0,0,0,.06);
      transition: transform .2s ease, box-shadow .2s ease, background .2s ease, border-color .2s ease;
    }
    .pager a:hover{
      transform: translateY(-2px);
      background: #f6fbff;
      border-color: rgba(19,99,255,.45);
    }
    .pager small{ display:block; color:#6c84c7; margin-bottom:6px; font-weight:900; letter-spacing:.2px; }
    .pager strong{ display:block; color:#1d3352; }

    /* === BERITA LAINNYA === */
    .more{ margin-top: 44px; }
    .more h3{
      margin:0 0 16px; font-size:24px; font-weight:900; color:var(--blue-900);
      display:inline-block; position:relative; padding-bottom:8px;
    }
    .more h3::after{
      content:""; position:absolute; left:0; right:0; bottom:0; height:6px;
      background: linear-gradient(90deg, var(--blue-700), var(--yellow-500));
      border-radius:4px;
    }
    .grid{
      display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
      gap:18px; margin-top: 14px;
    }
    .card{
      background:#fff; border:2px solid rgba(255,213,0,.35);
      border-radius:16px; overflow:hidden;
      box-shadow:0 12px 24px rgba(0,0,0,.07);
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
      text-decoration:none; color:inherit;
    }
    .card:hover{
      transform: translateY(-2px);
      box-shadow:0 16px 28px rgba(0,0,0,.09);
      border-color: rgba(255,213,0,.55);
    }
    .thumb{ aspect-ratio:16/9; overflow:hidden; }
    .thumb img{ width:100%; height:100%; object-fit:cover; display:block; transition:transform .3s ease; }
    .card:hover .thumb img{ transform: scale(1.04); }
    .card .body{ padding:12px 14px 16px; }
    .card .date{ font-size:13px; color: var(--blue-700); margin-bottom:6px; display:block; font-weight:800; }
    .card .ttl{
      font-size:15.5px; font-weight:800; color:#1f2f56; line-height:1.45;
      display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;
    }

    /* REDUCE MOTION */
    @media (prefers-reduced-motion: reduce){
      .read-progress, .btn, .card, .thumb img, .pager a, .share .sbtn, #copyLinkBtn {
        transition: none !important; transform:none !important; filter:none !important;
      }
    }

    /* PRINT */
    @media print{
      .read-progress,.hero,.toolbar,.pager,.more{ display:none !important; }
      .wrap{ padding:0; }
    }
  </style>
</head>
<body>

  <div class="read-progress" id="readProgress"></div>

  <!-- HERO -->
  <section class="hero">
    <div class="container">
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.php">Beranda</a><span class="sep">›</span>
        <a href="news.php">News</a><span class="sep">›</span>
        <span aria-current="page"><?= $title ?></span>
      </nav>

      <h1 class="article-title"><?= $title ?></h1>

      <div class="chips">
        <span class="chip"><span class="dot"></span><?= $tanggal ?></span>
        <span class="chip">±<?= $readMinutes ?> menit baca</span>
        <span class="chip"><?= $wordCount ?> kata</span>
      </div>
    </div>
  </section>

  <!-- CONTENT -->
  <main class="wrap">
    <?php if ($image): ?>
      <div class="cover" aria-label="Gambar sampul">
        <figure>
          <img src="<?= $image ?>" alt="Gambar: <?= $title ?>" loading="lazy">
          <figcaption>Foto ilustrasi</figcaption>
        </figure>
      </div>
    <?php endif; ?>

    <article class="prose">
      <?= $content ?>
    </article>

    <!-- Toolbar -->
    <div class="toolbar">
      <a class="btn btn-back" href="news.php" title="Kembali ke daftar berita">← Kembali ke daftar berita</a>
      <div class="share" aria-label="Bagikan artikel">
        <span class="label">Bagikan:</span>
        <a class="btn sbtn" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= $encodedUrl ?>" title="Bagikan ke Facebook">Facebook</a>
        <a class="btn sbtn" target="_blank" rel="noopener" href="https://wa.me/?text=<?= $encodedTit ?>%20<?= $encodedUrl ?>" title="Bagikan ke WhatsApp">WhatsApp</a>
        <a class="btn sbtn" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?url=<?= $encodedUrl ?>&text=<?= $encodedTit ?>" title="Bagikan ke X/Twitter">X</a>
        <button class="btn sbtn" id="copyLinkBtn" type="button" title="Salin tautan">Copy Link</button>
      </div>
    </div>

    <!-- Pager -->
    <?php if ($prev || $next): ?>
      <div class="pager" aria-label="Navigasi artikel">
        <?php if ($prev): ?>
          <a href="news_detail.php?id=<?= (int)$prev['id'] ?>">
            <small>← Sebelumnya</small>
            <strong><?= htmlspecialchars($prev['title'], ENT_QUOTES, 'UTF-8') ?></strong>
          </a>
        <?php endif; ?>
        <?php if ($next): ?>
          <a style="text-align:right" href="news_detail.php?id=<?= (int)$next['id'] ?>">
            <small>Berikutnya →</small>
            <strong><?= htmlspecialchars($next['title'], ENT_QUOTES, 'UTF-8') ?></strong>
          </a>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <!-- Berita Lainnya -->
    <?php if (!empty($relRows)): ?>
      <section class="more" aria-labelledby="lainnya">
        <h3 id="lainnya">Berita Lainnya</h3>
        <div class="grid">
          <?php foreach ($relRows as $r):
            $rid   = (int)$r['id'];
            $rttl  = htmlspecialchars($r['title'] ?? 'Berita', ENT_QUOTES, 'UTF-8');
            $rimg  = !empty($r['image']) ? 'uploads/news/' . htmlspecialchars($r['image'], ENT_QUOTES, 'UTF-8') : 'images/news-placeholder.jpg';
            $rdate = !empty($r['date']) ? date("j F Y", strtotime($r['date'])) : '-';
          ?>
            <a class="card" href="news_detail.php?id=<?= $rid ?>">
              <div class="thumb"><img loading="lazy" src="<?= $rimg ?>" alt="<?= $rttl ?>"></div>
              <div class="body">
                <span class="date"><?= $rdate ?></span>
                <div class="ttl"><?= $rttl ?></div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <script>
    // Progress bar baca
    (function(){
      const bar = document.getElementById('readProgress');
      function onScroll(){
        const el = document.documentElement;
        const h  = el.scrollHeight - el.clientHeight;
        const p  = h > 0 ? (el.scrollTop / h) * 100 : 0;
        bar.style.width = p + '%';
      }
      window.addEventListener('scroll', onScroll, {passive:true});
      onScroll();
    })();

    // Copy link
    (function(){
      const btn = document.getElementById('copyLinkBtn');
      if(!btn) return;
      btn.addEventListener('click', async () => {
        try{
          await navigator.clipboard.writeText(window.location.href);
          btn.classList.add('copy-ok');
          btn.textContent = 'Link Disalin';
          setTimeout(() => { btn.classList.remove('copy-ok'); btn.textContent = 'Copy Link'; }, 1600);
        }catch(e){ alert('Gagal menyalin link. Salin manual: ' + window.location.href); }
      });
    })();
  </script>
</body>
</html>
