<?php
include 'common.php';

if ($user->hasLogin()) {
    $response->redirect($options->adminUrl);
}
$rememberName = htmlspecialchars(\Typecho\Cookie::get('__typecho_remember_name', ''));
\Typecho\Cookie::delete('__typecho_remember_name');

$bodyClass = 'body-100';

// 读取站点配置（背景图、模糊、主题色、明暗配色）
$_cfgFile = __DIR__ . '/../../data/config/config.json';
$_cfg = file_exists($_cfgFile) ? json_decode(file_get_contents($_cfgFile), true) : [];
$_bgImage = $_cfg['bgImage'] ?? '';
$_bgBlur = intval($_cfg['bgBlur'] ?? 0);
$_bgOverlay = $_cfg['bgOverlayOpacity'] ?? '0.85';
$_bgSize = $_cfg['bgSize'] ?? '';
$_bgPosition = $_cfg['bgPosition'] ?? '';
$_bgAttachment = $_cfg['bgAttachment'] ?? '';
$_itemBgAlpha = $_cfg['itemBgAlpha'] ?? '';

// ---- 界面风格与 UI 效果（与 static/js/theme.js 的 SKIN_DEFAULTS 保持一致）----
$_skinWhitelist = ['classic', 'paper', 'nocturne', 'brutalist'];
$_skin = $_cfg['uiSkin'] ?? '';
if (!in_array($_skin, $_skinWhitelist, true)) {
    $_skin = 'classic';
}
$_skinDefs = [
    'classic' => ['blur' => 0, 'glass' => false, 'grain' => false],
    'paper' => ['blur' => 0, 'glass' => false, 'grain' => true],
    'nocturne' => ['blur' => 16, 'glass' => true, 'grain' => true],
    'brutalist' => ['blur' => 0, 'glass' => false, 'grain' => false],
][$_skin];

// 毛玻璃：glassOn 留空时，bgBlur>0 视为开启（兼容旧行为），否则跟随皮肤
$_glassOn = $_cfg['glassOn'] ?? '';
if ($_glassOn === '1') {
    $_glass = true;
} elseif ($_glassOn === '0') {
    $_glass = false;
} elseif ($_bgBlur > 0) {
    $_glass = true;
} else {
    $_glass = $_skinDefs['glass'] && $_skinDefs['blur'] > 0;
}
// bgBlur 留空或 0 时跟随皮肤推荐值
if ($_bgBlur <= 0) {
    $_bgBlur = $_skinDefs['blur'];
}
// 显式开启毛玻璃但强度为 0 时，给一个可用的默认模糊
if ($_glass && $_bgBlur <= 0) {
    $_bgBlur = 12;
}
$_grainOn = $_cfg['grainOn'] ?? '';
$_grain = $_grainOn === '1' || ($_grainOn === '' && $_skinDefs['grain']);
$_noMotion = ($_cfg['motionOn'] ?? '') === '0';
$_colorVars = [
    '--x_theme_light' => $_cfg['themeColor'] ?? '',
    '--x_theme_dark' => $_cfg['themeColorDark'] ?? '',
    '--x_bg_light' => $_cfg['bgColorLight'] ?? '',
    '--x_bg_dark' => $_cfg['bgColorDark'] ?? '',
    '--x_item_bg_light' => $_cfg['itemBgLight'] ?? '',
    '--x_item_bg_dark' => $_cfg['itemBgDark'] ?? '',
    '--x_hover_light' => $_cfg['itemHoverLight'] ?? '',
    '--x_hover_dark' => $_cfg['itemHoverDark'] ?? '',
    '--x_text_light' => $_cfg['textColorLight'] ?? '',
    '--x_text_dark' => $_cfg['textColorDark'] ?? '',
    '--x_item_text_light' => $_cfg['itemTextLight'] ?? '',
    '--x_item_text_dark' => $_cfg['itemTextDark'] ?? '',
    '--x_footer_light' => $_cfg['footerColorLight'] ?? '',
    '--x_footer_dark' => $_cfg['footerColorDark'] ?? '',
    '--x_section_title_light' => $_cfg['sectionTitleLight'] ?? '',
    '--x_section_title_dark' => $_cfg['sectionTitleDark'] ?? '',
];

include 'header.php';

