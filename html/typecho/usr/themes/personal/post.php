<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php $this->need('header.php'); ?>

<article class="post-full">
  <header class="post-full__header">
    <h1 class="post-full__title"><?php $this->title(); ?></h1>
    <div class="post-full__meta">
      <span><?php $this->date('Y-m-d'); ?></span>
      <span><?php $this->category(' · '); ?></span>
      <a href="<?php $this->permalink(); ?>#comments"><?php $this->commentsNum('暂无评论', '1 条评论', '%d 条评论'); ?></a>
      <span><?php $this->author(); ?></span>
    </div>
  </header>

  <div class="post-full__content">
    <?php $this->content(); ?>
  </div>

  <div class="post-full__tags">
    <?php $this->tags('<span class="post-card__tag">', '</span><span class="post-card__tag">', '</span>'); ?>
  </div>

  <nav class="post-full__nav">
    <div>
      <?php $this->thePrev('<span class="nav-label">&larr; 上一篇</span><span class="nav-title">%s</span>', ''); ?>
    </div>
    <div class="nav-next">
      <?php $this->theNext('<span class="nav-label">下一篇 &rarr;</span><span class="nav-title">%s</span>', ''); ?>
    </div>
  </nav>
</article>

<?php $this->need('comments.php'); ?>
<?php $this->need('footer.php'); ?>
