<?php
// FILE LOCATION: bloomshop/register.php
require_once __DIR__ . '/includes/auth.php';
if (is_logged_in()) redirect('/index.php');

$errors = [];
$name = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    // ---- server-side validation ----
    if ($name === '' || mb_strlen($name) > 100)            $errors[] = 'Please enter your name (max 100 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8)                              $errors[] = 'Password must be at least 8 characters.';
    if (strlen($password) > 72)                             $errors[] = 'Password must be at most 72 characters (bcrypt limit).';
    if ($password !== $confirm)                             $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $st = db()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) {
            $errors[] = 'That email is already registered. Try logging in.';
        } else {
            try {
                // Role is ALWAYS 'customer' here. Never read role from user input.
                $ins = db()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, \'customer\')');
                $ins->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                login_user((int)db()->lastInsertId());
                flash('success', 'Welcome to ' . SITE_NAME . ', ' . $name . '!');
                redirect('/index.php');
            } catch (PDOException $ex) {
                // 23000 = duplicate key (race condition between the SELECT and INSERT)
                $errors[] = $ex->getCode() === '23000' ? 'That email is already registered.' : 'Could not create account. Try again.';
                if ($ex->getCode() !== '23000') error_log($ex->getMessage());
            }
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-card">
  <h1>Create your account</h1>
  <p class="muted">You need an account to chat with the seller.</p>
  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <label>Name
      <input type="text" name="name" value="<?= e($name) ?>" maxlength="100" required autocomplete="name">
    </label>
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" required autocomplete="email">
    </label>
    <label>Password (min. 8 characters)
      <input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">
    </label>
    <label>Confirm password
      <input type="password" name="password_confirm" minlength="8" maxlength="72" required autocomplete="new-password">
    </label>
    <button class="btn btn-block" type="submit">Sign up</button>
  </form>
  <p class="muted center">Already have an account? <a href="<?= BASE_URL ?>/login.php">Log in</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
