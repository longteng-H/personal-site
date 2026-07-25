<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$configFile = __DIR__ . '/../data/config/config.json';
$default = [
    'siteName'    => '龙腾',
    'greeting'    => '你好，我是',
    'ownerName'   => '龙腾',
    'title'       => '龙腾',
    'description' => '写代码、写字、写下思考',
    'intro1'      => 'Full Stack Developer',
    'intro2'      => 'Write code. Write words. Think clearly.',
    'homepageLocation' => 'China - Henan',
    'homepageRole'     => 'Software Engineer',
    'homepageTags'     => '前端,后端,开源,写作,跑步,阅读,骑行,摄影',
    'homepageFooter'   => '龙腾 © 2026',
    'avatarPath'       => './static/img/logo.png',
    'showBilibili' => '1',
    'showSnake'    => '1',
    'showQuotes'   => '1',
    'showAvatar'   => '1',
    'darkModeDefault' => 'Light',
    'quotesFile'   => 'lezi.json',
    'quotesSpeed'  => '80',
    'bilibiliMid'  => '1030667057',
    'githubCacheTtl' => '3600',
    'siteBlogName' => '博客', 'siteBlogDesc' => '技术文章与生活随笔', 'siteBlogLink' => './blog/',
    'siteGalleryName' => '相册', 'siteGalleryDesc' => '镜头下的瞬间', 'siteGalleryLink' => '#',
    'siteToolboxName' => '工具箱', 'siteToolboxDesc' => '在线小工具合集', 'siteToolboxLink' => '#',
    'siteWikiName' => '百宝箱', 'siteWikiDesc' => '杂七杂八的收藏', 'siteWikiLink' => './treasure/',
    'treasureTitle' => '百宝箱',
    'treasureDecoShow' => '0',
    'treasureDecoLeft1' => '', 'treasureDecoLeft2' => '', 'treasureDecoLeft3' => '',
    'treasureDecoRight1' => '', 'treasureDecoRight2' => '', 'treasureDecoRight3' => '',
    'projectAlphaName' => 'Project Alpha', 'projectAlphaDesc' => '全栈任务管理应用', 'projectAlphaLink' => '#',
    'projectBetaName'  => 'Project Beta',  'projectBetaDesc'  => '开源图标设计系统',  'projectBetaLink' => '#',
    'projectGammaName'  => 'Project Gamma',  'projectGammaDesc'  => '开发者 CLI 工具集',  'projectGammaLink' => '#',
    'projectDeltaName'  => 'Project Delta',  'projectDeltaDesc'  => '静态博客生成器',  'projectDeltaLink' => '#',
    'skillSvgPc' => './static/svg/skillPc.svg',
    'skillSvgWap' => './static/svg/skillWap.svg',
    'customHeadCode' => '',
    'customCss' => '',
    'favicon' => null,
    'bgImage' => '',
    'bgBlur' => '0',
    'bgOverlayOpacity' => '0.85',
    'themeColor' => '',
];

$config = $default;

// 1. 读取 config.json
if (file_exists($configFile)) {
    $json = json_decode(file_get_contents($configFile), true);
    if (is_array($json)) {
        $config = array_merge($config, $json);
    }
}

// 检测本地 favicon
$faviconDir = __DIR__ . '/../data/config';
foreach (['ico', 'png', 'svg'] as $ext) {
    $path = $faviconDir . '/favicon.' . $ext;
    if (file_exists($path)) {
        $config['favicon'] = 'data/config/favicon.' . $ext;
        break;
    }
}

echo json_encode($config, JSON_UNESCAPED_UNICODE);
