<?php
// Air 7200 Glass OS — Universal PHP HLS, On-The-Fly MPEG-TS Audio+Video Muxer & Segment Bridge (dijinova.net/tv/hls.php)
require_once __DIR__ . '/api.php';

function resolve_url($base, $rel) {
    if (preg_match('#^https?://#i', $rel)) return $rel;
    if (strpos($rel, '//') === 0) return 'https:' . $rel;
    $p = parse_url($base);
    $scheme = $p['scheme'] ?? 'https';
    $host = $p['host'] ?? '';
    $port = isset($p['port']) ? ':' . $p['port'] : '';
    if (strpos($rel, '/') === 0) return $scheme . '://' . $host . $port . $rel;
    $path = $p['path'] ?? '/';
    $dir = rtrim(dirname($path), '/') . '/';
    return $scheme . '://' . $host . $port . $dir . $rel;
}

function hls_b64enc($s) {
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function hls_b64dec($s) {
    if ($s === '') return '';
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    $d = base64_decode($s, true);
    return $d !== false ? $d : '';
}

function hls_fnv1a32($s) {
    $h = 2166136261;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $h ^= ord($s[$i]);
        $h = ($h * 16777619) & 0xFFFFFFFF;
    }
    return dechex($h);
}

function hls_sp_headers($url, $spRaw, $referer) {
    $hdrs = [];
    $up = parse_url($url);
    $rp = $referer !== '' ? parse_url($referer) : [];
    $sameOrigin = (!empty($up['host']) && !empty($rp['host']) && strtolower($up['host']) === strtolower($rp['host']));
    if ($referer !== '') {
        $hdrs[] = 'Referer: ' . ($sameOrigin ? $referer : (($rp['scheme'] ?? 'https') . '://' . ($rp['host'] ?? '') . '/'));
        if ($sameOrigin && !empty($rp['host'])) {
            $hdrs[] = 'Origin: ' . ($rp['scheme'] ?? 'https') . '://' . $rp['host'];
        }
    }
    if ($sameOrigin && $spRaw !== '' && strpos($spRaw, '|') !== false) {
        list($spKey, $spT) = explode('|', $spRaw, 2);
        $n = intval($spT) ?: time();
        $r = base_convert(mt_rand(100000, 999999999), 10, 36);
        $hdrs[] = 'X-Sp: ' . $n . '.' . $r . '.' . hls_fnv1a32($spKey . '|' . $n . '|' . $r);
    }
    return $hdrs;
}

function hls_make_ch($url, $referer = '', $timeout = 12, $spRaw = '') {
    $ch = curl_init($url);
    $hdrs = array_merge(['Accept: */*'], hls_sp_headers($url, $spRaw, $referer));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
    ]);
    return $ch;
}

function hls_fetch($url, $referer = '', $timeout = 12, $spRaw = '') {
    $ch = hls_make_ch($url, $referer, $timeout, $spRaw);
    $body = curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$body, $finalUrl ?: $url, $code];
}

function hls_fetch_multi($urls, $referer = '', $timeout = 14, $spRaw = '') {
    $mh = curl_multi_init();
    $chs = [];
    foreach ($urls as $k => $u) {
        $chs[$k] = hls_make_ch($u, $referer, $timeout, $spRaw);
        curl_multi_add_handle($mh, $chs[$k]);
    }
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 0.2);
    } while ($running > 0);
    $res = [];
    foreach ($chs as $k => $ch) {
        $res[$k] = [
            curl_multi_getcontent($ch),
            curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $urls[$k],
            curl_getinfo($ch, CURLINFO_HTTP_CODE)
        ];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $res;
}

// 10-minute playlist cache so rapid TR -> EN -> TR audio switches never hit upstream rate-limits or expired tokens
function hls_cached_fetch($url, $ref = '', $timeout = 12, $spRaw = '', $ttl = 600) {
    $cf = rtrim(sys_get_temp_dir(), '/') . '/hls_pl_' . md5($url) . '.json';
    if (is_file($cf) && (time() - filemtime($cf)) < $ttl) {
        $j = @json_decode(@file_get_contents($cf), true);
        if (is_array($j) && !empty($j['body'])) return [$j['body'], $j['final'] ?? $url, 200];
    }
    list($body, $final, $code) = hls_fetch($url, $ref, $timeout, $spRaw);
    if ($body && $code >= 200 && $code < 400 && strpos($body, '#EXTM3U') !== false) {
        @file_put_contents($cf, json_encode(['body' => $body, 'final' => $final]));
    }
    return [$body, $final, $code];
}

