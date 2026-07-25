<?php
require_once dirname(__DIR__) . '/typecho/config.inc.php';

use Typecho\Db;

$db = Db::get();
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$pageSize = 10;
$offset = ($page - 1) * $pageSize;

$posts = $db->fetchAll($db->select()->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->order('created', Db::SORT_DESC)
    ->offset($offset)
    ->limit($pageSize));

$total = $db->fetchObject($db->select('COUNT(cid) AS num')->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish'))->num;

$totalPages = ceil($total / $pageSize);

// Get all categories for sidebar
$allCats = $db->fetchAll($db->select()->from('table.metas')
    ->where('type = ?', 'category')
    ->order('order', Db::SORT_ASC));

// Get all tags for sidebar
$allTags = $db->fetchAll($db->select()->from('table.metas')
    ->where('type = ?', 'tag')
    ->order('count', Db::SORT_DESC)
    ->limit(20));

// Get archive years/months
$archives = $db->fetchAll($db->select('created')->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->order('created', Db::SORT_DESC));

$zhMonths = ['', '一月', '二月', '三月', '四月', '五月', '六月', '七月', '八月', '九月', '十月', '十一月', '十二月'];
$archiveList = [];
foreach ($archives as $a) {
    $y = date('Y', $a['created']);
    $m = date('m', $a['created']);
    $key = $y . '-' . $m;
    if (!isset($archiveList[$key])) {
        $archiveList[$key] = ['year' => $y, 'month' => $m, 'label' => $zhMonths[intval($m)] . ' ' . $y];
    }
}

// Fetch site config from Typecho
$options = [];
$rows = $db->fetchAll($db->select()->from('table.options')->where('user = 0'));
foreach ($rows as $row) {
    $options[$row['name']] = $row['value'];
}
$siteTitle = $options['title'] ?? 'Blog';
$siteDesc = $options['description'] ?? '';
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="../data/config/favicon.ico">
  <title><?php echo $siteTitle; ?> - 博客</title>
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
      <div class="left-div left-des">
        <div class="left-des-item">
          <svg viewBox="0 0 1024 1024"><path d="M512 249.976471c-99.388235 0-180.705882 81.317647-180.705882 180.705882s81.317647 180.705882 180.705882 180.705882 180.705882-81.317647 180.705882-180.705882-81.317647-180.705882-180.705882-180.705882z m0 301.17647c-66.258824 0-120.470588-54.211765-120.470588-120.470588s54.211765-120.470588 120.470588-120.470588 120.470588 54.211765 120.470588 120.470588-54.211765 120.470588-120.470588 120.470588z" p-id="1479"></path><path d="M512 39.152941c-216.847059 0-391.529412 174.682353-391.529412 391.529412 0 349.364706 391.529412 572.235294 391.529412 572.235294s391.529412-222.870588 391.529412-572.235294c0-216.847059-174.682353-391.529412-391.529412-391.529412z m0 891.482353C424.658824 873.411765 180.705882 686.682353 180.705882 430.682353c0-183.717647 147.576471-331.294118 331.294118-331.294118s331.294118 147.576471 331.294118 331.294118c0 256-243.952941 442.729412-331.294118 499.952941z" p-id="1480"></path></svg>
          博客
        </div>
      </div>

      <div class="left-div left-sites">
        <div class="left-sites-title">导航</div>
        <a class="site-btn" href="../">
          <svg width="20" height="20" viewBox="0 0 1024 1024"><path d="M946.5 505L560.1 118.8l-25.9-25.9c-12.3-12.2-32.1-12.2-44.4 0L77.5 505c-12.3 12.3-12.3 32.1 0 44.4 12.3 12.3 32.1 12.3 44.4 0l37.4-37.4v400.1c0 17.7 14.3 32 32 32h256c17.7 0 32-14.3 32-32V640h128v272c0 17.7 14.3 32 32 32h256c17.7 0 32-14.3 32-32V512l37.4 37.4c12.3 12.3 32.1 12.3 44.4 0 12.3-12.3 12.3-32.1 0-44.4z" fill="currentColor"/></svg>
          首页
        </a>
      </div>

      <div class="left-div left-sites">
        <div class="left-sites-title">搜索</div>
        <form class="blog-search-form" method="get" action="search.php">
          <input class="blog-search-input" type="text" name="q" placeholder="搜索...">
          <button class="blog-search-btn" type="submit">搜索</button>
        </form>
      </div>

      <?php if (count($allCats) > 0): ?>
      <div class="left-div left-sites">
        <div class="left-sites-title">分类</div>
        <?php foreach ($allCats as $c): ?>
        <a class="site-btn" href="category.php/<?php echo $c['slug']; ?>">
          <?php echo $c['name']; ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if (count($allTags) > 0): ?>
      <div class="left-div left-sites">
        <div class="left-sites-title">标签</div>
        <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:4px;">
          <?php foreach ($allTags as $t): ?>
          <a class="blog-filter-tag" href="tag.php/<?php echo $t['slug']; ?>"><?php echo $t['name']; ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if (count($archiveList) > 0): ?>
      <div class="left-div left-sites">
        <div class="left-sites-title">归档</div>
        <?php foreach ($archiveList as $a): ?>
        <a class="site-btn" href="archive.php/<?php echo $a['year']; ?>/<?php echo $a['month']; ?>">
          <?php echo $a['label']; ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="left-div left-sites">
        <div class="left-sites-title">订阅</div>
        <a class="site-btn" href="feed.php" target="_blank">RSS 订阅</a>
      </div>
    </div>

    <div class="zyyo-right">
      <header>
        <div class="welcome" style="font-size:36px;margin:10px 0 6px;">
          <span class="gradientText"><?php echo $siteTitle; ?></span>
        </div>
        <div class="description" style="font-size:16px;"><?php echo $siteDesc; ?></div>
      </header>

      <content>
        <div class="blog-list">
          <?php if (count($posts) > 0): ?>
            <?php foreach ($posts as $post):
              $cats = $db->fetchAll($db->select()->from('table.metas')
                ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
                ->where('table.relationships.cid = ?', $post['cid'])
                ->where('table.metas.type = ?', 'category'));
              $tags = $db->fetchAll($db->select()->from('table.metas')
                ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
                ->where('table.relationships.cid = ?', $post['cid'])
                ->where('table.metas.type = ?', 'tag'));
              $date = date('Y-m-d', $post['created']);
              $excerpt = mb_substr(strip_tags($post['text']), 0, 200);
            ?>
            <article class="blog-post" onclick="if(event.target.tagName!='A')location.href='post.php?cid=<?php echo $post['cid']; ?>'">
              <h2 class="blog-post-title"><a href="post.php?cid=<?php echo $post['cid']; ?>"><?php echo $post['title']; ?></a></h2>
              <div class="blog-post-meta">
                <span class="blog-post-date"><?php echo $date; ?></span>
                <?php if (count($cats) > 0): ?>
                <span class="blog-post-cats">
                  <?php foreach ($cats as $i => $c): ?>
                  <a class="blog-cat" href="category.php/<?php echo $c['slug']; ?>"><?php echo $c['name']; ?></a><?php if ($i < count($cats) - 1) echo ' '; ?>
                  <?php endforeach; ?>
                </span>
                <?php endif; ?>
                <?php if (count($tags) > 0): ?>
                <span class="blog-post-tags">
                  <?php foreach ($tags as $t): ?>
                  <a class="blog-tag" href="tag.php/<?php echo $t['slug']; ?>">#<?php echo $t['name']; ?></a>
                  <?php endforeach; ?>
                </span>
                <?php endif; ?>
              </div>
              <div class="blog-post-excerpt">
                <?php echo $excerpt; ?>
              </div>
              <a class="blog-read-more" href="post.php?cid=<?php echo $post['cid']; ?>">阅读全文 →</a>
            </article>
            <?php endforeach; ?>

            <?php if ($totalPages > 1): ?>
            <div class="blog-pagination">
              <?php if ($page > 1): ?>
              <a href="?page=<?php echo $page - 1; ?>" class="blog-page-prev">‹ 上一页</a>
              <?php endif; ?>
              <span class="blog-page-info"><?php echo $page; ?> / <?php echo $totalPages; ?></span>
              <?php if ($page < $totalPages): ?>
              <a href="?page=<?php echo $page + 1; ?>" class="blog-page-next">下一页 ›</a>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          <?php else: ?>
          <div class="blog-empty">暂无文章</div>
          <?php endif; ?>
        </div>
      </content>
    </div>
  </div>

  <footer><?php echo $siteTitle; ?> &copy; <?php echo date('Y'); ?></footer>
</body>
</html>
