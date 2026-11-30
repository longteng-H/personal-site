<?php

namespace TypechoPlugin\AdminSkin;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 后台皮肤
 *
 * 把前台「界面风格 / 明暗 / 主题色」接到 Typecho 后台。
 * 只在 admin/header.php 的输出里追加一个 link 标签和一小段 script 脚本，
 * 不改任何模板文件、不碰 Typecho 核心 —— 禁用插件即完全恢复原版外观。
 *
 * @package AdminSkin
 * @author 龙腾
 * @version 1.0.0
 */
class Plugin implements PluginInterface
{
    /**
     * 后台目录（/typecho/admin/）回到「站点根」的相对前缀。
     *
     * 只给 static/css 用：那两张表在 Typecho 目录之外（html/static/），
     * Typecho 的 URL API 表达不了，只能用相对层级。这一层关系是恒定的：
     * /typecho/admin/ 往上两级必是站点根，不管部署在域名根还是子目录。
     */
    private const REL = '../../';

    /** 皮肤白名单，与 static/js/theme.js 的 SKINS 一致 */
    private const SKINS = ['classic', 'paper', 'nocturne', 'brutalist'];

    /** config.json 字段 => CSS 变量（留空的项由 skins.css 的皮肤默认值接管） */
    private const COLOR_MAP = [
        '--x_theme_light'        => 'themeColor',
        '--x_theme_dark'         => 'themeColorDark',
        '--x_bg_light'           => 'bgColorLight',
        '--x_bg_dark'            => 'bgColorDark',
        '--x_item_bg_light'      => 'itemBgLight',
        '--x_item_bg_dark'       => 'itemBgDark',
        '--x_hover_light'        => 'itemHoverLight',
        '--x_hover_dark'         => 'itemHoverDark',
        '--x_text_light'         => 'textColorLight',
        '--x_text_dark'          => 'textColorDark',
        '--x_item_text_light'    => 'itemTextLight',
        '--x_item_text_dark'     => 'itemTextDark',
        '--x_footer_light'       => 'footerColorLight',
        '--x_footer_dark'        => 'footerColorDark',
        '--x_section_title_light' => 'sectionTitleLight',
        '--x_section_title_dark' => 'sectionTitleDark',
    ];

    public static function activate()
    {
        \Typecho\Plugin::factory('admin/header.php')->header = __CLASS__ . '::render';
    }

    public static function deactivate()
    {
    }

    public static function config(Form $form)
    {
    }

    public static function personalConfig(Form $form)
    {
    }

    /** 读站点配置；取不到就当空配置，一切走皮肤默认值 */
    private static function siteConfig(): array
    {
        $file = dirname(__TYPECHO_ROOT_DIR__) . '/data/config/config.json';
        if (!is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return [];
        }
        $cfg = json_decode($raw, true);
        return is_array($cfg) ? $cfg : [];
    }

    /**
     * 往后台 <head> 里追加样式与变量。
     * 钩子调用形式为 filter('header', $header)，回调可能收到两个参数，这里只取第一个。
     *
     * @param string $header 原有 head 内容
     * @return string
     */
    public static function render($header)
    {
        /* 登录页 / 注册页早就有一套自己的定制（login.php 里直接引了 root.css + skins.css），
           再叠一层会重复加载并覆盖它的明暗判断，直接原样放行。 */
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
        if (in_array($script, ['login.php', 'register.php'], true)) {
            return $header;
        }

        $cfg = self::siteConfig();

        /* ---- 皮肤 ---- */
        $skin = isset($cfg['uiSkin']) ? (string) $cfg['uiSkin'] : '';
        if (!in_array($skin, self::SKINS, true)) {
            $skin = 'classic';
        }

        /* ---- 明暗：同域 Cookie 优先（跟前台切换器共用 themeState），其次用后台默认值 ---- */
        $theme = isset($_COOKIE['themeState']) ? (string) $_COOKIE['themeState'] : '';
        if ($theme !== 'Dark' && $theme !== 'Light') {
            $theme = (isset($cfg['darkModeDefault']) && $cfg['darkModeDefault'] === 'Dark') ? 'Dark' : 'Light';
        }

        /* ---- 自定义色：留空跳过，留给 skins.css ---- */
        $vars = [];
        $accentFollow = !isset($cfg['accentFollowSkin']) || $cfg['accentFollowSkin'] !== '0';
        foreach (self::COLOR_MAP as $var => $key) {
            if ($accentFollow && ($var === '--x_theme_light' || $var === '--x_theme_dark')) {
                continue;
            }
            if (!isset($cfg[$key]) || $cfg[$key] === '' || $cfg[$key] === null) {
                continue;
            }
            $vars[$var] = (string) $cfg[$key];
        }

        /* ---- 样式表 ---- */
        $cssFile = __DIR__ . '/admin-skin.css';
        $ver = is_file($cssFile) ? (string) filemtime($cssFile) : '1';

        /* 自己的 CSS 用 Typecho 的 rootUrl 拼绝对地址：
           rootUrl 是「当前请求」推算出来的站点根（/typecho/），不吃 siteUrl 设置，
           所以域名换了、部署到子目录、上 Linux 都不用改这里。
           取不到（极端环境）时退回相对层级。 */
        $rootUrl = \Widget\Options::alloc()->rootUrl;
        $cssUrl  = empty($rootUrl)
            ? '../usr/plugins/AdminSkin/admin-skin.css'
            : \Typecho\Common::url('usr/plugins/AdminSkin/admin-skin.css', $rootUrl);

        /* root.css / skins.css 在站点根的 static/ 下，也在 nginx 的长缓存范围里
           （expires 30d + immutable）。后台注入的这两个 URL 没法预先生成内容指纹，
           就用文件修改时间当版本号：文件一动，URL 就变，老缓存自然作废。 */
        $staticCss = dirname(__DIR__, 4) . '/static/css/';
        $verRoot   = is_file($staticCss . 'root.css')  ? (string) filemtime($staticCss . 'root.css')  : '1';
        $verSkins  = is_file($staticCss . 'skins.css') ? (string) filemtime($staticCss . 'skins.css') : '1';

        $html  = $header;
        $html .= '<link rel="stylesheet" href="' . self::REL . 'static/css/root.css?v=' . $verRoot . '">';
        $html .= '<link rel="stylesheet" href="' . self::REL . 'static/css/skins.css?v=' . $verSkins . '">';
        $html .= '<link rel="stylesheet" href="' . $cssUrl . '?v=' . $ver . '">';

        /* ---- 首屏同步写变量，避免「先白后黑」闪一下 ---- */
        $js  = '(function(){var h=document.documentElement;';
        $js .= 'h.setAttribute("data-skin",' . json_encode($skin) . ');';
        $js .= 'h.setAttribute("data-theme",' . json_encode($theme) . ');';
        foreach ($vars as $k => $v) {
            $js .= 'h.style.setProperty(' . json_encode($k) . ',' . json_encode($v) . ');';
        }
        $js .= '})();';

        return $html . '<script>' . $js . '</script>';
    }
}
