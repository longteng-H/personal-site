<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="<?php $this->options->charset(); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php $this->archiveTitle([
    'category' => _t('分类 %s 下的文章'),
    'search'   => _t('包含关键字 %s 的文章'),
    'tag'      => _t('标签 %s 下的文章'),
    'author'   => _t('%s 发布的文章')
  ], '', ' - '); ?><?php $this->options->title(); ?></title>
  <link rel="stylesheet" href="<?php $this->options->themeUrl('style.css'); ?>">
  <!-- favicon 在站点根的 data/config/ 下；原来拼的是 typecho/static/img/favicon.ico，该文件不存在 -->
  <link rel="icon" href="/data/config/favicon.ico">
  <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
  <?php $this->header(); ?>
</head>
<body>

<nav class="nav">
  <div class="nav__inner container">
    <a href="<?php $this->options->siteUrl(); ?>" class="logo">
      <?php $this->options->logoText() ? $this->options->logoText() : 'JY'; ?>
    </a>
    <div class="nav__links">
      <a href="<?php $this->options->siteUrl(); ?>"<?php if ($this->is('index')): ?> class="current"<?php endif; ?>>首页</a>
      <a href="<?php $this->options->siteUrl(); ?>blog/"<?php if ($this->is('archive') || $this->is('post') || $this->is('page')): ?> class="current"<?php endif; ?>>博客</a>
      <?php \Widget\Contents\Page\Rows::alloc()->to($pages); ?>
      <?php while ($pages->next()): ?>
        <a href="<?php $pages->permalink(); ?>"<?php if ($this->is('page', $pages->slug)): ?> class="current"<?php endif; ?>><?php $pages->title(); ?></a>
      <?php endwhile; ?>
    </div>
  </div>
</nav>

<div class="main-wrap">
  <div class="container">
