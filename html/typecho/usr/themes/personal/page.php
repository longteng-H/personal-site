<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php $this->need('header.php'); ?>

<article class="post-full">
  <header class="post-full__header">
    <h1 class="post-full__title"><?php $this->title(); ?></h1>
    <div class="post-full__meta">
      <span><?php $this->date('Y-m-d'); ?></span>
    </div>
  </header>

  <div class="post-full__content">
    <?php $this->content(); ?>
  </div>
</article>

<?php $this->need('comments.php'); ?>
<?php $this->need('footer.php'); ?>
