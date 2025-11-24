<?php
// career_center/serve_upload.php
// Serve files from /uploads safely so even bad links from /admin/uploads/... work.

require_once __DIR__.'/includes/upload_helper.php';

$fname = isset($_GET['f']) ? basename(str_replace('\\','/', $_GET['f'])) : '';
if ($fname === '') { http_response_code(404); exit('No file'); }

$path = rtrim(UPLOAD_DIR,'/\\') . '/' . $fname;
if (!is_file($path)) { http_response_code(404); exit('Not found'); }

$ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
$mime = [
  'png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp'
][$ext] ?? 'application/octet-stream';

header('Content-Type: '.$mime);
header('Content-Length: '.filesize($path));
header('Cache-Control: public, max-age=86400');
readfile($path);
