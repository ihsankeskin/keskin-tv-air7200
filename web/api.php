<?php
// Air 7200 Glass OS — Streaming PHP Backend v2.2.1 (handles huge 50MB+ Xtream M3U_plus playlists!)
@ini_set('memory_limit', '512M');
@set_time_limit(90);

define('APP_VERSION', '6.0.0');
define('DATA_DIR', __DIR__ . '/data');
define('SETTINGS_FILE', DATA_DIR . '/settings.json');
if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);

function default_settings() {
    return [
        'active_playlist_id' => 'hasbahca-tr-combined',
        'country_filter' => 'all',
        'stream_mode' => 'hls',
        'ledvision_url' => 'https://mon.ledvision.com.tr/output/pair.php',
        'pref_audio' => 'tr',
        'pref_sub' => 'tr',
        'sub_size' => 26,
        'sub_color' => '#ffffff',
        'sub_font' => 'Open Sans, Arial, sans-serif',
        'sub_bg' => '#070d18',
        'ota_manifest_url' => 'https://dijinova.net/tv/manifest.json',
        'playlists' => [
            [
                'id' => 'hasbahca-tr-combined',
                'name' => 'HasBahCa TR Temiz (691 Kanal)',
                'url' => 'local://hasbahca_tr_combined.m3u8'
            ],
            [
                'id' => 'xtream-iptvpro',
                'name' => 'IPTV Pro TR (Panel)',
                'url' => 'http://your-iptv-panel.example:8080/get.php?username=YOUR_USER&password=YOUR_PASS&type=m3u_plus&output=mpegts'
            ],
            [
                'id' => 'xtream-8822',
                'name' => 'IPTV Liste 1 (8822)',
                'url' => 'http://your-backup-panel.example:8080/get.php?username=YOUR_USER&password=YOUR_PASS&type=m3u_plus&output=ts'
            ],
            [
                'id' => 'seyirturk-tr-m3u',
                'name' => 'SeyirTURK Canlı TV (TR)',
                'url' => 'https://streams.uzunmuhalefet.com/lists/tr.m3u'
            ],
            [
                'id' => 'free-tv-tr',
                'name' => 'Free-TV IPTV (TR)',
                'url' => 'https://raw.githubusercontent.com/Free-TV/IPTV/master/playlist.m3u8'
            ]
        ],
        'favorites' => [],
        'keymap' => [
            'OK' => 700, 'UP' => 1280, 'DOWN' => 1281, 'LEFT' => 1282, 'RIGHT' => 1283, 'BACK' => 1288,
            'HOME' => 774, 'MENU' => 2051, 'INFO' => 775, 'RED' => 1042, 'GREEN' => 1043, 'YELLOW' => 1044, 'BLUE' => 1045,
            'PLAY_PAUSE' => 1033, 'PLAY' => 1033, 'PAUSE' => 1033, 'STOP' => 1035, 'CH_UP' => 1024, 'CH_DOWN' => 1025,
            'VOL_UP' => 126, 'VOL_DOWN' => 127, 'MUTE' => 121,
            'POWER' => 0, 'P_RECALL' => 0, 'HELP' => 0, 'SOSYAL_TIVI' => 0, 'REHBER' => 0, 'SEC_IZLE' => 0, 'EXIT' => 0,
            'REWIND' => 0, 'FAST_FWD' => 0, 'FAVORILERIM' => 0, 'ARACLAR' => 0, 'TEKRAR_IZLE' => 0, 'KANALLAR' => 0,
            'ALTYAZI' => 0, 'INTERAKTIF' => 0, 'DIL' => 0,
            'USB_MEDIA' => 0, 'INPUT_MODE' => 0,
            'RECORD' => 0, 'EPG' => 0
        ]
    ];
}

function load_settings() {
    $def = default_settings();
    if (file_exists(SETTINGS_FILE)) {
        $d = json_decode(file_get_contents(SETTINGS_FILE), true);
        if (is_array($d)) {
            $d = array_merge($def, $d);
            if (isset($d['keymap']) && is_array($d['keymap'])) {
                $d['keymap'] = array_merge($def['keymap'], $d['keymap']);
            }
            $existingIds = array_column($d['playlists'] ?? [], 'id');
            $changed = false;
            foreach ($def['playlists'] as $dp) {
                if (!in_array($dp['id'], $existingIds, true)) {
                    $d['playlists'][] = $dp;
                    $changed = true;
                }
            }
            if ($changed) save_settings($d);
            $d['app_version'] = APP_VERSION;
            return $d;
        }
    }
    save_settings($def);
    $def['app_version'] = APP_VERSION;
    return $def;
}

function save_settings($data) {
    unset($data['app_version']);
    file_put_contents(SETTINGS_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function curl_fetch($url, $timeout = 15) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18'
    ]);
    $body = curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$body, $finalUrl, $code];
}

function curl_download_file($url, $destFile, $timeout = 45) {
    $tmp = $destFile . '.tmp';
    $fp = fopen($tmp, 'wb');
    if (!$fp) return 0;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18'
    ]);
    $ok = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);
    if ($ok && $code >= 200 && $code < 400 && filesize($tmp) > 32) {
        rename($tmp, $destFile);
        return $code;
    }
    @unlink($tmp);
    return $code ?: 0;
}

function detect_media_kind($url, $group, $name) {
    $ul = strtolower($url);
    if (strpos($ul, '/series/') !== false) return 'series';
    if (strpos($ul, '/movie/') !== false) return 'vod';
    $gl = strtolower($group);
    if (preg_match('/\bs\d{1,2}\s*e\d{1,3}\b/i', $name) || strpos($gl, 'dizi') !== false || strpos($gl, 'series') !== false) {
        return 'series';
    }
    if (preg_match('/\.(mp4|mkv|avi|mov|wmv)(\?|$)/i', $ul)) return 'vod';
    if ((strpos($gl, 'vod') !== false || strpos($gl, 'film') !== false || strpos($gl, 'movie') !== false) &&
        strpos($ul, '/live/') === false && strpos($ul, '.m3u8') === false) {
        return 'vod';
    }
    return 'live';
}

