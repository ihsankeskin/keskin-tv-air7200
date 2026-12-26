<?php
// Air 7200 Glass OS — SeyirTURK Cloud Bridge & Universal Stream Resolver
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
@set_time_limit(25);

function st_curl($url, $referer = '', $timeout = 8, $extraHeaders = []) {
    $ch = curl_init($url);
    $headers = [
        'Accept: text/html,application/xhtml+xml,application/json,*/*;q=0.8',
        'Accept-Language: tr-TR,tr;q=0.9,en;q=0.8'
    ];
    if ($referer !== '') $headers[] = 'Referer: ' . $referer;
    foreach ($extraHeaders as $eh) $headers[] = $eh;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
    ]);
    $body = curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$body ?: '', $finalUrl ?: $url, $code];
}

function st_clean($s) {
    $s = preg_replace('/\[\/?COLOR[^\]]*\]/i', '', strval($s));
    $s = preg_replace('/\[\/?B\]/i', '', $s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $s);
    return trim($s);
}

function st_get_root() {
    $cacheFile = sys_get_temp_dir() . '/air7200_seyirturk_root.txt';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 3600)) {
        $r = trim(file_get_contents($cacheFile));
        if (stripos($r, 'http') === 0) return rtrim($r, '/');
    }
    list($raw, , $code) = st_curl('https://seyirturk.net/rootcheck/kodi.php', '', 6);
    $raw = trim($raw);
    if ($code >= 200 && $code < 400 && $raw !== '') {
        $dec = base64_decode(strrev($raw), true);
        if ($dec && stripos($dec, 'http') === 0) {
            $root = rtrim(trim($dec), '/');
            @file_put_contents($cacheFile, $root);
            return $root;
        }
    }
    return 'https://beytepemanav.tk';
}

function st_proxy_img($url) {
    $url = trim(strval($url));
    if ($url === '') return '';
    if (strpos($url, '//') === 0) $url = 'https:' . $url;
    return 'img.php?u=' . rawurlencode(rtrim(strtr(base64_encode($url), '+/', '-_'), '='));
}

