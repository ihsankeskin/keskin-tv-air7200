<?php
// Air 7200 KESKIN TV — Opera 12 Native LedVision Portal & Monitor Bridge (dijinova.net/tv/ledvision.php)
require_once __DIR__ . '/api.php';
$s = load_settings();
$target = trim($_GET['url'] ?? ($s['ledvision_url'] ?? 'https://mon.ledvision.com.tr/output/pair.php'));
if ($target === '') $target = 'https://mon.ledvision.com.tr/output/pair.php';
if (!preg_match('#^https?://#i', $target)) $target = 'https://' . ltrim($target, '/');
$backCode = intval($s['keymap']['BACK'] ?? 1288);
$homeCode = intval($s['keymap']['HOME'] ?? 774);
$okCode   = intval($s['keymap']['OK'] ?? 700);
$yelCode  = intval($s['keymap']['YELLOW'] ?? 1044);
$leftCode = intval($s['keymap']['LEFT'] ?? 1282);
$rightCode= intval($s['keymap']['RIGHT'] ?? 1283);

$p = parse_url($target);
$origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? 'mon.ledvision.com.tr');
if (!empty($p['port'])) $origin .= ':' . $p['port'];
$targetDir = rtrim(dirname($p['path'] ?? '/'), '/');
$pairingApi = $origin . '/api/pairing.php';

// 0. Crisp Vector SVG Icon Endpoint for Opera 9.80/12 (2013 OpenSans lacks emojis/FA/Bitcoin/TL glyphs)
if (isset($_GET['icon'])) {
    $ic = preg_replace('/[^a-z0-9_-]/', '', strtolower($_GET['icon']));
    $svgs = [
        'sun' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="14" fill="#fbbf24"/><g stroke="#fbbf24" stroke-width="4" stroke-linecap="round"><line x1="32" y1="6" x2="32" y2="13"/><line x1="32" y1="51" x2="32" y2="58"/><line x1="6" y1="32" x2="13" y2="32"/><line x1="51" y1="32" x2="58" y2="32"/><line x1="13.6" y1="13.6" x2="18.5" y2="18.5"/><line x1="45.5" y1="45.5" x2="50.4" y2="50.4"/><line x1="50.4" y1="13.6" x2="45.5" y2="18.5"/><line x1="18.5" y1="45.5" x2="13.6" y2="50.4"/></g></svg>',
        'partly' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="24" cy="24" r="11" fill="#fbbf24"/><g stroke="#fbbf24" stroke-width="3.2" stroke-linecap="round"><line x1="24" y1="6" x2="24" y2="10"/><line x1="6" y1="24" x2="10" y2="24"/><line x1="11" y1="11" x2="14" y2="14"/><line x1="37" y1="11" x2="34" y2="14"/></g><path d="M22 48h26a10 10 0 0 0 1-19.9A13 13 0 0 0 24.5 25 9.5 9.5 0 0 0 22 48z" fill="#e2e8f0" stroke="#94a3b8" stroke-width="1.5"/></svg>',
        'cloud' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path d="M18 48h30a11 11 0 0 0 1-21.9A15 15 0 0 0 20.5 22 11 11 0 0 0 18 48z" fill="#cbd5e1" stroke="#94a3b8" stroke-width="2"/></svg>',
        'rain' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path d="M17 39h30a10 10 0 0 0 1-19.9A13.5 13.5 0 0 0 21.5 16 10 10 0 0 0 17 39z" fill="#94a3b8"/><g stroke="#38bdf8" stroke-width="3.5" stroke-linecap="round"><line x1="22" y1="45" x2="19" y2="55"/><line x1="33" y1="45" x2="30" y2="55"/><line x1="44" y1="45" x2="41" y2="55"/></g></svg>',
        'wind' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" fill="none" stroke="#4ade80" stroke-width="2.6" stroke-linecap="round"><path d="M4 12h16a4 4 0 1 0-4-4"/><path d="M4 18h21a3.5 3.5 0 1 1-3.5 3.5"/><path d="M4 24h10"/></svg>',
        'calendar' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
        'chart' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#4ade80" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 17 9 11 13 15 21 7"/><polyline points="15 7 21 7 21 13"/></svg>',
        'bars' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#38bdf8"><rect x="3" y="12" width="4" height="9" rx="1"/><rect x="10" y="7" width="4" height="14" rx="1"/><rect x="17" y="3" width="4" height="18" rx="1"/></svg>',
        'gold' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><ellipse cx="12" cy="8" rx="8" ry="3.5" fill="#fbbf24"/><path d="M4 8v4c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5V8" fill="none" stroke="#f59e0b" stroke-width="2"/><path d="M4 12v4c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5v-4" fill="none" stroke="#fbbf24" stroke-width="2"/></svg>',
        'btc' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="#f59e0b"/><text x="12" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="bold" font-size="13" fill="#0f172a">B</text></svg>',
        'eth' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><polygon points="12,2 5,12 12,16 19,12" fill="#38bdf8"/><polygon points="12,22 5,14 12,18 19,14" fill="#0284c7"/></svg>',
        'crown' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M3 18h18l-2-11-4.5 4.5L12 5 9.5 11.5 5 7 3 18z" fill="#fbbf24"/></svg>',
        'up' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><polygon points="8,3 14,12 2,12" fill="#4ade80"/></svg>',
        'down' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><polygon points="8,13 14,4 2,4" fill="#f87171"/></svg>',
        'clock' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#fbbf24" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14" stroke-linecap="round"/></svg>',
        'building' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2"><rect x="4" y="3" width="16" height="18" rx="1.5"/><line x1="9" y1="8" x2="10" y2="8"/><line x1="14" y1="8" x2="15" y2="8"/><line x1="9" y1="13" x2="10" y2="13"/><line x1="14" y1="13" x2="15" y2="13"/><rect x="10" y="17" width="4" height="4"/></svg>',
        'sparkles' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2l2.2 6.8L21 11l-6.8 2.2L12 20l-2.2-6.8L3 11l6.8-2.2z" fill="#38bdf8"/></svg>',
        'news' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#f87171" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="9" x2="17" y2="9"/><line x1="7" y1="13" x2="13" y2="13"/><line x1="7" y1="17" x2="15" y2="17"/></svg>',
        'bullhorn' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#38bdf8"><path d="M3 10v4h4l8 5V5l-8 5H3zm15.5 2a3.5 3.5 0 0 0-1.5-2.9v5.8a3.5 3.5 0 0 0 1.5-2.9z"/></svg>'
    ];
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    echo $svgs[$ic] ?? $svgs['sparkles'];
    exit;
}

