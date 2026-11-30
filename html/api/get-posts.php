<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

/**
 * 最新文章列表（首页「最近」区块与侧栏「最近文章」共用）
 * 直接读 Typecho 的 SQLite，只取已发布且无密码的 post 类型。
 * 数据库缺失时返回空数组，前端据此隐藏整个区块，不会留空框。
 */

$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 5;
if ($limit < 1) $limit = 5;
if ($limit > 20) $limit = 20;

$dbFile = dirname(__DIR__) . '/typecho/usr/typecho.db';
$posts = [];

if (is_file($dbFile)) {
    try {
        $pdo = new PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $sql = "SELECT cid, title, created FROM typecho_contents
                WHERE type = 'post' AND status = 'publish'
                  AND (password IS NULL OR password = '')
                ORDER BY created DESC LIMIT " . $limit;
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        // ⚠ order 是 SQLite 保留字，必须加引号，否则整条语句报 syntax error
        $catStmt = $pdo->prepare("SELECT m.name FROM typecho_metas m
                JOIN typecho_relationships r ON r.mid = m.mid
                WHERE r.cid = ? AND m.type = 'category'
                ORDER BY m.\"order\" ASC LIMIT 1");

        foreach ($rows as $r) {
            // 分类查不到不影响文章列表，单独兜住异常
            $cat = '';
            try {
                $catStmt->execute([$r['cid']]);
                $c = $catStmt->fetchColumn();
                if ($c !== false && $c !== null) $cat = $c;
            } catch (Exception $e) {
                $cat = '';
            }
            $ts  = (int)$r['created'];
            $posts[] = [
                'cid'      => (int)$r['cid'],
                'title'    => $r['title'],
                'date'     => date('Y-m-d', $ts),
                'md'       => date('m-d', $ts),
                'year'     => date('Y', $ts),
                'category' => $cat ? $cat : '',
                'url'      => './blog/post.php?cid=' . (int)$r['cid'],
            ];
        }
    } catch (Exception $e) {
        $posts = [];
    }
}

echo json_encode($posts, JSON_UNESCAPED_UNICODE);
