<?php
/**
 * 工具箱列表接口
 * 1) 扫描 html/tools/<slug>/ 下的一级子目录，自动探测入口文件与标题。
 *    元数据可选：info.json { name, desc, cat, tags, icon, entry, order, hidden }
 * 2) 合并「手动条目」（应急用）：data/config/tools-manual.json，后台「工具箱 → 手动添加」写入。
 *    目录扫描失败或目录不存在时，手动条目照样能出——这就是它的用途。
 *
 * 返回：数组，字段与 get-treasure.php 对齐（cat/title/desc/url/tags），额外带 kind/icon/slug/manual。
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

/** 在目录内挑一个入口文件，命中即停 */
function pick_entry($dir, $prefer)
{
    if ($prefer !== '' && strpos($prefer, '..') === false && is_file($dir . '/' . $prefer)) {
        return $prefer;
    }
    foreach (['index.html', 'index.htm'] as $c) {
        if (is_file($dir . '/' . $c)) return $c;
    }
    $htmls = [];
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        if (!is_file($dir . '/' . $f)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if ($ext === 'html' || $ext === 'htm') $htmls[] = $f;
    }
    if (count($htmls) === 1) return $htmls[0];
    if (count($htmls) > 1) {
        foreach ($htmls as $f) {
            $base = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if (in_array($base, ['index', 'main', 'home', 'default'], true)) return $f;
        }
    }
    return '';
}

/** 从 HTML 里读 <title>，作为 info.json 没填 name 时的兜底 */
function pick_title($file)
{
    $head = @file_get_contents($file, false, null, 0, 4096);
    if ($head === false) return '';
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $head, $m)) {
        $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        return $t;
    }
    return '';
}

/** 目录内的图标文件 */
function pick_icon($dir)
{
    foreach (['icon.svg', 'icon.png', 'icon.ico', 'icon.webp', 'favicon.ico'] as $c) {
        if (is_file($dir . '/' . $c)) return $c;
    }
    return '';
}

/** 去重用的链接归一化：/tools/x/ 与 /tools/x/index.html 视为同一个 */
function norm_url($u)
{
    $u = trim((string)$u);
    $u = preg_replace('#/index\.html?$#i', '/', $u);
    return strtolower(rtrim($u, '/'));
}

$out = [];

/* ── 1. 目录扫描 ─────────────────────────────────────────────── */
$toolsDir = realpath(__DIR__ . '/../tools');
if ($toolsDir !== false && is_dir($toolsDir)) {
    $dh = @opendir($toolsDir);
    if ($dh !== false) {
        while (($name = readdir($dh)) !== false) {
            if ($name === '.' || $name === '..') continue;
            // 下划线 / 点开头的目录是内部资源，不参与扫描
            if ($name[0] === '_' || $name[0] === '.') continue;
            // 允许大写：上传 zip 解出来的目录常是 pdfTools 这种驼峰名
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$/', $name)) continue;

            $dir = $toolsDir . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($dir)) continue;

            $meta = [];
            $infoFile = $dir . '/info.json';
            if (is_file($infoFile)) {
                $decoded = json_decode((string)@file_get_contents($infoFile), true);
                if (is_array($decoded)) $meta = $decoded;
            }
            if (!empty($meta['hidden'])) continue;

            $entry = pick_entry($dir, isset($meta['entry']) ? (string)$meta['entry'] : '');
            if ($entry === '') {
                // 目录里没有可识别的 HTML —— 仍然列出，但标记为待指定
                $warn = '目录内没有找到 HTML 入口，请在 info.json 里指定 entry';
            } else {
                $warn = '';
            }

            $title = isset($meta['name']) && $meta['name'] !== ''
                ? (string)$meta['name']
                : ($entry !== '' ? pick_title($dir . '/' . $entry) : '');
            if ($title === '') $title = $name;

            $cat = isset($meta['cat']) && $meta['cat'] !== '' ? (string)$meta['cat'] : '其他';
            $slugUrl = '/tools/' . rawurlencode($name) . '/';
            $icon = pick_icon($dir);
            $tags = isset($meta['tags']) && is_array($meta['tags']) ? array_values(array_filter($meta['tags'], 'is_string')) : [];

            $out[] = [
                'kind'   => 'tool',
                'slug'   => $name,
                'cat'    => $cat,
                'title'  => $title,
                'desc'   => isset($meta['desc']) ? (string)$meta['desc'] : '',
                'url'    => $entry !== '' ? $slugUrl . rawurlencode($entry) : '',
                'icon'   => $icon !== '' ? $slugUrl . rawurlencode($icon) : '',
                'tags'   => $tags,
                'order'  => isset($meta['order']) ? (int)$meta['order'] : 999,
                'warn'   => $warn,
                'manual' => false,
            ];
        }
        closedir($dh);
    }
}

/* ── 2. 手动条目（应急）：目录扫描不到时用这个补 ────────────────── */
$seen = [];
foreach ($out as $it) {
    if ($it['url'] !== '') $seen[norm_url($it['url'])] = 1;
}

$manualFile = __DIR__ . '/../data/config/tools-manual.json';
if (is_file($manualFile)) {
    $decoded = json_decode((string)@file_get_contents($manualFile), true);
    $manual = is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    foreach ($manual as $i => $m) {
        if (!empty($m['hidden'])) continue;

        $title = trim((string)(isset($m['title']) ? $m['title'] : ''));
        $url   = trim((string)(isset($m['url']) ? $m['url'] : ''));
        if ($title === '' || $url === '') continue;

        // 目录扫到了同一个链接就以目录为准，不重复挂一条
        $key = norm_url($url);
        if ($key === '' || isset($seen[$key])) continue;
        $seen[$key] = 1;

        $out[] = [
            'kind'   => 'tool',
            'slug'   => 'manual-' . $i,
            'cat'    => isset($m['cat']) && $m['cat'] !== '' ? (string)$m['cat'] : '其他',
            'title'  => $title,
            'desc'   => isset($m['desc']) ? (string)$m['desc'] : '',
            'url'    => $url,
            'icon'   => '',
            'tags'   => isset($m['tags']) && is_array($m['tags']) ? array_values(array_filter($m['tags'], 'is_string')) : [],
            'order'  => isset($m['order']) ? (int)$m['order'] : 999,
            'warn'   => '',
            'manual' => true,
        ];
    }
}

usort($out, function ($a, $b) {
    if ($a['order'] === $b['order']) return strcmp($a['title'], $b['title']);
    return $a['order'] - $b['order'];
});

/* 默认只给前台「能用」的工具；探测不到入口的目录不往外吐，
   免得访客看到「请在 info.json 里指定 entry」这种配置报错。
   后台管理页用 ?all=1 拿全量，才能提示哪个目录还没配好。 */
$showAll = isset($_GET['all']) && $_GET['all'] === '1';
if (!$showAll) {
    $out = array_values(array_filter($out, function ($it) {
        return $it['url'] !== '';
    }));
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