// Standard MPEG-2 CRC32 (poly 0x04C11DB7, MSB-first, init 0xFFFFFFFF, no final XOR)
function mpeg2_crc32($data) {
    $crc = 0xFFFFFFFF;
    $len = strlen($data);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= (ord($data[$i]) << 24);
        for ($b = 0; $b < 8; $b++) {
            if ($crc & 0x80000000) $crc = (($crc << 1) ^ 0x04C11DB7) & 0xFFFFFFFF;
            else $crc = ($crc << 1) & 0xFFFFFFFF;
        }
    }
    return $crc;
}

// Extract first elementary stream (stream_type, pid) from a TS buffer's PMT
function ts_find_es_info($buf) {
    $pmtPid = -1;
    $len = strlen($buf);
    for ($i = 0; $i + 188 <= $len; $i += 188) {
        if (ord($buf[$i]) !== 0x47) continue;
        $pid = ((ord($buf[$i+1]) & 0x1F) << 8) | ord($buf[$i+2]);
        $pusi = (ord($buf[$i+1]) & 0x40) !== 0;
        $afc = (ord($buf[$i+3]) >> 4) & 3;
        $off = 4;
        if ($afc === 2 || $afc === 0) continue;
        if ($afc === 3) $off += 1 + ord($buf[$i+4]);
        if (!$pusi || $off >= 187) continue;
        $off += 1 + ord($buf[$i + $off]); // pointer_field
        if ($pid === 0 && $off + 12 < 188) {
            $secLen = ((ord($buf[$i+$off+1]) & 0x0F) << 8) | ord($buf[$i+$off+2]);
            $p = $off + 8;
            $end = min(184, $off + 3 + $secLen - 4);
            while ($p + 4 <= $end) {
                $prog = (ord($buf[$i+$p]) << 8) | ord($buf[$i+$p+1]);
                $mpid = ((ord($buf[$i+$p+2]) & 0x1F) << 8) | ord($buf[$i+$p+3]);
                if ($prog !== 0) { $pmtPid = $mpid; break; }
                $p += 4;
            }
        } elseif ($pmtPid > 0 && $pid === $pmtPid && $off + 16 < 188) {
            $secLen = ((ord($buf[$i+$off+1]) & 0x0F) << 8) | ord($buf[$i+$off+2]);
            $progInfoLen = ((ord($buf[$i+$off+10]) & 0x0F) << 8) | ord($buf[$i+$off+11]);
            $p = $off + 12 + $progInfoLen;
            $end = min(184, $off + 3 + $secLen - 4);
            if ($p + 5 <= $end) {
                $stype = ord($buf[$i+$p]);
                $epid = ((ord($buf[$i+$p+1]) & 0x1F) << 8) | ord($buf[$i+$p+2]);
                return [$pmtPid, $stype, $epid];
            }
        }
    }
    return [0x1000, 0x0F, 0x0100]; // fallback: ADTS AAC on PID 0x0100
}

