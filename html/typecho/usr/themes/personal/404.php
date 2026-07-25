<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php $this->need('header.php'); ?>

<div class="error-page">
  <h1>404</h1>
  <p>页面不存在或已被移除</p>
  <a href="<?php $this->options->siteUrl(); ?>" class="btn btn--primary" style="
    display:inline-flex;align-items:center;gap:8px;padding:12px 28px;
    background:var(--accent);color:#fff;border-radius:8px;font-weight:600;
  ">
    <span class="iconify" data-icon="ri:arrow-left-line"></span> 返回首页
  </a>
</div>

<?php $this->need('footer.php'); ?>
