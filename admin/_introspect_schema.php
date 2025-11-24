<?php
// Read-only schema inspector — tidak mengubah apa pun.
session_start();
require_once __DIR__ . '/../includes/db.php';

if (!($conn instanceof mysqli)) { die("DB connection not available."); }

// Kalau panel admin kamu pakai login, boleh aktifkan pembatasan ini:
// if (empty($_SESSION['admin_logged_in'])) { http_response_code(403); exit("Forbidden. Login dulu."); }

$conn->set_charset('utf8mb4');

function esc($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ambil semua tabel di database aktif
$tables = [];
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_array(MYSQLI_NUM)) $tables[] = $row[0];

// helper deteksi kolom tanggal yg umum dipakai
function guess_date_cols($cols) {
  $candidates = [];
  $patterns = [
    '/created(_at)?$/i','/updated(_at)?$/i','/published(_at)?$/i',
    '/tanggal$/i','/tgl$/i','/date$/i','/waktu$/i','/time$/i'
  ];
  foreach ($cols as $c) {
    foreach ($patterns as $p) {
      if (preg_match($p, $c['Field'])) { $candidates[] = $c['Field']; break; }
    }
  }
  return $candidates;
}

// kumpulkan metadata tiap tabel
$meta = [];
foreach ($tables as $t) {
  $cols = [];
  $cr = $conn->query("SHOW COLUMNS FROM `$t`");
  while ($c = $cr->fetch_assoc()) $cols[] = $c;

  // hitung rows (bisa cepat/ lambat tergantung tabel)
  $count = 0;
  try {
    $rr = $conn->query("SELECT COUNT(*) AS n FROM `$t`");
    if ($rr) { $count = (int)$rr->fetch_assoc()['n']; }
  } catch (Throwable $e) { /* ignore */ }

  // sample 3 row
  $sample = [];
  try {
    $sr = $conn->query("SELECT * FROM `$t` LIMIT 3");
    if ($sr) while ($r = $sr->fetch_assoc()) $sample[] = $r;
  } catch (Throwable $e) { /* ignore */ }

  $meta[] = [
    'table' => $t,
    'count' => $count,
    'columns' => $cols,
    'date_like_columns' => guess_date_cols($cols),
    'sample' => $sample
  ];
}

// coba tebak kandidat tabel untuk dashboard (tanpa memaksa ganti nama)
function like_any($name, $needles){
  $n = mb_strtolower($name);
  foreach ($needles as $k) { if (mb_strpos($n, $k) !== false) return true; }
  return false;
}
$guess = [
  'news'    => [],
  'events'  => [],
  'careers' => [],
  'videos'  => [],
  'sliders' => [],
];
foreach ($tables as $t) {
  $low = mb_strtolower($t);
  if (like_any($low, ['news','berita']))         $guess['news'][] = $t;
  if (like_any($low, ['event','agenda']))        $guess['events'][] = $t;
  if (like_any($low, ['career','karir','lowong'])) $guess['careers'][] = $t;
  if (like_any($low, ['video']))                 $guess['videos'][] = $t;
  if (like_any($low, ['slider','banner','hero']))$guess['sliders'][] = $t;
}

?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Schema Introspector (read-only)</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Inter,Arial,sans-serif;padding:24px;background:#f6f8fb;color:#0f172a}
  h1{margin:0 0 16px}
  .badge{display:inline-block;padding:.15rem .5rem;border-radius:999px;background:#e2e8f0;font-size:.75rem;margin-right:.25rem}
  .card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px;margin:12px 0;box-shadow:0 2px 8px rgba(2,6,23,.04)}
  table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden}
  th,td{padding:8px 10px;border-bottom:1px solid #eef2f7;font-size:13px}
  th{background:#f8fafc;color:#475569;text-align:left}
  .muted{color:#64748b}
  pre{white-space:pre-wrap;background:#0b1220;color:#e2e8f0;padding:12px;border-radius:8px;overflow:auto}
  .guesses div{display:inline-block;margin-right:8px;margin-bottom:8px}
</style>
</head>
<body>
  <h1>📊 Skema Database (read-only)</h1>

  <div class="card">
    <div class="muted">Total tabel: <b><?=count($tables)?></b></div>
    <div class="guesses" style="margin-top:8px">
      <div><span class="badge">kandidat news</span> <?= esc(implode(', ', $guess['news'] ?: ['—'])) ?></div><br>
      <div><span class="badge">kandidat events</span> <?= esc(implode(', ', $guess['events'] ?: ['—'])) ?></div><br>
      <div><span class="badge">kandidat careers</span> <?= esc(implode(', ', $guess['careers'] ?: ['—'])) ?></div><br>
      <div><span class="badge">kandidat videos</span> <?= esc(implode(', ', $guess['videos'] ?: ['—'])) ?></div><br>
      <div><span class="badge">kandidat sliders</span> <?= esc(implode(', ', $guess['sliders'] ?: ['—'])) ?></div>
    </div>
  </div>

  <?php foreach ($meta as $m): ?>
    <div class="card">
      <h3 style="margin:0 0 8px"><?= esc($m['table']) ?>
        <span class="badge"><?= (int)$m['count'] ?> rows</span>
      </h3>

      <table>
        <thead><tr><th>Kolom</th><th>Tipe</th><th>Key</th><th>Default</th><th>Lainnya</th></tr></thead>
        <tbody>
        <?php foreach ($m['columns'] as $c): ?>
          <tr>
            <td><code><?= esc($c['Field']) ?></code></td>
            <td class="muted"><?= esc($c['Type']) ?></td>
            <td class="muted"><?= esc($c['Key']) ?></td>
            <td class="muted"><?= esc($c['Default']) ?></td>
            <td class="muted"><?= esc($c['Extra']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="muted" style="margin-top:6px">
        Kolom mirip tanggal: <b><?= esc(implode(', ', $m['date_like_columns'] ?: ['—'])) ?></b>
      </div>

      <details style="margin-top:10px">
        <summary class="muted">Lihat contoh 3 baris</summary>
        <pre><?php echo esc(json_encode($m['sample'], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre>
      </details>
    </div>
  <?php endforeach; ?>
</body>
</html>