// Rewrite a single 188-byte PMT packet to append an audio elementary stream on $newAudPid
function ts_patch_pmt_packet($pkt, $audStreamType, $newAudPid) {
    $afc = (ord($pkt[3]) >> 4) & 3;
    $off = 4;
    if ($afc === 3) $off += 1 + ord($pkt[4]);
    $ptr = ord($pkt[$off]);
    $secStart = $off + 1 + $ptr;
    if ($secStart + 16 >= 188) return $pkt;
    $secLen = ((ord($pkt[$secStart+1]) & 0x0F) << 8) | ord($pkt[$secStart+2]);
    $oldSecEnd = $secStart + 3 + $secLen; // includes 4-byte CRC
    if ($oldSecEnd + 5 > 188) return $pkt;

    $newSecLen = $secLen + 5;
    $bodyWithoutCrc = substr($pkt, $secStart, $secLen + 3 - 4);
    // Update section_length (12 bits)
    $bodyWithoutCrc[1] = chr((ord($bodyWithoutCrc[1]) & 0xF0) | (($newSecLen >> 8) & 0x0F));
    $bodyWithoutCrc[2] = chr($newSecLen & 0xFF);
    // Append 5-byte audio ES entry (stream_type, reserved+PID, reserved+ES_info_len=0)
    $audEntry = chr($audStreamType)
              . chr(0xE0 | (($newAudPid >> 8) & 0x1F))
              . chr($newAudPid & 0xFF)
              . chr(0xF0)
              . chr(0x00);
    $newBody = $bodyWithoutCrc . $audEntry;
    $crc = mpeg2_crc32($newBody);
    $crcBytes = pack('N', $crc);
    $newPkt = substr($pkt, 0, $secStart) . $newBody . $crcBytes;
    if (strlen($newPkt) < 188) $newPkt .= str_repeat("\xFF", 188 - strlen($newPkt));
    return substr($newPkt, 0, 188);
}

// Pure-PHP On-The-Fly MPEG-TS Video + Audio Muxer (for 2013 Broadcom Nexus HLS compatibility!)
function ts_mux_video_audio($vBuf, $aBuf) {
    list($vPmtPid, $vStype, $vEsPid) = ts_find_es_info($vBuf);
    list($aPmtPid, $aStype, $aEsPid) = ts_find_es_info($aBuf);
    $newAudPid = ($aEsPid === $vEsPid) ? ($vEsPid + 1) : $aEsPid;
    if ($newAudPid === $vPmtPid) $newAudPid++;

    // Collect audio-only ES packets remapped to $newAudPid
    $aPkts = [];
    $aLen = strlen($aBuf);
    $hiMask = ($newAudPid >> 8) & 0x1F;
    $loByte = chr($newAudPid & 0xFF);
    for ($i = 0; $i + 188 <= $aLen; $i += 188) {
        if (ord($aBuf[$i]) !== 0x47) continue;
        $pid = ((ord($aBuf[$i+1]) & 0x1F) << 8) | ord($aBuf[$i+2]);
        if ($pid !== $aEsPid) continue;
        $p = substr($aBuf, $i, 188);
        $p[1] = chr((ord($p[1]) & 0xE0) | $hiMask);
        $p[2] = $loByte;
        $aPkts[] = $p;
    }

    // Collect video packets with patched PMT
    $vPkts = [];
    $vLen = strlen($vBuf);
    for ($i = 0; $i + 188 <= $vLen; $i += 188) {
        if (ord($vBuf[$i]) !== 0x47) continue;
        $pid = ((ord($vBuf[$i+1]) & 0x1F) << 8) | ord($vBuf[$i+2]);
        $p = substr($vBuf, $i, 188);
        if ($pid === $vPmtPid && (ord($p[1]) & 0x40)) {
            $p = ts_patch_pmt_packet($p, $aStype, $newAudPid);
        }
        $vPkts[] = $p;
    }

    $vCnt = count($vPkts);
    $aCnt = count($aPkts);
    if ($aCnt === 0) return $vBuf;

    // Interleave audio packets proportionally into video packets after PAT/PMT
    $out = [];
    $ai = 0;
    for ($vi = 0; $vi < $vCnt; $vi++) {
        $out[] = $vPkts[$vi];
        if ($vi >= 3) {
            $targetAi = intval((($vi - 2) * $aCnt) / max(1, $vCnt - 3));
            while ($ai < $targetAi && $ai < $aCnt) {
                $out[] = $aPkts[$ai++];
            }
        }
    }
    while ($ai < $aCnt) $out[] = $aPkts[$ai++];
    return implode('', $out);
}

$ref = isset($_GET['ref']) ? hls_b64dec($_GET['ref']) : '';
$spRaw = isset($_GET['sp']) ? hls_b64dec($_GET['sp']) : '';
$refParam = (isset($_GET['ref']) && $_GET['ref'] !== '') ? ('&ref=' . rawurlencode($_GET['ref'])) : '';
$spParam  = (isset($_GET['sp'])  && $_GET['sp']  !== '') ? ('&sp='  . rawurlencode($_GET['sp']))  : '';

