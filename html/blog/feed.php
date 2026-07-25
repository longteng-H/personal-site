<?php
require_once dirname(__DIR__) . '/typecho/config.inc.php';

use Typecho\Db;
use Typecho\Feed;

$db = Db::get();

$options = [];
$rows = $db->fetchAll($db->select()->from('table.options')->where('user = 0'));
foreach ($rows as $row) {
    $options[$row['name']] = $row['value'];
}
$siteTitle = $options['title'] ?? 'Blog';
$siteDesc = $options['description'] ?? '';
$siteUrl = $options['siteUrl'] ?? '../';

$posts = $db->fetchAll($db->select()->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->order('created', Db::SORT_DESC)
    ->limit(20));

$feed = new Feed('1.0', Feed::RSS2, 'UTF-8', 'zh-CN');
$feed->setTitle($siteTitle);
$feed->setSubTitle($siteDesc);
$feed->setFeedUrl($siteUrl . 'blog/feed.php');
$feed->setBaseUrl($siteUrl);

foreach ($posts as $post) {
    $cats = $db->fetchAll($db->select()->from('table.metas')
        ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
        ->where('table.relationships.cid = ?', $post['cid'])
        ->where('table.metas.type = ?', 'category'));

    $content = $post['text'];
    if (class_exists('\Utils\Markdown')) {
        $content = \Utils\Markdown::convert($content);
    }

    $feed->addItem([
        'title'      => $post['title'],
        'content'    => $content,
        'excerpt'    => mb_substr(strip_tags($post['text']), 0, 200),
        'date'       => $post['created'],
        'link'       => $siteUrl . 'blog/post.php?cid=' . $post['cid'],
        'author'     => (object)['screenName' => $options['author'] ?? ''],
        'category'   => array_map(function ($c) {
            return ['name' => $c['name'], 'permalink' => '#'];
        }, $cats),
    ]);
}

header('Content-Type: application/rss+xml; charset=UTF-8');
echo $feed;
