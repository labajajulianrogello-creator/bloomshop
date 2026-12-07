<?php
// FILE LOCATION: bloomshop/includes/admin_nav.php
// Sub-menu shown at the top of admin pages. Set $adminActive before including.
require_once __DIR__ . '/chat_helpers.php';
$adminActive = $adminActive ?? '';
$navUnread = admin_unread_total();
?>
<nav class="admin-nav">
  <a href="<?= BASE_URL ?>/admin/index.php" class="<?= $adminActive === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
  <a href="<?= BASE_URL ?>/admin/inbox.php" class="<?= $adminActive === 'inbox' ? 'active' : '' ?>">Inbox
    <span class="unread-badge" id="navInboxBadge" <?= $navUnread > 0 ? '' : 'hidden' ?>><?= $navUnread ?></span></a>
  <a href="<?= BASE_URL ?>/admin/products.php" class="<?= $adminActive === 'products' ? 'active' : '' ?>">Products</a>
  <a href="<?= BASE_URL ?>/admin/categories.php" class="<?= $adminActive === 'categories' ? 'active' : '' ?>">Categories</a>
  <a href="<?= BASE_URL ?>/admin/change_password.php" class="<?= $adminActive === 'password' ? 'active' : '' ?>">Password</a>
</nav>
