<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$sitesDir = __DIR__ . '/../data/sites';
$result = [];

if (!is_dir($sitesDir)) {
    echo json_encode($result);
    exit;
}

$folders = array_filter(glob($sitesDir . '/*'), 'is_dir');
sort($folders);

foreach ($folders as $folder) {
    $infoFile = $folder . '/info.json';
    if (!file_exists($infoFile)) continue;

    $info = json_decode(file_get_contents($infoFile), true);
    if (!$info || !isset($info['name'], $info['url'])) continue;

    $info['id'] = basename($folder);

    // 自动检测本地图标文件
    $iconExtensions = ['png', 'svg', 'ico', 'jpg', 'jpeg', 'webp'];
    $info['icon'] = null;
    foreach ($iconExtensions as $ext) {
        $iconPath = $folder . '/icon.' . $ext;
        if (file_exists($iconPath)) {
            $info['icon'] = 'data/sites/' . $info['id'] . '/icon.' . $ext;
            break;
        }
    }
    // 兼容 favicon.ico 作为备选
    if (!$info['icon'] && file_exists($folder . '/favicon.ico')) {
        $info['icon'] = 'data/sites/' . $info['id'] . '/favicon.ico';
    }

    $result[] = $info;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
