<?php
session_start();
require_once dirname(__DIR__) . '/typecho/config.inc.php';

use Typecho\Db;
use Typecho\Validate;

function generateCsrfToken() {
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

$db = Db::get();
$cid = isset($_GET['cid']) ? intval($_GET['cid']) : 0;
$msg = '';
$msgType = '';

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'comment') {

    // CSRF 验证
    if (empty($_POST['_csrf_token']) || $_POST['_csrf_token'] !== ($_SESSION['_csrf_token'] ?? '')) {
        $msg = '安全验证失败，请重新提交。';
        $msgType = 'error';
    } else {
        $cid_post = intval($_POST['cid']);
        $author = trim($_POST['author'] ?? '');
        $mail = trim($_POST['mail'] ?? '');
        $url = trim($_POST['url'] ?? '');
        $text = trim($_POST['text'] ?? '');

        // Add http:// if missing
        if ($url !== '' && !preg_match('/^https?:\/\//i', $url)) {
            $url = 'https://' . $url;
        }

        $validator = new Validate();
        $validator->addRule('author', 'required', '请填写姓名');
        $validator->addRule('mail', 'required', '请填写邮箱');
        $validator->addRule('mail', 'email', '邮箱格式不正确');
        $validator->addRule('text', 'required', '请填写评论内容');

        $err = $validator->run(['author' => $author, 'mail' => $mail, 'text' => $text]);

        if ($err) {
            $msg = implode('<br>', $err);
            $msgType = 'error';
        } else {
            $comment = [
                'cid' => $cid_post,
                'created' => time(),
                'author' => $author,
                'mail' => $mail,
                'url' => $url,
                'text' => $text,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'type' => 'comment',
                'status' => 'pending',
                'parent' => 0,
                'authorId' => 0,
                'ownerId' => 0,
            ];

            try {
                $db->query($db->insert('table.comments')->rows($comment));

                // Generate new token after successful submission
                $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

                header('Location: post.php?cid=' . $cid_post . '&comment=success#comments');
                exit;
            } catch (\Exception $e) {
                $msg = '评论发表失败，请重试。';
                $msgType = 'error';
            }
        }
    }
}