// Continuous Live HLS -> Raw MPEG-TS PVR Recorder Stream (?record=1&id=... or &raw=...)
if (isset($_GET['record']) && $_GET['record'] === '1') {
    @set_time_limit(0);
    @ignore_user_abort(false);
    if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) @ob_end_clean();

    $recUrl = '';
    if (isset($_GET['raw'])) {
        $recUrl = hls_b64dec($_GET['raw']);
    } else {
        $id = intval($_GET['id'] ?? 0);
        $ch = find_channel_by_id($id);
        if ($ch) $recUrl = $ch['url'];
    }
    if (stripos($recUrl, 'http') !== 0) { http_response_code(404); exit; }

    header('Content-Type: video/mp2t');
    header('Cache-Control: no-cache, no-store');

    // If direct non-HLS stream (e.g. Xtream MPEG-TS), passthrough directly
    if (stripos($recUrl, '.m3u8') === false) {
        $ch = curl_init($recUrl);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18',
            CURLOPT_WRITEFUNCTION => function($c, $d) {
                if (connection_aborted()) return 0;
                echo $d;
                flush();
                return strlen($d);
            }
        ]);
        curl_exec($ch);
        curl_close($ch);
        exit;
    }

    // Resolve master HLS playlist once to pick best <=1080p variant
    list($mBody, $mFinal, $mCode) = hls_fetch($recUrl, $ref, 10, $spRaw);
    if (!$mBody || $mCode >= 400) { http_response_code(502); exit; }
    $mediaUrl = $mFinal;
    if (strpos($mBody, '#EXT-X-STREAM-INF') !== false) {
        $lines = preg_split("/\r\n|\n|\r/", $mBody);
        $vars = [];
        for ($i = 0; $i < count($lines); $i++) {
            if (strpos($lines[$i], '#EXT-X-STREAM-INF') === 0) {
                preg_match('/BANDWIDTH=(\d+)/', $lines[$i], $bm);
                preg_match('/RESOLUTION=(\d+)x(\d+)/', $lines[$i], $rm);
                $nxt = isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '';
                if ($nxt !== '' && $nxt[0] !== '#') {
                    $vars[] = ['w' => intval($rm[1] ?? 0), 'bw' => intval($bm[1] ?? 0), 'url' => resolve_url($mFinal, $nxt)];
                }
            }
        }
        if (count($vars) > 0) {
            $hd = array_values(array_filter($vars, function($v) { return $v['w'] > 0 && $v['w'] <= 1920; }));
            $pool = count($hd) > 0 ? $hd : $vars;
            usort($pool, function($a, $b) { return ($a['w'] <=> $b['w']) ?: ($a['bw'] <=> $b['bw']); });
            $mediaUrl = end($pool)['url'];
        }
    }

    $seen = [];
    $deadline = time() + 14400; // max 4h recording
    while (!connection_aborted() && time() < $deadline) {
        list($pl, $pFinal, $pCode) = hls_fetch($mediaUrl, $ref, 8, $spRaw);
        if (!$pl || $pCode >= 400) { usleep(1500000); continue; }
        $segs = [];
        foreach (preg_split("/\r\n|\n|\r/", $pl) as $ln) {
            $t = trim($ln);
            if ($t !== '' && $t[0] !== '#') $segs[] = resolve_url($pFinal, $t);
        }
        $sentAny = false;
        // On first iteration, start from last 2 segments so recording starts immediately
        if (empty($seen) && count($segs) > 2) $segs = array_slice($segs, -2);
        foreach ($segs as $su) {
            if (connection_aborted()) break 2;
            $k = md5($su);
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            if (count($seen) > 120) array_shift($seen);
            list($sb, , $sc) = hls_fetch($su, $ref, 10, $spRaw);
            if ($sb && $sc < 400) {
                echo $sb;
                flush();
                $sentAny = true;
            }
        }
        if (!$sentAny) usleep(1500000);
    }
    exit;
}

