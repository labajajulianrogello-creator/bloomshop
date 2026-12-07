<?php
// FILE LOCATION: bloomshop/chat.php   (customer chat page: ONE conversation per customer)
// chat.php                -> my chat with the seller
// chat.php?product_id=5   -> the same chat, with a "Asking about" product card ready to be sent
require_once __DIR__ . '/includes/chat_helpers.php';
require_login();
$me = current_user();

if ($me['role'] === 'admin') {   // admins reply from the admin inbox
    flash('info', 'Admins reply to customers from the admin inbox.');
    redirect('/admin/inbox.php');
}

// Product chosen on the product page (optional)
$product = null;
if (isset($_GET['product_id'])) {
    $st = db()->prepare('SELECT * FROM products WHERE id = ?');
    $st->execute([(int)$_GET['product_id']]);
    $product = $st->fetch();
    if (!$product) { http_response_code(404); exit('Product not found.'); }
}

// My one and only conversation (null until I send my first message)
$st = db()->prepare('SELECT * FROM conversations WHERE user_id = ? LIMIT 1');
$st->execute([$me['id']]);
$conv = $st->fetch() ?: null;
$blocked = is_chat_blocked((int)$me['id']);   // set by the admin

$messages = [];
$lastId = 0;
if ($conv) {
    $messages = fetch_latest_messages((int)$conv['id']);
    $unread = [];
    foreach ($messages as $m) {
        $lastId = max($lastId, (int)$m['id']);
        if ((int)$m['sender_id'] !== (int)$me['id'] && !(int)$m['is_read']) $unread[] = (int)$m['id'];
    }
    mark_read_ids((int)$conv['id'], (int)$me['id'], $unread);
}

// Build the message HTML; $lastProduct = last product card already shown in the timeline
$lastProduct = 0;
$messagesHtml = render_chat_messages($messages, (int)$me['id'], $lastProduct);
if ($lastProduct === 0 && $conv) $lastProduct = (int)($conv['product_id'] ?? 0);

// A new product card is only needed when this product differs from the one already being discussed
$pending = null;
if ($product && (int)$product['id'] !== $lastProduct) {
    $pending = [
        'id' => (int)$product['id'], 'name' => $product['name'], 'price' => money($product['price']),
        'image' => product_image_url($product['image']), 'url' => BASE_URL . '/product.php?id=' . (int)$product['id'],
    ];
}

$pageTitle = 'Chat with Seller';
$pageScripts = ['/assets/js/chat.js'];
$hideMessengerFab = true;   // the floating button would cover the Send button
require __DIR__ . '/includes/header.php';
?>
<section class="chat" id="chat"
         data-api="<?= e(BASE_URL) ?>/api"
         data-conversation-id="<?= $conv ? (int)$conv['id'] : 0 ?>"
         data-product-id="<?= $pending ? (int)$pending['id'] : 0 ?>"
         data-last-product="<?= $lastProduct ?>"
         data-last-id="<?= $lastId ?>"
         data-poll="<?= (int)POLL_INTERVAL_MS ?>"
         data-csrf="<?= e(csrf_token()) ?>"
         data-login-url="<?= e(BASE_URL) ?>/login.php">

  <div class="chat-head">
    <span class="user-avatar default-avatar seller-avatar" aria-hidden="true">🌸</span>
    <div class="chat-head-info"><strong><?= e(SITE_NAME) ?></strong><div class="muted small">Chat with the seller</div></div>
    <a class="btn btn-small btn-outline" href="<?= e(MESSENGER_URL) ?>" target="_blank" rel="noopener">Messenger</a>
  </div>

  <div class="chat-messages" id="chatMessages" aria-live="polite">
    <?= $messagesHtml ?>
    <?php if (!$messages): ?><p class="chat-empty muted">Say hello 👋 Tell us what you'd like and we'll reply here.</p><?php endif; ?>
  </div>

  <?php if ($pending): ?>
  <div class="chat-pending" id="chatPending">
    <span class="muted small">Asking about</span>
    <?= chat_product_link_html($pending) ?>
    <button type="button" class="chat-pending-x" id="pendingDismiss" aria-label="Don't mention this product" title="Don't mention this product">&times;</button>
  </div>
  <?php endif; ?>

  <?php if ($blocked): ?><div class="blocked-banner">You can no longer send messages in this chat.</div><?php endif; ?>
  <div class="chat-status" id="chatStatus" role="status"></div>
  <form class="chat-form" id="chatForm" autocomplete="off">
    <textarea id="chatInput" rows="1" maxlength="<?= (int)MESSAGE_MAX_LENGTH ?>" placeholder="Type a message..." aria-label="Message" <?= $blocked ? 'disabled' : '' ?>></textarea>
    <button class="btn" type="submit" id="chatSend" <?= $blocked ? 'disabled' : '' ?>>Send</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
