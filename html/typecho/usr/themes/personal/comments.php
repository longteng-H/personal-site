<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>

<div class="comments" id="comments">
  <?php $this->comments()->to($comments); ?>
  <?php if ($comments->have()): ?>
    <h3><?php $this->commentsNum(_t('暂无评论'), _t('1 条评论'), _t('%d 条评论')); ?></h3>
    <ol class="comment-list">
      <?php while ($comments->next()): ?>
        <li id="comment-<?php $comments->theId(); ?>">
          <div class="comment-author"><?php $comments->author(); ?></div>
          <div class="comment-meta">
            <time datetime="<?php $comments->date('c'); ?>"><?php $comments->date('Y-m-d H:i'); ?></time>
          </div>
          <div class="comment-content"><?php $comments->content(); ?></div>
        </li>
      <?php endwhile; ?>
    </ol>
  <?php endif; ?>

  <?php if ($this->allow('comment')): ?>
    <div id="<?php $this->respondId(); ?>" class="comment-form">
      <h3>发表评论</h3>
      <form method="post" action="<?php $this->commentUrl(); ?>" role="form">
        <?php if ($this->user->hasLogin()): ?>
          <p>登录：<a href="<?php $this->options->profileUrl(); ?>"><?php $this->user->screenName(); ?></a> | <a href="<?php $this->options->logoutUrl(); ?>">退出</a></p>
        <?php else: ?>
          <p>
            <input type="text" name="author" placeholder="昵称" value="<?php $this->remember('author'); ?>">
            <input type="email" name="mail" placeholder="邮箱" value="<?php $this->remember('mail'); ?>">
          </p>
        <?php endif; ?>
        <textarea name="text" placeholder="写下你的想法..."><?php $this->remember('text'); ?></textarea>
        <button type="submit" class="submit">发表评论</button>
      </form>
    </div>
  <?php endif; ?>
</div>
