<?php
/**
 * 主页设置
 * 
 * @package HomepageAdmin
 * @version 0.0.2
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
    /** 父级菜单名（一条菜单项，不要重复 addMenu） */
    private const MENU_NAME = '主页管理';

    /** 本插件挂的四个面板文件 */
    private const PANEL_FILES = [
        'HomepageAdmin/config.php',
        'HomepageAdmin/sites.php',
        'HomepageAdmin/links.php',
        'HomepageAdmin/notes.php',
    ];

    public static function activate()
    {
        /* 先清掉历史上散落在别处的同一批面板（比如挂在「设置」下的旧副本），避免重复 */
        foreach (self::PANEL_FILES as $file) {
            self::removePanelEverywhere($file);
        }

        $index = self::menuIndex();

        \Utils\Helper::addPanel($index, 'HomepageAdmin/config.php', '基本配置', '主页基本配置', 'administrator');
        \Utils\Helper::addPanel($index, 'HomepageAdmin/sites.php', '站点链接', '管理站点按钮', 'administrator');
        \Utils\Helper::addPanel($index, 'HomepageAdmin/links.php', '社交链接', '管理社交链接', 'administrator');
        \Utils\Helper::addPanel($index, 'HomepageAdmin/notes.php', '语录管理', '管理主页语录', 'administrator');
    }

    public static function deactivate()
    {
        foreach (self::PANEL_FILES as $file) {
            self::removePanelEverywhere($file);
        }

        self::removeEmptyMenu();
    }

    public static function config(Form $form) {}

    public static function personalConfig(Form $form) {}

    public static function dataDir(): string
    {
        $path = dirname(__TYPECHO_ROOT_DIR__) . '/data';
        return is_dir($path) ? realpath($path) : $path;
    }

    /**
     * 「主页管理」的菜单索引。
     *
     * Typecho 的约定：面板索引 = 父菜单序号 + 10（见 Widget\Menu 的 parentNodes[10 + key]）。
     * 父菜单已存在就复用，不存在才新建 —— addMenu 每次都追加，重复调用会多出空菜单。
     */
    private static function menuIndex(): int
    {
        $key = array_search(self::MENU_NAME, self::panelTable()['parent'], true);

        return false === $key ? \Utils\Helper::addMenu(self::MENU_NAME) : $key + 10;
    }

    /**
     * 当前挂着本插件面板的所有菜单索引（正常只有「主页管理」一个）。
     */
    private static function panelIndexes(): array
    {
        $needles = [];
        foreach (self::PANEL_FILES as $file) {
            $needles[] = 'extending.php?panel=' . urlencode(trim($file, '/'));
        }

        $indexes = [];
        foreach (self::panelTable()['child'] as $index => $rows) {
            foreach ((array) $rows as $row) {
                if (in_array($row[2] ?? '', $needles, true)) {
                    $indexes[] = (int) $index;
                    break;
                }
            }
        }

        return $indexes;
    }

    /** 把某个面板从所有菜单组里摘掉 */
    private static function removePanelEverywhere(string $file): void
    {
        foreach (self::panelIndexes() as $index) {
            \Utils\Helper::removePanel($index, $file);
        }
    }

    /** 面板都删干净后，「主页管理」这个空菜单也一并收掉 */
    private static function removeEmptyMenu(): void
    {
        $panelTable = self::panelTable();
        $key = array_search(self::MENU_NAME, $panelTable['parent'], true);

        if (false !== $key && empty($panelTable['child'][$key + 10])) {
            \Utils\Helper::removeMenu(self::MENU_NAME);
        }
    }

    /** 读取菜单表，补全 parent / child 两个键 */
    private static function panelTable(): array
    {
        $panelTable = \Widget\Options::alloc()->panelTable;

        return [
            'parent' => empty($panelTable['parent']) ? [] : $panelTable['parent'],
            'child'  => empty($panelTable['child']) ? [] : $panelTable['child'],
        ];
    }
}