// On-the-fly Video + Audio MPEG-TS Muxed Segment endpoint!
if (isset($_GET['mux']) && isset($_GET['v']) && isset($_GET['a'])) {
    $vUrl = $_GET['v'];
    $aUrl = $_GET['a'];
    $res = hls_fetch_multi(['v' => $vUrl, 'a' => $aUrl], $ref, 14, $spRaw);
    $vBody = $res['v'][0] ?? '';
    $aBody = $res['a'][0] ?? '';
    if (!$vBody || ($res['v'][2] ?? 500) >= 400) { http_response_code(502); exit; }
    $muxed = ($aBody && ($res['a'][2] ?? 500) < 400) ? ts_mux_video_audio($vBody, $aBody) : $vBody;
    header('Content-Type: video/mp2t');
    header('Content-Length: ' . strlen($muxed));
    header('Cache-Control: no-cache');
    echo $muxed;
    exit;
}

if (isset($_GET['seg'])) {
    $url = $_GET['seg'];
    list($body, , $code) = hls_fetch($url, $ref, 14, $spRaw);
    if (!$body || $code >= 400) { http_response_code(502); exit; }
    header('Content-Type: video/mp2t');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: no-cache');
    echo $body;
    exit;
}

if (isset($_GET['raw'])) {
    $targetUrl = hls_b64dec($_GET['raw']);
    if (stripos($targetUrl, 'http') !== 0) { http_response_code(400); exit; }
    $fHint = strtolower(trim($_GET['f'] ?? ''));
    $isHlsUrl = (
        $fHint === '.m3u8' ||
        stripos($targetUrl, '.m3u8') !== false ||
        stripos($targetUrl, 'master.txt') !== false ||
        stripos($targetUrl, 'manifest.php') !== false ||
        stripos($targetUrl, 'stream.php') !== false
    );
    // Universal TLS 1.2/1.3 -> Plain HTTP binary stream passthrough (MP4, MKV, MPEG-TS, MP3, AAC Radio, etc.)
    if (!$isHlsUrl) {
        @set_time_limit(0);
        if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
        @ini_set('zlib.output_compression', '0');
        $hdrs = hls_sp_headers($targetUrl, $spRaw, $ref);
        if (!empty($_SERVER['HTTP_RANGE'])) $hdrs[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        $ch = curl_init($targetUrl);
        $sentHeaders = false;
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_USERAGENT => 'VLC/3.0.18 LibVLC/3.0.18',
            CURLOPT_HEADERFUNCTION => function($c, $hLine) use (&$sentHeaders) {
                $t = trim($hLine);
                if (stripos($t, 'HTTP/') === 0 && strpos($t, '206') !== false) {
                    http_response_code(206);
                } elseif (preg_match('/^(Content-Type|Content-Length|Content-Range|Accept-Ranges):/i', $t)) {
                    header($t);
                    $sentHeaders = true;
                }
                return strlen($hLine);
            },
            CURLOPT_WRITEFUNCTION => function($c, $d) use (&$sentHeaders) {
                if (!$sentHeaders) {
                    header('Content-Type: application/octet-stream');
                    $sentHeaders = true;
                }
                echo $d;
                if (ob_get_level() > 0) @ob_flush();
                flush();
                return strlen($d);
            }
        ]);
        curl_exec($ch);
        curl_close($ch);
        exit;
    }
    list($raw, $finalUrl, $code) = hls_cached_fetch($targetUrl, $ref, 12, $spRaw, 600);
} else {
    $id = intval($_GET['id'] ?? 0);
    $ch = find_channel_by_id($id);
    if (!$ch) { http_response_code(404); echo 'Channel not found'; exit; }
    list($raw, $finalUrl, $code) = curl_fetch($ch['url'], 10);
}
if (!$raw || $code >= 400) { http_response_code(502); echo 'Upstream error ' . $code; exit; }

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$dirPath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$selfBase = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dirPath . '/hls.php?seg=';
$muxBase  = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dirPath . '/hls.php?mux=1';
$rawBase  = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dirPath . '/hls.php?raw=';

$isMaster = (strpos($raw, '#EXT-X-STREAM-INF') !== false);
$hasSeparateAudio = (strpos($raw, '#EXT-X-MEDIA:TYPE=AUDIO') !== false);

