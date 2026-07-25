<?php
/**
 * 个人主题 - 博客列表
 *
 * @package Personal Theme
 * @author Jian Yang
 * @version 1.0
 * @link http://example.com
 */

if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$this->need('header.php');
?>

<div class="blog-layout">
  <main role="main">
    <?php if ($this->have()): ?>
      <?php while ($this->next()): ?>
        <article class="post-card">
          <div class="post-card__body">
            <div class="post-card__meta">
              <time datetime="<?php $this->date('c'); ?>"><?php $this->date('Y-m-d'); ?></time>
              <span class="post-card__category"><?php $this->category(','); ?></span>
            </div>
            <h2 class="post-card__title"><a href="<?php $this->permalink(); ?>"><?php $this->title(); ?></a></h2>
            <div class="post-card__excerpt">
              <?php $this->excerpt(120); ?>
            </div>
            <div class="post-card__footer">
              <div class="post-card__tags">
                <?php $this->tags(' ', true, ''); ?>
              </div>
              <a href="<?php $this->permalink(); ?>#comments" style="font-size:0.85rem;color:var(--text-muted);margin-left:auto;">
                <span class="iconify" data-icon="ri:chat-3-line" style="vertical-align:-2px"></span>
                <?php $this->commentsNum('0', '1', '%d'); ?>
              </a>
            </div>
          </div>
        </article>
      <?php endwhile; ?>
    <?php else: ?>
      <article class="post-card">
        <div class="post-card__body">
          <p style="text-align:center;color:var(--text-muted);padding:40px 0;">还没有内容</p>
        </div>
      </article>
    <?php endif; ?>

    <?php $this->pageNav(
      '<span class="iconify" data-icon="ri:arrow-left-s-line"></span>',
      '<span class="iconify" data-icon="ri:arrow-right-s-line"></span>',
      1,
      '...',
      ['wrapClass' => 'page-nav', 'itemTag' => '', 'textTag' => 'span', 'currentClass' => 'current', 'prevClass' => 'prev', 'nextClass' => 'next']
    ); ?>
  </main>

  <aside>
    <?php $this->need('sidebar.php'); ?>
  </aside>
</div>

<?php $this->need('footer.php'); ?>
