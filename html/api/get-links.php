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

    // 检测本地 SVG 图标
    $svgPath = $folder . '/icon.svg';
    if (file_exists($svgPath)) {
        $info['icon'] = file_get_contents($svgPath);
    } else {
        $info['icon'] = null;
    }

    $result[] = $info;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