function categorize_live($name, $group) {
    $g = trim($group);
    $gl = strtolower($g);
    if ($g !== '' && !in_array($gl, ['turkey', 'tr', 'turkiye', 'undefined', 'general']) && $gl !== 'türkiye') {
        return $g;
    }
    $n = strtolower($name);
    if (strpos($n, 'spor') !== false || strpos($n, 'sport') !== false) return 'Spor';
    if (strpos($n, 'haber') !== false || strpos($n, 'world') !== false || strpos($n, 'arabi') !== false) return 'Haber & Dünya';
    if (strpos($n, 'cocuk') !== false || strpos($n, 'çocuk') !== false || strpos($n, 'eba') !== false) return 'Çocuk & Eğitim';
    if (strpos($n, 'belgesel') !== false || strpos($n, 'muzik') !== false || strpos($n, 'müzik') !== false) return 'Belgesel & Müzik';
    return 'Ulusal & Kültür';
}

function ensure_playlist_indexed($force = false) {
    $settings = load_settings();
    $pls = $settings['playlists'] ?? [];
    $activeId = $settings['active_playlist_id'] ?? '';
    $countryFilter = $settings['country_filter'] ?? 'all';

    $pl = null;
    foreach ($pls as $p) {
        if ($p['id'] === $activeId && (!isset($p['enabled']) || $p['enabled'] !== false)) { $pl = $p; break; }
    }
    if (!$pl) {
        foreach ($pls as $p) {
            if (!isset($p['enabled']) || $p['enabled'] !== false) { $pl = $p; break; }
        }
    }
    if (!$pl && count($pls) > 0) $pl = $pls[0];
    if (!$pl) {
        return ['cache_key' => 'empty', 'meta' => [
            'playlist_id' => '', 'playlist_name' => 'Liste Yok', 'http_code' => 0,
            'live_count' => 0, 'vod_count' => 0, 'series_count' => 0,
            'live_cats' => ['Tümü', 'Favoriler'], 'vod_cats' => ['Tümü'], 'series_cats' => ['Tümü']
        ]];
    }

    $applyTrFilter = ($countryFilter === 'tr' && strpos($pl['url'], 'Free-TV') !== false);
    $cacheKey = md5($pl['id'] . '|' . $pl['url'] . '|' . ($applyTrFilter ? 'tr' : 'all'));
    $metaFile = DATA_DIR . '/meta_' . $cacheKey . '.json';

    if (!$force && file_exists($metaFile) && (time() - filemtime($metaFile) < 14400)) {
        $meta = json_decode(file_get_contents($metaFile), true);
        if (is_array($meta)) return ['cache_key' => $cacheKey, 'meta' => $meta];
    }

    // Resolve source M3U file on disk (streaming download for remote URLs!)
    $httpCode = 200;
    if (strpos($pl['url'], 'local://') === 0) {
        $srcFile = __DIR__ . '/' . basename(substr($pl['url'], 8));
    } else {
        $srcFile = DATA_DIR . '/raw_' . $cacheKey . '.m3u8';
        if ($force || !file_exists($srcFile) || (time() - filemtime($srcFile) > 14400)) {
            $httpCode = curl_download_file($pl['url'], $srcFile, 45);
        }
    }

    $liveFile   = DATA_DIR . '/live_' . $cacheKey . '.ndjson';
    $vodFile    = DATA_DIR . '/vod_' . $cacheKey . '.ndjson';
    $seriesFile = DATA_DIR . '/series_' . $cacheKey . '.ndjson';

    $fLive = fopen($liveFile, 'wb');
    $fVod  = fopen($vodFile, 'wb');
    $fSer  = fopen($seriesFile, 'wb');

    $liveCount = 0; $vodCount = 0; $serCount = 0;
    $liveCats = []; $vodCats = []; $serCats = [];

    if (file_exists($srcFile) && ($in = fopen($srcFile, 'rb'))) {
        $pendingExt = null;
        while (($line = fgets($in)) !== false) {
            $line = trim($line);
            if ($line === '') continue;
            if (strpos($line, '#EXTINF') === 0) {
                $pendingExt = $line;
                continue;
            }
            if ($line[0] === '#') continue;
            if ($pendingExt === null) continue;

            $url = $line;
            $ext = $pendingExt;
            $pendingExt = null;

            if (stripos($url, 'http://') !== 0 && stripos($url, 'https://') !== 0) continue;
            if (strpos($url, 'youtube.com') !== false || strpos($url, 'youtu.be') !== false) continue;

            $group = '';
            if (preg_match('/group-title="([^"]*)"/', $ext, $gm)) $group = trim($gm[1]);
            $logo = '';
            if (preg_match('/tvg-logo="([^"]*)"/', $ext, $lm)) $logo = trim($lm[1]);

            if ($applyTrFilter) {
                $gl = strtolower($group);
                $isTr = (strpos($gl, 'turkey') !== false || strpos($gl, 'turkiye') !== false || strpos($gl, 'türkiye') !== false
                    || $gl === 'tr' || strpos($ext, 'tvg-country="TR"') !== false || strpos($ext, '.tr"') !== false
                    || strpos(strtolower($url), '.tr/') !== false);
                if (!$isTr) continue;
            }

            $comma = strrpos($ext, ',');
            $name = ($comma !== false) ? trim(substr($ext, $comma + 1)) : 'Kanal';
            $name = trim(preg_replace('/\s*[ⒼⓎⓈ]+\s*/u', '', $name));
            if ($name === '') continue;

            $kind = detect_media_kind($url, $group, $name);
            if ($kind === 'vod') {
                $vodCount++;
                $cat = $group !== '' ? $group : 'Filmler';
                $vodCats[$cat] = true;
                fwrite($fVod, json_encode(['id' => $vodCount, 'name' => $name, 'category' => $cat, 'url' => $url, 'logo' => $logo], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            } elseif ($kind === 'series') {
                $serCount++;
                $cat = $group !== '' ? $group : 'Diziler';
                $serCats[$cat] = true;
                fwrite($fSer, json_encode(['id' => $serCount, 'name' => $name, 'category' => $cat, 'url' => $url, 'logo' => $logo], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            } else {
                $liveCount++;
                $cat = categorize_live($name, $group);
                $liveCats[$cat] = true;
                fwrite($fLive, json_encode(['id' => $liveCount, 'name' => $name, 'category' => $cat, 'url' => $url, 'logo' => $logo], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            }
        }
        fclose($in);
    }

    fclose($fLive); fclose($fVod); fclose($fSer);

    // Delete raw M3U download and stale cache files from older playlists to prevent hosting disk full!
    if (strpos($pl['url'], 'local://') !== 0 && file_exists($srcFile)) {
        @unlink($srcFile);
    }
    foreach (glob(DATA_DIR . '/*') as $oldF) {
        $bn = basename($oldF);
        if ($bn === 'settings.json') continue;
        if (strpos($bn, $cacheKey) === false) @unlink($oldF);
    }

    $meta = [
        'playlist_id' => $pl['id'],
        'playlist_name' => $pl['name'],
        'http_code' => $httpCode,
        'live_count' => $liveCount,
        'vod_count' => $vodCount,
        'series_count' => $serCount,
        'live_cats' => array_merge(['Tümü', 'Favoriler'], array_keys($liveCats)),
        'vod_cats' => array_merge(['Tümü'], array_keys($vodCats)),
        'series_cats' => array_merge(['Tümü'], array_keys($serCats))
    ];
    file_put_contents($metaFile, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return ['cache_key' => $cacheKey, 'meta' => $meta];
}

function clean_tv_text($s) {
    // Strip 4-byte emojis and variation selectors that render as boxes on 2013 Opera OpenSans
    $s = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $s);
    $s = preg_replace('/[\x{2600}-\x{27BF}\x{FE0E}\x{FE0F}]/u', '', $s);
    $s = preg_replace('/\s*[ⒼⓎⓈ]+\s*/u', '', $s);
    $s = preg_replace('/\s{2,}/u', ' ', $s);
    return trim($s);
}

function tr_fold($s) {
    $map = [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's',
        'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u',
        'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c'
    ];
    return strtolower(strtr($s, $map));
}

function query_ndjson($filePath, $cat, $q, $favsMap, $limit = 300) {
    $out = [];
    if (!file_exists($filePath)) return $out;
    $fp = fopen($filePath, 'rb');
    if (!$fp) return $out;
    $ql = tr_fold(trim($q));
    while (($line = fgets($fp)) !== false) {
        $it = json_decode($line, true);
        if (!is_array($it)) continue;
        $isFav = isset($favsMap[$it['url']]);
        if ($cat === 'Favoriler') {
            if (!$isFav) continue;
        } elseif ($cat !== '' && $cat !== 'Tümü') {
            if ($it['category'] !== $cat) continue;
        }
        if ($ql !== '') {
            if (strpos(tr_fold($it['name']), $ql) === false &&
                strpos(tr_fold($it['category']), $ql) === false) {
                continue;
            }
        }
        $it['name'] = clean_tv_text($it['name']);
        $it['category'] = clean_tv_text($it['category']);
        $it['fav'] = $isFav;
        $out[] = $it;
        if (count($out) >= $limit) break;
    }
    fclose($fp);
    return $out;
}

// Helper for hls.php
function find_channel_by_id($id) {
    $idx = ensure_playlist_indexed(false);
    $liveFile = DATA_DIR . '/live_' . $idx['cache_key'] . '.ndjson';
    if (!file_exists($liveFile)) return null;
    $fp = fopen($liveFile, 'rb');
    while (($line = fgets($fp)) !== false) {
        $it = json_decode($line, true);
        if (is_array($it) && intval($it['id']) === $id) { fclose($fp); return $it; }
    }
    fclose($fp);
    return null;
}

function load_channels($force = false) {
    $idx = ensure_playlist_indexed($force);
    $items = query_ndjson(DATA_DIR . '/live_' . $idx['cache_key'] . '.ndjson', 'Tümü', '', [], 2000);
    return ['channels' => $items, 'categories' => $idx['meta']['live_cats'], 'playlist_name' => $idx['meta']['playlist_name']];
}

if (basename(__FILE__) !== basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    return;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

if ($action === 'settings' && $method === 'GET') {
    echo json_encode(load_settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'settings' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $s = load_settings();
    foreach (['active_playlist_id', 'country_filter', 'stream_mode', 'ledvision_url', 'pref_audio', 'pref_sub', 'sub_size', 'sub_color', 'sub_font', 'sub_bg', 'ota_manifest_url', 'playlists', 'favorites', 'keymap'] as $k) {
        if (array_key_exists($k, $body)) $s[$k] = $body[$k];
    }
    save_settings($s);
    echo json_encode(['ok' => true, 'settings' => $s], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'playlist_add' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $url = trim($body['url'] ?? '');
    $name = trim($body['name'] ?? '') ?: ('Özel Liste ' . date('H:i'));
    if ($url === '') { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'URL boş olamaz']); exit; }
    $s = load_settings();
    $pid = 'pl-' . time();
    $enabled = array_key_exists('enabled', $body) ? (bool)$body['enabled'] : true;
    $s['playlists'][] = ['id' => $pid, 'name' => $name, 'url' => $url, 'enabled' => $enabled];
    if (!empty($body['activate']) && $enabled) $s['active_playlist_id'] = $pid;
    save_settings($s);
    echo json_encode(['ok' => true, 'id' => $pid, 'settings' => $s], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'playlist_update' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $pid = trim($body['id'] ?? '');
    $s = load_settings();
    $found = false;
    foreach ($s['playlists'] as &$p) {
        if ($p['id'] === $pid) {
            if (isset($body['name']) && trim($body['name']) !== '') $p['name'] = trim($body['name']);
            if (isset($body['url']) && trim($body['url']) !== '') $p['url'] = trim($body['url']);
            if (array_key_exists('enabled', $body)) $p['enabled'] = (bool)$body['enabled'];
            $found = true;
            break;
        }
    }
    unset($p);
    if (!$found) { http_response_code(404); echo json_encode(['ok' => false, 'error' => 'Liste bulunamadı']); exit; }
    save_settings($s);
    echo json_encode(['ok' => true, 'settings' => $s], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'playlist_toggle' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $pid = trim($body['id'] ?? '');
    $s = load_settings();
    foreach ($s['playlists'] as &$p) {
        if ($p['id'] === $pid) {
            $cur = !isset($p['enabled']) || $p['enabled'] !== false;
            $p['enabled'] = !$cur;
            break;
        }
    }
    unset($p);
    // If active playlist was just disabled, switch to first enabled playlist
    $activeOk = false;
    foreach ($s['playlists'] as $p) {
        if ($p['id'] === $s['active_playlist_id'] && (!isset($p['enabled']) || $p['enabled'] !== false)) { $activeOk = true; break; }
    }
    if (!$activeOk) {
        foreach ($s['playlists'] as $p) {
            if (!isset($p['enabled']) || $p['enabled'] !== false) { $s['active_playlist_id'] = $p['id']; break; }
        }
    }
    save_settings($s);
    echo json_encode(['ok' => true, 'settings' => $s], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'playlist_delete' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $pid = $body['id'] ?? '';
    $s = load_settings();
    $s['playlists'] = array_values(array_filter($s['playlists'], function($p) use ($pid) { return $p['id'] !== $pid; }));
    if ($s['active_playlist_id'] === $pid && count($s['playlists']) > 0) $s['active_playlist_id'] = $s['playlists'][0]['id'];
    save_settings($s);
    echo json_encode(['ok' => true, 'settings' => $s], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'favorite_toggle' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $url = $body['url'] ?? '';
    $s = load_settings();
    $favs = $s['favorites'] ?? [];
    $idx = array_search($url, $favs, true);
    if ($idx !== false) { array_splice($favs, $idx, 1); $isFav = false; }
    else { $favs[] = $url; $isFav = true; }
    $s['favorites'] = $favs;
    save_settings($s);
    echo json_encode(['ok' => true, 'fav' => $isFav]);
    exit;
}

if ($action === 'channels') {
    $force = ($_GET['refresh'] ?? '0') === '1';
    $cat = $_GET['cat'] ?? 'Tümü';
    $q = $_GET['q'] ?? '';
    $limit = min(500, max(50, intval($_GET['limit'] ?? 300)));
    $s = load_settings();
    $favsMap = array_flip($s['favorites'] ?? []);
    $idx = ensure_playlist_indexed($force);
    $meta = $idx['meta'];
    $slice = query_ndjson(DATA_DIR . '/live_' . $idx['cache_key'] . '.ndjson', $cat, $q, $favsMap, $limit);
    echo json_encode([
        'playlist_id' => $meta['playlist_id'],
        'playlist_name' => $meta['playlist_name'],
        'http_code' => $meta['http_code'],
        'total_live' => $meta['live_count'],
        'total_vod' => $meta['vod_count'],
        'total_series' => $meta['series_count'],
        'categories' => $meta['live_cats'],
        'channels' => $slice
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'vod') {
    $force = ($_GET['refresh'] ?? '0') === '1';
    $cat = $_GET['cat'] ?? 'Tümü';
    $q = $_GET['q'] ?? '';
    $limit = min(500, max(50, intval($_GET['limit'] ?? 300)));
    $s = load_settings();
    $favsMap = array_flip($s['favorites'] ?? []);
    $idx = ensure_playlist_indexed($force);
    $meta = $idx['meta'];
    $slice = query_ndjson(DATA_DIR . '/vod_' . $idx['cache_key'] . '.ndjson', $cat, $q, $favsMap, $limit);
    echo json_encode([
        'playlist_name' => $meta['playlist_name'],
        'total' => $meta['vod_count'],
        'categories' => $meta['vod_cats'],
        'items' => $slice
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'series') {
    $force = ($_GET['refresh'] ?? '0') === '1';
    $cat = $_GET['cat'] ?? 'Tümü';
    $q = $_GET['q'] ?? '';
    $limit = min(500, max(50, intval($_GET['limit'] ?? 300)));
    $s = load_settings();
    $favsMap = array_flip($s['favorites'] ?? []);
    $idx = ensure_playlist_indexed($force);
    $meta = $idx['meta'];
    $slice = query_ndjson(DATA_DIR . '/series_' . $idx['cache_key'] . '.ndjson', $cat, $q, $favsMap, $limit);
    echo json_encode([
        'playlist_name' => $meta['playlist_name'],
        'total' => $meta['series_count'],
        'categories' => $meta['series_cats'],
        'items' => $slice
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function probe_ts_head($url, $maxBytes = 262144, $timeout = 3) {
    $buf = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18',
        CURLOPT_WRITEFUNCTION => function($ch, $data) use (&$buf, $maxBytes) {
            $buf .= $data;
            if (strlen($buf) >= $maxBytes) return 0; // stop cleanly
            return strlen($data);
        }
    ]);
    @curl_exec($ch);
    curl_close($ch);
    return $buf;
}

function parse_mpegts_pmt($buf) {
    $out = ['video' => '', 'audio' => [], 'subtitles' => []];
    $len = strlen($buf);
    if ($len < 376) return $out;

    // Find 188-byte sync alignment
    $start = -1;
    for ($i = 0; $i < min(1024, $len - 376); $i++) {
        if (ord($buf[$i]) === 0x47 && ord($buf[$i + 188]) === 0x47 && ord($buf[$i + 376]) === 0x47) {
            $start = $i;
            break;
        }
    }
    if ($start < 0) return $out;

    $pmtPid = -1;
    $pmtPayload = '';
    $collectingPmt = false;

    for ($pos = $start; $pos + 188 <= $len; $pos += 188) {
        if (ord($buf[$pos]) !== 0x47) continue;
        $b1 = ord($buf[$pos + 1]);
        $b2 = ord($buf[$pos + 2]);
        $b3 = ord($buf[$pos + 3]);
        $pusi = ($b1 & 0x40) !== 0;
        $pid = (($b1 & 0x1F) << 8) | $b2;
        $afc = ($b3 >> 4) & 0x03;
        if ($afc === 0 || $afc === 2) continue;

        $off = 4;
        if ($afc === 3) {
            $afl = ord($buf[$pos + 4]);
            $off = 5 + $afl;
        }
        if ($off >= 188) continue;

        if ($pid === 0 && $pmtPid < 0 && $pusi) {
            $ptr = ord($buf[$pos + $off]);
            $s = $pos + $off + 1 + $ptr;
            if ($s + 12 < $pos + 188 && ord($buf[$s]) === 0x00) {
                $secLen = ((ord($buf[$s + 1]) & 0x0F) << 8) | ord($buf[$s + 2]);
                $end = min($pos + 188, $s + 3 + $secLen - 4);
                for ($p = $s + 8; $p + 4 <= $end; $p += 4) {
                    $progNum = (ord($buf[$p]) << 8) | ord($buf[$p + 1]);
                    $candPid = ((ord($buf[$p + 2]) & 0x1F) << 8) | ord($buf[$p + 3]);
                    if ($progNum !== 0 && $candPid > 0) {
                        $pmtPid = $candPid;
                        break;
                    }
                }
            }
        } elseif ($pmtPid > 0 && $pid === $pmtPid) {
            if ($pusi) {
                $ptr = ord($buf[$pos + $off]);
                $s = $pos + $off + 1 + $ptr;
                if ($s < $pos + 188 && ord($buf[$s]) === 0x02) {
                    $pmtPayload = substr($buf, $s, ($pos + 188) - $s);
                    $collectingPmt = true;
                }
            } elseif ($collectingPmt) {
                $pmtPayload .= substr($buf, $pos + $off, 188 - $off);
            }
            if ($collectingPmt && strlen($pmtPayload) >= 12) {
                $secLen = ((ord($pmtPayload[1]) & 0x0F) << 8) | ord($pmtPayload[2]);
                if (strlen($pmtPayload) >= 3 + $secLen) {
                    $progInfoLen = ((ord($pmtPayload[10]) & 0x0F) << 8) | ord($pmtPayload[11]);
                    $idx = 12 + $progInfoLen;
                    $end = min(strlen($pmtPayload), 3 + $secLen - 4);
                    while ($idx + 5 <= $end) {
                        $stype = ord($pmtPayload[$idx]);
                        $epid = ((ord($pmtPayload[$idx + 1]) & 0x1F) << 8) | ord($pmtPayload[$idx + 2]);
                        $esInfoLen = ((ord($pmtPayload[$idx + 3]) & 0x0F) << 8) | ord($pmtPayload[$idx + 4]);
                        $dStart = $idx + 5;
                        $dEnd = min($end, $dStart + $esInfoLen);

                        $lang = '';
                        $descCodec = '';
                        $subType = '';
                        $di = $dStart;
                        while ($di + 2 <= $dEnd) {
                            $dtag = ord($pmtPayload[$di]);
                            $dlen = ord($pmtPayload[$di + 1]);
                            if ($di + 2 + $dlen > $dEnd) break;
                            if ($dtag === 0x0A && $dlen >= 3) {
                                $l = strtolower(substr($pmtPayload, $di + 2, 3));
                                if (preg_match('/^[a-z]{3}$/', $l)) $lang = $l;
                            } elseif ($dtag === 0x6A) {
                                $descCodec = 'AC3';
                            } elseif ($dtag === 0x7A) {
                                $descCodec = 'E-AC3';
                            } elseif ($dtag === 0x7B) {
                                $descCodec = 'DTS';
                            } elseif ($dtag === 0x59) {
                                $subType = 'DVB';
                                if ($dlen >= 3) {
                                    $l = strtolower(substr($pmtPayload, $di + 2, 3));
                                    if (preg_match('/^[a-z]{3}$/', $l)) $lang = $l;
                                }
                            } elseif ($dtag === 0x56) {
                                $subType = 'Teletext';
                            } elseif ($dtag === 0x05 && $dlen >= 4) {
                                $reg = substr($pmtPayload, $di + 2, 4);
                                if ($reg === 'AC-3') $descCodec = 'AC3';
                                elseif ($reg === 'EAC3') $descCodec = 'E-AC3';
                                elseif ($reg === 'Opus') $descCodec = 'Opus';
                            }
                            $di += 2 + $dlen;
                        }

                        if ($stype === 0x1B) $out['video'] = 'H.264';
                        elseif ($stype === 0x24) $out['video'] = 'HEVC';
                        elseif ($stype === 0x01 || $stype === 0x02) $out['video'] = 'MPEG-2';
                        elseif ($stype === 0x03 || $stype === 0x04) {
                            $out['audio'][] = ['codec' => 'MP2', 'lang' => $lang, 'pid' => $epid, 'supported' => true];
                        } elseif ($stype === 0x0F || $stype === 0x11) {
                            $out['audio'][] = ['codec' => 'AAC', 'lang' => $lang, 'pid' => $epid, 'supported' => true];
                        } elseif ($stype === 0x81) {
                            $out['audio'][] = ['codec' => 'AC3', 'lang' => $lang, 'pid' => $epid, 'supported' => true];
                        } elseif ($stype === 0x87) {
                            $out['audio'][] = ['codec' => 'E-AC3', 'lang' => $lang, 'pid' => $epid, 'supported' => false];
                        } elseif ($stype === 0x06) {
                            if ($descCodec !== '') {
                                $sup = ($descCodec === 'AC3');
                                $out['audio'][] = ['codec' => $descCodec, 'lang' => $lang, 'pid' => $epid, 'supported' => $sup];
                            } elseif ($subType !== '') {
                                $out['subtitles'][] = ['type' => $subType, 'lang' => $lang, 'pid' => $epid];
                            }
                        }
                        $idx = $dEnd;
                    }
                    break;
                }
            }
        }
    }
    return $out;
}

if ($action === 'stream_info') {
    $url = trim($_GET['url'] ?? '');
    $name = trim($_GET['name'] ?? '');
    $res = [
        'ok' => true,
        'resolution' => '',
        'bitrate' => '',
        'fps' => '',
        'codec' => '',
        'audio_tracks' => [],
        'subtitle_tracks' => [],
        'audio_summary' => '',
        'subtitle_summary' => '',
        'audio_warning' => '',
        'protocol' => (stripos($url, '.m3u8') !== false) ? 'HLS' : (preg_match('/\.(mp4|mkv)(\?|$)/i', $url) ? 'VOD' : 'MPEG-TS'),
        'latency_ms' => 0,
        'epg_now' => null,
        'epg_next' => null
    ];

    // Fallback quality hints from channel name
    if (preg_match('/\b(4k|2160p|uhd)\b/i', $name)) $res['resolution'] = '3840x2160 (4K)';
    elseif (preg_match('/\b(fhd|1080p)\b/i', $name)) $res['resolution'] = '1920x1080 (FHD)';
    elseif (preg_match('/\b(720p|hd)\b/i', $name)) $res['resolution'] = '1280x720 (HD)';
    if (preg_match('/\b(hevc|h265|x265)\b/i', $name)) $res['codec'] = 'HEVC / H.265';

    // 1. HLS master/variant telemetry (including AUDIO & SUBTITLES media tags)
    if ($url !== '' && stripos($url, '.m3u8') !== false) {
        $t0 = microtime(true);
        list($body, , $code) = curl_fetch($url, 5);
        $res['latency_ms'] = intval((microtime(true) - $t0) * 1000);
        if ($body && $code >= 200 && $code < 400) {
            $best = null;
            foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
                if (strpos($line, '#EXT-X-MEDIA:') === 0) {
                    preg_match('/TYPE=([A-Z-]+)/', $line, $tm);
                    preg_match('/LANGUAGE="([^"]+)"/', $line, $lm);
                    preg_match('/NAME="([^"]+)"/', $line, $nm);
                    $mtype = $tm[1] ?? '';
                    $mlang = $lm[1] ?? ($nm[1] ?? '');
                    if ($mtype === 'AUDIO') {
                        $res['audio_tracks'][] = ['codec' => 'HLS-Audio', 'lang' => $mlang, 'pid' => 0, 'supported' => true];
                    } elseif ($mtype === 'SUBTITLES') {
                        $res['subtitle_tracks'][] = ['type' => 'WebVTT/HLS', 'lang' => $mlang, 'pid' => 0];
                    }
                } elseif (strpos($line, '#EXT-X-STREAM-INF') === 0) {
                    preg_match('/BANDWIDTH=(\d+)/', $line, $bm);
                    preg_match('/RESOLUTION=(\d+x\d+)/', $line, $rm);
                    preg_match('/FRAME-RATE=([0-9.]+)/', $line, $fm);
                    preg_match('/CODECS="([^"]+)"/', $line, $cm);
                    $bw = intval($bm[1] ?? 0);
                    $w = 0;
                    if (!empty($rm[1])) { $wp = explode('x', $rm[1]); $w = intval($wp[0]); }
                    $cand = ['w' => $w, 'bw' => $bw, 'res' => $rm[1] ?? '', 'fps' => $fm[1] ?? '', 'codecs' => $cm[1] ?? ''];
                    if ($best === null || ($cand['w'] <= 1280 && ($best['w'] > 1280 || $cand['bw'] > $best['bw']))) {
                        $best = $cand;
                    }
                }
            }
            if ($best) {
                if ($best['res']) $res['resolution'] = $best['res'];
                if ($best['bw'] > 0) $res['bitrate'] = round($best['bw'] / 1000000, 1) . ' Mbps';
                if ($best['fps']) $res['fps'] = round(floatval($best['fps'])) . ' fps';
                if ($best['codecs']) {
                    $c = [];
                    if (stripos($best['codecs'], 'avc1') !== false) $c[] = 'H.264';
                    elseif (stripos($best['codecs'], 'hev1') !== false || stripos($best['codecs'], 'hvc1') !== false) $c[] = 'HEVC';
                    $ac = '';
                    if (stripos($best['codecs'], 'mp4a.40.5') !== false) $ac = 'HE-AAC';
                    elseif (stripos($best['codecs'], 'mp4a') !== false) $ac = 'AAC';
                    elseif (stripos($best['codecs'], 'ec-3') !== false) $ac = 'E-AC3';
                    elseif (stripos($best['codecs'], 'ac-3') !== false) $ac = 'AC3';
                    elseif (stripos($best['codecs'], 'opus') !== false) $ac = 'Opus';
                    if ($ac !== '') {
                        $c[] = $ac;
                        if (count($res['audio_tracks']) === 0) {
                            $res['audio_tracks'][] = ['codec' => $ac, 'lang' => '', 'pid' => 0, 'supported' => ($ac !== 'E-AC3' && $ac !== 'Opus')];
                        }
                    }
                    if ($c) $res['codec'] = implode(' / ', $c);
                }
            }
        }
    } elseif ($url !== '' && $res['protocol'] === 'MPEG-TS') {
        // Probe first 256KB of MPEG-TS stream to inspect PAT/PMT for exact video/audio/subtitle PIDs!
        $t0 = microtime(true);
        $tsBuf = probe_ts_head($url, 262144, 3);
        $res['latency_ms'] = intval((microtime(true) - $t0) * 1000);
        if (strlen($tsBuf) >= 376) {
            $pmt = parse_mpegts_pmt($tsBuf);
            if ($pmt['video'] !== '') $res['codec'] = $pmt['video'];
            if (count($pmt['audio']) > 0) $res['audio_tracks'] = $pmt['audio'];
            if (count($pmt['subtitles']) > 0) $res['subtitle_tracks'] = $pmt['subtitles'];
        }
    }

    // Build readable audio & subtitle summaries + codec warning
    if (count($res['audio_tracks']) > 0) {
        $ap = [];
        $anySup = false;
        $unsupNames = [];
        foreach ($res['audio_tracks'] as $at) {
            $lbl = $at['codec'] . ($at['lang'] !== '' ? (' (' . strtoupper($at['lang']) . ')') : '');
            $ap[] = $lbl;
            if (!empty($at['supported'])) $anySup = true;
            else $unsupNames[] = $at['codec'];
        }
        $res['audio_summary'] = implode(', ', $ap);
        if (!$anySup && count($unsupNames) > 0) {
            $res['audio_warning'] = implode('/', array_unique($unsupNames)) . ' ses kodeği Air 7200 donanımında desteklenmeyebilir';
        }
    }
    if (count($res['subtitle_tracks']) > 0) {
        $sp = [];
        foreach ($res['subtitle_tracks'] as $st) {
            $sp[] = $st['type'] . ($st['lang'] !== '' ? (' (' . strtoupper($st['lang']) . ')') : '');
        }
        $res['subtitle_summary'] = implode(', ', $sp);
    }

    // 2. Xtream Codes Short EPG (for live/<user>/<pass>/<stream_id>)
    if ($url !== '' && preg_match('#^(https?://[^/]+)/(?:live/)?([^/]+)/([^/]+)/(\d+)#i', $url, $xm)) {
        $epgUrl = $xm[1] . '/player_api.php?username=' . rawurlencode($xm[2]) . '&password=' . rawurlencode($xm[3]) . '&action=get_short_epg&stream_id=' . $xm[4] . '&limit=2';
        $t0 = microtime(true);
        list($ebody, , $ecode) = curl_fetch($epgUrl, 4);
        if ($res['latency_ms'] === 0) $res['latency_ms'] = intval((microtime(true) - $t0) * 1000);
        if ($ebody && $ecode >= 200 && $ecode < 400) {
            $ej = json_decode($ebody, true);
            $list = $ej['epg_listings'] ?? [];
            $nowTs = time();
            foreach ($list as $idx => $item) {
                $title = base64_decode($item['title'] ?? '', true);
                if ($title === false || $title === '') $title = $item['title'] ?? '';
                $startTs = intval($item['start_timestamp'] ?? strtotime($item['start'] ?? ''));
                $stopTs  = intval($item['stop_timestamp'] ?? strtotime($item['end'] ?? ''));
                $pct = 0;
                if ($startTs > 0 && $stopTs > $startTs && $nowTs >= $startTs && $nowTs <= $stopTs) {
                    $pct = min(100, max(0, intval((($nowTs - $startTs) / ($stopTs - $startTs)) * 100)));
                }
                $entry = [
                    'title' => trim($title),
                    'start' => $startTs ? date('H:i', $startTs) : substr($item['start'] ?? '', 11, 5),
                    'end' => $stopTs ? date('H:i', $stopTs) : substr($item['end'] ?? '', 11, 5),
                    'progress' => $pct
                ];
                if ($idx === 0) $res['epg_now'] = $entry;
                elseif ($idx === 1) $res['epg_next'] = $entry;
            }
        }
    }

    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'media_info') {
    $url = trim($_GET['url'] ?? '');
    $name = trim($_GET['name'] ?? '');
    $logo = trim($_GET['logo'] ?? '');
    $kind = trim($_GET['kind'] ?? 'vod');
    $res = [
        'ok' => true,
        'title' => clean_tv_text($name),
        'poster' => '',
        'plot' => '',
        'year' => '',
        'rating' => '',
        'duration' => '',
        'genre' => '',
        'director' => '',
        'cast' => ''
    ];
    if (preg_match('/\b(19\d{2}|20\d{2})\b/', $name, $ym)) $res['year'] = $ym[1];
    $rawPoster = $logo;

    // Xtream Codes VOD Info API: .../movie/<user>/<pass>/<vod_id>.mp4
    if ($url !== '' && preg_match('#^(https?://[^/]+)/movie/([^/]+)/([^/]+)/(\d+)#i', $url, $xm)) {
        $apiU = $xm[1] . '/player_api.php?username=' . rawurlencode($xm[2]) . '&password=' . rawurlencode($xm[3]) . '&action=get_vod_info&vod_id=' . $xm[4];
        list($body, , $code) = curl_fetch($apiU, 4);
        if ($body && $code >= 200 && $code < 400) {
            $j = json_decode($body, true);
            $inf = $j['info'] ?? [];
            if (!empty($inf['movie_image'])) $rawPoster = $inf['movie_image'];
            elseif (!empty($inf['cover_big'])) $rawPoster = $inf['cover_big'];
            if (!empty($inf['plot'])) $res['plot'] = clean_tv_text($inf['plot']);
            elseif (!empty($inf['description'])) $res['plot'] = clean_tv_text($inf['description']);
            if (!empty($inf['releasedate'])) $res['year'] = substr(strval($inf['releasedate']), 0, 4);
            if (!empty($inf['rating'])) $res['rating'] = strval($inf['rating']);
            if (!empty($inf['duration'])) $res['duration'] = strval($inf['duration']);
            elseif (!empty($inf['duration_secs']) && intval($inf['duration_secs']) > 0) $res['duration'] = round(intval($inf['duration_secs']) / 60) . ' dk';
            if (!empty($inf['genre'])) $res['genre'] = clean_tv_text($inf['genre']);
            if (!empty($inf['director'])) $res['director'] = clean_tv_text($inf['director']);
            if (!empty($inf['cast'])) $res['cast'] = clean_tv_text($inf['cast']);
        }
    }

    if ($rawPoster !== '' && stripos($rawPoster, 'http') === 0) {
        $res['poster'] = 'img.php?u=' . rawurlencode(rtrim(strtr(base64_encode($rawPoster), '+/', '-_'), '='));
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function normalize_base_title($s) {
    $s = tr_fold(clean_tv_text($s));
    $s = preg_replace('/\b(4k|2160p|uhd|hevc|h\.?265|x265|h\.?264|x264|fhd|1080p|720p|hd|sd|hdr|raw|vip|50fps|60fps|tr)\b/u', ' ', $s);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function is_4k_or_hevc_label($s) {
    return (bool)preg_match('/\b(4k|2160p|uhd|hevc|h\.?265|x265)\b/i', $s);
}

if ($action === 'hd_fallback') {
    $kind = trim($_GET['kind'] ?? 'live');
    $name = trim($_GET['name'] ?? '');
    $origUrl = trim($_GET['url'] ?? '');
    $base = normalize_base_title($name);
    if ($base === '' || strlen($base) < 2) {
        echo json_encode(['ok' => true, 'found' => false]);
        exit;
    }

    $idx = ensure_playlist_indexed(false);
    $filePrefix = ($kind === 'vod') ? 'vod_' : (($kind === 'series') ? 'series_' : 'live_');
    $ndjson = DATA_DIR . '/' . $filePrefix . $idx['cache_key'] . '.ndjson';
    if (!file_exists($ndjson)) {
        echo json_encode(['ok' => true, 'found' => false]);
        exit;
    }

    $best = null;
    $bestScore = -1;
    $tokens = explode(' ', $base);
    $probeTok = '';
    foreach ($tokens as $tk) { if (strlen($tk) > strlen($probeTok)) $probeTok = $tk; }
    if ($in = fopen($ndjson, 'rb')) {
        while (($line = fgets($in)) !== false) {
            if (strlen($probeTok) >= 3 && stripos($line, $probeTok) === false) continue;
            $item = json_decode($line, true);
            if (!$item) continue;
            if ($origUrl !== '' && ($item['url'] ?? '') === $origUrl) continue;
            $candName = $item['name'] ?? '';
            $candCat = $item['category'] ?? '';
            if (is_4k_or_hevc_label($candName) || is_4k_or_hevc_label($candCat)) continue;

            $cbase = normalize_base_title($candName);
            if ($cbase === '') continue;

            $matchScore = 0;
            if ($cbase === $base) $matchScore = 100;
            elseif (strlen($base) >= 4 && (strpos($cbase, $base) === 0 || strpos($base, $cbase) === 0)) $matchScore = 60;
            else continue;

            // Quality preference: FHD/1080p > HD/720p > standard
            if (preg_match('/\b(fhd|1080p)\b/i', $candName)) $matchScore += 20;
            elseif (preg_match('/\b(hd|720p)\b/i', $candName)) $matchScore += 15;
            else $matchScore += 5;

            if ($matchScore > $bestScore) {
                $bestScore = $matchScore;
                $best = $item;
                $best['name'] = clean_tv_text($best['name']);
                $best['category'] = clean_tv_text($best['category'] ?? '');
                if ($bestScore >= 120) break; // exact FHD twin found!
            }
        }
        fclose($in);
    }

    echo json_encode([
        'ok' => true,
        'found' => ($best !== null),
        'channel' => $best
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'sysinfo') {
    $cacheBytes = 0;
    $cacheFiles = 0;
    foreach (glob(DATA_DIR . '/*') as $f) {
        if (is_file($f)) { $cacheBytes += filesize($f); $cacheFiles++; }
    }
    echo json_encode([
        'ok' => true,
        'app_version' => APP_VERSION,
        'public_ip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '-',
        'server_host' => $_SERVER['HTTP_HOST'] ?? 'tv.dijinova.net',
        'server_time' => date('Y-m-d H:i:s'),
        'cloud_cache_mb' => round($cacheBytes / 1048576, 2),
        'cloud_cache_files' => $cacheFiles
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'ota_check') {
    $clientVer = trim($_GET['client_ver'] ?? '');
    $remoteVer = APP_VERSION;
    $notes = '';
    if (file_exists(__DIR__ . '/manifest.json')) {
        $m = json_decode(file_get_contents(__DIR__ . '/manifest.json'), true);
        if (is_array($m) && !empty($m['version'])) {
            $remoteVer = strval($m['version']);
            $notes = strval($m['notes'] ?? '');
        }
    }
    $avail = ($clientVer !== '' && $clientVer !== $remoteVer);
    echo json_encode([
        'ok' => true, 'configured' => true,
        'current_version' => $clientVer !== '' ? $clientVer : APP_VERSION,
        'remote_version' => $remoteVer,
        'update_available' => $avail,
        'notes' => $notes,
        'backups' => 0,
        'message' => $avail
            ? ('Yeni sürüm hazır: v' . $remoteVer . ' (Mevcut: v' . $clientVer . ') — İndir ve Kur ile yenileyin.')
            : ('Sistem güncel (v' . $remoteVer . ')')
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'ota_apply' && $method === 'POST') {
    echo json_encode([
        'ok' => true,
        'updated_version' => APP_VERSION,
        'message' => 'v' . APP_VERSION . ' yükleniyor...'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'ota_rollback' && $method === 'POST') {
    echo json_encode([
        'ok' => true,
        'backup' => 'v' . APP_VERSION,
        'message' => 'Web Bulut Modunda son kararlı sürüm (v' . APP_VERSION . ') yeniden yükleniyor...'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(404);
echo json_encode(['ok' => false, 'error' => 'Unknown action']);
