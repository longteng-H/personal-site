<?php
include 'common.php';

if ($user->hasLogin()) {
    $response->redirect($options->adminUrl);
}
$rememberName = htmlspecialchars(\Typecho\Cookie::get('__typecho_remember_name', ''));
\Typecho\Cookie::delete('__typecho_remember_name');

$bodyClass = 'body-100';

// 读取站点配置（背景图、模糊、主题色）
$_cfgFile = __DIR__ . '/../../data/config/config.json';
$_cfg = file_exists($_cfgFile) ? json_decode(file_get_contents($_cfgFile), true) : [];
$_bgImage = $_cfg['bgImage'] ?? '';
$_bgBlur = intval($_cfg['bgBlur'] ?? 0);
$_bgOverlay = $_cfg['bgOverlayOpacity'] ?? '0.85';
$_themeColor = $_cfg['themeColor'] ?? '';

include 'header.php';
?>
<link rel="stylesheet" href="../../static/css/root.css">
<style>
html {
  --bg_image: <?php echo $_bgImage ? "url(" . $_bgImage . ")" : 'none'; ?>;
  --bg_blur: <?php echo $_bgBlur > 0 ? $_bgBlur . 'px' : '0px'; ?>;
  --bg_overlay_opacity: <?php echo $_bgOverlay; ?>;
  <?php if ($_themeColor): ?>
  --purple_text_color: <?php echo $_themeColor; ?>;
  --gradient: linear-gradient(120deg, <?php echo $_themeColor; ?>, <?php echo $_themeColor; ?>88 30%, <?php echo $_themeColor; ?>55 60%);
  <?php endif; ?>
}
html, body {
  height: 100%;
  margin: 0;
}
body.body-100 {
  background: var(--bg_image) center/cover fixed, var(--main_bg_color, #0f0f13);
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
