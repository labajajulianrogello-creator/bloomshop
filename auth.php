<?php
// FILE LOCATION: bloomshop/includes/auth.php
// Include this at the top of EVERY page. Starts the session and provides helpers.
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

/* ---------- security headers (sent on every page and API call) ---------- */
header('X-Content-Type-Options: nosniff');                         // browser must trust declared file types
header('X-Frame-Options: SAMEORIGIN');                             // stops other sites framing us (clickjacking)
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SERVER['HTTPS'])) header('Strict-Transport-Security: max-age=31536000');   // only meaningful on HTTPS

ini_set('session.use_strict_mode', '1');   // refuse session IDs the server didn't create
ini_set('session.use_only_cookies', '1');  // never accept a session ID from the URL

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,      // JS can't read the session cookie
        'samesite' => 'Lax',     // basic CSRF protection layer
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/* ---------- output / navigation helpers ---------- */
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function redirect(string $path): never {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// Only allow redirects to local paths (prevents open-redirect attacks via ?next=)
function safe_next(?string $next, string $fallback = '/index.php'): string {
    if ($next && $next[0] === '/' && !str_starts_with($next, '//') && !str_contains($next, '\\')
        && !preg_match('/[\r\n]/', $next)) {
        // REQUEST_URI already contains BASE_URL; redirect() adds it again, so strip it here
        if (str_starts_with($next, BASE_URL . '/')) $next = substr($next, strlen(BASE_URL));
        return $next;
    }
    return $fallback;
}

/* ---------- flash messages ---------- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function get_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
// For forms and AJAX (AJAX may send it in the X-CSRF-Token header)
function verify_csrf(): bool {
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && hash_equals($_SESSION['csrf'] ?? '', $sent);
}
function require_csrf(): void {
    if (!verify_csrf()) { http_response_code(419); exit('Invalid or expired form token. Go back, refresh and try again.'); }
}

/* ---------- current user / roles ---------- */
function current_user(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            // Re-read from DB each request so role changes / deleted users take effect immediately
            try {
                $st = db()->prepare('SELECT id, name, email, role, avatar FROM users WHERE id = ?');
                $st->execute([$_SESSION['user_id']]);
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '42S22') throw $ex;   // 42S22 = unknown column: the avatar SQL hasn't been run yet
                $st = db()->prepare('SELECT id, name, email, role, NULL AS avatar FROM users WHERE id = ?');
                $st->execute([$_SESSION['user_id']]);
            }
            $user = $st->fetch() ?: null;
            if (!$user) { unset($_SESSION['user_id']); }
        }
    }
    return $user;
}
function is_logged_in(): bool { return current_user() !== null; }
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }

function require_login(): void {
    if (!is_logged_in()) {
        flash('error', 'Please log in to continue.');
        redirect('/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/index.php'));
    }
}
function require_admin(): void {
    if (!is_logged_in()) redirect('/admin/login.php');
    if (!is_admin()) { http_response_code(403); exit('403 Forbidden: admins only.'); }
}

/* ---------- login / logout ---------- */
function login_user(int $userId): void {
    session_regenerate_id(true);          // prevents session fixation
    $_SESSION['user_id'] = $userId;
    unset($_SESSION['csrf']);             // fresh CSRF token for the new session
}
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ---------- simple login throttling (session-based, good enough for a student project) ---------- */
function login_locked(): int {   // returns seconds remaining, 0 if not locked
    $t = $_SESSION['login_lock_until'] ?? 0;
    return max(0, $t - time());
}
function login_failed(): void {
    $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
    if ($_SESSION['login_fails'] >= LOGIN_MAX_ATTEMPTS) {
        $_SESSION['login_lock_until'] = time() + LOGIN_LOCK_SECONDS;
        $_SESSION['login_fails'] = 0;
    }
}
function login_ok(): void { unset($_SESSION['login_fails'], $_SESSION['login_lock_until']); }

/* Shared credential check. Returns user row or null.
   Runs password_verify even when the email doesn't exist so response time doesn't reveal valid emails. */
function check_credentials(string $email, string $password): ?array {
    $st = db()->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltoR3Qx1yZ0b9v1m0Qk8Qe7tqk8pQeQe';
    $valid = password_verify($password, $hash);
    return ($u && $valid) ? $u : null;
}
