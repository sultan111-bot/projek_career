<?php
// /go/<token> -> decode -> redirect 302
$tok = $_GET['u'] ?? '';
if ($tok === '') { http_response_code(404); exit('Token kosong'); }

$raw = base64_decode(strtr($tok, '-_', '+/'), true);
if ($raw === false) { http_response_code(400); exit('Token tidak valid'); }

// izinkan hanya ke path lokal / atau full URL ke host yang sama
$host   = $_SERVER['HTTP_HOST'] ?? '';
$allow  = '~^(?:/|https?://'.preg_quote($host, '~').')~i';
if (!preg_match($allow, $raw)) { http_response_code(400); exit('Target ditolak'); }

// jika path relatif (diawali /), jadikan full URL
if (!preg_match('~^https?://~i', $raw)) {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $raw = $scheme.'://'.$host.$raw;
}

header('Location: '.$raw, true, 302);
exit;
