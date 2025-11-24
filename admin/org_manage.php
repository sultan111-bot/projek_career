<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['admin_logged_in'])) { header('Location: ../login.php'); exit; }

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// === Pastikan tabel ada ===
$conn->query("
CREATE TABLE IF NOT EXISTS org_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  role VARCHAR(191) NOT NULL,
  photo VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 10,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// === Upload helper ===
$dir = dirname(__DIR__).'/uploads/org';
if (!is_dir($dir)) @mkdir($dir, 0777, true);

function upload_photo($field, $dir){
  if (empty($_FILES[$field]['name'])) return [false, 'Pilih file gambar.'];
  $f = $_FILES[$field];
  if ($f['error'] !== UPLOAD_ERR_OK) return [false, 'Upload gagal (kode '.$f['error'].').'];
  if ($f['size'] > 5*1024*1024) return [false, 'Maksimal 5MB.'];
  $fi = finfo_open(FILEINFO_MIME_TYPE); $mime = finfo_file($fi,$f['tmp_name']); finfo_close($fi);
  $map = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if (!isset($map[$mime])) return [false, 'Hanya JPG/PNG/WebP.'];
  if (!@getimagesize($f['tmp_name'])) return [false, 'File bukan gambar.'];
  $ext=$map[$mime]; $name='org_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.'.$ext;
  $dest=rtrim($dir,'/').'/'.$name;
  if (!move_uploaded_file($f['tmp_name'], $dest)) return [false,'Gagal menyimpan file.'];
  return [true, 'uploads/org/'.$name];
}

function unlink_if_local($rel){
  if ($rel && strpos($rel,'uploads/org/')===0){
    $abs = dirname(__DIR__).'/'.$rel;
    if (is_file($abs)) @unlink($abs);
  }
}

// === Actions ===
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $act = $_POST['act'] ?? '';
  if ($act==='add'){
    $name = trim($_POST['name'] ?? '');
    $role = trim($_POST['role'] ?? '');
    if ($name==='' || $role===''){ $_SESSION['err']='Nama & Jabatan wajib.'; header('Location: org_manage.php'); exit; }
    [$ok,$res] = upload_photo('photo',$dir);
    if (!$ok){ $_SESSION['err']=$res; header('Location: org_manage.php'); exit; }
    $max = $conn->query("SELECT COALESCE(MAX(sort_order),0) m FROM org_members")->fetch_assoc()['m'] ?? 0;
    $so = ((int)$max) + 10;
    $st = $conn->prepare("INSERT INTO org_members (name,role,photo,sort_order,is_active) VALUES (?,?,?,?,1)");
    $st->bind_param('sssi', $name,$role,$res,$so); $st->execute(); $st->close();
    $_SESSION['msg']='Anggota ditambahkan.'; header('Location: org_manage.php'); exit;
  }

  if ($act==='edit'){
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $so   = (int)($_POST['sort_order'] ?? 10);
    if ($name==='' || $role===''){ $_SESSION['err']='Nama & Jabatan wajib.'; header('Location: org_manage.php'); exit; }
    $old = $conn->query("SELECT photo FROM org_members WHERE id=$id")->fetch_assoc();
    $photo = $old['photo'] ?? '';
    if (!empty($_FILES['photo']['name'])){
      [$ok,$res] = upload_photo('photo',$dir);
      if (!$ok){ $_SESSION['err']=$res; header('Location: org_manage.php'); exit; }
      unlink_if_local($photo);
      $photo = $res;
      $st = $conn->prepare("UPDATE org_members SET name=?, role=?, photo=?, sort_order=? WHERE id=?");
      $st->bind_param('sssii',$name,$role,$photo,$so,$id);
    } else {
      $st = $conn->prepare("UPDATE org_members SET name=?, role=?, sort_order=? WHERE id=?");
      $st->bind_param('ssii',$name,$role,$so,$id);
    }
    $st->execute(); $st->close();
    $_SESSION['msg']='Perubahan disimpan.'; header('Location: org_manage.php'); exit;
  }

  if ($act==='toggle'){
    $id=(int)$_POST['id']; $val=(int)$_POST['val'];
    $st = $conn->prepare("UPDATE org_members SET is_active=? WHERE id=?");
    $st->bind_param('ii',$val,$id); $st->execute(); $st->close();
    $_SESSION['msg']='Status diperbarui.'; header('Location: org_manage.php'); exit;
  }

  if ($act==='delete'){
    $id=(int)$_POST['id'];
    $row=$conn->query("SELECT photo FROM org_members WHERE id=$id")->fetch_assoc();
    unlink_if_local($row['photo'] ?? '');
    $conn->query("DELETE FROM org_members WHERE id=$id");
    $_SESSION['msg']='Data dihapus.'; header('Location: org_manage.php'); exit;
  }
}

