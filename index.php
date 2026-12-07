<?php
// FILE LOCATION: bloomshop/index.php   (customer home page, root folder)
require_once __DIR__ . '/includes/functions.php';

// Latest products act as "featured" (no extra DB column needed)
$featured = db()->query(
    'SELECT p.*, c.name AS category_name
       FROM products p LEFT JOIN categories c ON c.id = p.category_id
      WHERE p.is_available = 1
      ORDER BY p.created_at DESC, p.id DESC LIMIT 4'
)->fetchAll();
$categories = get_categories();

$pageTitle = 'Home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <h1>Handmade with love 🌸</h1>
  <p>Bouquets, keychains and little gifts, made one at a time. Pick something you like and chat with us to arrange your order.</p>
  <a class="btn" href="<?= BASE_URL ?>/products.php">Browse the shop</a>
</section>

<?php if ($categories): ?>
<section class="section">
  <h2>Shop by category</h2>
  <div class="chips">
    <?php foreach ($categories as $c): ?>
      <a class="chip" href="<?= BASE_URL ?>/products.php?category=<?= (int)$c['id'] ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <h2>Featured products</h2>
  <?php if ($featured): ?>
    <div class="product-grid">
      <?php foreach ($featured as $p) echo product_card($p); ?>
    </div>
    <p class="center"><a class="btn btn-outline" href="<?= BASE_URL ?>/products.php">See all products</a></p>
  <?php else: ?>
    <p class="muted">No products yet. Check back soon!</p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
