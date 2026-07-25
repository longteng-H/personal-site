<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
  </div>
</div>

<footer class="footer">
  <div class="container footer__inner">
    <p>&copy; <?php echo date('Y'); ?> <a href="<?php $this->options->siteUrl(); ?>"><?php $this->options->title(); ?></a></p>
    <p>Powered by <a href="https://typecho.org" target="_blank">Typecho</a></p>
  </div>
</footer>

<?php $this->footer(); ?>
</body>
</html>
