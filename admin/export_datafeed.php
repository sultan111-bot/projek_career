<?php
// admin/export_datafeed.php
declare(strict_types=1);

/**
 * CSV datafeed untuk Excel (From Web / Power Query).
 * - Sheet: ?sheet=pendaftar | noshow | sertifikat
 * - Filter tanggal (opsional):
 *      &from=YYYY-MM-DD&to=YYYY-MM-DD
 * - Keamanan: wajib ?key=... (kecuali akses dari 127.0.0.1/::1 untuk dev)
 */

//////////////////////
// CONFIG & DEBUG
//////////////////////
ini_set('display_errors', '1');     // matikan (0) kalau sudah production
error_reporting(E_ALL);

const DATAFEED_KEY = 'careercenter123';   // GANTI di production (random panjang)
if (!defined('EXPORT_SECRET')) { define('EXPORT_SECRET', 'careercenter123'); }

//////////////////////
// DEPENDENCIES
//////////////////////
require_once __DIR__.'/../includes/db.php'; // $conn (mysqli)
if (!($conn ?? null) instanceof mysqli) {
  http_response_code(500);
  header('Content-Type: text/plain; charset=UTF-8');
  echo "DB CONNECTION MISSING";
  exit;
}

//////////////////////
// UTILS
//////////////////////
function send_csv_headers(string $filename): void {
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
  header('Expires: 0');
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: inline; filename="'.$filename.'"'); // inline biar PQ nyaman
  header('X-Content-Type-Options: nosniff');
  // CORS (opsional, aman untuk publik CSV):
  header('Access-Control-Allow-Origin: *');
  // BOM UTF-8 supaya Excel baca karakter non-ASCII dengan benar
  echo "\xEF\xBB\xBF";
}

function sanitize_csv_cell(?string $v): string {
  if ($v === null) return '';
  $v = (string)$v;
  // Hindari formula injection di Excel (= + - @ diawali apostrof)
  if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'])) return "'".$v;
  return $v;
}
function fputcsv_safe($fp, array $row): void {
  $out = [];
  foreach ($row as $v) {
    $out[] = sanitize_csv_cell(is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE));
  }
  fputcsv($fp, $out);
}
function valid_date(?string $s): ?string {
  if (!$s) return null;
  return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
}
function ensure_key(): void {
  $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  $isLocal = in_array($ip, ['127.0.0.1','::1']) || PHP_SAPI === 'cli';
  if ($isLocal) return; // dev lokal santai
  $key = isset($_GET['key']) ? (string)$_GET['key'] : '';
  if ($key !== DATAFEED_KEY && (!defined('EXPORT_SECRET') || $key !== EXPORT_SECRET)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "FORBIDDEN";
    exit;
  }
}
ensure_key();

//////////////////////
// ENTRY
//////////////////////
$sheet = strtolower($_GET['sheet'] ?? '');
$from  = valid_date($_GET['from'] ?? null);
$to    = valid_date($_GET['to']   ?? null);
// $event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : null; // reserved

$fp = fopen('php://output', 'w');

if ($sheet === 'pendaftar') {
  // ===== Pendaftar =====
  send_csv_headers('pendaftar.csv');

  // autodetect re-enroll column
  $hasRe = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='seminar_users' AND COLUMN_NAME='re_enroll_from_noshow'");
  $hasEe = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='seminar_users' AND COLUMN_NAME='e_enroll_from_noshow'");
  $col   = ($hasRe && $hasRe->num_rows>0) ? 're_enroll_from_noshow' : (($hasEe && $hasEe->num_rows>0) ? 'e_enroll_from_noshow' : null);
  $extra = $col ? ", {$col} AS EnrollFromNoShow" : ", 0 AS EnrollFromNoShow";

  $where = "WHERE status <> 'rejected'";
  if ($from) $where .= " AND created_at >= '".$conn->real_escape_string($from)." 00:00:00'";
  if ($to)   $where .= " AND created_at <= '".$conn->real_escape_string($to)." 23:59:59'";

  $sql = "SELECT id, name, npm, email, program_studi, status_perkuliahan, no_hp,
                 is_verified, status, created_at, updated_at, email_verified_at
                 {$extra}
          FROM seminar_users
          {$where}
          ORDER BY created_at DESC";

  $rows = [];
  if ($res = $conn->query($sql)) { while ($r = $res->fetch_assoc()) $rows[] = $r; $res->free(); }

  fputcsv_safe($fp, ['ID','Nama','NPM','Email','Program Studi','Status Perkuliahan','No HP','is_verified','Status','Created At','Updated At','Email Verified At','EnrollFromNoShow']);
  foreach ($rows as $r) {
    fputcsv_safe($fp, [
      $r['id'],$r['name'],$r['npm'],$r['email'],$r['program_studi'],$r['status_perkuliahan'],
      $r['no_hp'],$r['is_verified'],$r['status'],$r['created_at'],$r['updated_at'],
      $r['email_verified_at'],$r['EnrollFromNoShow'] ?? 0
    ]);
  }
  exit;
}

if ($sheet === 'noshow') {
  // ===== NoShow =====
  send_csv_headers('noshow.csv');

  $where = "WHERE 1=1";
  if ($from) $where .= " AND ns.created_at >= '".$conn->real_escape_string($from)." 00:00:00'";
  if ($to)   $where .= " AND ns.created_at <= '".$conn->real_escape_string($to)." 23:59:59'";

  $sql = "SELECT
            ns.id, ns.user_id,
            COALESCE(ns.name, u.name)      AS name,
            COALESCE(ns.npm, u.npm)        AS npm,
            COALESCE(ns.email, u.email)    AS email,
            COALESCE(ns.whatsapp, u.no_hp) AS whatsapp,
            ns.note, ns.created_at
          FROM seminar_noshow ns
          LEFT JOIN seminar_users u ON (ns.user_id IS NOT NULL AND u.id = ns.user_id)
          {$where}
          ORDER BY ns.created_at DESC";

  $rows = [];
  if ($res = $conn->query($sql)) { while ($r = $res->fetch_assoc()) $rows[] = $r; $res->free(); }

  fputcsv_safe($fp, ['No','Nama','NPM','Email','WhatsApp','Catatan','Dibuat']);
  $i=1;
  foreach ($rows as $r) {
    fputcsv_safe($fp, [$i++,$r['name'],$r['npm'],$r['email'],$r['whatsapp'],$r['note'],$r['created_at']]);
  }
  exit;
}

if ($sheet === 'sertifikat') {
  // ===== Sertifikat (blocklist) =====
  send_csv_headers('sertifikat.csv');

  $sql = "SELECT id, name, npm, email, note
          FROM seminar_cert_blocklist
          ORDER BY id DESC";

  $rows = [];
  if ($res = $conn->query($sql)) { while ($r = $res->fetch_assoc()) $rows[] = $r; $res->free(); }

  fputcsv_safe($fp, ['No','Nama','NPM','Email','Catatan']);
  $i=1;
  foreach ($rows as $r) {
    fputcsv_safe($fp, [$i++,$r['name'],$r['npm'],$r['email'],$r['note']]);
  }
  exit;
}

// Fallback
http_response_code(400);
header('Content-Type: text/plain; charset=UTF-8');
echo "Unknown sheet";
