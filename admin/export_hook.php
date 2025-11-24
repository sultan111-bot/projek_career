<?php
// admin/export_hook.php
// Panggil generator Excel tanpa mengganggu UX admin.

if (!defined('EXPORT_SECRET')) {
  // samakan dengan yang di export_excel_save.php
  define('EXPORT_SECRET', 'careercenter123');
}

/**
 * Trigger update excel (HTTP cepat, timeout kecil), dengan fallback CLI (Windows).
 */
function cc_trigger_export_excel(): void {
  // --- 1) coba via HTTP ke localhost (cepat, non-blocking-ish)
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
  $url  = 'http://localhost' . $base . '/admin/export_excel_save.php?token=' . urlencode(EXPORT_SECRET);

  $ctx = stream_context_create([
    'http' => [
      'method'  => 'GET',
      'timeout' => 0.7,
      'ignore_errors' => true,  // ✅ Biar dapat response meski error
    ]
  ]);

  $result = @file_get_contents($url, false, $ctx);
  
  // ✅ Log kalau gagal (opsional, untuk debug)
  if ($result === false && error_get_last()) {
    $logFile = __DIR__ . '/exports/hook_error.log';
    $msg = date('Y-m-d H:i:s') . " - Failed to trigger: " . error_get_last()['message'] . "\n";
    @file_put_contents($logFile, $msg, FILE_APPEND);
  }

  // --- 2) fallback CLI (Windows). Abaikan kalau gagal (hosting/non-Windows).
  if (stripos(PHP_OS, 'WIN') === 0) {
    $phpBin  = rtrim(PHP_BINDIR, '\\/') . DIRECTORY_SEPARATOR . 'php.exe';
    $script  = realpath(__DIR__ . '/export_excel_save.php');
    if ($script && is_file($phpBin)) {
      // start /B => background, tidak buka jendela baru
      $cmd = 'start "" /B ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($script);
      @pclose(@popen($cmd, 'r'));
    }
  }
}
