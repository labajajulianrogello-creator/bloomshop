<?php
// FILE LOCATION: bloomshop/admin/change_password.php   (change the seed admin password here after first login!)
require_once __DIR__ . '/../includes/chat_helpers.php';
require_admin();
$me = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $current = $_POST['current'] ?? '';
    $new     = $_POST['new'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$me['id']]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($current, $hash)) $errors[] = 'Current password is incorrect.';
    if (strlen($new) < 8)                  $errors[] = 'New password must be at least 8 characters.';
    if (strlen($new) > 72)                 $errors[] = 'New password must be at most 72 characters (bcrypt limit).';
    if ($new !== $confirm)                 $errors[] = 'New passwords do not match.';
    if ($new === $current)                 $errors[] = 'New password must be different from the current one.';

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        login_user((int)$me['id']);          // new session ID after a credential change
        flash('success', 'Password updated.');
        redirect('/admin/change_password.php');
    }
}

$pageTitle = 'Change password';
$adminActive = 'password';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<h1>Change password</h1>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="form-card">
  <?= csrf_field() ?>
  <label>Current password
    <input type="password" name="current" required autocomplete="current-password">
  </label>
  <label>New password (min. 8 characters)
    <input type="password" name="new" minlength="8" maxlength="72" required autocomplete="new-password">
  </label>
  <label>Confirm new password
    <input type="password" name="confirm" minlength="8" maxlength="72" required autocomplete="new-password">
  </label>
  <button class="btn" type="submit">Update password</button>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
