<?php
header('Content-Type: application/json; charset=utf-8');

$dataDir = dirname(__DIR__) . '/data';
$file = $dataDir . '/announcements/announcements.json';

if (file_exists($file)) {
    $json = file_get_contents($file);
    $data = json_decode($json, true);
    if ($data === null) $data = [];
} else {
    $data = [];
}

echo json_encode($data, JSON_UNESCAPED_UNICODE);
