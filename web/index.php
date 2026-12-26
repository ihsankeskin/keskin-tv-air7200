<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
$html = file_get_contents(__DIR__ . '/iptv_ui.html');
$inject = "<script>window.AIR7200_PHP_MODE = true;</script>\n</head>";
echo str_replace('</head>', $inject, $html);
