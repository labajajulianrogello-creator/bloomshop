<?php
// FILE LOCATION: bloomshop/login.php
require_once __DIR__ . '/includes/auth.php';

$next = safe_next($_GET['next'] ?? $_POST['next'] ?? null, '');
if (is_logged_in()) redirect($next ?: (is_admin() ? '/admin/index.php' : '/index.php'));

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($wait = login_locked()) {
        $error = 'Too many failed attempts. Try again in ' . ceil($wait / 60) . ' minute(s).';
    } elseif ($u = check_credentials($email, $password)) {
        login_ok();
        login_user((int)$u['id']);
        // Admins land in the admin area unless they were heading somewhere specific
        redirect($next ?: ($u['role'] === 'admin' ? '/admin/index.php' : '/index.php'));
    } else {
        login_failed();
        $error = 'Incorrect email or password.';   // same message for both cases
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-card">
  <h1>Welcome back</h1>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
    </label>
    <label>Password
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button class="btn btn-block" type="submit">Log in</button>
  </form>
  <p class="muted center">New here? <a href="<?= BASE_URL ?>/register.php">Create an account</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