// 需要注入到 <html> 行内样式的变量。
// 用行内样式而非 <style> 块，是为了让优先级与前台 theme.js 完全一致：
// 「后台填写的值 > 皮肤默认值 > root.css 基础默认值」
$_inlineVars = $_colorVars;
// 强调色默认跟随所选风格；关掉「强调色跟随风格」后才使用自定义强调色
$_accentFollow = ($_cfg['accentFollowSkin'] ?? '1') !== '0';
if ($_accentFollow) {
    unset($_inlineVars['--x_theme_light'], $_inlineVars['--x_theme_dark']);
}
$_inlineVars['--bg_blur'] = ($_glass && $_bgBlur > 0) ? $_bgBlur . 'px' : '0px';
if ($_bgOverlay !== '') { $_inlineVars['--bg_overlay_opacity'] = $_bgOverlay; }
if ($_bgSize !== '') { $_inlineVars['--bg_size'] = $_bgSize; }
if ($_bgPosition !== '') { $_inlineVars['--bg_position'] = $_bgPosition; }
if ($_bgAttachment !== '') { $_inlineVars['--bg_attachment'] = $_bgAttachment; }
if ($_itemBgAlpha !== '') { $_inlineVars['--x_glass_pct'] = round(floatval($_itemBgAlpha) * 100) . '%'; }
?>
<link rel="stylesheet" href="../../static/css/root.css">
<link rel="stylesheet" href="../../static/css/skins.css">
<script>
  /* 界面风格与 UI 效果：与 static/js/theme.js 同源，服务端直接注入以避免首屏闪烁 */
  (function () {
    var h = document.documentElement;
    h.setAttribute('data-skin', <?php echo json_encode($_skin); ?>);
<?php foreach ($_inlineVars as $_k => $_v) { if ($_v !== '') { ?>
    h.style.setProperty(<?php echo json_encode($_k); ?>, <?php echo json_encode((string) $_v); ?>);
<?php } } ?>
<?php if ($_bgImage) { ?>
    h.style.setProperty('--bg_image', <?php echo json_encode('url(' . $_bgImage . ')'); ?>);
<?php } ?>
<?php if ($_glass && $_bgBlur > 0) { ?>
    h.classList.add('glass-on');
<?php } ?>
<?php if ($_grain) { ?>
    h.classList.add('grain-on');
<?php } ?>
<?php if ($_noMotion) { ?>
    h.classList.add('no-motion');
<?php } ?>
  })();
