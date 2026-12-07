<?php
// FILE LOCATION: bloomshop/product.php   (single product detail page)
require_once __DIR__ . '/includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    'SELECT p.*, c.name AS category_name
       FROM products p LEFT JOIN categories c ON c.id = p.category_id
      WHERE p.id = ?'
);
$st->execute([$id]);
$p = $st->fetch();

if (!$p) {
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/includes/header.php';
    echo '<p class="center muted">Sorry, that product does not exist. <a href="' . BASE_URL . '/products.php">Back to shop</a></p>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Logged-in users go straight to chat (built in Phase 3); guests log in first, then come back to chat
$chatPath = BASE_URL . '/chat.php?product_id=' . (int)$p['id'];
$chatHref = is_logged_in() ? $chatPath : BASE_URL . '/login.php?next=' . urlencode($chatPath);

$pageTitle = $p['name'];
require __DIR__ . '/includes/header.php';
?>
<p><a href="<?= BASE_URL ?>/products.php">&larr; Back to shop</a></p>
<article class="product-detail">
  <div class="detail-image"><?= product_image_html($p, 'product-img large') ?></div>
  <div class="detail-info">
    <?php if ($p['category_name']): ?><span class="tag"><?= e($p['category_name']) ?></span><?php endif; ?>
    <h1><?= e($p['name']) ?></h1>
    <p class="price big"><?= money($p['price']) ?></p>
    <p>
      <?php if ($p['is_available']): ?><span class="badge badge-on">Available</span>
      <?php else: ?><span class="badge badge-off">Currently unavailable</span><?php endif; ?>
    </p>
    <div class="description"><?= nl2br(e($p['description'] ?? '')) ?></div>

    <div class="actions">
      <a class="btn" href="<?= e($chatHref) ?>">💬 Chat with Seller</a>
      <a class="btn btn-outline" href="<?= e(MESSENGER_URL) ?>" target="_blank" rel="noopener"><?= messenger_icon() ?> Message on Messenger</a>
    </div>
    <?php if (!is_logged_in()): ?><p class="muted small">You'll be asked to log in first so we can keep your chat.</p><?php endif; ?>
  </div>
</article>
<?php require __DIR__ . '/includes/footer.php'; ?>
