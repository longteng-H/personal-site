<?php
/**
 * 主页设置
 * 
 * @package HomepageAdmin
 * @version 0.0.1
 * @author 龙腾
 */

namespace TypechoPlugin\HomepageAdmin;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class Plugin implements PluginInterface
{
    public static function activate()
    {
        \Utils\Helper::addPanel(4, 'HomepageAdmin/config.php', '主页配置', '主页基本配置', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/sites.php', '站点链接', '管理站点按钮', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/links.php', '社交链接', '管理社交链接', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/notes.php', '语录管理', '管理主页语录', 'administrator');
    }

    public static function deactivate()
    {
        \Utils\Helper::removePanel(4, 'HomepageAdmin/config.php');
        \Utils\Helper::removePanel(4, 'HomepageAdmin/sites.php');
        \Utils\Helper::removePanel(4, 'HomepageAdmin/links.php');
        \Utils\Helper::removePanel(4, 'HomepageAdmin/notes.php');
    }

    public static function config(Form $form) {}

    public static function personalConfig(Form $form) {}

    public static function dataDir(): string
    {
        $path = dirname(__TYPECHO_ROOT_DIR__) . '/data';
        return is_dir($path) ? realpath($path) : $path;
    }
}
