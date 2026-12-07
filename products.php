<?php
// FILE LOCATION: bloomshop/products.php   (shop listing with category filter + search)
require_once __DIR__ . '/includes/functions.php';

$catId = (int)($_GET['category'] ?? 0);
$q     = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);

$sql    = 'SELECT p.*, c.name AS category_name
             FROM products p LEFT JOIN categories c ON c.id = p.category_id
            WHERE 1=1';
$params = [];
if ($catId > 0) { $sql .= ' AND p.category_id = ?'; $params[] = $catId; }
if ($q !== '') {
    // Escape LIKE wildcards typed by the user so "%" and "_" are searched literally
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $sql .= ' AND (p.name LIKE ? OR p.description LIKE ?)';
    array_push($params, $like, $like);
}
$sql .= ' ORDER BY p.is_available DESC, p.created_at DESC, p.id DESC';   // available items first

$st = db()->prepare($sql);
$st->execute($params);
$products   = $st->fetchAll();
$categories = get_categories();

$pageTitle = 'Shop';
require __DIR__ . '/includes/header.php';
?>
<h1>Shop</h1>

<form class="search-bar" method="get" action="<?= BASE_URL ?>/products.php">
  <?php if ($catId > 0): ?><input type="hidden" name="category" value="<?= $catId ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search products..." maxlength="100">
  <button class="btn" type="submit">Search</button>
</form>

<div class="chips">
  <a class="chip <?= $catId === 0 ? 'active' : '' ?>" href="<?= BASE_URL ?>/products.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>">All</a>
  <?php foreach ($categories as $c): ?>
    <a class="chip <?= $catId === (int)$c['id'] ? 'active' : '' ?>"
       href="<?= BASE_URL ?>/products.php?category=<?= (int)$c['id'] ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= e($c['name']) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($products): ?>
  <div class="product-grid">
    <?php foreach ($products as $p) echo product_card($p); ?>
  </div>
<?php else: ?>
  <p class="muted center">No products found. <a href="<?= BASE_URL ?>/products.php">Clear filters</a></p>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