// DEMUXED HLS (Video + Separate Audio Playlist): Mux on-the-fly into a single HLS v3 playlist for Air 7200!
if ($isMaster && $hasSeparateAudio) {
    $audTracks = [];
    $defaultAud = 0;
    foreach (preg_split("/\r\n|\n|\r/", $raw) as $ln) {
        if (strpos($ln, '#EXT-X-MEDIA:TYPE=AUDIO') === 0 && preg_match('/URI="([^"]+)"/', $ln, $um)) {
            $idx = count($audTracks);
            if (stripos($ln, 'DEFAULT=YES') !== false) $defaultAud = $idx;
            $audTracks[] = resolve_url($finalUrl, $um[1]);
        }
    }
    $wantAud = isset($_GET['aud']) ? intval($_GET['aud']) : $defaultAud;
    if ($wantAud < 0 || $wantAud >= count($audTracks)) $wantAud = $defaultAud;

    $lines = preg_split("/\r\n|\n|\r/", $raw);
    $variants = [];
    for ($i = 0; $i < count($lines); $i++) {
        if (strpos($lines[$i], '#EXT-X-STREAM-INF') === 0) {
            preg_match('/BANDWIDTH=(\d+)/', $lines[$i], $bm);
            preg_match('/RESOLUTION=(\d+)x(\d+)/', $lines[$i], $rm);
            $nxt = isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '';
            if ($nxt !== '' && $nxt[0] !== '#') {
                $variants[] = ['w' => intval($rm[1] ?? 0), 'bw' => intval($bm[1] ?? 0), 'url' => resolve_url($finalUrl, $nxt)];
            }
        }
    }
    if (count($variants) > 0 && count($audTracks) > 0) {
        $hd = array_values(array_filter($variants, function($v) { return $v['w'] > 0 && $v['w'] <= 1920; }));
        $pool = count($hd) > 0 ? $hd : $variants;
        usort($pool, function($a, $b) { return ($a['w'] <=> $b['w']) ?: ($a['bw'] <=> $b['bw']); });
        $vPlUrl = end($pool)['url'];
        $aPlUrl = $audTracks[$wantAud];

        // Use cached video & audio playlists when available so TR -> EN -> TR switches are instant & 100% reliable
        $vCacheFile = rtrim(sys_get_temp_dir(), '/') . '/hls_pl_' . md5($vPlUrl) . '.json';
        $aCacheFile = rtrim(sys_get_temp_dir(), '/') . '/hls_pl_' . md5($aPlUrl) . '.json';
        $vHit = (is_file($vCacheFile) && (time() - filemtime($vCacheFile)) < 600) ? @json_decode(@file_get_contents($vCacheFile), true) : null;
        $aHit = (is_file($aCacheFile) && (time() - filemtime($aCacheFile)) < 600) ? @json_decode(@file_get_contents($aCacheFile), true) : null;
        $toFetch = [];
        if (!$vHit || empty($vHit['body'])) $toFetch['v'] = $vPlUrl;
        if (!$aHit || empty($aHit['body'])) $toFetch['a'] = $aPlUrl;
        $fetched = count($toFetch) > 0 ? hls_fetch_multi($toFetch, $ref, 12, $spRaw) : [];
        if (isset($fetched['v'])) {
            $vPl = $fetched['v'][0] ?? ''; $vFinal = $fetched['v'][1] ?? $vPlUrl;
            if ($vPl && ($fetched['v'][2] ?? 500) < 400 && strpos($vPl, '#EXTM3U') !== false) @file_put_contents($vCacheFile, json_encode(['body' => $vPl, 'final' => $vFinal]));
        } else {
            $vPl = $vHit['body']; $vFinal = $vHit['final'] ?? $vPlUrl;
        }
        if (isset($fetched['a'])) {
            $aPl = $fetched['a'][0] ?? ''; $aFinal = $fetched['a'][1] ?? $aPlUrl;
            if ($aPl && ($fetched['a'][2] ?? 500) < 400 && strpos($aPl, '#EXTM3U') !== false) @file_put_contents($aCacheFile, json_encode(['body' => $aPl, 'final' => $aFinal]));
        } else {
            $aPl = $aHit['body']; $aFinal = $aHit['final'] ?? $aPlUrl;
        }

        $aSegs = [];
        foreach (preg_split("/\r\n|\n|\r/", $aPl) as $al) {
            $as = trim($al);
            if ($as !== '' && $as[0] !== '#') $aSegs[] = resolve_url($aFinal, $as);
        }
        $vLines = preg_split("/\r\n|\n|\r/", $vPl);
        $vSegCount = 0;
        foreach ($vLines as $vl) { $vs = trim($vl); if ($vs !== '' && $vs[0] !== '#') $vSegCount++; }

        if ($vSegCount > 0 && count($aSegs) > 0) {
            $startSec = isset($_GET['start']) ? max(0.0, floatval($_GET['start'])) : 0.0;
            $out = [];
            $si = 0;
            $accumSec = 0.0;
            $skippedSegs = 0;
            $pendingTags = [];
            $pendingDur = 0.0;
            $seqLineIdx = -1;
            foreach ($vLines as $vl) {
                $vs = trim($vl);
                if ($vs === '') continue;
                if ($vs[0] === '#') {
                    if (stripos($vs, '#EXT-X-VERSION:') === 0) {
                        $out[] = '#EXT-X-VERSION:3';
                    } elseif (stripos($vs, '#EXT-X-MEDIA-SEQUENCE:') === 0) {
                        $seqLineIdx = count($out);
                        $out[] = $vl;
                    } elseif (stripos($vs, '#EXTINF:') === 0) {
                        if (preg_match('/#EXTINF:([0-9.]+)/i', $vs, $dm)) $pendingDur = floatval($dm[1]);
                        $pendingTags[] = $vl;
                    } elseif (stripos($vs, '#EXT-X-BYTERANGE') === 0 || stripos($vs, '#EXT-X-DISCONTINUITY') === 0 || stripos($vs, '#EXT-X-PROGRAM-DATE-TIME') === 0) {
                        $pendingTags[] = $vl;
                    } elseif (strpos($vs, 'URI="') !== false) {
                        $out[] = preg_replace_callback('/URI="([^"]+)"/', function($m) use ($vFinal, $selfBase, $refParam) {
                            return 'URI="' . $selfBase . rawurlencode(resolve_url($vFinal, $m[1])) . $refParam . '"';
                        }, $vl);
                    } else {
                        $out[] = $vl;
                    }
                } else {
                    if ($startSec > 0 && ($accumSec + $pendingDur) <= $startSec && $si < ($vSegCount - 2)) {
                        $accumSec += $pendingDur;
                        $skippedSegs++;
                        $pendingTags = [];
                        $pendingDur = 0.0;
                        $si++;
                        continue;
                    }
                    foreach ($pendingTags as $pt) $out[] = $pt;
                    $pendingTags = [];
                    $pendingDur = 0.0;
                    $vAbs = resolve_url($vFinal, $vs);
                    $aAbs = $aSegs[min($si, count($aSegs) - 1)];
                    $out[] = $muxBase . '&v=' . rawurlencode($vAbs) . '&a=' . rawurlencode($aAbs) . $refParam;
                    $si++;
                }
            }
            if ($skippedSegs > 0 && $seqLineIdx >= 0) {
                $out[$seqLineIdx] = '#EXT-X-MEDIA-SEQUENCE:0';
            }
            header('Content-Type: application/vnd.apple.mpegurl');
            header('Cache-Control: no-cache, no-store');
            echo implode("\n", $out) . "\n";
            exit;
        }
    }
}