$post = $db->fetchRow($db->select()->from('table.contents')
    ->where('cid = ?', $cid)
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish'));

if (!$post) {
    include '404.php';
    exit;
}

$commentSuccess = isset($_GET['comment']) && $_GET['comment'] === 'success';

$cats = $db->fetchAll($db->select()->from('table.metas')
    ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
    ->where('table.relationships.cid = ?', $cid)
    ->where('table.metas.type = ?', 'category'));

$tags = $db->fetchAll($db->select()->from('table.metas')
    ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
    ->where('table.relationships.cid = ?', $cid)
    ->where('table.metas.type = ?', 'tag'));

// Use Typecho's built-in Markdown parser if available
$content = $post['text'];
if (class_exists('\Utils\Markdown')) {
    $content = \Utils\Markdown::convert($content);
}

// Prev / Next posts
$prev = $db->fetchRow($db->select('cid', 'title')->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->where('created > ?', $post['created'])
    ->order('created', Db::SORT_ASC)
    ->limit(1));

$next = $db->fetchRow($db->select('cid', 'title')->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->where('created < ?', $post['created'])
    ->order('created', Db::SORT_DESC)
    ->limit(1));

// Comments
$comments = $db->fetchAll($db->select()->from('table.comments')
    ->where('cid = ?', $cid)
    ->where('status = ?', 'approved')
    ->where('type = ?', 'comment')
    ->order('created', Db::SORT_ASC));

// Parse options
$options = [];
$rows = $db->fetchAll($db->select()->from('table.options')->where('user = 0'));
foreach ($rows as $row) {
    $options[$row['name']] = $row['value'];
}
$siteTitle = $options['title'] ?? 'Blog';
$date = date('Y-m-d', $post['created']);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="../data/config/favicon.ico">
  <title><?php echo $post['title']; ?> - <?php echo $siteTitle; ?></title>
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
      <header>
        <div class="welcome" style="font-size:36px;margin:10px 0 6px;">
          <span class="gradientText"><?php echo $siteTitle; ?></span>
        </div>
      </header>

      <content>
        <article class="blog-post-full">
          <h1 class="blog-post-full-title"><?php echo $post['title']; ?></h1>
          <div class="blog-post-meta">
            <span class="blog-post-date"><?php echo $date; ?></span>
            <?php if (count($cats) > 0): ?>
            <span class="blog-post-cats">
              <?php foreach ($cats as $i => $c): ?>
              <a class="blog-cat" href="category.php/<?php echo $c['slug']; ?>"><?php echo $c['name']; ?></a><?php if ($i < count($cats) - 1) echo ' '; ?>
              <?php endforeach; ?>
            </span>
            <?php endif; ?>
          </div>
          <?php if (count($tags) > 0): ?>
          <div class="blog-post-meta">
            <?php foreach ($tags as $t): ?>
            <a class="blog-tag" href="tag.php/<?php echo $t['slug']; ?>">#<?php echo $t['name']; ?></a>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <div class="blog-post-content">
            <?php echo $content; ?>
          </div>
        </article>

        <?php if ($prev || $next): ?>
        <div class="blog-post-nav">
          <?php if ($prev): ?>
          <a href="post.php?cid=<?php echo $prev['cid']; ?>" class="nav-prev">
            <span class="nav-label">← 上一篇</span>
            <span class="nav-title"><?php echo $prev['title']; ?></span>
          </a>
          <?php endif; ?>
          <?php if ($next): ?>
          <a href="post.php?cid=<?php echo $next['cid']; ?>" class="nav-next">
            <span class="nav-label">下一篇 →</span>
            <span class="nav-title"><?php echo $next['title']; ?></span>
          </a>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="blog-comments-section" id="comments">
          <div class="blog-comments-title">评论（<?php echo count($comments); ?>）</div>

          <?php if ($commentSuccess): ?>
          <div class="blog-comment-msg success">评论已提交，审核通过后显示。</div>
          <?php endif; ?>
          <?php if ($msg): ?>
          <div class="blog-comment-msg <?php echo $msgType; ?>"><?php echo $msg; ?></div>
          <?php endif; ?>

          <?php if (count($comments) > 0): ?>
            <?php foreach ($comments as $cmt):
              $cmtDate = date('Y-m-d H:i', $cmt['created']);
              $cmtContent = nl2br(htmlspecialchars($cmt['text'], ENT_QUOTES, 'UTF-8'));
              $cmtAuthor = htmlspecialchars($cmt['author'], ENT_QUOTES, 'UTF-8');
              $cmtUrl = htmlspecialchars($cmt['url'], ENT_QUOTES, 'UTF-8');
            ?>
            <div class="blog-comment">
              <div class="blog-comment-meta">
                <?php if ($cmtUrl): ?>
                <a class="blog-comment-author" href="<?php echo $cmtUrl; ?>" rel="nofollow" target="_blank"><?php echo $cmtAuthor; ?></a>
                <?php else: ?>
                <span class="blog-comment-author"><?php echo $cmtAuthor; ?></span>
                <?php endif; ?>
                <span class="blog-comment-time"><?php echo $cmtDate; ?></span>
              </div>
              <div class="blog-comment-content"><?php echo $cmtContent; ?></div>
            </div>
            <?php endforeach; ?>
          <?php else: ?>
          <div class="blog-comment-nocomments">暂无评论</div>
          <?php endif; ?>

          <div class="blog-comment-form">
          <div class="blog-comment-form-title">发表评论</div>
          <form method="post" action="post.php?cid=<?php echo $cid; ?>#comments">
            <input type="hidden" name="action" value="comment">
            <input type="hidden" name="cid" value="<?php echo $cid; ?>">
            <input type="hidden" name="_csrf_token" value="<?php echo generateCsrfToken(); ?>">
            <div class="blog-comment-form-row">
              <input class="blog-comment-input" type="text" name="author" placeholder="姓名 *" required>
              <input class="blog-comment-input" type="email" name="mail" placeholder="邮箱 *" required>
              <input class="blog-comment-input" type="url" name="url" placeholder="网站">
            </div>
            <textarea class="blog-comment-textarea" name="text" placeholder="写下你的评论..." required></textarea>
            <button class="blog-comment-submit" type="submit">提交评论</button>
          </form>
          </div>
        </div>

        <div class="blog-nav-back">
          <a href="./">← 返回博客</a>
        </div>
      </content>
    </div>
  </div>

  <footer><?php echo $siteTitle; ?> &copy; <?php echo date('Y'); ?></footer>
</body>
</html>
