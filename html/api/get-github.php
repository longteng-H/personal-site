<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$tokenFile = __DIR__ . '/../data/github/token.txt';
$cacheFile = __DIR__ . '/../data/github/cache.json';
$configFile = __DIR__ . '/../data/config/config.json';
$config = [];
if (file_exists($configFile)) {
    $config = json_decode(file_get_contents($configFile), true);
}
$cacheTTL = isset($config['githubCacheTtl']) && is_numeric($config['githubCacheTtl'])
    ? (int)$config['githubCacheTtl'] : 3600;

function loadCache() {
    global $cacheFile;
    if (!file_exists($cacheFile)) return null;
    $c = json_decode(file_get_contents($cacheFile), true);
    return ($c && isset($c['weeks'])) ? $c : null;
}

// 缓存有效 → 直接返回
$cache = loadCache();
if ($cache && isset($cache['updated']) && time() - $cache['updated'] < $GLOBALS['cacheTTL']) {
    echo json_encode($cache);
    exit;
}

// 无token时返回空网格
if (!file_exists($tokenFile)) {
    if ($cache) { echo json_encode($cache); exit; }
    echo json_encode(['updated' => 0, 'weeks' => array_fill(0, 53, array_fill(0, 7, 0))]);
    exit;
}

$token = trim(file_get_contents($tokenFile));
if (!$token) {
    if ($cache) { echo json_encode($cache); exit; }
    echo json_encode(['updated' => 0, 'weeks' => array_fill(0, 53, array_fill(0, 7, 0))]);
    exit;
}

// 计算日期范围：53周，对齐到周日
$endDate = new DateTime('today');
$startDate = (new DateTime('today'))->sub(new DateInterval('P371D'));
$dayOfWeek = (int)$startDate->format('w');
if ($dayOfWeek !== 0) {
    $startDate->sub(new DateInterval('P' . $dayOfWeek . 'D'));
}

// 获取用户名
$caFile = __DIR__ . '/../data/github/cacert.pem';
$ch = curl_init('https://api.github.com/graphql');
$opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'User-Agent: Personal-Site/1.0',
    ],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['query' => 'query { viewer { login } }']),
];
// Windows 版 PHP 默认没有 CA 根证书，不加这句 GitHub 会直接 errno 60（SSL verify failed）
if (file_exists($caFile)) $opts[CURLOPT_CAINFO] = $caFile;
curl_setopt_array($ch, $opts);
$resp = curl_exec($ch);
$userData = json_decode($resp, true);
$username = $userData['data']['viewer']['login'] ?? '';

if (!$username) {
    // fallback to cache
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true);
        if ($cache && isset($cache['weeks'])) {
            echo json_encode(['updated' => $cache['updated'], 'weeks' => $cache['weeks']]);
            exit;
        }
    }
    echo json_encode(['updated' => 0, 'weeks' => array_fill(0, 53, array_fill(0, 7, 0))]);
    exit;
}

// 用真实用户名查询贡献数据
$realQuery = <<<GRAPHQL
query {
  user(login: "{$username}") {
    contributionsCollection(from: "{$startDate->format('Y-m-d')}T00:00:00Z", to: "{$endDate->format('Y-m-d')}T23:59:59Z") {
      contributionCalendar {
        totalContributions
        weeks {
          contributionDays {
            date
            contributionCount
            contributionLevel
          }
        }
      }
    }
  }
}
GRAPHQL;

curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['query' => $realQuery]));
$resp = curl_exec($ch);
curl_close($ch);

$data = json_decode($resp, true);

if (!$data || !isset($data['data']['user']['contributionsCollection']['contributionCalendar']['weeks'])) {
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true);
        if ($cache && isset($cache['weeks'])) {
            echo json_encode(['updated' => $cache['updated'], 'weeks' => $cache['weeks']]);
            exit;
        }
    }
    echo json_encode(['updated' => 0, 'weeks' => array_fill(0, 53, array_fill(0, 7, 0))]);
    exit;
}

$weeks = $data['data']['user']['contributionsCollection']['contributionCalendar']['weeks'];

$levelMap = [
    'NONE' => 0,
    'FIRST_QUARTILE' => 1,
    'SECOND_QUARTILE' => 2,
    'THIRD_QUARTILE' => 3,
    'FOURTH_QUARTILE' => 4,
];

$result = [];
foreach ($weeks as $week) {
    $row = [];
    foreach ($week['contributionDays'] as $day) {
        $row[] = $levelMap[$day['contributionLevel']] ?? 0;
    }
    while (count($row) < 7) {
        $row[] = 0;
    }
    $result[] = $row;
}

// 补齐53周
while (count($result) < 53) {
    $result[] = [0, 0, 0, 0, 0, 0, 0];
}
$result = array_slice($result, 0, 53);

$output = [
    'updated' => time(),
    'weeks' => $result,
];

file_put_contents($cacheFile, json_encode($output));
echo json_encode($output);
