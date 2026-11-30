<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

/**
 * 「最近在做」状态条数据
 * 编辑 html/data/now/now.json 即可更新，结构：
 *   { "updated": "2026-11-07",
 *     "items": [ { "label": "在做", "text": "..." } ] }
 * 文件缺失或损坏时返回空 items，前端会把整条隐藏。
 */

$file = dirname(__DIR__) . '/data/now/now.json';
$out  = ['updated' => '', 'items' => []];

if (is_file($file)) {
    $raw = @file_get_contents($file);
    $data = json_decode($raw, true);
    if (is_array($data)) {
        if (!empty($data['updated']) && is_string($data['updated'])) {
            $out['updated'] = $data['updated'];
        }
        if (!empty($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $it) {
                $label = isset($it['label']) ? trim((string)$it['label']) : '';
                $text  = isset($it['text'])  ? trim((string)$it['text'])  : '';
                if ($text === '') continue;
                $out['items'][] = ['label' => $label, 'text' => $text];
            }
        }
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
