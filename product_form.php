<?php
// FILE LOCATION: bloomshop/admin/product_form.php   (one form for adding AND editing: ?id=5 edits product 5)
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$product = null;
if ($id > 0) {
    $st = db()->prepare('SELECT * FROM products WHERE id = ?');
    $st->execute([$id]);
    $product = $st->fetch();
    if (!$product) { http_response_code(404); exit('Product not found.'); }
}

$categories = get_categories();
$errors = [];
// Form values (defaults for "add", current values for "edit")
$f = [
    'name'        => $product['name'] ?? '',
    'category_id' => (string)($product['category_id'] ?? ''),
    'description' => $product['description'] ?? '',
    'price'       => isset($product['price']) ? (string)$product['price'] : '',
    'is_available'=> $product ? (int)$product['is_available'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $f['name']         = trim($_POST['name'] ?? '');
    $f['category_id']  = (string)(int)($_POST['category_id'] ?? 0);
    $f['description']  = trim($_POST['description'] ?? '');
    $f['price']        = trim($_POST['price'] ?? '');
    $f['is_available'] = isset($_POST['is_available']) ? 1 : 0;

    // ---- validation ----
    if ($f['name'] === '' || mb_strlen($f['name']) > 150) $errors[] = 'Name is required (max 150 characters).';
    if (mb_strlen($f['description']) > 5000)              $errors[] = 'Description is too long (max 5000 characters).';
    $price = parse_price($f['price']);
    if ($price === null)                                  $errors[] = 'Enter a valid price, e.g. 450 or 450.50.';

    $categoryId = null;
    if ((int)$f['category_id'] > 0) {
        $c = db()->prepare('SELECT id FROM categories WHERE id = ?');
        $c->execute([(int)$f['category_id']]);
        if ($c->fetch()) $categoryId = (int)$f['category_id']; else $errors[] = 'Selected category does not exist.';
    }

    // ---- image upload ----
    $newImage = null;
    if (!$errors) {
        try { $newImage = save_product_image($_FILES['image'] ?? []); }
        catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
    }

    if (!$errors) {
        $oldImage = $product['image'] ?? null;
        $removeOld = isset($_POST['remove_image']);
        $finalImage = $newImage ?? ($removeOld ? null : $oldImage);

        try {
            if ($product) {
                db()->prepare('UPDATE products SET category_id=?, name=?, description=?, price=?, image=?, is_available=? WHERE id=?')
                    ->execute([$categoryId, $f['name'], $f['description'], $price, $finalImage, $f['is_available'], $id]);
                // delete the old file only after the DB update succeeded
                if ($oldImage && $finalImage !== $oldImage) delete_product_image($oldImage);
                flash('success', 'Product updated.');
            } else {
                db()->prepare('INSERT INTO products (category_id, name, description, price, image, is_available) VALUES (?,?,?,?,?,?)')
                    ->execute([$categoryId, $f['name'], $f['description'], $price, $finalImage, $f['is_available']]);
                flash('success', 'Product added.');
            }
            redirect('/admin/products.php');
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            delete_product_image($newImage);     // don't leave an orphan file behind
            $errors[] = 'Database error. The product was not saved.';
        }
    }
}

$pageTitle = $product ? 'Edit product' : 'Add product';
$adminActive = 'products';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<h1><?= $product ? 'Edit product' : 'Add product' ?></h1>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" class="form-card">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">

  <label>Name
    <input type="text" name="name" value="<?= e($f['name']) ?>" maxlength="150" required>
  </label>

  <label>Category
    <select name="category_id">
      <option value="0">— None —</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= (int)$f['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <label>Price (<?= e(CURRENCY_SYMBOL) ?>)
    <input type="text" name="price" value="<?= e($f['price']) ?>" inputmode="decimal" placeholder="450.00" required>
  </label>

  <label>Description
    <textarea name="description" rows="5" maxlength="5000"><?= e($f['description']) ?></textarea>
  </label>

  <label>Image (JPG, PNG, WEBP or GIF, max 2 MB)
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
  </label>
  <?php if ($product && $product['image']): ?>
    <div class="current-image">
      <?= product_image_html($product, 'thumb') ?>
      <label class="checkbox"><input type="checkbox" name="remove_image" value="1"> Remove current image</label>
    </div>
  <?php endif; ?>

  <label class="checkbox"><input type="checkbox" name="is_available" value="1" <?= $f['is_available'] ? 'checked' : '' ?>> Available</label>

  <div class="actions">
    <button class="btn" type="submit"><?= $product ? 'Save changes' : 'Add product' ?></button>
    <a class="btn btn-outline" href="<?= BASE_URL ?>/admin/products.php">Cancel</a>
  </div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
