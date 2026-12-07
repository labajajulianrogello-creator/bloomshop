<?php
// FILE LOCATION: bloomshop/admin/categories.php   (add / rename / delete categories)
require_once __DIR__ . '/../includes/functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    $name   = trim($_POST['name'] ?? '');

    try {
        if ($action === 'add' || $action === 'rename') {
            if ($name === '' || mb_strlen($name) > 100) {
                flash('error', 'Category name is required (max 100 characters).');
            } elseif ($action === 'add') {
                db()->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$name]);
                flash('success', 'Category added.');
            } elseif ($id > 0) {
                db()->prepare('UPDATE categories SET name = ? WHERE id = ?')->execute([$name, $id]);
                flash('success', 'Category renamed.');
            }
        } elseif ($action === 'delete' && $id > 0) {
            // Products in this category are kept; their category becomes empty (ON DELETE SET NULL)
            db()->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            flash('success', 'Category deleted.');
        }
    } catch (PDOException $ex) {
        // 23000 = duplicate name (UNIQUE key on categories.name)
        flash('error', $ex->getCode() === '23000' ? 'A category with that name already exists.' : 'Database error.');
        if ($ex->getCode() !== '23000') error_log($ex->getMessage());
    }
    redirect('/admin/categories.php');
}

$cats = db()->query(
    'SELECT c.id, c.name, COUNT(p.id) AS product_count
       FROM categories c LEFT JOIN products p ON p.category_id = c.id
      GROUP BY c.id, c.name ORDER BY c.name'
)->fetchAll();

$pageTitle = 'Manage categories';
$adminActive = 'categories';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<h1>Categories</h1>

<form method="post" class="inline-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <input type="text" name="name" placeholder="New category name" maxlength="100" required>
  <button class="btn" type="submit">Add</button>
</form>

<div class="table-wrap">
<table class="table">
  <thead><tr><th>Name</th><th>Products</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($cats as $c): ?>
    <tr>
      <td>
        <form method="post" class="inline-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <input type="text" name="name" value="<?= e($c['name']) ?>" maxlength="100" required>
          <button class="btn btn-small btn-outline" type="submit">Rename</button>
        </form>
      </td>
      <td><?= (int)$c['product_count'] ?></td>
      <td>
        <form method="post" class="inline" onsubmit="return confirm('Delete this category? Its products will be kept without a category.');">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <button class="btn btn-small btn-danger" type="submit">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$cats): ?><tr><td colspan="3" class="muted">No categories yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
