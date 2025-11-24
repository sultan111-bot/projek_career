<?php
// admin/export_excel_download.php
declare(strict_types=1);

// (OPSIONAL) Token untuk batasi siapa yang boleh download
const EXPORT_SECRET = 'careercenter123';
$xlsx = __DIR__ . '/exports/pelatihan_softskill_AUTO.xlsx'; // ✅ FIXED: Nama variabel harus $xlsx
// (OPSIONAL) verifikasi token via ?token=...  -> hapus blok ini kalau tak perlu
if (isset($_GET['token'])) {
  if ($_GET['token'] !== EXPORT_SECRET) {
    http_response_code(403);
    exit('FORBIDDEN');
  }
}

// cek file
if (!is_file($xlsx)) {
  http_response_code(404);
  exit('Template workbook tidak ditemukan. Upload ke: admin/exports/pelatihan_softskill_AUTO.xlsx');
}

// stream ke browser
$downloadName = 'pelatihan_softskill_AUTO.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$downloadName.'"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: '.filesize($xlsx));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
readfile($xlsx);
exit;
