<?php
require_once dirname(__DIR__) . '/typecho/config.inc.php';

use Typecho\Db;

$db = Db::get();
$options = [];
$rows = $db->fetchAll($db->select()->from('table.options')->where('user = 0'));
foreach ($rows as $row) {
    $options[$row['name']] = $row['value'];
}
$siteTitle = $options['title'] ?? 'Blog';

header('HTTP/1.0 404 Not Found');
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="../data/config/favicon.ico">
  <title>404 - <?php echo $siteTitle; ?></title>
  <link rel="stylesheet" href="../static/css/style.css">
  <link rel="stylesheet" href="../static/css/root.css">
  <link rel="stylesheet" href="style.css">
  <script>
  (function() {
    var m = document.cookie.match(/(?:^|;\s*)themeState=([^;]*)/);
    if (m) document.documentElement.setAttribute('data-theme', m[1]);
    fetch("../data/config/config.json").then(function(r){return r.json()}).then(function(c){
      if(c.bgImage){document.documentElement.style.setProperty("--bg_image","url("+c.bgImage+")")}
      if(c.bgBlur&&parseInt(c.bgBlur)>0){document.documentElement.style.setProperty("--bg_blur",parseInt(c.bgBlur)+"px");var a=(document.documentElement.getAttribute("data-theme")||"Light")==="Dark"?"rgba(30,30,30,0.6)":"rgba(255,255,255,0.55)";document.documentElement.style.setProperty("--item_bg_alpha",a)}
      if(c.bgOverlayOpacity){document.documentElement.style.setProperty("--bg_overlay_opacity",c.bgOverlayOpacity)}
      if(c.themeColor){document.documentElement.style.setProperty("--purple_text_color",c.themeColor);document.documentElement.style.setProperty("--gradient","linear-gradient(120deg,"+c.themeColor+","+c.themeColor+"88 30%,"+c.themeColor+"55 60%)")}
      if(c.customCss){var s=document.createElement("style");s.textContent=c.customCss;document.head.appendChild(s)}
      if(c.customHeadCode){var d=document.createElement("div");d.innerHTML=c.customHeadCode;while(d.firstChild)document.head.appendChild(d.firstChild)}
    });
  })();
  </script>
</head>
<body>
  <div class="zyyo-main">
    <div class="zyyo-left">
      <div class="left-div left-sites">
        <div class="left-sites-title">导航</div>
        <a class="site-btn" href="../">
          <svg width="20" height="20" viewBox="0 0 1024 1024"><path d="M946.5 505L560.1 118.8l-25.9-25.9c-12.3-12.2-32.1-12.2-44.4 0L77.5 505c-12.3 12.3-12.3 32.1 0 44.4 12.3 12.3 32.1 12.3 44.4 0l37.4-37.4v400.1c0 17.7 14.3 32 32 32h256c17.7 0 32-14.3 32-32V640h128v272c0 17.7 14.3 32 32 32h256c17.7 0 32-14.3 32-32V512l37.4 37.4c12.3 12.3 32.1 12.3 44.4 0 12.3-12.3 12.3-32.1 0-44.4z" fill="currentColor"/></svg>
          首页
        </a>
        <a class="site-btn" href="./">
          <svg width="20" height="20" viewBox="0 0 1024 1024"><path d="M512 249.976471c-99.388235 0-180.705882 81.317647-180.705882 180.705882s81.317647 180.705882 180.705882 180.705882 180.705882-81.317647 180.705882-180.705882-81.317647-180.705882-180.705882-180.705882z m0 301.17647c-66.258824 0-120.470588-54.211765-120.470588-120.470588s54.211765-120.470588 120.470588-120.470588 120.470588 54.211765 120.470588 120.470588-54.211765 120.470588-120.470588 120.470588z" p-id="1479"></path><path d="M512 39.152941c-216.847059 0-391.529412 174.682353-391.529412 391.529412 0 349.364706 391.529412 572.235294 391.529412 572.235294s391.529412-222.870588 391.529412-572.235294c0-216.847059-174.682353-391.529412-391.529412-391.529412z m0 891.482353C424.658824 873.411765 180.705882 686.682353 180.705882 430.682353c0-183.717647 147.576471-331.294118 331.294118-331.294118s331.294118 147.576471 331.294118 331.294118c0 256-243.952941 442.729412-331.294118 499.952941z" p-id="1480"></path></svg>
          博客
        </a>
      </div>
    </div>

    <div class="zyyo-right">
      <content>
        <div class="blog-404">
          <h1>404</h1>
          <p>页面未找到</p>
          <a href="./">← 返回博客</a>
        </div>
      </content>
    </div>
  </div>
  <footer><?php echo $siteTitle; ?> &copy; <?php echo date('Y'); ?></footer>
</body>
</html>
