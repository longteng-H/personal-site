<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php $this->need('header.php'); ?>

<div class="blog-layout">
  <main>
    <h1 class="archive-title"><?php $this->archiveTitle([
      'category' => _t('分类：%s'),
      'search'   => _t('搜索：%s'),
      'tag'      => _t('标签：%s'),
      'author'   => _t('作者：%s'),
      'date'     => _t('归档：%s'),
    ], '', ''); ?></h1>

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
          </div>
        </article>
      <?php endwhile; ?>
    <?php else: ?>
      <article class="post-card">
        <div class="post-card__body">
          <p style="text-align:center;color:var(--text-muted);padding:40px 0;">没有找到内容</p>
        </div>
      </article>
    <?php endif; ?>

    <?php $this->pageNav(
      '<span class="iconify" data-icon="ri:arrow-left-s-line"></span>',
      '<span class="iconify" data-icon="ri:arrow-right-s-line"></span>',
      1,
      '...',
      ['wrapClass' => 'page-nav', 'itemTag' => '', 'textTag' => 'span', 'currentClass' => 'current']
    ); ?>
  </main>

  <aside>
    <?php $this->need('sidebar.php'); ?>
  </aside>
</div>

<?php $this->need('footer.php'); ?>
