<?php
// admin/export_excel_lib.php
declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../includes/db.php'; // $conn (mysqli)

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

function cc_col_exists(mysqli $db, string $table, string $col): bool {
  $t = $db->real_escape_string($table);
  $c = $db->real_escape_string($col);
  $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = '{$t}'
            AND COLUMN_NAME  = '{$c}'";
  $res = $db->query($sql);
  return $res && $res->num_rows > 0;
}

function cc_fetch_all(mysqli $db, string $sql): array {
  $rows = [];
  if ($res = $db->query($sql)) {
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    $res->free();
  }
  return $rows;
}

function cc_autosize_headers(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws, array $headers): void {
  $ws->fromArray([$headers], null, 'A1', true);
  $ws->getStyle('A1:'.$ws->getHighestColumn().'1')->applyFromArray([
    'font'      => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders'   => ['bottom' => ['borderStyle' => Border::BORDER_THIN]]
  ]);
  // autosize
  foreach (range('A', $ws->getHighestColumn()) as $col) {
    $ws->getColumnDimension($col)->setAutoSize(true);
  }
}

/**
 * Generator utama.
 * - Sheet 1: Pendaftar (seminar_users)
 * - Sheet 2: Pending Admin/OTP (subset seminar_users)
 * - Sheet 3: NoShow (seminar_noshow)
 * - Sheet 4: Sertifikat (seminar_cert_blocklist)
 */
function cc_export_generate(mysqli $db, string $savePath): string
{
  // Pastikan folder ada
  $dir = dirname($savePath);
  if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

  $ss = new Spreadsheet();

  // ========= Sheet 1: Semua Pendaftar =========
  // ========= Sheet 1: Pendaftar (tanpa rejected) =========
$hasReEnroll = cc_col_exists($db, 'seminar_users', 're_enroll_from_noshow');
$hasEEnroll  = cc_col_exists($db, 'seminar_users', 'e_enroll_from_noshow'); // fallback kalau varian lama

$enrollCol = $hasReEnroll ? 're_enroll_from_noshow'
           : ($hasEEnroll ? 'e_enroll_from_noshow' : null);

$selectUsers = "
  SELECT
    id, name, npm, email, program_studi, status_perkuliahan, no_hp,
    is_verified, status, created_at, updated_at, email_verified_at
    ".($enrollCol ? ", {$enrollCol} AS EnrollFromNoShow" : ", 0 AS EnrollFromNoShow")."
  FROM seminar_users
  WHERE status <> 'rejected'
  ORDER BY created_at DESC
";
$rowsUsers = cc_fetch_all($db, $selectUsers);

$sheet1 = $ss->getActiveSheet();
$sheet1->setTitle('Pendaftar');
$headers1 = [
  'ID','Nama','NPM','Email','Program Studi','Status Perkuliahan','No HP',
  'is_verified','Status','Created At','Updated At','Email Verified At','EnrollFromNoShow'
];
cc_autosize_headers($sheet1, $headers1);
if ($rowsUsers) $sheet1->fromArray($rowsUsers, null, 'A2', true);


  // ========= Sheet 2: No Show =========
  $sheet2 = $ss->createSheet();
  $sheet2->setTitle('NoShow');

  $rowsNoshow = cc_fetch_all($db, "
    SELECT
  ns.id,
  ns.user_id,
  COALESCE(ns.name, u.name)      AS name,
  COALESCE(ns.npm, u.npm)        AS npm,
  COALESCE(ns.email, u.email)    AS email,
  COALESCE(ns.whatsapp, u.no_hp) AS whatsapp,
  ns.note,
  ns.created_at
FROM seminar_noshow ns
LEFT JOIN seminar_users u ON (ns.user_id IS NOT NULL AND u.id = ns.user_id)
ORDER BY ns.created_at DESC
  ");
 $headers2 = ['No','Nama','NPM','Email','WhatsApp','Catatan','Dibuat'];
  cc_autosize_headers($sheet2, $headers2);
if ($rowsNoshow) {
  $rowsNS = [];
  $i = 1;
  foreach ($rowsNoshow as $r) {
    $rowsNS[] = [$i++, $r['name'], $r['npm'], $r['email'], $r['whatsapp'], $r['note'], $r['created_at']];
  }
  $sheet2->fromArray($rowsNS, null, 'A2', true);
}

  // ========= Sheet 3: Sertifikat =========
  $sheet3 = $ss->createSheet();
  $sheet3->setTitle('Sertifikat');
  $rowsCert = cc_fetch_all($db, "
    SELECT id, name, npm, email, note FROM seminar_cert_blocklist ORDER BY id DESC
  ");
  $headers3 = ['No','Nama','NPM','Email','Catatan'];
  cc_autosize_headers($sheet3, $headers3);
if ($rowsCert) {
  $rowsCertExport = [];
  $i = 1;
  foreach ($rowsCert as $r) {
    $rowsCertExport[] = [$i++, $r['name'], $r['npm'], $r['email'], $r['note']];
  }
  $sheet3->fromArray($rowsCertExport, null, 'A2', true);
}

  // Simpan
  $writer = new Xlsx($ss);
  $writer->save($savePath);

  return $savePath;
}
