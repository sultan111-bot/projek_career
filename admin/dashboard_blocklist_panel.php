<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
/**
 * Admin panel snippet: Riwayat Sertifikat (Blocklist)
 * Columns: Nama, Email, NPM, Catatan
 * Drop-in: include_once __DIR__.'/dashboard_blocklist_panel.php';
 */

// --- Resolve DB connection ($db) ---
$db = null;
if (isset($mysqli) && $mysqli instanceof mysqli)       $db = $mysqli;
elseif (isset($conn) && $conn instanceof mysqli)       $db = $conn;
else {
  // Try default localhost connection as fallback (won't run if no MySQL)
  $db = @new mysqli('127.0.0.1','root','','career_center');
}
if (!($db instanceof mysqli) || $db->connect_errno) {
  echo '<div class="alert alert-warning">DB tidak tersedia.</div>';
  return;
}

// --- Load blocklist helpers ---
$__paths = [
  dirname(__DIR__) . '/seminar_module_integrated/module_includes/blocklist.php',
  dirname(__DIR__) . '/module_includes/blocklist.php',
  __DIR__ . '/../seminar_module_integrated/module_includes/blocklist.php',
];
$loaded=false;
foreach ($__paths as $__p) { if (is_file($__p)) { require_once $__p; $loaded=true; break; } }
if (!$loaded) { echo '<div class="alert alert-warning">blocklist.php tidak ditemukan.</div>'; return; }

bl_ensure_table($db);

// Optional one-time backfill (safe to call). Comment if not needed.
// bl_backfill_name($db);

// --- Read search query ---
$q = isset($_GET['q_bl']) ? trim((string)$_GET['q_bl']) : '';

// --- Fetch rows ---
$rows = bl_all($db, $q);

// --- Simple styles to blend-in ---
?>
<style>
.blk-card{background:#fff;border:1px solid #eef1f4;border-radius:14px;margin-top:16px;box-shadow:0 4px 12px rgba(0,0,0,.06)}
.blk-body{padding:16px}
.blk-title{margin:0 0 12px 0;font-weight:600;font-size:18px}
.blk-table{width:100%;border-collapse:collapse}
.blk-table th,.blk-table td{padding:10px 12px;border-top:1px solid #f1f3f5;font-size:14px}
.blk-table thead th{border-top:none;text-align:left;color:#111827}
.blk-actions .form-control{max-width:280px;display:inline-block}
</style>

<div class="blk-card">
  <div class="blk-body">
    <h5 class="blk-title">Riwayat Sertifikat (Blocklist)</h5>
    <form class="blk-actions" method="get" action="">
      <?php
      // Preserve other query params
      foreach ($_GET as $k=>$v) {
        if ($k==='q_bl') continue;
        if (is_array($v)) continue;
        echo '<input type="hidden" name="'.htmlspecialchars($k,ENT_QUOTES).'" value="'.htmlspecialchars($v,ENT_QUOTES).'">';
      }
      ?>
      <input type="text" class="form-control" name="q_bl" placeholder="Cari nama / NPM / email" value="<?=htmlspecialchars($q,ENT_QUOTES)?>">
      <button class="btn btn-outline-primary btn-sm" type="submit">Cari</button>
    </form>

    <div class="table-responsive" style="margin-top:10px">
      <table class="blk-table">
        <thead><tr>
          <th style="width:60px">#</th>
          <th>Nama</th>
          <th>Email</th>
          <th style="width:160px">NPM</th>
          <th style="width:260px">Catatan</th>
        </tr></thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="5" style="color:#6b7280">Belum ada data.</td></tr>
          <?php else: foreach ($rows as $i=>$r): ?>
            <tr>
              <td><?=($i+1)?></td>
              <td><?=htmlspecialchars($r['name'] ?? '',ENT_QUOTES)?></td>
              <td><?=htmlspecialchars($r['email'] ?? '',ENT_QUOTES)?></td>
              <td><?=htmlspecialchars($r['npm'] ?? '',ENT_QUOTES)?></td>
              <td><?=htmlspecialchars($r['note'] ?? '',ENT_QUOTES)?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
