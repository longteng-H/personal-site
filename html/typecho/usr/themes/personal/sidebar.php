<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>

<div class="sidebar">
  <div class="sidebar-box">
    <h3>搜索</h3>
    <form class="search-form" method="post" action="<?php $this->options->siteUrl(); ?>" role="search">
      <input type="text" name="s" placeholder="搜索文章...">
      <button type="submit">搜索</button>
    </form>
  </div>

  <?php if ($this->options->sidebarBlock && in_array('ShowRecentPosts', $this->options->sidebarBlock)): ?>
    <div class="sidebar-box">
      <h3>最新文章</h3>
      <ul>
        <?php \Widget\Contents\Post\Recent::alloc()->to($recentPosts); ?>
        <?php while ($recentPosts->next()): ?>
          <li><a href="<?php $recentPosts->permalink(); ?>"><?php $recentPosts->title(); ?></a></li>
        <?php endwhile; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($this->options->sidebarBlock && in_array('ShowCategory', $this->options->sidebarBlock)): ?>
    <div class="sidebar-box">
      <h3>分类</h3>
      <ul>
        <?php \Widget\Metas\Category\Rows::alloc()->to($categories); ?>
        <?php while ($categories->next()): ?>
          <li><a href="<?php $categories->permalink(); ?>"><?php $categories->name(); ?> (<?php $categories->count(); ?>)</a></li>
        <?php endwhile; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($this->options->sidebarBlock && in_array('ShowArchive', $this->options->sidebarBlock)): ?>
    <div class="sidebar-box">
      <h3>归档</h3>
      <ul>
        <?php \Widget\Contents\Post\Date\Year::alloc()->to($archives); ?>
        <?php while ($archives->next()): ?>
          <li><a href="<?php $archives->permalink(); ?>"><?php $archives->year(); ?> (<?php $archives->count(); ?>)</a></li>
        <?php endwhile; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($this->options->sidebarBlock && in_array('ShowRecentComments', $this->options->sidebarBlock)): ?>
    <div class="sidebar-box">
      <h3>最近回复</h3>
      <ul>
        <?php \Widget\Comments\Recent::alloc()->to($recentComments); ?>
        <?php while ($recentComments->next()): ?>
          <li><a href="<?php $recentComments->permalink(); ?>"><?php $recentComments->author(); ?>: <?php $recentComments->excerpt(20); ?></a></li>
        <?php endwhile; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>
