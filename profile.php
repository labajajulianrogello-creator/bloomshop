<?php
// FILE LOCATION: bloomshop/profile.php   (view profile + change/remove profile picture; customers and admin)
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'upload') {
            // Same validation as product images: real MIME type, extension, size, random file name
            $new = save_product_image($_FILES['avatar'] ?? []);
            if ($new === null) {
                flash('error', 'Choose an image first.');
            } else {
                try {
                    db()->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$new, $me['id']]);
                } catch (PDOException $ex) {
                    delete_product_image($new);          // don't leave an orphan file behind
                    throw $ex;
                }
                delete_product_image($me['avatar']);     // remove the previous picture file
                flash('success', 'Profile picture updated.');
            }
        } elseif ($action === 'remove' && $me['avatar']) {
            db()->prepare('UPDATE users SET avatar = NULL WHERE id = ?')->execute([$me['id']]);
            delete_product_image($me['avatar']);
            flash('success', 'Profile picture removed.');
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        // 42S22 = the "avatar" column doesn't exist yet
        flash('error', $ex->getCode() === '42S22'
            ? 'The database needs one update first: run  ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NULL;  in phpMyAdmin.'
            : 'Database error. Please try again.');
        if ($ex->getCode() !== '42S22') error_log($ex->getMessage());
    }
    redirect('/profile.php');
}

$pageTitle = 'My profile';
require __DIR__ . '/includes/header.php';
?>
<section class="profile-card">
  <?= avatar_html($me, 'user-avatar lg') ?>
  <h1><?= e($me['name']) ?></h1>
  <p class="muted"><?= e($me['email']) ?> &middot; <span class="badge badge-on"><?= e(ucfirst($me['role'])) ?></span></p>

  <form method="post" enctype="multipart/form-data" class="profile-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <label>Change profile picture <span class="muted small">(JPG, PNG, WEBP or GIF, max 2 MB)</span>
      <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required>
    </label>
    <button class="btn" type="submit">Upload picture</button>
  </form>

  <?php if ($me['avatar']): ?>
  <form method="post" class="profile-form" onsubmit="return confirm('Remove your profile picture?');">
    <?= csrf_field() ?><input type="hidden" name="action" value="remove">
    <button class="btn btn-outline" type="submit">Remove picture</button>
  </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