function lv_resolve_proxy_img($rawUrl, $origin, $targetDir) {
    $u = trim($rawUrl);
    if ($u === '' || stripos($u, 'data:') === 0 || stripos($u, 'img.php?') !== false || stripos($u, 'ledvision.php?') !== false) return $u;
    if (strpos($u, '//') === 0) $u = 'https:' . $u;
    elseif ($u[0] === '/') $u = $origin . $u;
    elseif (!preg_match('#^https?://#i', $u)) $u = $origin . ($targetDir !== '' ? $targetDir : '') . '/' . ltrim($u, './');
    $b64 = rtrim(strtr(base64_encode($u), '+/', '-_'), '=');
    return 'img.php?u=' . rawurlencode($b64);
}

// 1. Server-side TLS 1.3 Bridge for LedVision Pairing API (request_code & check_status)
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store');
    $apiAct = $_GET['api'];
    if ($apiAct === 'request_code') {
        $ch = curl_init($pairingApi);
        $post = [
            'action' => 'request_code',
            'resolution' => $_POST['resolution'] ?? $_GET['resolution'] ?? '1280x720',
            'device_info' => $_POST['device_info'] ?? 'AirTies Air 7200 / KESKIN TV'
        ];
        if (!empty($_POST['existing_code'])) $post['existing_code'] = $_POST['existing_code'];
        elseif (!empty($_GET['existing_code'])) $post['existing_code'] = $_GET['existing_code'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; AirTies Air 7200) AppleWebKit/537.36'
        ]);
        $out = curl_exec($ch);
        curl_close($ch);
        echo $out ?: json_encode(['status' => 'error']);
        exit;
    }
    if ($apiAct === 'check_status') {
        $code = preg_replace('/[^A-Za-z0-9]/', '', $_GET['code'] ?? '');
        list($out, , ) = curl_fetch($pairingApi . '?action=check_status&code=' . rawurlencode($code) . '&_t=' . time(), 8);
        echo $out ?: json_encode(['status' => 'pending']);
        exit;
    }
    exit;
}

