<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/db.php';


// base path aman (support subfolder)
$BASE = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
function asset(string $path): string {
  global $BASE;
  $path = ltrim($path, '/');
  return ($BASE ? $BASE : '') . '/' . $path;
}

// Ambil slide aktif
$slides = [];
$res = $conn->query("SELECT title, img FROM sliders WHERE is_active=1 ORDER BY sort_order, id");
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $img = trim($row['img'] ?? '');
    if (!preg_match('~^https?://~i', $img)) {
      $img = asset($img);
    }
    $slides[] = [
      'title' => $row['title'] ?: 'Career Center',
      'img'   => $img,
    ];
  }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="soft-blue">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />

  <!-- Hanya 1 CSS: style.css yang sudah kamu pakai -->
  <link rel="stylesheet" href="<?= asset('style.css') ?>?v=10">

  <title>Career Center Darmajaya</title>
</head>
<body>

  <!-- Navbar -->
  <nav class="site-nav" role="navigation">
    <div class="nav-inner">
      <a class="brand" href="index.php" aria-label="Beranda">
        <img src="uploads/career.png" alt="Logo Career Center">
      </a>

      <!-- tombol hamburger -->
      <button class="hamburger" id="navToggle" aria-label="Buka menu" aria-expanded="false" aria-controls="navMenu">
        <span></span><span></span><span></span>
      </button>

      <ul class="menu" id="navMenu">
        <li class="dropdown" id="homeDropdown">
          <a href="#" class="link dropdown-toggle" id="homeToggle" aria-expanded="false">
            Home
            <svg class="chev" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M7 10l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" />
            </svg>
          </a>
          <ul class="dropdown-menu" id="homeMenu">
            <li><a href="#description" class="js-scroll">Description</a></li>
            <li><a href="#struktur-organisasi" class="js-scroll">Struktur Organisasi</a></li>

            <li><a href="#events" class="js-scroll">Events</a></li>
            <li><a href="#careers" class="js-scroll">Careers</a></li>
            <li><a href="#news" class="js-scroll">News</a></li>
            <li><a href="#videos" class="js-scroll">Videos</a></li>
          </ul>
        </li>

        <li class="dropdown">
          <a href="#" class="link dropdown-toggle" id="programToggle" aria-expanded="false">
            Program
            <svg class="chev" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M7 10l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" />
            </svg>
          </a>
          <ul class="dropdown-menu" id="programDropdown">
            <li><a href="/pelatihan_softskill">Soft Skill</a></li>
            <li><a href="/konsultasi_combined">Layanan Konsultasi Career</a></li>
          </ul>
        </li>

        <li><a class="link" href="#">Test DISC</a></li>
        <li><a class="link" href="https://darmajaya.karirlink.id/result">Tracer Study</a></li>

        <li class="login">
          <a class="link" href="login.php" title="Login Admin">
            <img src="uploads/login.png" alt="Login Admin" class="admin-icon">
          </a>
        </li>
      </ul>
    </div>
  </nav>

  <!-- SLIDER -->
  <div
    class="slider-container"
    id="heroSlider"
    data-autoplay="6000"
    data-slides='<?= json_encode($slides, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>'
    aria-label="Hero slider" role="region">

    <?php if (!empty($slides)):
      $firstTitle = htmlspecialchars($slides[0]['title'] ?: 'Career Center', ENT_QUOTES, 'UTF-8');
      $firstImg   = htmlspecialchars($slides[0]['img'], ENT_QUOTES, 'UTF-8'); ?>
      <div class="slider-item">
        <img src="<?php echo $firstImg; ?>" alt="<?php echo $firstTitle; ?>" class="slider-image top" decoding="async" />
        <img src="<?php echo $firstImg; ?>" alt="" class="slider-image bottom" aria-hidden="true" />
        <div class="slider-overlay"></div>

        <div class="slider-content">
          <h2 class="slider-title"><?php echo $firstTitle; ?></h2>
          <h3 class="slider-description">IIB Darmajaya</h3>
        </div>

        <div class="slider-controls">
          <button class="slider-btn prev" aria-label="Sebelumnya">‹</button>
          <button class="slider-btn next" aria-label="Berikutnya">›</button>
        </div>
        <div class="slider-dots" aria-hidden="true"></div>
      </div>
    <?php endif; ?>
  </div>

  <!-- DESKRIPSI INKUBITEK -->
  <section class="desc-inkubitek" id="description">
    <div class="desc-wrapper">
      <div class="desc-text reveal" data-anim="fade-right">
        <h2>Career Center</h2>
        <p>
        Career Center Darmajaya adalah pusat layanan karier yang membantu mahasiswa dan alumni dalam mempersiapkan diri menghadapi dunia kerja serta mengembangkan potensi profesional. Melalui program bimbingan karier, pelatihan, workshop, dan job fair, Career Center menjadi penghubung antara kampus dengan dunia industri dan mitra kerja. Dengan dukungan jaringan yang luas, Career Center berkomitmen mencetak lulusan yang kompetitif, adaptif, dan siap bersaing di tingkat nasional maupun global.
        </p>
      </div>

      <?php
      $desc_main = 'uploads/kcing.png';
      $desc_side = 'uploads/kcing.png';
      $r = $conn->query("SELECT slot,img FROM homepage_desc_images");
      if ($r) {
        while ($x = $r->fetch_assoc()) {
          if ($x['slot'] === 'main' && !empty($x['img'])) $desc_main = $x['img'];
          if ($x['slot'] === 'side' && !empty($x['img'])) $desc_side = $x['img'];
        }
      }
      ?>
      <div class="desc-images">
        <figure class="img-main reveal" data-anim="fade-up">
          <img src="<?php echo htmlspecialchars($desc_main, ENT_QUOTES, 'UTF-8'); ?>" alt="Ruang kegiatan Inkubitek Darmajaya">
        </figure>
        <figure class="img-side reveal" data-anim="fade-up" data-delay="120">
          <img src="<?php echo htmlspecialchars($desc_side, ENT_QUOTES, 'UTF-8'); ?>" alt="Area dinding motivasi Inkubitek">
        </figure>
      </div>
    </div>
  </section>

  <!-- STRUKTUR ORGANISASI -->
  <section id="struktur-organisasi">
    <h2 style="text-align:center; color:#1a1a1a;">Struktur Organisasi</h2>
    <div class="container">
      <?php
      $org = $conn->query("SELECT name, role, photo FROM org_members WHERE is_active=1 ORDER BY sort_order, id ");
      if ($org && $org->num_rows) {
        while ($m = $org->fetch_assoc()) {
          $img = !empty($m['photo']) ? htmlspecialchars($m['photo'], ENT_QUOTES, 'UTF-8') : 'images/person-placeholder.png';
          $name = htmlspecialchars($m['name'] ?? '-', ENT_QUOTES, 'UTF-8');
          $role = htmlspecialchars($m['role'] ?? '-', ENT_QUOTES, 'UTF-8');
          echo "<div class='card'>
                  <img src='{$img}' alt='{$name}'>
                  <h3>{$name}</h3>
                  <p>{$role}</p>
                </div>";
        }
      } else {
        echo "
        <div class='card'>
          <img src='mupirihan.jpg' alt='Mupirhan Thaib'>
          <h3>Mupirhan Thaib, S.Sos., M.M.</h3>
          <p>Wakil Rektor 3 Bidang Kemahasiswaan</p>
        </div>
        <div class='card'>
          <img src='lilla.jpg' alt='Lilla Rahmawati'>
          <h3>Lilla Rahmawati S.Sos., M.M.</h3>
          <p>Ketua UPT ICCA</p>
        </div>
        <div class='card'>
          <img src='ronavita.jpg' alt='Ronavita Tanzania'>
          <h3>Ronavita Tanzania, S.E</h3>
          <p>Staff UPT ICCA</p>
        </div>";
      }
      ?>
    </div>
  </section>

  <!-- EVENT -->
  <section class="event-section" id="events">
    <h2 class="section-title">Event Calendar</h2>
    <div class="event-grid" id="eventCarousel">
      <?php
      $events = $conn->query("SELECT id, title, start_date, image FROM events ORDER BY start_date DESC LIMIT 4");
      while ($e = $events->fetch_assoc()) {
        $id       = (int)$e['id'];
        $title    = htmlspecialchars($e['title'] ?? 'Event', ENT_QUOTES, 'UTF-8');
        $tanggal  = date('j F Y H:i', strtotime($e['start_date']));
        $imgSrc   = !empty($e['image'])
          ? 'uploads/' . htmlspecialchars($e['image'], ENT_QUOTES, 'UTF-8')
          : 'images/event-placeholder.jpg';
        echo '
        <div class="event-card">
          <a class="event-img-link" href="event_detail.php?id='.$id.'" aria-label="Lihat detail event: '.$title.'">
            <div class="event-img-wrap">
              <img src="'.$imgSrc.'" alt="'.$title.'">
            </div>
          </a>
          <div class="event-info">
            <p class="event-date">'.$tanggal.' WIB</p>
            <h4 class="event-title"><a href="event_detail.php?id='.$id.'">'.$title.'</a></h4>
          </div>
        </div>';
      }
      ?>
    </div>
    <div class="more-event-button">
      <a href="events.php" class="btn-yellow">More Event</a>
    </div>
  </section>

  <!-- CAREER -->
  <section class="career-section" id="careers">
    <h2>Career Opportunities</h2>
    <div class="career-grid">
      <?php
      $careers = $conn->query("SELECT id, title, logo, created_at FROM careers ORDER BY created_at DESC LIMIT 6");
      if (!$careers || $careers->num_rows === 0) {
        echo "<p>Belum ada lowongan.</p>";
      } else {
        while ($c = $careers->fetch_assoc()) {
          $id     = (int)($c['id'] ?? 0);
          $title  = htmlspecialchars($c['title'] ?? 'Lowongan', ENT_QUOTES, 'UTF-8');
          $date   = !empty($c['created_at']) ? date("d F Y", strtotime($c['created_at'])) : '-';
          $logo   = !empty($c['logo'])
            ? "uploads/" . htmlspecialchars($c['logo'], ENT_QUOTES, 'UTF-8')
            : "images/default-logo.png";
          $href   = "career_detail.php?id=" . $id;

          echo "<div class='career-box' role='link' tabindex='0' data-href='{$href}'>
                  <a class='career-img-link' href='{$href}' aria-label='Lihat detail lowongan: {$title}'>
                    <img src='{$logo}' alt='Logo untuk {$title}'>
                  </a>
                  <div class='career-content'>
                    <span class='career-date'>{$date}</span>
                    <h3><a href='{$href}'>{$title}</a></h3>
                  </div>
                </div>";
        }
      }
      ?>
    </div>
    <a href="careers.php" class="more-career-btn">More Career</a>
  </section>

  <!-- News -->
  <section class="news-section" id="news">
    <h2 class="section-title">News Update</h2>
    <div class="news-grid">
      <?php
      $berita = $conn->query("SELECT id, title, date, image FROM news ORDER BY date DESC LIMIT 3");
      if ($berita && $berita->num_rows > 0) {
        while ($b = $berita->fetch_assoc()) {
          $id      = (int)($b['id'] ?? 0);
          $title   = htmlspecialchars($b['title'] ?? 'Berita', ENT_QUOTES, 'UTF-8');
          $tanggal = !empty($b['date']) ? date("j F Y", strtotime($b['date'])) : '-';
          $imgSrc  = !empty($b['image'])
            ? 'uploads/news/' . htmlspecialchars($b['image'], ENT_QUOTES, 'UTF-8')
            : 'images/news-placeholder.jpg';
          $href    = 'news_detail.php?id=' . $id;

          echo "<div class='news-card' role='link' tabindex='0' data-href='{$href}'>";
          if (!empty($b['image'])) {
            echo "  <a class='news-img-link' href='{$href}' aria-label='Buka detail: {$title}'>
                      <div class='news-image-wrapper'>
                        <img src='{$imgSrc}' alt='Berita: {$title}' loading='lazy'>
                      </div>
                    </a>";
          } else {
            echo "  <div class='news-image-wrapper no-image'>
                      <img src='{$imgSrc}' alt='Berita: {$title}' loading='lazy'>
                    </div>";
          }
          echo "  <div class='news-content'>
                    <span class='news-date'>{$tanggal}</span>
                    <h3 class='news-title'><a href='{$href}'>{$title}</a></h3>
                  </div>
                </div>";
        }
      }
      ?>
    </div>
    <div class="news-button-wrapper">
      <a href="news.php" class="more-news-btn">More News</a>
    </div>
  </section>

  <!-- YouTube -->
  <section class="youtube-section" id="videos">
    <h2 class="section-title">Video IIB Darmajaya</h2>
    <div class="youtube-grid">
      <?php
      $videos = $conn->query("SELECT * FROM videos ORDER BY uploaded_at DESC LIMIT 3");
      while ($v = $videos->fetch_assoc()) {
        $thumbnail = "https://img.youtube.com/vi/{$v['youtube_id']}/hqdefault.jpg";
        echo "<div class='youtube-card'>
                <a href='https://www.youtube.com/watch?v={$v['youtube_id']}' target='_blank' rel='noopener'>
                  <img src='{$thumbnail}' alt='Thumbnail Video'>
                </a>
                <div class='youtube-content'>
                  <span class='youtube-date'>" . date("j F Y", strtotime($v['uploaded_at'])) . "</span>";
        $vt = htmlspecialchars($v['title'] ?? 'Video', ENT_QUOTES, 'UTF-8');
        echo "    <h3 class='youtube-title'>{$vt}</h3>
                </div>
              </div>";
      }
      ?>
    </div>
    <div class="youtube-button-wrapper">
      <a href="videos.php" class="youtube-btn">Load More Videos →</a>
    </div>
  </section>

  <!-- FOOTER -->
  <footer class="footer">
    <div class="footer-container">
      <div style="flex: 1 1 250px;">
        <img src="uploads/logo.png" alt="Logo Darmajaya" style="width: 80px; margin-bottom: 10px;">
        <h3 style="margin: 10px 0 5px; font-weight: bold;">Institut Informatika & Bisnis<br>DARMAJAYA</h3>
        <small>Yayasan Alfian Husin</small>
      </div>

      <div style="flex: 1 1 200px;">
        <h4 style="font-weight: bold;">SOCIAL MEDIA</h4>
        <ul style="list-style: none; padding: 0; margin-top: 10px;">
          <li><a href="https://www.instagram.com/darmajayacareercenter?utm_source=ig_web_button_share_sheet&igsh=MTZpZjh6ZmNlaGRwcQ==" style="color: #000; text-decoration: none;">📸 Instagram</a></li>
          <li><a href="https://www.tiktok.com/@careercenter1?is_from_webapp=1&sender_device=pc" style="color: #000; text-decoration: none;">📘 Tiktok</a></li>
        </ul>
      </div>

      <div style="flex: 1 1 300px;">
        <h4 style="font-weight: bold;">KONTAK KAMI</h4>
        <p style="margin-top: 10px;">
          Jalan Z.A. Pagar Alam, No.93<br>
          Gedong Meneng , Bandar Lampung<br>
          Lampung, Indonesia 35145<br><br>
          Email : <a href="mailto:Inkubitekdj@darmajaya.ac.id" style="color:#000; text-decoration: none;">careercenter@darmajaya.ac.id</a>
        </p>
      </div>
    </div>

    <div class="footer-bottom">
      © 2024 Institut Informatika dan Bisnis (IIB) Darmajaya UPT.ICCA All Rights Reserved.
    </div>
  </footer>

  <!-- Satu-satunya JS -->
  <script src="<?= asset('script.js') ?>?v=10" defer></script>
</body>
</html>