// Single muxed master playlist: pick best <=720p/1080p variant directly
if ($isMaster && !$hasSeparateAudio) {
    $lines = preg_split("/\r\n|\n|\r/", $raw);
    $variants = [];
    for ($i = 0; $i < count($lines); $i++) {
        if (strpos($lines[$i], '#EXT-X-STREAM-INF') === 0) {
            preg_match('/BANDWIDTH=(\d+)/', $lines[$i], $bm);
            preg_match('/RESOLUTION=(\d+)x(\d+)/', $lines[$i], $rm);
            $bw = intval($bm[1] ?? 0);
            $w = intval($rm[1] ?? 0);
            $nxt = isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '';
            if ($nxt !== '' && $nxt[0] !== '#') {
                $variants[] = ['w' => $w, 'bw' => $bw, 'url' => resolve_url($finalUrl, $nxt)];
            }
        }
    }
    if (count($variants) > 0) {
        $hd = array_values(array_filter($variants, function($v) { return $v['w'] > 0 && $v['w'] <= 1280; }));
        $pool = count($hd) > 0 ? $hd : $variants;
        usort($pool, function($a, $b) { return ($a['w'] <=> $b['w']) ?: ($a['bw'] <=> $b['bw']); });
        $picked = end($pool)['url'];
        list($raw, $finalUrl, $code) = hls_fetch($picked, $ref, 12, $spRaw);
        $isMaster = false;
    }
}

