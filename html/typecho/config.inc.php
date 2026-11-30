<?php
define('__TYPECHO_ROOT_DIR__', dirname(__FILE__));
define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
define('__TYPECHO_THEME_DIR__', '/usr/themes');
define('__TYPECHO_ADMIN_DIR__', '/admin/');
require_once __TYPECHO_ROOT_DIR__ . '/var/Typecho/Common.php';
\Typecho\Common::init();
$dbFile = __TYPECHO_ROOT_DIR__ . '/usr/typecho.db';
$dbTemplate = __TYPECHO_ROOT_DIR__ . '/usr/typecho-default.db';

/**
 * 首次部署自动初始化数据库
 *
 * typecho.db 不进版本库（含账号密码哈希），所以 clone 下来它是缺失的。
 * 这里用随仓库分发的默认库模板顶上去，省掉安装向导，开箱即可登录。
 * 判定条件：文件不存在，或小于 10KB（安装中断会留下 0 字节空库）。
 */
if ((!is_file($dbFile) || filesize($dbFile) < 10240) && is_file($dbTemplate)) {
    @copy($dbTemplate, $dbFile);
}

$db = new \Typecho\Db('SQLite', 'typecho_');
$db->addServer(['file' => $dbFile], \Typecho\Db::READ | \Typecho\Db::WRITE);
\Typecho\Db::set($db);