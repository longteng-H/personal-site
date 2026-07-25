<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$cacheFile = __DIR__ . '/../data/github/repos-cache.json';
$tokenFile = __DIR__ . '/../data/github/token.txt';
$configFile = __DIR__ . '/../data/config/config.json';
$cacheTtl = 3600;

if (file_exists($configFile)) {
    $cfg = json_decode(file_get_contents($configFile), true);
    if (isset($cfg['githubCacheTtl'])) $cacheTtl = (int)$cfg['githubCacheTtl'];
}

// 尝试读缓存
if (file_exists($cacheFile)) {
    $cache = json_decode(file_get_contents($cacheFile), true);
    if ($cache && isset($cache['updated'], $cache['repos']) && time() - $cache['updated'] < $cacheTtl) {
        echo json_encode($cache['repos'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// 没缓存/过期 → 调 GitHub REST API
if (!file_exists($tokenFile)) {
    echo json_encode([]);
    exit;
}

$token = trim(file_get_contents($tokenFile));
if ($token === '') {
    echo json_encode([]);
    exit;
}

$url = 'https://api.github.com/user/repos?sort=updated&per_page=100&type=public';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token,
        'User-Agent: HomepageAdmin/1.0',
        'Accept: application/vnd.github.v3+json',
    ],
    CURLOPT_TIMEOUT => 15,
]);

$body = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || !$body) {
    echo json_encode([]);
    exit;
}

$repos = json_decode($body, true);
if (!is_array($repos)) {
    echo json_encode([]);
    exit;
}

// 提取需要的字段，过滤 fork，排序：star 数降序
$list = [];
foreach ($repos as $r) {
    if ($r['fork']) continue;
    $list[] = [
        'name'        => $r['name'],
        'description' => $r['description'] ?? '',
        'url'         => $r['html_url'],
        'homepage'    => $r['homepage'] ?? '',
        'language'    => $r['language'] ?? '',
        'stars'       => $r['stargazers_count'],
        'forks'       => $r['forks_count'],
        'updatedAt'   => $r['updated_at'],
        'createdAt'   => $r['created_at'],
        'topics'      => $r['topics'] ?? [],
    ];
}

usort($list, function ($a, $b) { return $b['stars'] - $a['stars']; });

// 写缓存
@mkdir(dirname($cacheFile), 0755, true);
file_put_contents($cacheFile, json_encode([
    'updated' => time(),
    'repos'   => $list,
], JSON_UNESCAPED_UNICODE));

echo json_encode($list, JSON_UNESCAPED_UNICODE);