// === Fetch
$list = [];
$r = $conn->query("SELECT * FROM org_members ORDER BY sort_order,id");
while($x=$r->fetch_assoc()) $list[]=$x;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kelola Struktur Organisasi</title>

<!-- Fonts & Icons -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

<!-- Theme utama -->
<link rel="stylesheet" href="<?= rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') ?>/dashboard.css?v=<?= is_file(__DIR__.'/dashboard.css') ? filemtime(__DIR__.'/dashboard.css') : time(); ?>">


<style>
  /* Halaman ini: sentuhan minimal biar matching theme */
  .grid-org{ display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:1rem; }
  .card-org{
    background: rgba(255,255,255,0.95);
    border: 1px solid rgba(226,232,240,.9);
    border-radius: 16px; padding: 1rem;
    box-shadow: 0 8px 24px rgba(0,0,0,.08);
    transition: transform .2s ease, box-shadow .2s ease;
  }
  .card-org:hover{ transform: translateY(-4px); box-shadow: 0 16px 40px rgba(0,0,0,.12); }

  .prev{
    aspect-ratio: 16/10; border-radius: 12px; overflow:hidden;
    background:#f1f5f9; border:1px solid #e2e8f0; margin-bottom:.75rem;
    display:flex; align-items:center; justify-content:center;
  }
  .prev img{ width:100%; height:100%; object-fit:cover; }

  .form-row{ display:flex; flex-direction:column; gap:.6rem; }
  .soft-input{
    width:100%; padding:.7rem .9rem; border-radius:12px;
    border:1px solid rgba(226,232,240,.9); background:#fff; color:#0f172a;
    box-shadow:0 2px 10px rgba(0,0,0,.03); transition:border-color .2s ease, box-shadow .2s ease;
  }
  .soft-input:focus{ outline:none; border-color:#667eea; box-shadow:0 0 0 4px rgba(102,126,234,.18); }
  label{ font-size:.9rem; color:#475569; font-weight:600; }

  .actions{ display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.25rem; }
  .btn-red{
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color:#fff; padding:.6rem 1rem; border:none; border-radius:12px;
    font-weight:700; cursor:pointer; transition: transform .15s ease, box-shadow .15s ease, filter .15s ease;
    box-shadow: 0 4px 12px rgba(239, 68, 68, .35);
  }
  .btn-red:hover{ transform: translateY(-2px); box-shadow: 0 10px 22px rgba(239, 68, 68, .4); filter:saturate(1.1); }

  .btn-outline{
    background:#fff; color:#334155; border:1px solid #cbd5e1; padding:.6rem 1rem; border-radius:12px; font-weight:700;
    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
  }
  .btn-outline:hover{ transform: translateY(-2px); box-shadow:0 10px 22px rgba(0,0,0,.1); border-color:#a5b4fc; }

  .small{ font-size:.85rem; color:#64748b; }
</style>
</head>
<body>

<!-- SIDEBAR (pakai snippet yang kamu minta) -->
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="main-content">
  <div class="header">
    <h1><i class="fas fa-sitemap"></i> Struktur Organisasi</h1>
    <a href="dashboard.php" class="btn-primary"><i class="fas fa-arrow-left"></i> Kembali Dashboard</a>
  </div>

  <?php if(!empty($_SESSION['msg'])){ ?>
    <div class="panel fade-in" style="border-left:4px solid #10b981;">
      <div class="small" style="color:#065f46;font-weight:700;"><i class="fas fa-check-circle"></i> <?= e($_SESSION['msg']); ?></div>
    </div>
  <?php unset($_SESSION['msg']); } ?>

  <?php if(!empty($_SESSION['err'])){ ?>
    <div class="panel fade-in" style="border-left:4px solid #ef4444;">
      <div class="small" style="color:#991b1b;font-weight:700;"><i class="fas fa-exclamation-triangle"></i> <?= e($_SESSION['err']); ?></div>
    </div>
  <?php unset($_SESSION['err']); } ?>

  <!-- Tambah baru -->
  <div class="panel fade-in">
    <h3><i class="fas fa-user-plus"></i> Tambah Anggota</h3>
    <form method="post" enctype="multipart/form-data" class="form-row">
      <input type="hidden" name="act" value="add">
      <div>
        <label>Nama</label>
        <input class="soft-input" type="text" name="name" required>
      </div>
      <div>
        <label>Jabatan</label>
        <input class="soft-input" type="text" name="role" required>
      </div>
      <div>
        <label>Foto (JPG/PNG/WebP ≤ 5MB)</label>
        <input class="soft-input" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
      </div>
      <div class="actions">
        <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Tambah</button>
      </div>
      <div class="small">Rekomendasi foto min. 600×400 (rasio ± 3:2) biar crisp.</div>
    </form>
  </div>

  <!-- Daftar -->
  <div class="panel fade-in">
    <h3><i class="fas fa-people-group"></i> Daftar Anggota</h3>
    <div class="grid-org">
      <?php foreach($list as $row): ?>
        <div class="card-org">
          <div class="prev">
            <?= $row['photo'] ? '<img src="../'.e($row['photo']).'" alt="preview">' : '<span class="small">Tidak ada foto</span>' ?>
          </div>
          <form method="post" enctype="multipart/form-data" class="form-row">
            <input type="hidden" name="act" value="edit">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">

            <label>Nama</label>
            <input class="soft-input" type="text" name="name" value="<?= e($row['name']) ?>" required>

            <label>Jabatan</label>
            <input class="soft-input" type="text" name="role" value="<?= e($row['role']) ?>" required>

            <label>Urutan (semakin kecil semakin di depan)</label>
            <input class="soft-input" type="number" name="sort_order" value="<?= (int)$row['sort_order'] ?>">

            <label>Ganti Foto (opsional)</label>
            <input class="soft-input" type="file" name="photo" accept="image/jpeg,image/png,image/webp">

            <div class="actions">
              <button class="btn-primary" type="submit"><i class="fas fa-save"></i> Simpan</button>

              <!-- Toggle -->
              <button class="btn-outline" name="act" value="toggle"
                onclick="this.form.act.value='toggle'; this.form.val.value=<?= $row['is_active']?0:1 ?>; return true;">
                <?= $row['is_active']?'Nonaktifkan':'Aktifkan' ?>
              </button>
              <input type="hidden" name="val" value="">

              <!-- Delete -->
              <button class="btn-red" name="act" value="delete" onclick="return confirm('Hapus data ini?')">
                <i class="fas fa-trash"></i> Hapus
              </button>
            </div>

            <div class="small">
              Status: <?= $row['is_active'] ? '<b style="color:#065f46">Aktif</b>' : '<b style="color:#991b1b">Nonaktif</b>' ?>
            </div>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- JS: dropdown sidebar (scoped) -->
<script>
(() => {
  const sidebar = document.getElementById('sidebarNav');
  if (!sidebar) return;

  sidebar.addEventListener('click', (e) => {
    const toggle = e.target.closest('.dropdown-toggle');
    if (!toggle || !sidebar.contains(toggle)) return;
    e.preventDefault();
    const dd = toggle.closest('.dropdown');
    const was = dd.classList.contains('active');
    sidebar.querySelectorAll('.dropdown').forEach(x => {
      x.classList.remove('active');
      x.querySelector('.dropdown-toggle')?.classList.remove('active');
    });
    if (!was) { dd.classList.add('active'); toggle.classList.add('active'); }
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('#sidebarNav')) {
      sidebar.querySelectorAll('.dropdown').forEach(x => {
        x.classList.remove('active');
        x.querySelector('.dropdown-toggle')?.classList.remove('active');
      });
    }
  });
})();
</script>
</body>
</html>
