<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$galleryDir = __DIR__ . '/../data/gallery';
$albums = [];

if (!is_dir($galleryDir)) {
    echo json_encode($albums);
    exit;
}

$sortOrder = isset($_GET['sort']) && $_GET['sort'] === 'asc' ? 'asc' : 'desc';
$folders = array_filter(glob($galleryDir . '/*'), 'is_dir');
rsort($folders);

foreach ($folders as $folder) {
    $infoFile = $folder . '/info.json';
    if (!file_exists($infoFile)) continue;

    $info = json_decode(file_get_contents($infoFile), true);
    if (!$info || !isset($info['name'], $info['date'])) continue;

    // 读取图片文件并按 mtime 排序
    $images = [];
    foreach (['jpg','jpeg','png','webp','gif'] as $ext) {
        foreach (glob($folder . '/*.' . $ext) as $f) {
            $fn = basename($f);
            $images[] = ['file' => $fn, 'mtime' => filemtime($f)];
        }
    }
    usort($images, function ($a, $b) { return $a['mtime'] - $b['mtime']; });

    // 封面始终取最早的一张（按 mtime）
    $coverFile = count($images) > 0 ? $images[0]['file'] : '';

    // 按请求顺序排列（包含封面，与其他图片一起按时间排序）
    $imageList = [];
    foreach ($images as $img) {
        $imageList[] = ['file' => $img['file'], 'description' => ''];
    }

    // 前端显示默认降序（最新优先），升序则翻转
    if ($sortOrder === 'desc') {
        $imageList = array_reverse($imageList);
    }

    $albums[] = [
        'slug'        => basename($folder),
        'name'        => $info['name'],
        'date'        => $info['date'],
        'description' => $info['description'] ?? '',
        'cover'       => $coverFile,
        'images'      => $imageList,
        'imageCount'  => count($imageList),
    ];
}

echo json_encode($albums, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
