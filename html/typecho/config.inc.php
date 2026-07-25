<?php
define('__TYPECHO_ROOT_DIR__', dirname(__FILE__));
define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
define('__TYPECHO_THEME_DIR__', '/usr/themes');
define('__TYPECHO_ADMIN_DIR__', '/admin/');
require_once __TYPECHO_ROOT_DIR__ . '/var/Typecho/Common.php';
\Typecho\Common::init();
$db = new \Typecho\Db('SQLite', 'typecho_');
$db->addServer(['file' => __TYPECHO_ROOT_DIR__ . '/usr/typecho.db'], \Typecho\Db::READ | \Typecho\Db::WRITE);
\Typecho\Db::set($db);