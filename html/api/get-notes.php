<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, no-store, must-revalidate');

$notesDir = __DIR__ . '/../data/notes';
$configFile = $notesDir . '/config.json';

// 读取配置
$config = ['active' => 'nice.json', 'speed' => 80];
if (file_exists($configFile)) {
    $cfg = json_decode(file_get_contents($configFile), true);
    if ($cfg && isset($cfg['active'])) $config['active'] = $cfg['active'];
    if ($cfg && isset($cfg['speed'])) $config['speed'] = (int)$cfg['speed'];
}

// 扫描可用文件（排除 config.json）
$files = [];
foreach (scandir($notesDir) as $f) {
    if ($f === 'config.json' || $f === '.' || $f === '..') continue;
    if (pathinfo($f, PATHINFO_EXTENSION) === 'json') {
        $files[] = $f;
    }
}

$activeFile = $notesDir . '/' . $config['active'];
$notes = [];

// 选中文件不存在时回退到第一个可用文件
if (!file_exists($activeFile) && count($files) > 0) {
    $activeFile = $notesDir . '/' . $files[0];
    $config['active'] = $files[0];
}

// 读取语录
if (file_exists($activeFile)) {
    $data = json_decode(file_get_contents($activeFile), true);
    if (is_array($data) && count($data) > 0) {
        // 只保留非空字符串，避免脏数据进入随机池
        $notes = array_values(array_filter($data, function ($n) {
            return is_string($n) && trim($n) !== '';
        }));
    }
}

/* ?all=1：返回整个语料库，供前端做「洗牌袋」。
   单句随机 + 只排除上一句，在 15 条的小库上点 5 次就有 37% 概率撞见重复
   （10 万次模拟实测），洗牌袋能保证一轮之内绝不重复。 */
if (isset($_GET['all']) && $_GET['all'] !== '0') {
    echo json_encode([
        'list'      => array_values($notes),
        'speed'     => $config['speed'],
        'active'    => $config['active'],
        'available' => $files,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 随机选一句（排除前一句，避免重复）
$prev = isset($_GET['prev']) ? $_GET['prev'] : '';
$candidates = $notes;
if ($prev !== '') {
    $candidates = array_values(array_filter($notes, function ($n) use ($prev) {
        return $n !== $prev;
    }));
}
if (count($candidates) === 0) $candidates = $notes;
$text = count($candidates) > 0 ? $candidates[array_rand($candidates)] : '';

echo json_encode([
    'text'      => $text,
    'speed'     => $config['speed'],
    'active'    => $config['active'],
    'available' => $files,
], JSON_UNESCAPED_UNICODE);
