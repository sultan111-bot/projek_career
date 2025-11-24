<?php
include 'includes/db.php'; // Pastikan path sudah benar
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Career Opportunities - Career Center IIB Darmajaya</title>
    <link rel="stylesheet" href="careers.css">
</head>
<body>

<nav class="topbar">
    <div>
      <h2>Career Opportunities</h2>
      <p class="subheading"></p>
    </div>
    <div class="topbar-right">
        <a href="index.php" class="logout-btn">← Kembali ke Beranda</a>
    </div>
</nav>


    <h1>Career Opportunity</h1>

    <div class="career-container">
        <?php
        $careers = $conn->query("SELECT * FROM careers ORDER BY created_at DESC");
        if ($careers->num_rows === 0) {
            echo "<p style='text-align:center;'>Belum ada lowongan tersedia saat ini.</p>";
        } else {
            while ($c = $careers->fetch_assoc()) {
                echo "<div class='career-box'>";

                // Logo (gambar di kiri)
                $thumb = !empty($c['logo']) ? $c['logo'] : (!empty($c['image']) ? $c['image'] : null);
                if ($thumb) {
                    echo "<img src='uploads/" . htmlspecialchars($thumb) . "' alt='Logo Perusahaan'>";
                } else {
                    echo "<img src='default-logo.png' alt='Default Logo'>";
                }
                

                // Detail
                echo "<div class='career-details'>";
                echo "<p>" . date("j F Y", strtotime($c['created_at'])) . "</p>";
                echo "<h3><a href='career_detail.php?id={$c['id']}'>" . htmlspecialchars($c['title']) . "</a></h3>";

                // Deadline (jika ada)
                if (!empty($c['deadline'])) {
                    echo "<p><strong>Deadline:</strong> " . date("j F Y", strtotime($c['deadline'])) . "</p>";
                }

                echo "</div>"; // .career-details
                echo "</div>"; // .career-box
            }
        }
        ?>
    </div>

</body>
</html>
