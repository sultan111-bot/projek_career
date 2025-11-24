<?php
// admin/clear_datafeed_cache.php
declare(strict_types=1);

/**
 * âœ… CLEAR CACHE DATAFEED
 * 
 * Gunakan untuk force refresh data di Excel
 * 
 * USAGE:
 * 1. Via Browser: https://yourdomain.com/admin/clear_datafeed_cache.php?key=careercenter123
 * 2. Via Cron: php admin/clear_datafeed_cache.php
 */

const CACHE_SECRET = 'careercenter123'; // âš ï¸ GANTI!

// Security check
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$isLocal = in_array($ip, ['127.0.0.1','::1'], true) || PHP_SAPI === 'cli';

if (!$isLocal) {
  $key = $_GET['key'] ?? '';
  if ($key !== CACHE_SECRET) {
    http_response_code(403);
    exit('FORBIDDEN');
  }
}

// Clear cache
$cache_dir = __DIR__ . '/cache';
$deleted = 0;

if (is_dir($cache_dir)) {
  $files = glob($cache_dir . '/*.csv');
  
  foreach ($files as $file) {
    if (is_file($file)) {
      @unlink($file);
      $deleted++;
    }
  }
}

// Response
if (PHP_SAPI === 'cli') {
  echo "âœ… Cache cleared: {$deleted} files deleted\n";
} else {
  header('Content-Type: text/plain; charset=UTF-8');
  echo "âœ… Cache cleared: {$deleted} files deleted\n";
  echo "\nNext refresh akan fetch data terbaru dari database.";
}