<?php
// FILE LOCATION: bloomshop/config/config.php
// Central settings. Edit values here only.
define('SITE_NAME', 'BloomShop');

// Folder URL path of the project (no trailing slash). XAMPP: http://localhost/bloomshop
define('BASE_URL', '/bloomshop');

// Your Facebook page username -> https://m.me/YOUR_PAGE_USERNAME
define('MESSENGER_USERNAME', 'YOUR_PAGE_USERNAME');
define('MESSENGER_URL', 'https://m.me/' . MESSENGER_USERNAME);

// Chat settings (used in later phases)
define('MESSAGE_MIN_INTERVAL', 1);     // seconds between messages per user
define('MESSAGE_MAX_LENGTH', 1000);
define('POLL_INTERVAL_MS', 2500);

// Upload settings (used in Phase 2)
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_MAX_BYTES', 2 * 1024 * 1024);

// Login throttling
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_SECONDS', 300);

// Set to false in production so PHP errors aren't shown to visitors
define('DEBUG', true);
if (DEBUG) { ini_set('display_errors', '1'); error_reporting(E_ALL); }
else       { ini_set('display_errors', '0'); }

date_default_timezone_set('Asia/Manila');

// Phase 2: currency shown on prices
define('CURRENCY_SYMBOL', '₱');
