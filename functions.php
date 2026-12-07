<?php
// FILE LOCATION: bloomshop/includes/functions.php
// Shared helpers for products, images and formatting (Phase 2+).
require_once __DIR__ . '/auth.php';

// Uploaded files are always renamed to this pattern, so anything else is rejected
const IMAGE_NAME_RE = '/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/';

function money($v): string { return CURRENCY_SYMBOL . number_format((float)$v, 2); }

function get_categories(): array {
    return db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
}

/* ---------- images ---------- */
function product_image_url(?string $img): ?string {
    return ($img && preg_match(IMAGE_NAME_RE, $img)) ? BASE_URL . '/uploads/' . $img : null;
}

// Real image if the product has one, otherwise a flower placeholder box
function product_image_html(array $p, string $class = 'product-img'): string {
    $url = product_image_url($p['image'] ?? null);
    if ($url) {
        return '<img class="' . e($class) . '" src="' . e($url) . '" alt="' . e($p['name']) . '" loading="lazy">';
    }
    return '<div class="' . e($class) . ' img-placeholder" aria-hidden="true">🌸</div>';
}

/**
 * Validates and stores an uploaded product image.
 * Returns the new random file name, or null if no file was chosen.
 * Throws RuntimeException with a user-friendly message on any problem.
 */
function save_product_image(array $f): ?string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) return null;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('Image is too large (max 2 MB).');
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Image upload failed (error code ' . (int)$err . ').');
    if ($f['size'] > UPLOAD_MAX_BYTES)       throw new RuntimeException('Image is too large (max 2 MB).');
    if (!is_uploaded_file($f['tmp_name']))   throw new RuntimeException('Invalid upload.');

    // 1) MIME type from the file CONTENT (not from what the browser claims)
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($map[$mime])) throw new RuntimeException('Only JPG, PNG, WEBP or GIF images are allowed.');

    // 2) Extension from the original name must also be allowed
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) throw new RuntimeException('File extension not allowed.');

    // 3) Must actually parse as an image
    if (@getimagesize($f['tmp_name']) === false) throw new RuntimeException('That file is not a valid image.');

    // 4) Random name; the extension comes from the detected MIME, never from the user
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) throw new RuntimeException('Upload folder is missing.');
    $name = bin2hex(random_bytes(16)) . '.' . $map[$mime];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) throw new RuntimeException('Could not save the image. Check folder permissions.');
    return $name;
}

function delete_product_image(?string $name): void {
    if ($name && preg_match(IMAGE_NAME_RE, $name) && is_file(UPLOAD_DIR . $name)) {
        @unlink(UPLOAD_DIR . $name);
    }
}

/* ---------- input helpers ---------- */
// Accepts "1,250.50" or "450"; returns "1250.50" or null if invalid
function parse_price(string $raw): ?string {
    $raw = str_replace(',', '', trim($raw));
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw)) return null;
    return number_format((float)$raw, 2, '.', '');
}

/* ---------- product card (used on home and shop pages) ---------- */
function product_card(array $p): string {
    $url   = BASE_URL . '/product.php?id=' . (int)$p['id'];
    $badge = $p['is_available'] ? '' : '<span class="badge badge-off">Unavailable</span>';
    return '<a class="card product-card" href="' . e($url) . '">'
         . product_image_html($p)
         . '<div class="card-body">'
         . (!empty($p['category_name']) ? '<span class="tag">' . e($p['category_name']) . '</span>' : '')
         . '<h3>' . e($p['name']) . '</h3>'
         . '<div class="card-foot"><strong class="price">' . money($p['price']) . '</strong>' . $badge . '</div>'
         . '</div></a>';
}

/* ---------- Phase 5: icons ---------- */
// Inline SVG so no image file is needed. Inherits the text color (currentColor).
function messenger_icon(): string {
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true" focusable="false">'
         . '<path d="M12 2C6.48 2 2 6.18 2 11.34c0 2.94 1.45 5.56 3.72 7.27V22l3.4-1.87c.92.26 1.9.4 2.88.4 5.52 0 10-4.18 10-9.34S17.52 2 12 2zm1.04 12.57-2.55-2.72-4.97 2.72 5.47-5.8 2.61 2.72 4.91-2.72-5.47 5.8z"/>'
         . '</svg>';
}

/* ---------- Phase 6: profile picture + small UI icons ---------- */
function ui_icon(string $name): string {
    $paths = [
        'user'   => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'moon'   => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
        'mute'   => '<path d="M13.73 21a2 2 0 0 1-3.46 0"/><path d="M18.63 13A17.89 17.89 0 0 1 18 8"/><path d="M6.26 6.26A5.86 5.86 0 0 0 6 8c0 7-3 9-3 9h14"/><path d="M18 8a6 6 0 0 0-9.33-5"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'block'  => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
        'trash'  => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'dots'   => '<circle cx="12" cy="5" r="1.7" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.7" fill="currentColor" stroke="none"/><circle cx="12" cy="19" r="1.7" fill="currentColor" stroke="none"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
         . ($paths[$name] ?? '') . '</svg>';
}

// Round profile picture. Falls back to the default avatar (person icon) when the user has none.
// Size comes from CSS (.user-avatar, .user-avatar.lg).
function avatar_html(?array $u, string $class = 'user-avatar'): string {
    $url = product_image_url($u['avatar'] ?? null);   // validates the file name pattern too
    if ($url) return '<img class="' . e($class) . '" src="' . e($url) . '" alt="" loading="lazy">';
    return '<span class="' . e($class) . ' default-avatar" aria-hidden="true">' . ui_icon('user') . '</span>';
}
