<?php include_once __DIR__ . '/cek_login.php'; ?>
<?php
include '../includes/db.php';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);

    // Hapus gambar dari folder (jika ada)
    $getImage = $conn->query("SELECT image FROM news WHERE id = $id");
    if ($getImage && $getImage->num_rows > 0) {
        $imgData = $getImage->fetch_assoc();
        $imgPath = "../uploads/news/" . $imgData['image'];
        if (file_exists($imgPath)) {
            unlink($imgPath); // hapus file dari folder
        }
    }

    // Hapus data dari database
    $conn->query("DELETE FROM news WHERE id = $id");
}

header("Location: semua_berita.php");
exit();