$startSec = isset($_GET['start']) ? max(0.0, floatval($_GET['start'])) : 0.0;
$rawLines = preg_split("/\r\n|\n|\r/", $raw);
$totalSegs = 0;
foreach ($rawLines as $rl) { $rs = trim($rl); if ($rs !== '' && $rs[0] !== '#') $totalSegs++; }
$out = [];
$si = 0;
$accumSec = 0.0;
$pendingTags = [];
$pendingDur = 0.0;
$seqLineIdx = -1;
$didSkip = false;
foreach ($rawLines as $line) {
    $s = trim($line);
    if ($s === '') continue;
    if ($s[0] !== '#') {
        if (!$isMaster && $startSec > 0 && ($accumSec + $pendingDur) <= $startSec && $si < ($totalSegs - 2)) {
            $accumSec += $pendingDur;
            $didSkip = true;
            $pendingTags = [];
            $pendingDur = 0.0;
            $si++;
            continue;
        }
        foreach ($pendingTags as $pt) $out[] = $pt;
        $pendingTags = [];
        $pendingDur = 0.0;
        $abs = resolve_url($finalUrl, $s);
        if ($isMaster || stripos($abs, '.m3u8') !== false || stripos($abs, 'manifest.php') !== false || stripos($abs, 'stream.php') !== false) {
            $out[] = $rawBase . rawurlencode(hls_b64enc($abs)) . $refParam . $spParam . '&f=.m3u8';
        } else {
            $out[] = $selfBase . rawurlencode($abs) . $refParam . $spParam;
        }
        $si++;
    } elseif (stripos($s, '#EXT-X-MEDIA-SEQUENCE:') === 0) {
        $seqLineIdx = count($out);
        $out[] = $line;
    } elseif (!$isMaster && stripos($s, '#EXTINF:') === 0) {
        if (preg_match('/#EXTINF:([0-9.]+)/i', $s, $dm)) $pendingDur = floatval($dm[1]);
        $pendingTags[] = $line;
    } elseif (!$isMaster && (stripos($s, '#EXT-X-BYTERANGE') === 0 || stripos($s, '#EXT-X-DISCONTINUITY') === 0 || stripos($s, '#EXT-X-PROGRAM-DATE-TIME') === 0)) {
        $pendingTags[] = $line;
    } elseif (strpos($s, 'URI="') !== false) {
        $out[] = preg_replace_callback('/URI="([^"]+)"/', function($m) use ($finalUrl, $selfBase, $rawBase, $refParam, $spParam) {
            $abs = resolve_url($finalUrl, $m[1]);
            if (stripos($abs, '.m3u8') !== false || stripos($abs, 'manifest.php') !== false || stripos($abs, 'stream.php') !== false) {
                return 'URI="' . $rawBase . rawurlencode(hls_b64enc($abs)) . $refParam . $spParam . '&f=.m3u8"';
            }
            return 'URI="' . $selfBase . rawurlencode($abs) . $refParam . $spParam . '"';
        }, $line);
    } else {
        $out[] = $line;
    }
}
if ($didSkip && $seqLineIdx >= 0) $out[$seqLineIdx] = '#EXT-X-MEDIA-SEQUENCE:0';
header('Content-Type: application/vnd.apple.mpegurl');
header('Cache-Control: no-cache, no-store');
echo implode("\n", $out) . "\n";
