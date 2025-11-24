<?php
// admin/export_excel_save.php
declare(strict_types=1);

// ====== KONFIGURASI ======
const EXPORT_SECRET = 'careercenter123';
// ✅ FIXED: Samakan dengan export_excel_download.php
$OUTPUT_FILE = __DIR__ . '/exports/pelatihan_softskill_web.xlsx';

// ====== INCLUDE ======
require_once __DIR__ . '/export_excel_lib.php';
require_once __DIR__ . '/../includes/db.php'; // pastikan $conn (mysqli) tersedia

// ====== AMBIL TOKEN (CLI / Browser) ======
$isCli = (PHP_SAPI === 'cli');
$token = '';

if ($isCli) {
    // php admin/export_excel_save.php
    // atau: php admin/export_excel_save.php token=XXXX
    global $argv;
    if (isset($argv[1])) {
        // dukung "token=XXXX" atau langsung "XXXX"
        $token = (strpos($argv[1], 'token=') === 0) ? substr($argv[1], 6) : $argv[1];
    }
} else {
    $token = isset($_GET['token']) ? (string)$_GET['token'] : '';
}

// ====== VALIDASI TOKEN (wajib utk HTTP, opsional utk CLI) ======
if (!$isCli) {
    if (EXPORT_SECRET === '' || $token !== EXPORT_SECRET) {
        http_response_code(403);
        echo "INVALID TOKEN";
        exit;
    }
}

// ====== GENERATE EXCEL ======
try {
    // ✅ PASTIKAN FOLDER EXPORTS ADA
    $exportDir = dirname($OUTPUT_FILE);
    if (!is_dir($exportDir)) {
        @mkdir($exportDir, 0755, true);
    }
    
    // cc_export_generate() ada di export_excel_lib.php
    $saved = cc_export_generate($conn, $OUTPUT_FILE);
    if ($isCli) {
        echo "SAVED: {$saved}\n";
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "SAVED: {$saved}";
    }
} catch (Throwable $e) {
    if (!$isCli) http_response_code(500);
    
    // ✅ LOG ERROR KE FILE
    $errorLog = __DIR__ . '/exports/error.log';
    $errorMsg = date('Y-m-d H:i:s') . " - Excel Generation Error: " . $e->getMessage() . "\n";
    @file_put_contents($errorLog, $errorMsg, FILE_APPEND);
    
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