function st_b64url($s) {
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function st_unpack_js($html) {
    // Dean Edwards eval(function(p,a,c,k,e,d)...) unpacker for third-party embeds
    $unpacked = '';
    if (!preg_match_all("/eval\(function\(p,a,c,k,e,[dr]\)\{.*?\}\('(.*?)',(\d+),(\d+),'(.*?)'\.split\('\|'\)/s", $html, $ms, PREG_SET_ORDER)) {
        return '';
    }
    foreach ($ms as $m) {
        $p = stripslashes($m[1]);
        $a = intval($m[2]);
        $c = intval($m[3]);
        $k = explode('|', $m[4]);
        $dict = [];
        for ($i = 0; $i < $c; $i++) {
            $key = base_convert($i, 10, max(2, min(36, $a)));
            if (!empty($k[$i])) $dict[$key] = $k[$i];
        }
        $out = preg_replace_callback('/\b[0-9a-zA-Z]+\b/', function($w) use ($dict) {
            return isset($dict[$w[0]]) ? $dict[$w[0]] : $w[0];
        }, $p);
        $unpacked .= "\n" . $out;
    }
    return $unpacked;
}

function st_extract_media_urls($html, $baseUrl) {
    $found = [];
    // Decode \u0022 / \u0026 / \\/ / \/ escapes and unpack any Dean Edwards JS
    $work = $html;
    if (strpos($work, '\u0022') !== false || strpos($work, '\u0026') !== false || strpos($work, '\\/') !== false) {
        $dec = str_replace(['\u0022', '\u0026', '\u002F', '\u0027'], ['"', '&', '/', "'"], $html);
        $dec = str_replace(['\\\\/', '\\/'], ['/', '/'], $dec);
        $work .= "\n" . $dec;
    }
    $unpacked = st_unpack_js($html);
    if ($unpacked !== '') $work .= "\n" . $unpacked;

    // 1. Direct m3u8 / mp4 / mp3 / aac links in HTML or JS strings
    if (preg_match_all('#(https?:\\\\?/\\\\?/[^"\'\s<>\\\\]+?\.(?:m3u8|mp4|mp3|aac)(?:\?[^"\'\s<>\\\\]*)?)#i', $work, $m)) {
        foreach ($m[1] as $u) {
            $u = html_entity_decode(str_replace('\\/', '/', $u), ENT_QUOTES);
            if (preg_match('/trailer|preview|subaxe\.|reklam|preroll|\.js(\?|$)/i', $u)) continue;
            $found[] = $u;
        }
    }
    // 2. file/src/stream: "..." with m3u8/mp4/master.txt/playlist/stream.php/manifest.php
    if (preg_match_all('#(?:file|src|source|stream|hlsUrl|streamUrl|liveUrl)\s*["\']?\s*[:=]\s*["\']([^"\']+(?:m3u8|mp4|mp3|aac|master\.txt|playlist|stream\.php|manifest\.php)[^"\']*)["\']#i', $work, $m2)) {
        foreach ($m2[1] as $u) {
            $u = html_entity_decode(str_replace('\\/', '/', trim($u)), ENT_QUOTES);
            if (strpos($u, '//') === 0) $u = 'https:' . $u;
            if (stripos($u, 'http') === 0) $found[] = $u;
        }
    }
    // 3. Base64 atob("...") encoded URLs
    if (preg_match_all('#atob\(\s*["\']([A-Za-z0-9+/=]{20,})["\']\s*\)#', $work, $m3)) {
        foreach ($m3[1] as $b64) {
            $dec = base64_decode($b64, true);
            if ($dec && preg_match('#https?://[^\s"\'<>]+(?:m3u8|mp4|master\.txt|stream\.php)#i', $dec, $dm)) {
                $found[] = html_entity_decode($dm[0], ENT_QUOTES);
            }
        }
    }
    return array_values(array_unique($found));
}

function st_extract_vtt_subtitles($html, $baseUrl) {
    $subs = [];
    $seen = [];
    $work = $html;
    if (strpos($work, '\u0022') !== false || strpos($work, '\\/') !== false) {
        $dec = str_replace(['\u0022', '\u0026', '\u002F'], ['"', '&', '/'], $html);
        $dec = str_replace(['\\\\/', '\\/'], ['/', '/'], $dec);
        $work .= "\n" . $dec;
    }
    if (preg_match_all('#(https?://[^"\'\s<>\\\\]+?\.vtt(?:\?[^"\'\s<>\\\\]*)?)#i', $work, $m)) {
        foreach ($m[1] as $u) {
            $u = html_entity_decode($u, ENT_QUOTES);
            if (isset($seen[$u]) || stripos($u, 'thumb') !== false || stripos($u, 'sprite') !== false) continue;
            $seen[$u] = 1;
            $ul = strtolower($u);
            $name = 'Altyazı';
            $lang = '';
            if (preg_match('/(_tr|\/tr\.|tur\.|turk)/i', $ul)) { $name = 'Türkçe'; $lang = 'tr'; }
            elseif (preg_match('/(_en|\/en\.|eng\.)/i', $ul)) { $name = 'İngilizce'; $lang = 'en'; }
            if (stripos($ul, 'forced') !== false) $name .= ' (Zorunlu)';
            $subs[] = ['name' => $name, 'lang' => $lang, 'url' => $u];
        }
    }
    return $subs;
}

function st_probe_content_type($url, $referer = '') {
    $ctype = '';
    $finalUrl = $url;
    $ch = curl_init($url);
    $hdrs = [];
    if ($referer !== '') $hdrs[] = 'Referer: ' . $referer;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18',
        CURLOPT_HEADERFUNCTION => function($c, $line) use (&$ctype) {
            if (stripos($line, 'Content-Type:') === 0) {
                $ctype = strtolower(trim(substr($line, 13)));
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function($c, $data) {
            return 0; // abort right after headers!
        }
    ]);
    @curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
    curl_close($ch);
    return [$ctype, $finalUrl];
}

function st_extract_iframes($html, $baseUrl) {
    $iframes = [];
    if (preg_match_all('#<iframe[^>]+(?:src|data-src)\s*=\s*["\']([^"\']+)["\']#i', $html, $m)) {
        $p = parse_url($baseUrl);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
        foreach ($m[1] as $src) {
            $src = html_entity_decode(trim($src), ENT_QUOTES);
            if ($src === '' || stripos($src, 'about:blank') === 0 || stripos($src, 'google') !== false || stripos($src, 'facebook') !== false || stripos($src, 'youtube') !== false) continue;
            if (strpos($src, '//') === 0) $src = 'https:' . $src;
            elseif ($src[0] === '/') $src = $origin . $src;
            if (stripos($src, 'http') === 0) $iframes[] = $src;
        }
    }
    return array_values(array_unique($iframes));
}

$action = $_GET['action'] ?? 'categories';
$root = st_get_root();
$back = $root . '/sey/back/';
$kodi = $root . '/sey/kodi/';
$stHeaders = ['bety: jughead'];

function st_fix_url($u) {
    $u = trim(strval($u));
    // Fix SeyirTURK malformed URLs like "http://beytepemanav.tk/sey/kodi/https://iptv-org..."
    if (preg_match('#https?://[^/]+/sey/kodi/(https?://.+)#i', $u, $m)) {
        $u = $m[1];
    }
    if (strpos($u, 'http://beytepemanav.tk') === 0) {
        $u = str_replace('http://', 'https://', $u);
    }
    return $u;
}

if ($action === 'categories') {
    $section = trim($_GET['section'] ?? 'live');
    $epMap = [
        'live'  => $kodi . 'iptv.php?ct=1',
        'movie' => $kodi . 'filmler.php?ct=1',
        'tv'    => $kodi . 'diziler.php?ct=1',
        'radio' => $kodi . 'radyo.php?ct=1'
    ];
    $ep = $epMap[$section] ?? $epMap['live'];
    list($body, , $code) = st_curl($ep, '', 8, $stHeaders);
    $j = json_decode($body, true);
    $raw = $j['movies'] ?? $j['links'] ?? $j['radios'] ?? [];
    $cats = [];
    foreach ($raw as $idx => $r) {
        $nm = st_clean($r['Name'] ?? $r['name'] ?? $r['title'] ?? '');
        $lnk = st_fix_url($r['Link'] ?? $r['link'] ?? '');
        if ($nm === '' || $lnk === '') continue;
        // Skip adult & server-side account/VIP-only endpoints (type=user / watched / foryou / search / sites / studios / ulkeler)
        if (stripos($nm, 'adult') !== false || stripos($lnk, '/Adult/') !== false || stripos($lnk, 'adultiptv') !== false) continue;
        if (stripos($lnk, 'type=user') !== false || stripos($lnk, 'genre=watched') !== false || stripos($lnk, 'foryou.php') !== false || stripos($lnk, '/search.php') !== false) continue;
        if (preg_match('#/(sites|sites_tv|studios|studios_tv|ulkeler|ulkelerdizi)\.php#i', $lnk)) continue;
        if (strpos($lnk, 'ct=') === false && stripos($lnk, 'beytepe') !== false) {
            $lnk .= (strpos($lnk, '?') !== false ? '&' : '?') . 'ct=1';
        }
        if (stripos($lnk, 'show.php') !== false && stripos($lnk, 'size=') === false && stripos($lnk, 'type=random') === false) {
            $lnk .= '&size=200';
        }
        $knd = $section;
        if (($section === 'live' || $section === 'radio') && preg_match('/\.m3u8?(\?|$)/i', $lnk)) {
            $knd = 'live_m3u';
        }
        $cats[] = [
            'id' => $section . '_' . ($r['ID'] ?? $idx),
            'name' => $nm,
            'kind' => $knd,
            'url' => $lnk,
            'poster' => st_proxy_img($r['Image'] ?? ''),
            'summary' => st_clean($r['Summary'] ?? '')
        ];
    }
    echo json_encode(['ok' => true, 'section' => $section, 'root' => $root, 'categories' => $cats], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function st_norm_tr($s) {
    $s = str_replace(['İ', 'I', 'Ş', 'Ğ', 'Ü', 'Ö', 'Ç', 'ı'], ['i', 'i', 's', 'g', 'u', 'o', 'c', 'i'], strval($s));
    return strtolower($s);
}

function st_format_item($r, $kind, $isFolder = false, $isLive = false, $directLink = '') {
    $nm = st_clean($r['Name'] ?? $r['name'] ?? $r['title'] ?? 'Bilinmeyen');
    $yr = substr(strval($r['ReleaseDate'] ?? ''), 0, 4);
    if ($yr === '1900' || $yr === '0000') $yr = '';
    $itemType = $isFolder ? 'folder' : ($isLive ? 'live' : ((strtolower(strval($r['Type'] ?? $kind)) === 'tv' || $kind === 'tv') ? 'tv' : 'movie'));
    return [
        'id' => strval($r['ID'] ?? ''),
        'name' => $nm,
        'type' => $itemType,
        'url' => ($isFolder || $isLive) ? $directLink : '',
        'poster' => st_proxy_img($r['Image'] ?? $r['icon'] ?? ''),
        'summary' => st_clean($r['Summary'] ?? ($isFolder ? 'Alt kategori / liste' : ($isLive ? 'SeyirTURK Canlı Yayın' : ''))),
        'genres' => st_clean($r['Genres'] ?? ($isFolder ? 'Kategori' : ($isLive ? ($kind === 'radio' ? 'Radyo' : 'Canlı TV') : ''))),
        'year' => $yr,
        'imdb' => (strval($r['IMDBScore'] ?? '0') !== '0' && strval($r['IMDBScore'] ?? '') !== '') ? strval($r['IMDBScore']) : '',
        'runtime' => (intval($r['Runtime'] ?? 0) > 0) ? (intval($r['Runtime']) . ' dk') : ''
    ];
}

function st_public_catalog($kind, $back, $stHeaders) {
    $kind = ($kind === 'tv') ? 'tv' : 'movie';
    $cacheFile = rtrim(sys_get_temp_dir(), '/') . '/st_pubcat_v1_' . $kind . '.json';
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 1800) {
        $cached = @json_decode(@file_get_contents($cacheFile), true);
        if (is_array($cached) && count($cached) > 0) return $cached;
    }
    $urls = ($kind === 'tv') ? [
        $back . 'show.php?type=genre&p_type=TV&start=0&size=500&genre=all&ct=1',
        $back . 'show.php?start=0&size=500&type=tr_tv&ct=1',
        $back . 'show.php?start=0&size=500&type=en_tv&ct=1',
        $back . 'show.php?type=all&p_type=TV&ct=1'
    ] : [
        $back . 'show.php?type=genre&genre=TRDUB&start=0&size=500&ct=1',
        $back . 'show.php?type=genre&genre=TRSUB&start=0&size=500&ct=1',
        $back . 'show.php?type=genre&genre=Yerli&start=0&size=500&ct=1',
        $back . 'show.php?type=genre&genre=Yesilcam&start=0&size=500&ct=1',
        $back . 'show.php?type=genre&genre=4KK&start=0&size=500&ct=1',
        $back . 'show.php?type=all&ct=1&size=200',
        $back . 'show.php?type=pop&ct=1&size=200',
        $back . 'show.php?type=top&ct=1&size=200'
    ];
    $mh = curl_multi_init();
    $chs = [];
    foreach ($urls as $i => $u) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'Mozilla/5.0',
            CURLOPT_HTTPHEADER => $stHeaders
        ]);
        curl_multi_add_handle($mh, $ch);
        $chs[$i] = $ch;
    }
    do {
        $status = curl_multi_exec($mh, $active);
        if ($active) curl_multi_select($mh, 0.5);
    } while ($active && $status === CURLM_OK);

    $seen = [];
    $out = [];
    foreach ($chs as $ch) {
        $body = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        $j = @json_decode($body, true);
        if (!is_array($j)) continue;
        $rawItems = $j['movies'] ?? $j['series'] ?? $j['items'] ?? [];
        foreach ($rawItems as $r) {
            if (!empty($r['isAdult']) && strval($r['isAdult']) === '1') continue;
            $id = strval($r['ID'] ?? '');
            if ($id === '' || $id === '0' || isset($seen[$id])) continue;
            $nm = st_clean($r['Name'] ?? $r['name'] ?? '');
            if ($nm === '' || stripos($nm, 'adult') !== false || stripos($nm, 'vip olman') !== false) continue;
            $seen[$id] = true;
            $out[] = st_format_item($r, $kind, false, false, '');
        }
    }
    curl_multi_close($mh);
    if (count($out) > 0) {
        @file_put_contents($cacheFile, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    return $out;
}

if ($action === 'list') {
    $url = st_fix_url($_GET['url'] ?? '');
    $q = trim($_GET['q'] ?? '');
    $kind = trim($_GET['kind'] ?? 'movie');

    // Direct M3U live TV / radio list
    if ($kind === 'live_m3u' || preg_match('/\.m3u8?(\?|$)/i', $url)) {
        list($body, , $code) = st_curl($url, '', 10, $stHeaders);
        $items = [];
        $ql = mb_strtolower($q, 'UTF-8');
        $pending = null;
        foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (strpos($line, '#EXTINF') === 0) { $pending = $line; continue; }
            if ($line[0] === '#') continue;
            if ($pending === null) continue;
            $u = $line; $ext = $pending; $pending = null;
            if (stripos($u, 'http') !== 0) continue;
            $comma = strrpos($ext, ',');
            $nm = st_clean($comma !== false ? substr($ext, $comma + 1) : 'Kanal');
            if ($ql !== '' && mb_strpos(mb_strtolower($nm, 'UTF-8'), $ql) === false) continue;
            $logo = '';
            if (preg_match('/tvg-logo="([^"]*)"/', $ext, $lm)) $logo = trim($lm[1]);
            $grp = '';
            if (preg_match('/group-title="([^"]*)"/', $ext, $gm)) $grp = st_clean($gm[1]);
            $items[] = [
                'id' => strval(count($items) + 1),
                'name' => $nm,
                'type' => 'live',
                'url' => $u,
                'poster' => st_proxy_img($logo),
                'summary' => 'SeyirTURK Canlı TV' . ($grp !== '' ? (' • ' . $grp) : ''),
                'genres' => $grp ?: 'Canlı TV',
                'year' => '', 'imdb' => '', 'runtime' => ''
            ];
            if (count($items) >= 150) break;
        }
        echo json_encode(['ok' => true, 'items' => $items, 'total' => count($items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Public catalog search for Movie & TV (fast local search over public non-VIP catalog)
    if ($q !== '' && ($kind === 'movie' || $kind === 'tv')) {
        $cat = st_public_catalog($kind, $back, $stHeaders);
        $qn = st_norm_tr($q);
        $exact = [];
        $other = [];
        foreach ($cat as $it) {
            $nmN = st_norm_tr($it['name']);
            $gnN = st_norm_tr($it['genres'] . ' ' . $it['year']);
            $smN = st_norm_tr($it['summary']);
            if (strpos($nmN, $qn) !== false) {
                $exact[] = $it;
            } elseif (strpos($gnN, $qn) !== false || strpos($smN, $qn) !== false) {
                $other[] = $it;
            }
        }
        $merged = array_slice(array_merge($exact, $other), 0, 150);
        echo json_encode(['ok' => true, 'items' => $merged, 'total' => count($merged), 'source' => 'public_catalog'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Map public-equivalent country/year filters if remote endpoint is VIP-gated
    if ($url !== '' && preg_match('/[?&]genre=([^&]+)/i', $url, $gm)) {
        $gval = urldecode($gm[1]);
        if (preg_match('/^(19\d{2}|20\d{2})$/', $gval)) {
            $cat = st_public_catalog($kind, $back, $stHeaders);
            $matched = [];
            foreach ($cat as $it) {
                if ($it['year'] === $gval) $matched[] = $it;
            }
            usort($matched, function($a, $b) {
                return floatval($b['imdb']) <=> floatval($a['imdb']);
            });
            $matched = array_slice($matched, 0, 200);
            echo json_encode(['ok' => true, 'items' => $matched, 'total' => count($matched), 'source' => 'public_year'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if (strtolower($gval) === 'tr') {
            $url = ($kind === 'tv')
                ? ($back . 'show.php?start=0&size=500&type=tr_tv&ct=1')
                : ($back . 'show.php?type=genre&genre=Yerli&start=0&size=500&ct=1');
        } elseif (strtolower($gval) === 'de' && $kind === 'movie') {
            $url = $back . 'show.php?type=genre&genre=Almanca&start=0&size=500&ct=1';
        }
    }

    if ($url === '') $url = $back . 'show.php?type=all&ct=1';
    list($body, , $code) = st_curl($url, '', 8, $stHeaders);

    // Some SeyirTURK PHP endpoints return raw M3U text even without .m3u extension!
    if (strpos($body, '#EXTM3U') !== false || strpos($body, '#EXTINF') !== false) {
        $items = [];
        $ql = mb_strtolower($q, 'UTF-8');
        $pending = null;
        foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (strpos($line, '#EXTINF') === 0) { $pending = $line; continue; }
            if ($line[0] === '#') continue;
            if ($pending === null) continue;
            $u = $line; $ext = $pending; $pending = null;
            if (stripos($u, 'http') !== 0) continue;
            $comma = strrpos($ext, ',');
            $nm = st_clean($comma !== false ? substr($ext, $comma + 1) : 'Kanal');
            if ($ql !== '' && mb_strpos(mb_strtolower($nm, 'UTF-8'), $ql) === false) continue;
            $logo = '';
            if (preg_match('/tvg-logo="([^"]*)"/', $ext, $lm)) $logo = trim($lm[1]);
            $items[] = [
                'id' => strval(count($items) + 1),
                'name' => $nm, 'type' => 'live', 'url' => $u,
                'poster' => st_proxy_img($logo), 'summary' => 'SeyirTURK Canlı TV',
                'genres' => 'Canlı TV', 'year' => '', 'imdb' => '', 'runtime' => ''
            ];
            if (count($items) >= 150) break;
        }
        echo json_encode(['ok' => true, 'items' => $items, 'total' => count($items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $j = json_decode($body, true);
    $rawItems = $j['links'] ?? $j['movies'] ?? $j['series'] ?? $j['items'] ?? $j['radios'] ?? [];
    $items = [];
    $ql = mb_strtolower($q, 'UTF-8');
    foreach ($rawItems as $r) {
        if (!empty($r['isAdult']) && strval($r['isAdult']) === '1') continue;
        $nm = st_clean($r['Name'] ?? $r['name'] ?? $r['title'] ?? 'Bilinmeyen');
        if (stripos($nm, 'adult') !== false || stripos($nm, 'vip olman') !== false || stripos(strval($r['Image'] ?? ''), 'no_access.png') !== false) continue;
        if (($kind === 'live' || $kind === 'radio') && $ql !== '' && mb_strpos(mb_strtolower($nm, 'UTF-8'), $ql) === false) continue;
        $yr = substr(strval($r['ReleaseDate'] ?? ''), 0, 4);
        if ($yr === '1900' || $yr === '0000') $yr = '';
        $directLink = st_fix_url($r['Link'] ?? $r['link'] ?? '');

        // Detect sub-folder (e.g. Türler/Yıllar/Ülkeler/Siteler/Dünya IPTVleri pointing to another seyirturk JSON/M3U)
        $isFolder = ($directLink !== '' && (
            stripos($directLink, '/sey/back/show.php') !== false ||
            stripos($directLink, '/sey/kodi/') !== false ||
            preg_match('/\.m3u8?(\?|$)/i', $directLink) && ($kind === 'live' && !empty($j['movies']))
        ));
        $isLive = !$isFolder && ($kind === 'live' || $kind === 'radio' || !empty($j['isIPTV']) || ($directLink !== '' && !empty($j['links'])));
        $itemType = $isFolder ? 'folder' : ($isLive ? 'live' : ((strtolower(strval($r['Type'] ?? $kind)) === 'tv' || $kind === 'tv') ? 'tv' : 'movie'));

        $items[] = [
            'id' => $isLive ? strval(count($items) + 1) : strval($r['ID'] ?? (count($items) + 1)),
            'name' => $nm,
            'type' => $itemType,
            'url' => ($isFolder || $isLive) ? $directLink : '',
            'poster' => st_proxy_img($r['Image'] ?? $r['icon'] ?? ''),
            'summary' => st_clean($r['Summary'] ?? ($isFolder ? 'Alt kategori / liste' : ($isLive ? 'SeyirTURK Canlı Yayın' : ''))),
            'genres' => st_clean($r['Genres'] ?? ($isFolder ? 'Kategori' : ($isLive ? ($kind === 'radio' ? 'Radyo' : 'Canlı TV') : ''))),
            'year' => $yr,
            'imdb' => (strval($r['IMDBScore'] ?? '0') !== '0' && strval($r['IMDBScore'] ?? '') !== '') ? strval($r['IMDBScore']) : '',
            'runtime' => (intval($r['Runtime'] ?? 0) > 0) ? (intval($r['Runtime']) . ' dk') : ''
        ];
        if (count($items) >= 200) break;
    }
    echo json_encode(['ok' => true, 'items' => $items, 'total' => count($items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'episodes') {
    $id = preg_replace('/[^0-9]/', '', $_GET['id'] ?? '');
    if ($id === '') { echo json_encode(['ok' => false, 'episodes' => []]); exit; }
    list($body, , $code) = st_curl($back . 'episodes.php?id=' . $id . '&ct=1', '', 8, $stHeaders);
    $j = json_decode($body, true);
    $eps = [];
    foreach (($j['episodes'] ?? []) as $e) {
        $s = intval($e['Season'] ?? 0);
        $ep = intval($e['Episode'] ?? 0);
        $tag = ($s > 0 || $ep > 0) ? ('S' . str_pad($s, 2, '0', STR_PAD_LEFT) . 'E' . str_pad($ep, 2, '0', STR_PAD_LEFT) . ' • ') : '';
        $eps[] = [
            'id' => strval($e['E_ID'] ?? $e['ID'] ?? ''),
            'show_id' => $id,
            'season' => $s,
            'episode' => $ep,
            'name' => $tag . st_clean($e['Name'] ?? ('Bölüm ' . $ep)),
            'poster' => st_proxy_img($e['Image'] ?? ''),
            'summary' => st_clean($e['Summary'] ?? ''),
            'year' => substr(strval($e['ReleaseDate'] ?? ''), 0, 4),
            'imdb' => strval($e['IMDBScore'] ?? '')
        ];
    }
    echo json_encode(['ok' => true, 'show_id' => $id, 'episodes' => $eps], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'streams') {
    $id = preg_replace('/[^0-9]/', '', $_GET['id'] ?? '');
    $eid = preg_replace('/[^0-9]/', '', $_GET['e_id'] ?? '');
    $sn = intval($_GET['s'] ?? 0);
    $en = intval($_GET['e'] ?? 0);
    if ($id === '' && $eid === '') { echo json_encode(['ok' => false, 'links' => []]); exit; }
    $epUrl = $back . 'streams.php?id=' . ($id !== '' ? $id : $eid);
    if ($eid !== '') {
        $epUrl .= '&isTv=1&e=' . $en . '&s=' . $sn . '&e_id=' . $eid;
    }
    $epUrl .= '&ct=1';
    list($body, , $code) = st_curl($epUrl, '', 8, $stHeaders);
    $j = json_decode($body, true);
    $links = [];
    foreach (($j['links'] ?? []) as $idx => $l) {
        $u = trim(strval($l['Link'] ?? ''));
        if ($u === '') continue;
        $prov = st_clean($l['Provider'] ?? $l['MainProvider'] ?? ('Kaynak #' . ($idx + 1)));
        $langTag = '';
        if (strpos($u, 'l=1') !== false) $langTag = ' [TR Dublaj]';
        elseif (strpos($u, 'l=0') !== false) $langTag = ' [TR Altyazı]';
        $isFast = (
            stripos($u, 'setfilmizle') !== false ||
            stripos($u, 'diziyou') !== false ||
            stripos($u, 'dizilab') !== false ||
            stripos($u, 'dizirella') !== false ||
            stripos($u, 'dizibal') !== false ||
            stripos($u, 'canlidizi') !== false ||
            stripos($u, 'filmekseni') !== false ||
            preg_match('/\.(m3u8|mp4)(\?|$)/i', $u)
        );
        $prio = 1;
        if (preg_match('/\.(m3u8|mp4)(\?|$)/i', $u)) $prio = 10;
        elseif (stripos($u, 'setfilmizle') !== false) $prio = 9;
        elseif (stripos($u, 'diziyou') !== false) $prio = 8;
        elseif (stripos($u, 'dizilab') !== false || stripos($u, 'dizirella') !== false) $prio = 8;
        elseif (stripos($u, 'dizibal') !== false) $prio = 7;
        elseif (stripos($u, 'canlidizi') !== false) $prio = 7;
        elseif (stripos($u, 'filmekseni') !== false) $prio = 6;
        elseif (preg_match('/pichive|filmmakinesi|fullhdfilmizlesene|webteizle|yabancidizi\.news|dizibox|dizitime/i', $u)) $prio = 0;
        $links[] = [
            'id' => $idx + 1,
            'name' => ($isFast ? '★ ' : '') . $prov . $langTag,
            'provider' => $prov,
            'url' => $u,
            'title' => st_clean($l['name'] ?? ''),
            'summary' => st_clean($l['Summary'] ?? ''),
            'poster' => st_proxy_img($l['Image'] ?? ''),
            'prio' => $prio
        ];
    }
    usort($links, function($a, $b) { return ($b['prio'] <=> $a['prio']) ?: ($a['id'] <=> $b['id']); });
    if (count($links) > 0) {
        $autoKey = ($eid !== '') ? ($id . ':' . $eid . ':' . $sn . ':' . $en) : $id;
        array_unshift($links, [
            'id' => 0,
            'name' => '⚡ Otomatik En İyi Kaynağı Bul & Oynat',
            'provider' => 'Otomatik',
            'url' => 'auto:' . $autoKey,
            'title' => $links[0]['title'],
            'summary' => $links[0]['summary'],
            'poster' => $links[0]['poster'],
            'prio' => 99
        ]);
    }
    echo json_encode(['ok' => true, 'links' => $links], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function st_curl_post($url, $postData, $referer = '', $timeout = 8) {
    $ch = curl_init($url);
    $hdrs = ['X-Requested-With: XMLHttpRequest'];
    if ($referer !== '') $hdrs[] = 'Referer: ' . $referer;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postData,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return $body ?: '';
}

function st_fnv1a32($s) {
    $h = 2166136261;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $h ^= ord($s[$i]);
        $h = ($h * 16777619) & 0xFFFFFFFF;
    }
    return dechex($h);
}

function st_parse_vtt_time($t) {
    $t = str_replace(',', '.', trim($t));
    $parts = explode(':', $t);
    if (count($parts) === 3) {
        return intval($parts[0]) * 3600000 + intval($parts[1]) * 60000 + intval(round(floatval($parts[2]) * 1000));
    } elseif (count($parts) === 2) {
        return intval($parts[0]) * 60000 + intval(round(floatval($parts[1]) * 1000));
    }
    return 0;
}

if ($action === 'sub') {
    $rawU = trim($_GET['url'] ?? '');
    $s = strtr($rawU, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    $subUrl = base64_decode($s, true) ?: '';
    $subRef = '';
    if (!empty($_GET['ref'])) {
        $rs = strtr(trim($_GET['ref']), '-_', '+/');
        $rp = strlen($rs) % 4;
        if ($rp) $rs .= str_repeat('=', 4 - $rp);
        $subRef = base64_decode($rs, true) ?: '';
    }
    if ($subRef === '' && stripos($subUrl, 'alacati') !== false) $subRef = 'https://setplay.skin/';
    if (stripos($subUrl, 'http') !== 0) { echo json_encode(['ok' => false, 'cues' => []]); exit; }
    list($vtt, , $code) = st_curl($subUrl, $subRef, 8, ['Accept: */*']);
    if (!$vtt || $code >= 400) { echo json_encode(['ok' => false, 'cues' => []]); exit; }
    $cues = [];
    $blocks = preg_split("/\r?\n\r?\n/", str_replace("\r\n", "\n", $vtt));
    foreach ($blocks as $blk) {
        $lines = explode("\n", trim($blk));
        $timeIdx = -1;
        foreach ($lines as $li => $ln) {
            if (strpos($ln, '-->') !== false) { $timeIdx = $li; break; }
        }
        if ($timeIdx === -1) continue;
        $tp = explode('-->', $lines[$timeIdx]);
        $stMs = st_parse_vtt_time($tp[0]);
        $enMs = st_parse_vtt_time(preg_replace('/\s+.*$/', '', trim($tp[1] ?? '')));
        $txtLines = array_slice($lines, $timeIdx + 1);
        $txt = trim(strip_tags(implode("\n", $txtLines)));
        if ($txt !== '' && $enMs > $stMs) {
            $cues[] = [$stMs, $enMs, $txt];
        }
    }
    echo json_encode(['ok' => true, 'cues' => $cues], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function st_resolve_setfilmizle($url) {
    list($html, $finalUrl, ) = st_curl($url, '', 8);
    if (!$html) return null;
    if (!preg_match('/video\s*:\s*["\']([a-f0-9]+)["\']/i', $html, $nm)) return null;
    if (!preg_match('/id=["\']stfPlayer["\'][^>]+data-post-id=["\'](\d+)["\']/i', $html, $pm)) {
        if (!preg_match('/data-post-id=["\'](\d+)["\']/i', $html, $pm)) return null;
    }
    $pname = 'SetPlay';
    if (preg_match('/data-player-name=["\']([^"\']+)["\']/i', $html, $pnm)) $pname = $pnm[1];
    $p = parse_url($finalUrl);
    $ajaxUrl = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? 'www.setfilmizle.ltd') . '/wp-admin/admin-ajax.php';
    $post = http_build_query([
        'action' => 'get_video_url',
        'nonce' => $nm[1],
        'post_id' => $pm[1],
        'player_name' => $pname,
        'part_key' => ''
    ]);
    $resp = st_curl_post($ajaxUrl, $post, $finalUrl, 8);
    $j = json_decode($resp, true);
    $bridge = $j['data']['stream']['url'] ?? '';
    if ($bridge === '') return null;
    $nb2 = $bridge . (strpos($bridge, '?') !== false ? '&' : '?') . 'nb2=1';
    list($bh, $effBridge, ) = st_curl($nb2, $finalUrl, 8);
    if (!$bh) return null;
    $spRaw = '';
    $spKey = ''; $spT = time();
    if (preg_match('/SPG_A\s*=\s*(\{[^}]+\})/', $bh, $spgm)) {
        $spj = json_decode($spgm[1], true);
        if (!empty($spj['sp'])) {
            $spKey = $spj['sp'];
            $spT = intval($spj['spT'] ?? time());
            $spRaw = $spKey . '|' . $spT;
        }
    }
    // Extract WebVTT subtitles from STF_KOPRU
    $subs = [];
    if (preg_match('/subtitles\s*:\s*(\[[^\]]*\])/is', $bh, $subm)) {
        $sj = json_decode($subm[1], true);
        if (is_array($sj)) {
            foreach ($sj as $sb) {
                $f = trim($sb['file'] ?? '');
                if ($f === '') continue;
                $lbl = st_clean($sb['label'] ?? ($sb['lang'] ?? 'Altyazı'));
                if (!empty($sb['forced'])) $lbl .= ' (Zorunlu)';
                $subs[] = ['name' => $lbl, 'lang' => strval($sb['lang'] ?? ''), 'url' => $f];
            }
        }
    }
    if (preg_match('/STF_KOPRU\s*=\s*\{[^}]*src\s*:\s*["\']([^"\']+)["\']/is', $bh, $sm) || preg_match('/manifest\.php\?t=[^"\'\s<>]+/i', $bh, $sm)) {
        $rel = isset($sm[1]) ? $sm[1] : $sm[0];
        $bp = parse_url($effBridge);
        $bOrigin = ($bp['scheme'] ?? 'https') . '://' . ($bp['host'] ?? 'setplay.skin');
        $bDir = rtrim(dirname($bp['path'] ?? '/player/'), '/') . '/';
        $murl = (stripos($rel, 'http') === 0) ? $rel : ($bOrigin . ($rel[0] === '/' ? $rel : ($bDir . $rel)));

        // Quickly probe master manifest to extract Audio Language tracks!
        $audios = [];
        $extra = ['Accept: */*', 'Origin: ' . $bOrigin];
        if ($spKey !== '') {
            $r = base_convert(mt_rand(100000, 999999999), 10, 36);
            $extra[] = 'X-Sp: ' . $spT . '.' . $r . '.' . st_fnv1a32($spKey . '|' . $spT . '|' . $r);
        }
        list($mBody, , $mCode) = st_curl($murl, $effBridge, 8, $extra);
        if ($mBody && $mCode < 400) {
            $aIdx = 0;
            foreach (preg_split("/\r\n|\n|\r/", $mBody) as $mln) {
                $mln = trim($mln);
                if (strpos($mln, '#EXT-X-MEDIA:TYPE=AUDIO') === 0) {
                    $aname = 'Ses #' . ($aIdx + 1);
                    if (preg_match('/NAME="([^"]+)"/', $mln, $am)) $aname = $am[1];
                    $alang = '';
                    if (preg_match('/LANGUAGE="([^"]+)"/', $mln, $lm)) $alang = $lm[1];
                    $audios[] = [
                        'idx' => $aIdx,
                        'name' => $aname,
                        'lang' => $alang,
                        'default' => (stripos($mln, 'DEFAULT=YES') !== false)
                    ];
                    $aIdx++;
                }
            }
        }
        return ['url' => $murl, 'ref' => $effBridge, 'sp' => $spRaw, 'audios' => $audios, 'subtitles' => $subs, 'is_hls' => true];
    }
    return null;
}

function st_resolve_filmekseni($url) {
    list($html, $finalUrl, ) = st_curl($url, '', 8);
    if (!$html) return null;
    if (!preg_match("/PlayerData\(JSON\.parse\('(.*?)'\)\)/s", $html, $m)) return null;
    $raw = str_replace(['\u0022', '\u0026', '\u002F', '\u003C', '\u003E', '\u0027', '\\/'], ['"', '&', '/', '<', '>', "'", '/'], $m[1]);
    $fp = parse_url($finalUrl);
    $feRef = ($fp['scheme'] ?? 'https') . '://' . ($fp['host'] ?? 'filmekseni.pro') . '/';
    if (!preg_match_all('/"link":"([^"]+)"[^}]*?"service_slug":"([^"]*)"[^}]*?"template":"([^"]+)"/i', $raw, $ms, PREG_SET_ORDER)) {
        return null;
    }
    foreach (array_slice($ms, 0, 5) as $row) {
        $lnk = $row[1];
        $slug = $row[2];
        $tpl = base64_decode($row[3], true);
        if (!$tpl) continue;
        $ifrHtml = str_replace(['{link}', '{slug}'], [$lnk, $slug], $tpl);
        if (preg_match('/(?:src|data-src)=["\']([^"\']+)["\']/i', $ifrHtml, $im)) {
            $iu = html_entity_decode(trim($im[1]), ENT_QUOTES);
            if (strpos($iu, '//') === 0) $iu = 'https:' . $iu;
            list($ib, $ieff, $ic) = st_curl($iu, $feRef, 8);
            if (!$ib || $ic >= 400) continue;
            $media = st_extract_media_urls($ib, $ieff);
            if (count($media) > 0) {
                return ['url' => $media[0], 'ref' => $ieff, 'sp' => '', 'is_hls' => (stripos($media[0], '.m3u8') !== false)];
            }
        }
    }
    return null;
}

function st_resolve_dizibal($url) {
    list($html, $finalUrl, ) = st_curl($url, '', 8);
    if (!$html) return null;
    if (!preg_match('/data-pv=["\']([A-Za-z0-9_-]{8,})["\']/i', $html, $pm)) return null;
    $slug = $pm[1];
    $pBase = 'https://play2.pilavyerplay.top';
    if (preg_match('#(https?://[a-z0-9.-]*pilavyer[a-z0-9.-]*)/(?:assets/js/core|e/c)\.js#i', $html, $bm)) {
        $pBase = rtrim($bm[1], '/');
    }
    $fp = parse_url($finalUrl);
    $dbRef = ($fp['scheme'] ?? 'https') . '://' . ($fp['host'] ?? 'dizibal.icu') . '/';
    $sUrl = $pBase . '/assets/js/s.php?s=' . rawurlencode($slug);
    list($sb, $seff, $sc) = st_curl($sUrl, $dbRef, 8);
    if (!$sb || $sc >= 400) return null;
    if (preg_match('/"stream"\s*:\s*"([^"]+)"/i', $sb, $sm)) {
        $stUrl = str_replace(['\u0026', '\\/'], ['&', '/'], $sm[1]);
        return ['url' => $stUrl, 'ref' => $seff, 'sp' => '', 'is_hls' => true];
    }
    $media = st_extract_media_urls($sb, $seff);
    if (count($media) > 0) {
        return ['url' => $media[0], 'ref' => $seff, 'sp' => '', 'is_hls' => true];
    }
    return null;
}

function st_resolve_single($url) {
    $referer = '';
    if (strpos($url, '#Referer=') !== false) {
        list($url, $referer) = explode('#Referer=', $url, 2);
    }

    // 1. Karnaval / StreamTheWorld Radios
    if (stripos($url, 'streamtheworld.com/api/livestream') !== false && preg_match('/station=([A-Za-z0-9_]+)/', $url, $km)) {
        $mp3 = 'https://playerservices.streamtheworld.com/api/livestream-redirect/' . $km[1] . '.mp3';
        $playUrl = 'hls.php?raw=' . rawurlencode(st_b64url($mp3)) . '&ref=&f=.mp3';
        return ['ok' => true, 'play_url' => $playUrl, 'resolver' => 'karnaval', 'direct' => true];
    }

    // 2. Filmekseni / eksenload.top (fast, dual audio, direct master.m3u8)
    if (stripos($url, 'filmekseni') !== false) {
        $fe = st_resolve_filmekseni($url);
        if ($fe && !empty($fe['url'])) {
            $playUrl = 'hls.php?raw=' . rawurlencode(st_b64url($fe['url']))
                     . '&ref=' . rawurlencode(st_b64url($fe['ref']))
                     . '&f=' . ($fe['is_hls'] ? '.m3u8' : '.mp4');
            return ['ok' => true, 'play_url' => $playUrl, 'resolver' => 'filmekseni', 'resolved_url' => $fe['url']];
        }
    }

    // 3. Setfilmizle / SetPlay (with X-Sp FNV-1a token bridge + Audio/Subtitle tracks!)
    if (stripos($url, 'setfilmizle') !== false) {
        $sf = st_resolve_setfilmizle($url);
        if ($sf && !empty($sf['url'])) {
            $playUrl = 'hls.php?raw=' . rawurlencode(st_b64url($sf['url']))
                     . '&ref=' . rawurlencode(st_b64url($sf['ref']))
                     . (!empty($sf['sp']) ? ('&sp=' . rawurlencode(st_b64url($sf['sp']))) : '')
                     . '&f=.m3u8';
            return [
                'ok' => true,
                'play_url' => $playUrl,
                'resolver' => 'setfilmizle',
                'resolved_url' => $sf['url'],
                'audios' => $sf['audios'] ?? [],
                'subtitles' => $sf['subtitles'] ?? []
            ];
        }
    }

    // 4. Dizibal / pilavyerplay.top (multi-audio HLS)
    if (stripos($url, 'dizibal') !== false) {
        $db = st_resolve_dizibal($url);
        if ($db && !empty($db['url'])) {
            $playUrl = 'hls.php?raw=' . rawurlencode(st_b64url($db['url']))
                     . '&ref=' . rawurlencode(st_b64url($db['ref']))
                     . '&f=.m3u8';
            return ['ok' => true, 'play_url' => $playUrl, 'resolver' => 'dizibal', 'resolved_url' => $db['url']];
        }
    }

    // 5. Direct playable URL by extension
    if (preg_match('/\.(m3u8|mp4|mp3|aac|ts)(\?|$)/i', $url)) {
        $isHls = (stripos($url, '.m3u8') !== false);
        $ext = $isHls ? '.m3u8' : (stripos($url, '.mp3') !== false ? '.mp3' : (stripos($url, '.mp4') !== false ? '.mp4' : '.ts'));
        $playUrl = ($isHls || stripos($url, 'https://') === 0 || $referer !== '')
            ? ('hls.php?raw=' . rawurlencode(st_b64url($url)) . '&ref=' . rawurlencode(st_b64url($referer)) . '&f=' . $ext)
            : $url;
        return ['ok' => true, 'play_url' => $playUrl, 'direct' => true];
    }

    // 6. Fast Content-Type probe for extensionless audio/video/HLS streams
    list($ctype, $probedUrl) = st_probe_content_type($url, $referer);
    if (strpos($ctype, 'audio/') === 0 || strpos($ctype, 'video/') === 0 || strpos($ctype, 'mpegurl') !== false || strpos($ctype, 'application/octet-stream') === 0) {
        $isHls = (strpos($ctype, 'mpegurl') !== false || stripos($probedUrl, '.m3u8') !== false);
        $ext = $isHls ? '.m3u8' : (strpos($ctype, 'audio/') === 0 ? '.mp3' : '.ts');
        $playUrl = ($isHls || stripos($probedUrl, 'https://') === 0 || $referer !== '')
            ? ('hls.php?raw=' . rawurlencode(st_b64url($probedUrl)) . '&ref=' . rawurlencode(st_b64url($referer)) . '&f=' . $ext)
            : $probedUrl;
        return ['ok' => true, 'play_url' => $playUrl, 'content_type' => $ctype, 'direct' => true];
    }

    // 7. Generic provider scraper + JS unpacker + up to 2 iframe hops (with automatic VTT subtitle extraction!)
    list($html, $finalUrl, $code) = st_curl($url, $referer, 7);
    $found = st_extract_media_urls($html, $finalUrl);
    $foundSubs = st_extract_vtt_subtitles($html, $finalUrl);
    $useRef = $finalUrl;

    if (count($found) === 0) {
        $iframes = st_extract_iframes($html, $finalUrl);
        foreach (array_slice($iframes, 0, 3) as $ifr) {
            list($ihtml, $ifinal, ) = st_curl($ifr, $finalUrl, 7);
            $found = st_extract_media_urls($ihtml, $ifinal);
            $iSubs = st_extract_vtt_subtitles($ihtml, $ifinal);
            if (count($iSubs) > 0) $foundSubs = $iSubs;
            if (count($found) > 0) { $useRef = $ifinal; break; }
            $ifr2 = st_extract_iframes($ihtml, $ifinal);
            if (count($ifr2) > 0) {
                list($ihtml2, $ifinal2, ) = st_curl($ifr2[0], $ifinal, 6);
                $found = st_extract_media_urls($ihtml2, $ifinal2);
                $iSubs2 = st_extract_vtt_subtitles($ihtml2, $ifinal2);
                if (count($iSubs2) > 0) $foundSubs = $iSubs2;
                if (count($found) > 0) { $useRef = $ifinal2; break; }
            }
        }
    }

    if (count($found) > 0) {
        $picked = $found[0];
        foreach ($found as $cand) {
            if (stripos($cand, '.m3u8') !== false) { $picked = $cand; break; }
        }
        $isHls = (stripos($picked, '.m3u8') !== false || stripos($picked, 'master.txt') !== false || stripos($picked, 'stream.php') !== false);
        $playUrl = 'hls.php?raw=' . rawurlencode(st_b64url($picked))
                 . '&ref=' . rawurlencode(st_b64url($useRef))
                 . '&f=' . ($isHls ? '.m3u8' : '.mp4');
        return [
            'ok' => true,
            'play_url' => $playUrl,
            'resolved_url' => $picked,
            'subtitles' => $foundSubs
        ];
    }

    return null;
}

if ($action === 'resolve') {
    $url = trim($_GET['url'] ?? '');
    if ($url === '') { echo json_encode(['ok' => false, 'error' => 'Boş URL']); exit; }

    // Smart Auto-Resolve: deduplicates by host, skips known CF-blocked domains, tries up to 8 unique providers!
    if (strpos($url, 'auto:') === 0) {
        $akey = substr($url, 5);
        $parts = explode(':', $akey);
        $aid = preg_replace('/[^0-9]/', '', $parts[0] ?? '');
        $aeid = preg_replace('/[^0-9]/', '', $parts[1] ?? '');
        $asn = intval($parts[2] ?? 0);
        $aen = intval($parts[3] ?? 0);
        $epUrl = $back . 'streams.php?id=' . $aid;
        if ($aeid !== '') $epUrl .= '&isTv=1&e=' . $aen . '&s=' . $asn . '&e_id=' . $aeid;
        $epUrl .= '&ct=1';
        list($sbody, , ) = st_curl($epUrl, '', 8, $stHeaders);
        $sj = json_decode($sbody, true);
        $rawLinks = $sj['links'] ?? [];
        $ordered = [];
        foreach ($rawLinks as $l) {
            $lu = trim(strval($l['Link'] ?? ''));
            if ($lu === '') continue;
            // Skip known Cloudflare-challenge domains during auto-resolve to save time
            if (preg_match('/pichive\.online|filmmakinesi\.|fullhdfilmizlesene\.|webteizle\.|yabancidizi\.news|dizibox\.|dizitime\./i', $lu)) continue;
            $pr = 1;
            if (preg_match('/\.(m3u8|mp4)(\?|$)/i', $lu)) $pr = 10;
            elseif (stripos($lu, 'setfilmizle') !== false) $pr = 9;
            elseif (stripos($lu, 'diziyou') !== false) $pr = 8;
            elseif (stripos($lu, 'dizilab') !== false || stripos($lu, 'dizirella') !== false) $pr = 8;
            elseif (stripos($lu, 'dizibal') !== false) $pr = 7;
            elseif (stripos($lu, 'canlidizi') !== false) $pr = 7;
            elseif (stripos($lu, 'filmekseni') !== false) $pr = 6;
            $host = strtolower(parse_url($lu, PHP_URL_HOST) ?: $lu);
            $ordered[] = ['url' => $lu, 'host' => $host, 'provider' => st_clean($l['Provider'] ?? 'Kaynak'), 'prio' => $pr];
        }
        usort($ordered, function($a, $b) { return $b['prio'] <=> $a['prio']; });
        $triedHosts = [];
        $tried = 0;
        foreach ($ordered as $cand) {
            if (isset($triedHosts[$cand['host']])) continue;
            if ($tried >= 8) break;
            $triedHosts[$cand['host']] = 1;
            $tried++;
            $res = st_resolve_single($cand['url']);
            if ($res && !empty($res['ok'])) {
                $res['provider'] = $cand['provider'];
                echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
        }
        echo json_encode(['ok' => false, 'error' => 'Çalışan açık kaynak bulunamadı (' . $tried . ' farklı sağlayıcı denendi).'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $res = st_resolve_single($url);
    if ($res && !empty($res['ok'])) {
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode([
        'ok' => false,
        'error' => 'Bu kaynak korumalı/çözülemedi (★ işaretli veya ⚡ Otomatik kaynağı deneyin).'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action']);
