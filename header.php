<?php
// FILE LOCATION: bloomshop/includes/header.php
// Usage: $pageTitle = 'Login'; require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/functions.php';
$user = current_user();

// Customers: count admin replies they haven't read yet (badge on "My chats")
$myUnread = 0;
if ($user && $user['role'] !== 'admin') {
    $st = db()->prepare(
        'SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id = m.conversation_id
          WHERE c.user_id = ? AND m.sender_id <> ? AND m.is_read = 0'
    );
    $st->execute([$user['id'], $user['id']]);
    $myUnread = (int)$st->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#e58ea5">
  <title><?= e(($pageTitle ?? 'Home') . ' | ' . SITE_NAME) ?></title>
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E🌸%3C/text%3E%3C/svg%3E">
  <script>
    /* apply the saved (or OS) theme before the page paints, so there is no light flash */
    try{var t=localStorage.getItem('bloomshop-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<header class="site-header">
  <div class="container nav">
    <a class="brand" href="<?= BASE_URL ?>/index.php">🌸 <?= e(SITE_NAME) ?></a>

    <!-- Main links -->
    <nav class="nav-links" id="navLinks">
      <a href="<?= BASE_URL ?>/index.php">Home</a>
      <a href="<?= BASE_URL ?>/products.php">Shop</a>
      <?php if ($user && $user['role'] === 'admin'): ?>
        <a href="<?= BASE_URL ?>/admin/index.php">Admin</a>
      <?php elseif ($user): ?>
        <a href="<?= BASE_URL ?>/chat.php">My chats<?php if ($myUnread > 0): ?> <span class="unread-badge"><?= $myUnread ?></span><?php endif; ?></a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/login.php">Login</a>
        <a class="btn btn-small" href="<?= BASE_URL ?>/register.php">Sign up</a>
      <?php endif; ?>
    </nav>

    <!-- Right side: profile picture + dropdown (logged-in users), mobile menu button -->
    <div class="nav-right">
      <?php if ($user): ?>
      <div class="profile-menu">
        <button class="avatar-btn" id="profileBtn" type="button" aria-haspopup="menu" aria-expanded="false"
                aria-controls="profileDropdown" aria-label="Account menu" title="<?= e($user['name']) ?>">
          <?= avatar_html($user) ?>
        </button>
        <div class="dropdown" id="profileDropdown" role="menu" hidden>
          <a class="dropdown-item" role="menuitem" href="<?= BASE_URL ?>/profile.php"><?= ui_icon('user') ?> Profile</a>
          <!-- Dark / light mode (saved in this browser) -->
          <button class="dropdown-item" role="menuitemcheckbox" aria-checked="false" id="themeToggle" type="button"><?= ui_icon('moon') ?> Dark mode <span class="switch" aria-hidden="true"></span></button>
          <a class="dropdown-item" role="menuitem" href="<?= e(MESSENGER_URL) ?>" target="_blank" rel="noopener"><?= messenger_icon() ?> Messenger</a>
          <div class="dropdown-sep" role="separator"></div>
          <!-- Log out is a POST with a CSRF token, so another site can't log you out with a hidden link -->
          <form method="post" action="<?= BASE_URL ?>/logout.php">
            <?= csrf_field() ?>
            <button class="dropdown-item" role="menuitem" type="submit"><?= ui_icon('logout') ?> Log out</button>
          </form>
        </div>
      </div>
      <?php endif; ?>
      <button class="nav-toggle" id="navToggle" type="button" aria-label="Toggle menu" aria-expanded="false" aria-controls="navLinks">☰</button>
    </div>
  </div>
</header>
<main class="container">
<?php foreach (get_flashes() as [$type, $msg]): ?>
  <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
<?php endforeach; ?>
