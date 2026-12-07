<?php
// FILE LOCATION: bloomshop/includes/footer.php
// Shows the floating Messenger button on public pages. Hidden in /admin/ and inside an open chat
// (where it would sit on top of the Send button). A page can also set $hideMessengerFab = true.
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$showFab = empty($hideMessengerFab) && !str_contains($script, '/admin/');
?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <span>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?> &middot; Handmade with love</span>
    <a class="icon-link" href="<?= e(MESSENGER_URL) ?>" target="_blank" rel="noopener"><?= messenger_icon() ?><span>Message us on Messenger</span></a>
  </div>
</footer>

<?php if ($showFab): ?>
<a class="fab-messenger" href="<?= e(MESSENGER_URL) ?>" target="_blank" rel="noopener" title="Message us on Messenger">
  <?= messenger_icon() ?><span class="sr-only">Message us on Messenger</span>
</a>
<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/main.js" defer></script>
<?php foreach (($pageScripts ?? []) as $src): ?>
<script src="<?= BASE_URL . e($src) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
