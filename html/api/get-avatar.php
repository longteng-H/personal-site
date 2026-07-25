<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$avatarDir = __DIR__ . '/../data/avatar';
$result = [
    'avatar' => null,
    'frame'  => null,
];

if (!is_dir($avatarDir)) {
    echo json_encode($result);
    exit;
}

// 检测头像文件 (avatar.*)
foreach (['png', 'jpg', 'jpeg', 'webp', 'svg', 'ico', 'gif'] as $ext) {
    $path = $avatarDir . '/avatar.' . $ext;
    if (file_exists($path)) {
        $result['avatar'] = 'data/avatar/avatar.' . $ext;
        break;
    }
}

// 检测头像框 (frame.*)
foreach (['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'] as $ext) {
    $path = $avatarDir . '/frame.' . $ext;
    if (file_exists($path)) {
        $result['frame'] = 'data/avatar/frame.' . $ext;
        break;
    }
}

echo json_encode($result);
