<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$linksDir = __DIR__ . '/../data/links';
$result = [];

if (!is_dir($linksDir)) {
    echo json_encode($result);
    exit;
}

$folders = array_filter(glob($linksDir . '/*'), 'is_dir');
sort($folders);

foreach ($folders as $folder) {
    $infoFile = $folder . '/info.json';
    if (!file_exists($infoFile)) continue;

    $info = json_decode(file_get_contents($infoFile), true);
    if (!$info || !isset($info['name'], $info['url'], $info['action'])) continue;

    $info['id'] = basename($folder);

    // 图标：SVG 直接内联成源码（前端插进 DOM 成矢量），位图给 URL 让前端用 <img>
    $info['icon'] = null;
    $info['iconUrl'] = null;
    foreach (['svg', 'png', 'webp', 'jpg', 'jpeg', 'gif'] as $ext) {
        $p = $folder . '/icon.' . $ext;
        if (!file_exists($p)) {
            continue;
        }
        if ($ext === 'svg') {
            $info['icon'] = file_get_contents($p);
        } else {
            $info['iconUrl'] = 'data/links/' . basename($folder) . '/icon.' . $ext;
        }
        break;
    }

    $result[] = $info;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
