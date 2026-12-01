<?php
header('Content-Type: application/json; charset=utf-8');

$configFile = __DIR__ . '/../data/config/config.json';
$biliMid = '1030667057';
if (file_exists($configFile)) {
    $json = json_decode(file_get_contents($configFile), true);
    if (is_array($json) && !empty($json['bilibiliMid'])) {
        $biliMid = $json['bilibiliMid'];
    }
}
define('BILI_MID', $biliMid);
define('DATA_FILE', __DIR__ . '/../data/bilibili/stats.json');
define('CACHE_TTL', 3600);

function respond($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$cache = file_exists(DATA_FILE) ? json_decode(file_get_contents(DATA_FILE), true) : null;

/* 缓存有效 → 直接返回。
   必须同时校验 mid：后台改了 UID 后，旧缓存属于另一个 UP 主，
   只看时间戳会让新 UID 在 TTL 内一直拿到旧数据（改了不起作用）。 */
$cacheMid = isset($cache['mid']) ? (string) $cache['mid'] : '';
if ($cache && isset($cache['updated_at']) && $cacheMid === (string) $biliMid
    && time() - $cache['updated_at'] < CACHE_TTL) {
    respond($cache);
}
// mid 变了（或老缓存没记 mid）→ 丢弃，强制重新拉取
if ($cache && $cacheMid !== (string) $biliMid) {
    $cache = null;
}

// CA 根证书包：全站共用一份，放在 data/github/（含 token 被 deny，外部访问不到）
$caFile = __DIR__ . '/../data/github/cacert.pem';

function httpGet($url, $timeout = 8) {
    global $caFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'Referer: https://space.bilibili.com/',
        ],
    ];
    // Windows 版 PHP 自带 curl 没有根证书，不加会 errno 60（SSL 握手直接失败）
    if (file_exists($caFile)) $opts[CURLOPT_CAINFO] = $caFile;

    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($errno !== 0 || $body === false || $code !== 200) return null;
    return json_decode($body, true);
}

function updateStats() {
    $card = httpGet('https://api.bilibili.com/x/web-interface/card?mid=' . BILI_MID);
    if (!$card) return null;

    $cd = $card['data'] ?? [];

    $lastUpdate = null;
    $ml = httpGet('https://api.bilibili.com/x/v2/medialist/resource/list?type=1&biz_id=' . BILI_MID . '&ps=1');
    if ($ml && ($ml['code'] ?? -1) === 0) {
        $items = $ml['data']['media_list'] ?? [];
        if (count($items) > 0 && !empty($items[0]['pubtime'])) {
            $lastUpdate = (int)$items[0]['pubtime'];
        }
    }

    $stats = [
        'mid'         => (string) BILI_MID,
        'follower'    => (int)($cd['card']['fans'] ?? 0),
        'video_count' => (int)($cd['archive_count'] ?? 0),
        'like_num'    => (int)($cd['like_num'] ?? 0),
        'last_update' => $lastUpdate,
        'updated_at'  => time(),
    ];

    // 接口偶尔返回空壳（code=0 但 data 为空），全 0 视为失败，避免把好缓存刷没
    if ($stats['follower'] === 0 && $stats['video_count'] === 0) return null;

    return $stats;
}

$data = updateStats();

// 刷新失败但有旧缓存 → 返回缓存
if (!$data && $cache) {
    respond($cache);
}

// 刷新成功或没有缓存 → 写缓存
if ($data) {
    $dir = dirname(DATA_FILE);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    file_put_contents(DATA_FILE, json_encode($data, JSON_UNESCAPED_UNICODE));
    respond($data);
}

// 无缓存且刷新失败 → 返回默认
respond([
    'follower'    => 0,
    'video_count' => 0,
    'like_num'    => 0,
    'last_update' => null,
    'updated_at'  => time(),
]);