// 2. If target is NOT pair.php (e.g., mon.php?token=... or custom dashboard URL), fetch & render natively for Opera 12!
$isPairPage = (stripos($target, 'pair.php') !== false);
if (!$isPairPage) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache, no-store');
    list($rawHtml, $code, ) = curl_fetch($target, 12);

    // Check if it is a LedVision mon.php slide dashboard
    if ($rawHtml && stripos($rawHtml, 'mon-slide') !== false) {
        $brandTitle = 'LedVision Monitör';
        if (preg_match('/class="mon-brand-title"[^>]*>(.*?)<\/span>/is', $rawHtml, $m)) {
            $brandTitle = trim(strip_tags($m[1]));
        } elseif (preg_match('/<title>(.*?)<\/title>/is', $rawHtml, $m)) {
            $brandTitle = trim(strip_tags($m[1]));
        }
        $tickerText = 'LedVision Canlı Pano • KESKIN TV';
        if (preg_match('/class="ticker-marquee"[^>]*>(.*?)<\/div>/is', $rawHtml, $m)) {
            $tickerText = trim(strip_tags($m[1]));
            $tickerText = str_replace(["\xEF\xB8\x8F", '🚀', '₺'], ['', '• ', 'TL'], $tickerText);
        }

        // Extract all <section class="mon-slide" ...>...</section>
        $slides = [];
        if (preg_match_all('/<section\b([^>]*class="[^"]*mon-slide[^"]*"[^>]*)>(.*?)<\/section>/is', $rawHtml, $sm, PREG_SET_ORDER)) {
            foreach ($sm as $srow) {
                $attrs = $srow[1];
                $inner = $srow[2];
                $dur = 10;
                if (preg_match('/data-duration="(\d+)"/i', $attrs, $dm)) $dur = max(4, intval($dm[1]));
                $stype = 'generic';
                if (preg_match('/data-type="([^"]+)"/i', $attrs, $tm)) $stype = strtolower(trim($tm[1]));

                // Proxy ALL images (absolute, protocol-relative, or relative) and CSS url() through img.php
                $clean = preg_replace_callback('/\bsrc=(["\'])([^"\']+)\1/i', function($im) use ($origin, $targetDir) {
                    return 'src="' . lv_resolve_proxy_img($im[2], $origin, $targetDir) . '"';
                }, $inner);
                $clean = preg_replace_callback('/url\(\s*(["\']?)([^)"\']+)\1\s*\)/i', function($im) use ($origin, $targetDir) {
                    return 'url("' . lv_resolve_proxy_img($im[2], $origin, $targetDir) . '")';
                }, $clean);

                // Map FontAwesome icons to crisp vector SVG <img> icons (2013 OpenSans has no FA/emoji/Bitcoin/arrow glyphs)
                $icImg = function($name, $cls = 'lv-ic') {
                    return '<img class="' . $cls . '" src="ledvision.php?icon=' . $name . '" alt="">';
                };
                $iconMap = [
                    'fa-dollar-sign' => '<span class="fi fi-green">$</span>',
                    'fa-euro-sign' => '<span class="fi fi-cyan">&euro;</span>',
                    'fa-sterling-sign' => '<span class="fi fi-amber">&pound;</span>',
                    'fa-coins' => '<span class="fi fi-amber">' . $icImg('gold', 'lv-ic-sm') . '</span>',
                    'fa-chart-simple' => '<span class="fi fi-cyan">' . $icImg('bars', 'lv-ic-sm') . '</span>',
                    'fa-chart-line' => $icImg('chart', 'lv-ic-ttl'),
                    'fa-bitcoin' => '<span class="fi fi-amber">' . $icImg('btc', 'lv-ic-sm') . '</span>',
                    'fa-ethereum' => '<span class="fi fi-cyan">' . $icImg('eth', 'lv-ic-sm') . '</span>',
                    'fa-crown' => '<span class="fi fi-amber">' . $icImg('crown', 'lv-ic-sm') . '</span>',
                    'fa-arrow-trend-up' => $icImg('up', 'lv-ic-arr'),
                    'fa-arrow-trend-down' => $icImg('down', 'lv-ic-arr'),
                    'fa-clock' => $icImg('clock', 'lv-ic-inline'),
                    'fa-building' => $icImg('building', 'lv-ic-inline'),
                    'fa-sparkles' => $icImg('sparkles', 'lv-ic-inline'),
                    'fa-cloud-sun' => $icImg('partly', 'lv-ic-ttl'),
                    'fa-calendar-days' => $icImg('calendar', 'lv-ic-inline'),
                    'fa-wind' => $icImg('wind', 'lv-ic-aqi'),
                    'fa-newspaper' => $icImg('news', 'lv-ic-ttl'),
                    'fa-bullhorn' => $icImg('bullhorn', 'lv-ic-inline')
                ];
                $clean = preg_replace_callback('/<i\b[^>]*class="([^"]*)"[^>]*><\/i>/is', function($im) use ($iconMap) {
                    foreach ($iconMap as $cls => $rep) {
                        if (stripos($im[1], $cls) !== false) return $rep;
                    }
                    return '';
                }, $clean);
                $clean = preg_replace('/<i\b[^>]*><\/i>/is', '', $clean);

                // Replace weather & UI emojis with crisp vector SVG <img> icons (strip variation selector U+FE0F first)
                $clean = str_replace("\xEF\xB8\x8F", '', $clean);
                $clean = str_replace(
                    ['☀', '🌤', '⛅', '🌧', '☁', '🚀', '₺'],
                    [
                        $icImg('sun', 'lv-ic-wx'),
                        $icImg('partly', 'lv-ic-wx'),
                        $icImg('partly', 'lv-ic-wx'),
                        $icImg('rain', 'lv-ic-wx'),
                        $icImg('cloud', 'lv-ic-wx'),
                        $icImg('bullhorn', 'lv-ic-inline'),
                        'TL'
                    ],
                    $clean
                );
                // Replace CSS variables with explicit Opera 12 hex colors
                $clean = str_replace(
                    ['var(--color-primary)', 'var(--color-accent)', 'var(--text-main)', 'var(--text-muted)'],
                    ['#06b6d4', '#8b5cf6', '#f8fafc', '#94a3b8'],
                    $clean
                );
                $slides[] = ['type' => $stype, 'duration' => $dur, 'html' => $clean];
            }
        }
        ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta charset="utf-8">
<title><?php echo htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8'); ?></title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body {
    width: 1280px; height: 720px; overflow: hidden;
    background: #070d19; color: #f8fafc;
    font-family: "Open Sans", Arial, sans-serif;
  }
  .mon-top {
    position: absolute; left: 0; top: 0; right: 0; height: 64px;
    background: #0e172a; border-bottom: 1px solid #243652; padding: 12px 32px;
  }
  .mon-brand { float: left; font-size: 24px; font-weight: bold; color: #ffffff; line-height: 40px; }
  .mon-badge {
    display: inline-block; margin-left: 12px; padding: 3px 12px; border-radius: 12px;
    background: #0c3547; border: 1px solid #38bdf8; color: #7dd3fc; font-size: 13px; vertical-align: middle;
  }
  .mon-clock-wrap { float: right; text-align: right; line-height: 1.15; }
  .mon-time { font-size: 26px; font-weight: bold; color: #38bdf8; letter-spacing: 1px; }
  .mon-date { font-size: 12px; color: #94a3b8; }

  .prog-bg { position: absolute; left: 0; top: 64px; right: 0; height: 4px; background: #142238; }
  #prog-fill { height: 4px; width: 0%; background: #38bdf8; }

  .stage {
    position: absolute; left: 32px; top: 80px; right: 32px; bottom: 58px; overflow: hidden;
  }
  .lv-slide { display: none; width: 1216px; height: 582px; overflow: hidden; }
  .lv-slide.active { display: block; }

  /* Opera 12 Native Desktop-Parity Styling for Mon Vision Widgets */
  .widget-wrapper { width: 1216px; height: 582px; padding: 6px 0; overflow: hidden; }
  .widget-title {
    font-size: 26px; font-weight: bold; color: #f8fafc; margin-bottom: 18px;
    border-bottom: 1px solid #1e293b; padding-bottom: 10px; letter-spacing: 0.3px;
  }
  .fi {
    display: inline-block; width: 32px; height: 32px; line-height: 30px; text-align: center;
    border-radius: 8px; font-size: 16px; font-weight: bold; float: right;
  }
  .fi-green { background: #0d2e24; border: 1px solid #10b981; color: #4ade80; }
  .fi-cyan  { background: #0c2c3d; border: 1px solid #06b6d4; color: #38bdf8; }
  .fi-amber { background: #33240d; border: 1px solid #f59e0b; color: #fbbf24; }
  .lv-ic-sm { width: 18px; height: 18px; vertical-align: middle; margin-top: 5px; }
  .lv-ic-ttl { width: 26px; height: 26px; vertical-align: middle; margin-right: 10px; }
  .lv-ic-inline { width: 18px; height: 18px; vertical-align: middle; margin-right: 6px; }
  .lv-ic-arr { width: 12px; height: 12px; vertical-align: middle; margin-right: 5px; }
  .lv-ic-aqi { width: 34px; height: 34px; vertical-align: middle; margin-top: 13px; }
  .lv-ic-wx { width: 36px; height: 36px; vertical-align: middle; }
  .weather-icon-dynamic .lv-ic-wx { width: 84px; height: 84px; margin: 4px auto; display: block; }

  /* Bootstrap utility shims for Opera 12 */
  .fw-bold { font-weight: bold; }
  .d-block { display: block; }
  .text-center { text-align: center; }
  .text-uppercase { text-transform: uppercase; }
  .small { font-size: 13px; }
  .extra-small { font-size: 11px; color: #94a3b8; }
  .fs-2 { font-size: 32px; display: block; margin: 8px 0; }
  .fs-4 { font-size: 20px; color: #ffffff; }
  .fs-5 { font-size: 18px; }
  .mb-0 { margin-bottom: 0; }
  .mb-1 { margin-bottom: 6px; }
  .mb-2 { margin-bottom: 10px; }
  .mb-3 { margin-bottom: 14px; }
  .my-2 { margin: 8px 0; }
  .pt-2 { padding-top: 8px; }
  .pt-3 { padding-top: 12px; }
  .p-4  { padding: 20px 24px; }
  .border-top { border-top: 1px solid #243652; }
  .text-success { color: #4ade80; font-weight: bold; }
  .text-danger { color: #f87171; font-weight: bold; }
  .text-warning { color: #fbbf24; }
  .text-info { color: #06b6d4; }
  .text-muted { color: #94a3b8; }
  .text-white { color: #ffffff; }
  .text-light { color: #e2e8f0; }

  /* SLIDE 0: Datetime Hero */
  .datetime-hero { text-align: center; padding-top: 42px; }
  .big-clock { font-size: 108px; font-weight: bold; color: #ffffff; letter-spacing: 4px; line-height: 1.05; margin-bottom: 10px; }
  .big-date { font-size: 26px; color: #94a3b8; margin-bottom: 34px; }
  .office-card {
    display: inline-block; width: 860px; padding: 28px 36px; border-radius: 20px;
    background: #111827; border: 1px solid #263854; border-top: 2px solid #06b6d4;
  }
  .office-card h3 { font-size: 28px; color: #06b6d4; margin-bottom: 8px; }
  .office-card p { font-size: 18px; color: #94a3b8; margin-bottom: 16px; }
  .office-card span { display: inline-block; margin: 0 16px; font-size: 15px; color: #e2e8f0; }

  /* SLIDE 1: Weather 2-Column Desktop Grid */
  .weather-grid { width: 1216px; overflow: hidden; }
  .weather-main-card {
    float: left; width: 416px; height: 470px; padding: 26px 22px; border-radius: 20px;
    background: #111827; border: 1px solid #263854; border-top: 2px solid #06b6d4;
    text-align: center; margin-right: 22px;
  }
  .weather-icon-dynamic { font-size: 76px !important; line-height: 86px; }
  .weather-temp { font-size: 66px; font-weight: bold; color: #ffffff; margin: 4px 0; line-height: 1.05; }
  .weather-desc { font-size: 22px !important; color: #06b6d4; font-weight: bold; margin-bottom: 22px; }
  .weather-metrics { width: 100%; overflow: hidden; margin-top: 10px; }
  .metric-pill {
    float: left; width: 116px; padding: 12px 6px; margin-right: 10px; border-radius: 12px;
    background: #0b1220; border: 1px solid #1e2f4a; text-align: center;
  }
  .metric-pill:last-child { margin-right: 0; }
  .weather-grid > div:last-child { float: left; width: 778px; }
  .weather-grid .home-card {
    background: #111827; border: 1px solid #263854; border-top: 2px solid #385073;
    border-radius: 20px; padding: 24px 26px; margin-bottom: 20px; min-height: 0;
  }
  .weather-grid .home-card h5 { font-size: 20px; margin-bottom: 18px; }
  .weather-grid .home-card h6 { font-size: 14px; font-weight: normal; }
  .weather-grid .home-card h3 { font-size: 32px; margin-top: 6px; }
  .weather-grid .text-center > div {
    display: inline-block; width: 132px; padding: 14px 6px; margin: 0 4px;
    border-radius: 14px; background: #0b1220; border: 1px solid #1e2f4a; vertical-align: top;
  }
  .weather-grid .rounded-circle {
    float: right; width: 64px; height: 64px; line-height: 60px; text-align: center;
    border-radius: 32px; background: #0d2e24; border: 1px solid #10b981; margin-top: -54px;
  }

  /* SLIDE 2: Market / Finance 4x2 Desktop Grid */
  .market-cards-grid, .market-grid { width: 1232px; overflow: hidden; }
  .market-box {
    float: left; width: 292px; height: 220px; padding: 22px 22px; margin: 0 16px 16px 0;
    border-radius: 18px; background: #111827; border: 1px solid #263854; border-top: 2px solid #385073;
  }
  .market-box .d-flex { overflow: hidden; font-size: 16px; margin-bottom: 18px; }
  .market-price { font-size: 38px; font-weight: bold; color: #ffffff; margin: 14px 0 16px 0; letter-spacing: -0.5px; }
  .market-box .small { font-size: 16px; }

  /* SLIDE 3: News RSS 2-Column Desktop Split */
  .row { width: 1236px; overflow: hidden; }
  .col-md-6 { float: left; width: 598px; margin-right: 20px; }
  .row .home-card {
    background: #111827; border: 1px solid #263854; border-top: 2px solid #ef4444;
    border-radius: 20px; padding: 28px; height: 470px; position: relative;
  }
  .row .home-card h3 { font-size: 28px !important; color: #ffffff; margin: 16px 0; line-height: 1.32; }
  .row .home-card p { font-size: 17px !important; color: #94a3b8; line-height: 1.55; }
  .row .home-card .border-top {
    position: absolute; left: 28px; right: 28px; bottom: 24px; padding-top: 14px; font-size: 14px;
  }
  .badge {
    display: inline-block; padding: 5px 12px; border-radius: 8px;
    background: #dc2626; color: #ffffff; font-size: 13px; font-weight: bold;
  }
  .bg-secondary { background: #1e293b; border: 1px solid #334155; color: #cbd5e1; }
  .server-item {
    background: #111827; border: 1px solid #263854; border-left: 4px solid #06b6d4;
    border-radius: 14px; padding: 18px 20px; margin-bottom: 16px; height: 146px; overflow: hidden;
  }
  .server-item strong { font-size: 19px; color: #ffffff; display: block; margin-bottom: 8px; line-height: 1.3; }
  .server-item small { font-size: 14px; color: #94a3b8; display: block; margin-bottom: 10px; }
  .server-item .badge { float: right; margin-top: -28px; }

  .mon-ticker {
    position: absolute; left: 0; right: 0; bottom: 0; height: 48px;
    background: #0e172a; border-top: 1px solid #243652; padding: 10px 28px;
  }
  .tk-lbl {
    float: left; padding: 4px 12px; border-radius: 8px; margin-right: 14px;
    background: #0284c7; color: #fff; font-size: 13px; font-weight: bold;
  }
  .tk-txt {
    float: left; width: 820px; font-size: 16px; color: #e2e8f0; line-height: 28px;
    white-space: nowrap; overflow: hidden;
  }
  .tk-ctrl { float: right; font-size: 13px; color: #94a3b8; line-height: 28px; }
</style>
</head>
<body>
  <div class="mon-top">
    <div class="mon-brand">
      <?php echo htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8'); ?>
      <span class="mon-badge" id="slide-ind">Slayt 1 / <?php echo max(1, count($slides)); ?></span>
    </div>
    <div class="mon-clock-wrap">
      <div class="mon-time" id="topClock">--:--:--</div>
      <div class="mon-date" id="topDate">--</div>
    </div>
  </div>
  <div class="prog-bg"><div id="prog-fill"></div></div>

  <div class="stage">
    <?php if (count($slides) > 0): ?>
      <?php foreach ($slides as $idx => $sl): ?>
        <div class="lv-slide<?php echo $idx === 0 ? ' active' : ''; ?>" id="lv-s-<?php echo $idx; ?>" data-dur="<?php echo $sl['duration']; ?>">
          <?php echo $sl['html']; ?>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="lv-slide active" id="lv-s-0" data-dur="15">
        <div class="datetime-hero">
          <div class="big-clock" id="fallback-clock">--:--</div>
          <div class="office-card"><h3><?php echo htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8'); ?></h3><p>Pano içeriği yükleniyor...</p></div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="mon-ticker">
    <span class="tk-lbl">DUYURU</span>
    <div class="tk-txt"><?php echo htmlspecialchars($tickerText, ENT_QUOTES, 'UTF-8'); ?></div>
    <div class="tk-ctrl">&lt; / &gt; Slayt • OK Duraklat • SARI Yenile • GERİ Menü</div>
  </div>

<script>
  var TOTAL = <?php echo max(1, count($slides)); ?>;
  var BACK_CODE = <?php echo $backCode; ?>;
  var HOME_CODE = <?php echo $homeCode; ?>;
  var OK_CODE   = <?php echo $okCode; ?>;
  var YEL_CODE  = <?php echo $yelCode; ?>;
  var LEFT_CODE = <?php echo $leftCode; ?>;
  var RIGHT_CODE= <?php echo $rightCode; ?>;
  var curIdx = 0;
  var paused = false;
  var elapsed = 0;
  var curDur = 10;

  function pad(n) { return n < 10 ? "0" + n : "" + n; }
  function updateClocks() {
    var d = new Date();
    var hm = pad(d.getHours()) + ":" + pad(d.getMinutes());
    var ss = pad(d.getSeconds());
    var tc = document.getElementById("topClock");
    if (tc) tc.innerHTML = hm + ":" + ss;
    var days = ["Pazar","Pazartesi","Salı","Çarşamba","Perşembe","Cuma","Cumartesi"];
    var months = ["Ocak","Şubat","Mart","Nisan","Mayıs","Haziran","Temmuz","Ağustos","Eylül","Ekim","Kasım","Aralık"];
    var dstr = d.getDate() + " " + months[d.getMonth()] + " " + d.getFullYear() + ", " + days[d.getDay()];
    var td = document.getElementById("topDate");
    if (td) td.innerHTML = dstr;

    // Update in-slide big clocks if present
    var hms = document.getElementsByTagName("span");
    for (var i = 0; i < hms.length; i++) {
      var cn = hms[i].className || "";
      if (cn.indexOf("hour-min") !== -1) hms[i].innerHTML = hm;
      else if (cn.indexOf("sec-span") !== -1) hms[i].innerHTML = ss;
    }
    var divs = document.getElementsByTagName("div");
    for (var j = 0; j < divs.length; j++) {
      if ((divs[j].className || "").indexOf("full-turkish-date") !== -1) divs[j].innerHTML = dstr;
    }
  }

  function showSlide(idx) {
    if (TOTAL <= 0) return;
    curIdx = (idx + TOTAL) % TOTAL;
    for (var i = 0; i < TOTAL; i++) {
      var el = document.getElementById("lv-s-" + i);
      if (el) el.className = (i === curIdx) ? "lv-slide active" : "lv-slide";
    }
    var curEl = document.getElementById("lv-s-" + curIdx);
    curDur = curEl ? (parseInt(curEl.getAttribute("data-dur"), 10) || 10) : 10;
    elapsed = 0;
    var ind = document.getElementById("slide-ind");
    if (ind) ind.innerHTML = (paused ? "DURAKLATILDI • " : "") + "Slayt " + (curIdx + 1) + " / " + TOTAL;
    var pf = document.getElementById("prog-fill");
    if (pf) pf.style.width = "0%";
  }

  updateClocks();
  showSlide(0);
  setInterval(function() {
    updateClocks();
    if (!paused && TOTAL > 1) {
      elapsed++;
      var pf = document.getElementById("prog-fill");
      if (pf) pf.style.width = Math.min(100, Math.round((elapsed / curDur) * 100)) + "%";
      if (elapsed >= curDur) showSlide(curIdx + 1);
    }
  }, 1000);
  // Auto-refresh live dashboard data every 5 minutes
  setTimeout(function() { window.location.reload(); }, 300000);

  document.onkeydown = function(e) {
    var k = e.keyCode || e.which;
    if (e.preventDefault) e.preventDefault();
    if (k === BACK_CODE || k === HOME_CODE || k === 1288 || k === 774 || k === 27 || k === 8) {
      window.location.href = "./"; return false;
    }
    if (k === LEFT_CODE || k === 1282 || k === 37) { showSlide(curIdx - 1); return false; }
    if (k === RIGHT_CODE || k === 1283 || k === 39) { showSlide(curIdx + 1); return false; }
    if (k === OK_CODE || k === 700 || k === 13) { paused = !paused; showSlide(curIdx); return false; }
    if (k === YEL_CODE || k === 1044 || k === 114) { window.location.reload(); return false; }
    return false;
  };
</script>
</body>
</html>
<?php
        exit;
    }

    // Generic custom URL proxy fallback (with KESKIN TV BACK/HOME return injection)
    if ($rawHtml) {
        $baseTag = '<base href="' . htmlspecialchars($origin . '/', ENT_QUOTES, 'UTF-8') . '">';
        $backJs = '<script>document.onkeydown=function(e){var k=e.keyCode||e.which;if(k===' . $backCode . '||k===' . $homeCode . '||k===1288||k===774||k===27){window.location.href="' . htmlspecialchars((isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/', ENT_QUOTES, 'UTF-8') . '";return false;}};</script>';
        if (stripos($rawHtml, '<head>') !== false) {
            $rawHtml = str_ireplace('<head>', '<head>' . $baseTag, $rawHtml);
        }
        echo $rawHtml . $backJs;
        exit;
    }
    echo '<!DOCTYPE html><html><body style="background:#070d19;color:#fff;font-family:Arial;padding:40px;"><h2>LedVision Bağlantı Hatası</h2><p>URL: ' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . ' (HTTP ' . intval($code) . ')</p><p>GERİ tuşu ile KESKIN TV ana menüsüne dönebilirsiniz.</p><script>document.onkeydown=function(e){var k=e.keyCode||e.which;if(k===1288||k===774||k===27||k===700||k===13){window.location.href="./";}};</script></body></html>';
    exit;
}

// 3. Render 100% Opera 12 (2013 Presto ES5, zero Flexbox/Grid/CSS-vars) VJ Vision Pairing UI (pair.php)
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, no-store');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta charset="utf-8">
<title>VJ Vision DOOH Player | 7 Haneli Ekran Eşleştirme</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body {
    width: 1280px; height: 720px; overflow: hidden;
    background: #060913; color: #f8fafc;
    font-family: "Open Sans", Arial, sans-serif;
  }
  .wrap { position: absolute; left: 42px; top: 24px; right: 42px; bottom: 24px; }
  .top-bar {
    height: 62px; border-bottom: 1px solid #1e293b; padding-bottom: 10px;
  }
  .brand { float: left; font-size: 28px; font-weight: bold; color: #ffffff; letter-spacing: 1px; padding-top: 6px; }
  .brand-bolt { color: #f59e0b; margin-right: 8px; }
  .brand-badge {
    display: inline-block; margin-left: 12px; padding: 4px 12px; border-radius: 14px;
    background: #332208; border: 1px solid #f59e0b; color: #fbbf24; font-size: 13px; vertical-align: middle;
  }
  .clock-box { float: right; text-align: right; }
  .clock-time { font-size: 26px; font-weight: bold; color: #ffffff; }
  .clock-date { font-size: 13px; color: #94a3b8; }

  .stage {
    margin-top: 22px; background: #0f172a; border: 1px solid #263859;
    border-top: 2px solid #475569; border-radius: 22px; padding: 26px 36px; text-align: center;
  }
  .status-pill {
    display: inline-block; padding: 7px 20px; border-radius: 18px;
    background: #0c2a42; border: 1px solid #38bdf8; color: #38bdf8;
    font-size: 15px; font-weight: bold; margin-bottom: 14px;
  }
  .status-pill.paired { background: #064e3b; border-color: #10b981; color: #6ee7b7; }
  .title { font-size: 30px; font-weight: bold; color: #ffffff; margin-bottom: 8px; }
  .subtitle { font-size: 15px; color: #94a3b8; margin-bottom: 20px; }
  .subtitle b { color: #e2e8f0; }

  .code-table { margin: 0 auto 22px auto; border-collapse: separate; border-spacing: 14px 0; }
  .digit-box {
    width: 96px; height: 112px; text-align: center; vertical-align: middle;
    background: #17243b; border: 2px solid #f59e0b; border-radius: 16px;
    font-size: 54px; font-weight: bold; color: #fef08a;
  }
  .digit-box.paired { background: #064e3b; border-color: #10b981; color: #a7f3d0; }

  .inst-box {
    background: #080e1c; border: 1px solid #1e293b; border-radius: 16px; padding: 16px 22px;
    text-align: left;
  }
  .inst-table { width: 100%; border-collapse: collapse; }
  .step-row { font-size: 15px; color: #e2e8f0; padding: 6px 0; line-height: 1.4; }
  .step-num {
    display: inline-block; width: 24px; height: 24px; line-height: 24px; text-align: center;
    border-radius: 6px; background: #f59e0b; color: #000; font-weight: bold; font-size: 13px; margin-right: 10px;
  }
  .qr-card {
    width: 136px; background: #ffffff; border-radius: 12px; padding: 8px; text-align: center;
  }
  .qr-card img { width: 116px; height: 116px; display: block; margin: 0 auto; }
  .qr-card span { display: block; color: #0f172a; font-size: 11px; font-weight: bold; margin-top: 4px; }

  .foot-bar {
    position: absolute; left: 0; right: 0; bottom: 0; height: 42px;
    border-top: 1px solid #1e293b; padding-top: 12px; font-size: 13px; color: #94a3b8;
  }
  .fk {
    display: inline-block; padding: 2px 9px; border-radius: 6px;
    background: #1e293b; border: 1px solid #475569; color: #fff; font-weight: bold; margin-right: 4px;
  }
</style>
</head>
<body>
<div class="wrap">
  <div class="top-bar">
    <div class="brand">
      <span class="brand-bolt">⚡</span>VJ VISION<span class="brand-badge">DOOH PLAYER</span>
    </div>
    <div class="clock-box">
      <div class="clock-time" id="liveClock">--:--:--</div>
      <div class="clock-date" id="liveDate">Yükleniyor...</div>
    </div>
  </div>

  <div class="stage">
    <div class="status-pill" id="statusPill">● <span id="statusText">Sunucudan 7 Haneli Eşleştirme Kodu Alınıyor...</span></div>
    <div class="title">Ekran Eşleştirme Kodu</div>
    <div class="subtitle">Bu ekranı yönetmek için aşağıdaki kodu <b>LedVision Admin Paneli</b> ekranına girin veya QR kodu okutun.</div>

    <table class="code-table" id="codeBoxes">
      <tr>
        <td class="digit-box">-</td><td class="digit-box">-</td><td class="digit-box">-</td>
        <td class="digit-box">-</td><td class="digit-box">-</td><td class="digit-box">-</td><td class="digit-box">-</td>
      </tr>
    </table>

    <div class="inst-box">
      <table class="inst-table">
        <tr>
          <td style="vertical-align:middle; padding-right:20px;">
            <div class="step-row"><span class="step-num">1</span><b><?php echo htmlspecialchars($origin, ENT_QUOTES, 'UTF-8'); ?>/admin</b> adresine giriş yapın.</div>
            <div class="step-row"><span class="step-num">2</span><b>Ekranlar</b> menüsünden <b>Yeni Ekran Eşleştir</b> butonuna tıklayın.</div>
            <div class="step-row"><span class="step-num">3</span>Yukarıdaki 7 haneli kodu (<b id="inlineCodeText" style="color:#fbbf24;">-------</b>) girin; yayın otomatik başlayacaktır.</div>
          </td>
          <td style="width:144px; vertical-align:middle;">
            <div class="qr-card">
              <img id="qrImage" src="" alt="QR">
              <span>Hızlı Eşleştirme</span>
            </div>
          </td>
        </tr>
      </table>
    </div>
  </div>

  <div class="foot-bar">
    <span style="float:left;"><span class="fk">GERİ / MENÜ</span> KESKIN TV'ye Dön &nbsp;&nbsp; <span class="fk">OK / SARI</span> Yeni Kod Üret</span>
    <span style="float:right;">Son Kontrol: <b id="lastPollTime" style="color:#e2e8f0;">--:--:--</b> • Air 7200 Native Bridge</span>
  </div>
</div>

<script>
  var ORIGIN = <?php echo json_encode($origin); ?>;
  var BACK_CODE = <?php echo $backCode; ?>;
  var HOME_CODE = <?php echo $homeCode; ?>;
  var OK_CODE   = <?php echo $okCode; ?>;
  var YEL_CODE  = <?php echo $yelCode; ?>;
  var STORAGE_KEY = "vj_dooh_pair_code_v1";
  var currentCode = "";
  var isRedirecting = false;
  try { if (window.localStorage) currentCode = window.localStorage.getItem(STORAGE_KEY) || ""; } catch (e) {}

  function b64url(s) {
    try { return btoa(unescape(encodeURIComponent(s))).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, ""); } catch (e) { return ""; }
  }

  function updateClock() {
    var d = new Date();
    var hh = d.getHours(), mm = d.getMinutes(), ss = d.getSeconds();
    document.getElementById("liveClock").innerHTML = (hh < 10 ? "0" : "") + hh + ":" + (mm < 10 ? "0" : "") + mm + ":" + (ss < 10 ? "0" : "") + ss;
    var days = ["Pazar","Pazartesi","Salı","Çarşamba","Perşembe","Cuma","Cumartesi"];
    var months = ["Ocak","Şubat","Mart","Nisan","Mayıs","Haziran","Temmuz","Ağustos","Eylül","Ekim","Kasım","Aralık"];
    document.getElementById("liveDate").innerHTML = d.getDate() + " " + months[d.getMonth()] + " " + d.getFullYear() + ", " + days[d.getDay()];
  }
  updateClock();
  setInterval(updateClock, 5000);

  function renderCodeBoxes(code, paired) {
    var clean = String(code || "-------").toUpperCase();
    while (clean.length < 7) clean += "-";
    clean = clean.substr(0, 7);
    var cls = paired ? "digit-box paired" : "digit-box";
    var row = "<tr>";
    for (var i = 0; i < 7; i++) row += '<td class="' + cls + '">' + clean.charAt(i) + '</td>';
    row += "</tr>";
    document.getElementById("codeBoxes").innerHTML = row;
    document.getElementById("inlineCodeText").innerHTML = clean;
    var adminPairUrl = ORIGIN + "/admin/screens/screens?pair_code=" + encodeURIComponent(clean);
    var qrRemote = "https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=" + encodeURIComponent(adminPairUrl);
    document.getElementById("qrImage").src = "img.php?u=" + encodeURIComponent(b64url(qrRemote));
  }

  function xhrJson(url, cb) {
    var x = new XMLHttpRequest();
    x.open("GET", url, true);
    x.onreadystatechange = function() {
      if (x.readyState === 4) {
        var d = null;
        try { d = JSON.parse(x.responseText); } catch (e) {}
        if (cb) cb(x.status, d);
      }
    };
    x.send(null);
  }

  function requestPairingCode(forceNew) {
    if (forceNew) {
      currentCode = "";
      try { if (window.localStorage) window.localStorage.removeItem(STORAGE_KEY); } catch (e) {}
      document.getElementById("statusText").innerHTML = "Yeni 7 haneli kod üretiliyor...";
    }
    var u = "ledvision.php?api=request_code&resolution=1280x720" + (currentCode && !forceNew ? ("&existing_code=" + encodeURIComponent(currentCode)) : "") + "&_t=" + (new Date().getTime());
    xhrJson(u, function(st, d) {
      if (d && d.status === "success" && d.code) {
        currentCode = d.code;
        try { if (window.localStorage) window.localStorage.setItem(STORAGE_KEY, currentCode); } catch (e) {}
        renderCodeBoxes(currentCode, false);
        document.getElementById("statusText").innerHTML = "Eşleştirme Bekleniyor • 4 Saniyede Bir Otomatik Kontrol Ediliyor";
      } else {
        document.getElementById("statusText").innerHTML = "Kod alınamadı, tekrar deneniyor...";
      }
    });
  }

  function checkPairingStatus() {
    if (!currentCode || isRedirecting) return;
    xhrJson("ledvision.php?api=check_status&code=" + encodeURIComponent(currentCode) + "&_t=" + (new Date().getTime()), function(st, d) {
      var now = new Date();
      var hh = now.getHours(), mm = now.getMinutes(), ss = now.getSeconds();
      document.getElementById("lastPollTime").innerHTML = (hh < 10 ? "0" : "") + hh + ":" + (mm < 10 ? "0" : "") + mm + ":" + (ss < 10 ? "0" : "") + ss;
      if (!d) return;
      if (d.status === "paired" && d.redirect_url) {
        isRedirecting = true;
        renderCodeBoxes(currentCode, true);
        document.getElementById("statusPill").className = "status-pill paired";
        document.getElementById("statusText").innerHTML = "EŞLEŞTİRİLDİ (" + (d.screen_name || "Ekran") + ") • Yayına Yönlendiriliyor...";
        setTimeout(function() { window.location.href = "ledvision.php?url=" + encodeURIComponent(d.redirect_url); }, 1000);
      } else if (d.status === "expired" || d.status === "not_found") {
        requestPairingCode(true);
      }
    });
  }

  document.onkeydown = function(e) {
    var k = e.keyCode || e.which;
    if (e.preventDefault) e.preventDefault();
    if (k === BACK_CODE || k === HOME_CODE || k === 1288 || k === 774 || k === 27 || k === 8) {
      window.location.href = "./";
      return false;
    }
    if (k === OK_CODE || k === YEL_CODE || k === 700 || k === 13 || k === 1044) {
      requestPairingCode(true);
      return false;
    }
    return false;
  };

  requestPairingCode(false);
  setInterval(checkPairingStatus, 4000);
</script>
</body>
</html>