</script>
<style>
html, body {
  height: 100%;
  margin: 0;
}
body.body-100 {
  background: var(--bg_image) var(--bg_position)/var(--bg_size) var(--bg_attachment), var(--main_bg_color, #0f0f13);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background 0.3s;
  position: relative;
}
body.body-100::before {
  content: '';
  position: fixed;
  inset: 0;
  background: var(--main_bg_color, #0f0f13);
  opacity: var(--bg_overlay_opacity);
  z-index: -1;
  pointer-events: none;
}
.typecho-login-wrap {
  display: block;
  margin: 0;
  height: auto;
  width: 100%;
  max-width: 380px;
  padding: 20px;
  box-sizing: border-box;
}
.typecho-login-wrap .typecho-login {
  display: block;
  padding: 36px 32px;
  width: 100%;
  text-align: left;
  vertical-align: middle;
  box-sizing: border-box;
  background: var(--item_bg_alpha, var(--item_bg_color, #1a1a24));
  backdrop-filter: blur(var(--bg_blur));
  -webkit-backdrop-filter: blur(var(--bg_blur));
  border-radius: 16px;
  box-shadow: 0 8px 32px rgba(0,0,0,0.3);
  transition: background 0.3s;
}
.typecho-login-wrap .typecho-login h1 {
  margin: 0 0 8px;
  text-align: center;
}
.typecho-login-wrap .typecho-login h1 .i-logo {
  width: auto;
  height: auto;
  display: inline;
  background: none;
  text-indent: 0;
  opacity: 1;
  font-size: 24px;
  font-weight: 800;
  background: var(--gradient);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  text-decoration: none;
}
.typecho-login-wrap .typecho-login h1 .i-logo:hover {
  opacity: 1;
}
.typecho-login-wrap .typecho-login .login-subtitle {
  text-align: center;
  font-size: 13px;
  color: var(--item_left_text_color, #6b7280);
  margin: 0 0 28px;
}
.typecho-login-wrap .typecho-login p {
  margin: 0 0 14px;
}
.typecho-login-wrap .typecho-login input[type="text"],
.typecho-login-wrap .typecho-login input[type="password"],
.typecho-login-wrap .typecho-login input[type="email"] {
  width: 100%;
  padding: 10px 14px;
  border: 1px solid var(--item_hover_color, #2a2a3a);
  border-radius: 10px;
  background: var(--left_tag_item, #12121c);
  color: var(--main_text_color, #e0e0e0);
  font-size: 14px;
  outline: none;
  box-sizing: border-box;
  transition: border-color 0.2s, background 0.3s, color 0.3s;
}
.typecho-login-wrap .typecho-login input:focus {
  border-color: var(--purple_text_color, #a855f7);
}
.typecho-login-wrap .typecho-login .btn.primary {
  width: 100%;
  padding: 10px;
  border: none;
  border-radius: 10px;
  background: var(--gradient);
  color: #fff;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  transition: opacity 0.2s;
}
.typecho-login-wrap .typecho-login .btn.primary:hover {
  opacity: 0.88;
}
.typecho-login-wrap .typecho-login label[for="remember"] {
  font-size: 13px;
  color: var(--item_left_text_color, #9ca3af);
  display: flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
}
.typecho-login-wrap .typecho-login input[type="checkbox"] {
  accent-color: var(--purple_text_color, #a855f7);
}
.typecho-login-wrap .typecho-login .more-link {
  margin-top: 20px;
  text-align: center;
  color: var(--item_left_text_color, #6b7280);
}
.typecho-login-wrap .typecho-login .more-link a {
  color: var(--purple_text_color, #a855f7);
  margin: 0 4px;
  font-size: 13px;
  text-decoration: none;
}
.typecho-login-wrap .typecho-login .more-link a:hover {
  text-decoration: underline;
}
/* ===== 登录提示弹窗（替代 Typecho 默认的浮动提示） ===== */
.wb-modal-mask {
  position: fixed;
  inset: 0;
  z-index: 999999;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  background: rgba(0, 0, 0, 0);
  -webkit-backdrop-filter: blur(0px);
  backdrop-filter: blur(0px);
  opacity: 0;
  transition: opacity 0.18s ease, background 0.18s ease;
}
.wb-modal-mask.show {
  opacity: 1;
  background: rgba(0, 0, 0, 0.5);
  -webkit-backdrop-filter: blur(3px);
  backdrop-filter: blur(3px);
}
.wb-modal {
  width: 100%;
  max-width: 340px;
  box-sizing: border-box;
  padding: 26px 24px 20px;
  border-radius: 16px;
  text-align: center;
  background: var(--item_bg_color, #ffffff);
  color: var(--main_text_color, #222222);
  border: 1px solid var(--item_hover_color, rgba(0, 0, 0, 0.08));
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
  transform: translateY(10px) scale(0.97);
  transition: transform 0.18s ease;
}
.wb-modal-mask.show .wb-modal {
  transform: none;
}
.wb-modal__icon {
  font-size: 30px;
  line-height: 1;
  margin-bottom: 10px;
}
.wb-modal--error .wb-modal__icon {
  color: #ef4444;
}
.wb-modal--success .wb-modal__icon {
  color: #22c55e;
}
.wb-modal--notice .wb-modal__icon {
  color: #f59e0b;
}
.wb-modal__title {
  font-size: 16px;
  font-weight: 700;
  margin-bottom: 8px;
}
.wb-modal__body {
  list-style: none;
  margin: 0 0 18px;
  padding: 0;
  font-size: 14px;
  line-height: 1.65;
  color: var(--item_left_text_color, #6b7280);
  word-break: break-word;
}
.wb-modal__body li + li {
  margin-top: 4px;
}
.wb-modal__ok {
  width: 100%;
  padding: 10px;
  border: none;
  border-radius: 10px;
  background: var(--gradient, linear-gradient(120deg, #e8855e, #f5c8a0));
  color: #fff;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  transition: opacity 0.2s, transform 0.1s;
}
.wb-modal__ok:hover {
  opacity: 0.88;
}
.wb-modal__ok:active {
  transform: scale(0.98);
}
</style>
<div class="typecho-login-wrap">
    <div class="typecho-login">
        <h1><a href="https://typecho.org" class="i-logo">Typecho</a></h1>
        <div class="login-subtitle">管理后台</div>
        <form action="<?php $options->loginAction(); ?>" method="post" name="login" role="form">
            <p>
                <label for="name" class="sr-only"><?php _e('用户名或邮箱'); ?></label>
                <input type="text" id="name" name="name" value="<?php echo $rememberName; ?>" placeholder="<?php _e('用户名或邮箱'); ?>" class="text-l w-100" autofocus />
            </p>
            <p>
                <label for="password" class="sr-only"><?php _e('密码'); ?></label>
                <input type="password" id="password" name="password" class="text-l w-100" placeholder="<?php _e('密码'); ?>" required />
            </p>
            <p class="submit">
                <button type="submit" class="btn btn-l w-100 primary"><?php _e('登录'); ?></button>
                <input type="hidden" name="referer" value="<?php echo $request->filter('html')->get('referer'); ?>" />
            </p>
            <p>
                <label for="remember">
                    <input<?php if(\Typecho\Cookie::get('__typecho_remember_remember')): ?> checked<?php endif; ?> type="checkbox" name="remember" class="checkbox" value="1" id="remember" /> <?php _e('下次自动登录'); ?>
                </label>
            </p>
        </form>

        <p class="more-link">
            <a href="/"><?php _e('← 返回首页'); ?></a>
            &bull;
            <a href="https://typecho.org">Powered by Typecho</a>
        </p>
    </div>
</div>
<script>
(function() {
  var theme = 'Light';
  var cookies = document.cookie.split(';');
  for (var i = 0; i < cookies.length; i++) {
    var c = cookies[i].trim();
    if (c.indexOf('themeState=') === 0) {
      theme = c.substring(11);
      break;
    }
  }
  document.documentElement.setAttribute('data-theme', theme);
})();
</script>
<script>
/* 登录提示弹窗：接管 Typecho 默认的浮动提示，改为屏幕居中弹窗 */
(function () {
  var PREFIX = '<?php echo \Typecho\Cookie::getPrefix(); ?>';
  var PATH   = '<?php echo \Typecho\Cookie::getPath(); ?>';
  var DOMAIN = '<?php echo \Typecho\Cookie::getDomain(); ?>';
  var SECURE = <?php echo json_encode(\Typecho\Cookie::getSecure()); ?>;

  function readCookie(name) {
    var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
  }
  function clearCookie(name) {
    var c = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' + (PATH || '/');
    if (DOMAIN) { c += '; domain=' + DOMAIN; }
    if (SECURE) { c += '; secure'; }
    document.cookie = c;
  }

  var raw  = readCookie(PREFIX + '__typecho_notice');
  var type = readCookie(PREFIX + '__typecho_notice_type') || 'notice';
  if (!raw) { return; }

  /* 先清掉 cookie，阻止 Typecho 自带的浮动提示再次弹出 */
  clearCookie(PREFIX + '__typecho_notice');
  clearCookie(PREFIX + '__typecho_notice_type');
  clearCookie(PREFIX + '__typecho_notice_highlight');

  var msgs = [];
  try { msgs = JSON.parse(raw) || []; } catch (e) { msgs = [raw]; }
  if (!msgs.length) { return; }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = (s === null || s === undefined) ? '' : String(s);
    return d.innerHTML;
  }

  var TYPES = {
    error:   { icon: '\u26A0', title: '\u767B\u5F55\u5931\u8D25' },
    success: { icon: '\u2713', title: '\u64CD\u4F5C\u6210\u529F' },
    notice:  { icon: '\u24D8', title: '\u63D0\u793A' }
  };
  var key  = TYPES[type] ? type : 'notice';
  var meta = TYPES[key];

  var mask = document.createElement('div');
  mask.className = 'wb-modal-mask';
  var box = document.createElement('div');
  box.className = 'wb-modal wb-modal--' + key;
  box.setAttribute('role', 'alertdialog');
  box.innerHTML =
    '<div class="wb-modal__icon">' + meta.icon + '</div>' +
    '<div class="wb-modal__title">' + meta.title + '</div>' +
    '<ul class="wb-modal__body"><li>' + msgs.map(esc).join('</li><li>') + '</li></ul>' +
    '<button type="button" class="wb-modal__ok">\u786E\u5B9A</button>';

  function close() {
    mask.classList.remove('show');
    setTimeout(function () {
      if (mask.parentNode) { mask.parentNode.removeChild(mask); }
    }, 180);
  }
  box.querySelector('.wb-modal__ok').addEventListener('click', close);
  mask.addEventListener('click', function (e) { if (e.target === mask) { close(); } });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' || e.keyCode === 27) { close(); }
  });

  mask.appendChild(box);
  (document.body || document.documentElement).appendChild(mask);
  void mask.offsetWidth;   /* 触发过渡动画 */
  mask.classList.add('show');
  setTimeout(function () {
    var b = box.querySelector('.wb-modal__ok');
    if (b) { b.focus(); }
  }, 80);
})();
</script>
<?php 
include 'common-js.php';
?>
<script>
$(document).ready(function () {
    $('#name').focus();
});
</script>
<?php
include 'footer.php';
?>
