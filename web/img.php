<?php
// Plain-HTTP Poster/Image Proxy for Air 7200 Opera 12 (TLS 1.2/1.3 incompatible)
$u = trim($_GET['u'] ?? '');
if ($u === '') { http_response_code(400); exit; }

// Accept either raw http(s) URL or base64url encoded URL
if (stripos($u, 'http://') !== 0 && stripos($u, 'https://') !== 0) {
    $dec = base64_decode(strtr($u, '-_', '+/'), true);
    if ($dec !== false) $u = $dec;
}
if (stripos($u, 'http://') !== 0 && stripos($u, 'https://') !== 0) {
    http_response_code(400);
    exit;
}

// Downscale huge TMDB original posters to w300 for instant MIPS loading (~20KB instead of 4MB!)
$u = str_replace('image.tmdb.org/t/p/original/', 'image.tmdb.org/t/p/w300/', $u);
$u = str_replace('image.tmdb.org/t/p/w500/', 'image.tmdb.org/t/p/w300/', $u);

$ch = curl_init($u);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 6,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
]);
$data = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'image/jpeg';
curl_close($ch);

if ($data === false || $code < 200 || $code >= 400 || strlen($data) < 64) {
    http_response_code(404);
    exit;
}

// Convert WebP to JPEG on-the-fly for Air 7200 Opera 9.80 (no WebP decoder)
if ((stripos($ctype, 'webp') !== false || preg_match('/\.webp(\?|$)/i', $u)) && function_exists('imagecreatefromwebp')) {
    $im = @imagecreatefromwebp('data://image/webp;base64,' . base64_encode($data));
    if ($im) {
        ob_start();
        imagejpeg($im, null, 85);
        $jpg = ob_get_clean();
        imagedestroy($im);
        if ($jpg && strlen($jpg) > 64) {
            $data = $jpg;
            $ctype = 'image/jpeg';
        }
    }
}

header('Content-Type: ' . $ctype);
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . strlen($data));
echo $data;
