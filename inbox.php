<?php
// FILE LOCATION: bloomshop/admin/inbox.php   (Messenger-style inbox; ?id=12 opens conversation 12)
require_once __DIR__ . '/../includes/chat_helpers.php';
require_admin();
$me = current_user();

$convs = array_map('conversation_row_to_array', admin_conversation_list());

$selId = (int)($_GET['id'] ?? 0);
$sel = null; $messages = []; $lastId = 0; $lastProduct = 0; $messagesHtml = '';
if ($selId > 0) {
    $st = db()->prepare(
        'SELECT c.id, c.user_id, c.product_id, u.name AS customer_name, u.email AS customer_email, u.avatar AS customer_avatar, c.is_muted, u.chat_blocked
           FROM conversations c JOIN users u ON u.id = c.user_id
          WHERE c.id = ?'
    );
    $st->execute([$selId]);
    $sel = $st->fetch();
    if (!$sel) { http_response_code(404); exit('Conversation not found.'); }

    $messages = fetch_latest_messages($selId);

    // Opening the chat = the admin has seen these customer messages
    $unreadIds = [];
    foreach ($messages as $m) {
        $lastId = max($lastId, (int)$m['id']);
        if ((int)$m['sender_id'] !== (int)$me['id'] && !(int)$m['is_read']) $unreadIds[] = (int)$m['id'];
    }
    mark_read_ids($selId, (int)$me['id'], $unreadIds);
    foreach ($convs as &$cv) { if ($cv['id'] === $selId) $cv['unread'] = 0; }
    unset($cv);

    // Product cards appear in the timeline whenever the customer switches to another product
    $messagesHtml = render_chat_messages($messages, (int)$me['id'], $lastProduct);
    if ($lastProduct === 0) $lastProduct = (int)($sel['product_id'] ?? 0);
}

$pageTitle = 'Inbox';
$adminActive = 'inbox';
$pageScripts = ['/assets/js/admin-chat.js'];
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<div class="inbox <?= $sel ? 'has-chat' : '' ?>" id="inbox"
     data-api="<?= e(BASE_URL) ?>/api"
     data-csrf="<?= e(csrf_token()) ?>"
     data-selected-id="<?= $sel ? (int)$sel['id'] : 0 ?>"
     data-last-id="<?= $lastId ?>"
     data-last-product="<?= $lastProduct ?>"
     data-muted="<?= $sel && $sel['is_muted'] ? 1 : 0 ?>"
     data-blocked="<?= $sel && $sel['chat_blocked'] ? 1 : 0 ?>"
     data-poll="<?= (int)POLL_INTERVAL_MS ?>"
     data-login-url="<?= e(BASE_URL) ?>/admin/login.php">

  <!-- LEFT: conversation list (one row per customer) -->
  <aside class="inbox-list">
    <div class="inbox-list-head">
      <span>Conversations</span>
      <label class="list-search"><?= ui_icon('search') ?>
        <input type="search" id="convSearch" placeholder="Search" aria-label="Search customers" autocomplete="off">
      </label>
    </div>
    <div id="inboxItems">
      <?php foreach ($convs as $c): ?>
        <a class="inbox-item <?= $c['id'] === $selId ? 'active' : '' ?> <?= $c['unread'] > 0 ? 'unread' : '' ?>"
           href="<?= BASE_URL ?>/admin/inbox.php?id=<?= (int)$c['id'] ?>">
          <?php if ($c['avatar']): ?><img class="avatar" src="<?= e($c['avatar']) ?>" alt="">
          <?php else: ?><div class="avatar"><?= e(mb_strtoupper(mb_substr($c['customer'], 0, 1))) ?></div><?php endif; ?>
          <div class="inbox-item-main">
            <div class="inbox-item-top"><span class="name-wrap"><strong class="name"><?= e($c['customer']) ?></strong><?php if ($c['muted']): ?><span class="mute-icon" title="Muted">🔕</span><?php endif; ?></span><span class="time"><?= e($c['time']) ?></span></div>
            <div class="inbox-item-product"><?= e($c['product']) ?></div>
            <div class="inbox-item-bottom"><span class="preview"><?= e($c['preview']) ?></span>
              <?php if ($c['unread'] > 0): ?><span class="unread-badge <?= $c['muted'] ? 'muted' : '' ?>"><?= (int)$c['unread'] ?></span><?php endif; ?></div>
          </div>
        </a>
      <?php endforeach; ?>
      <?php if (!$convs): ?><p class="muted inbox-none">No conversations yet.</p><?php endif; ?>
    </div>
  </aside>

  <!-- RIGHT: selected chat -->
  <section class="inbox-chat">
  <?php if ($sel): ?>
    <div class="chat-head">
      <a class="btn btn-small btn-outline inbox-back" href="<?= BASE_URL ?>/admin/inbox.php">&larr; Back</a>
      <?= avatar_html(['avatar' => $sel['customer_avatar']]) ?>
      <div class="chat-head-info">
        <strong><?= e($sel['customer_name']) ?></strong> <span class="muted small">&middot; <?= e($sel['customer_email']) ?></span>
      </div>

      <!-- Three-dots menu (admin only) -->
      <div class="chat-menu">
        <button class="icon-btn" id="chatMenuBtn" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="chatMenu" aria-label="Chat options"><?= ui_icon('dots') ?></button>
        <div class="dropdown" id="chatMenu" role="menu" hidden>
          <button class="dropdown-item" role="menuitem" type="button" id="menuSearch"><?= ui_icon('search') ?> <span>Search Conversation</span></button>
          <button class="dropdown-item" role="menuitem" type="button" id="menuMute"><?= ui_icon('mute') ?> <span class="label"><?= $sel['is_muted'] ? 'Unmute chat' : 'Mute chat' ?></span></button>
          <button class="dropdown-item" role="menuitem" type="button" id="menuBlock"><?= ui_icon('block') ?> <span class="label"><?= $sel['chat_blocked'] ? 'Unblock' : 'Block' ?></span></button>
          <div class="dropdown-sep" role="separator"></div>
          <button class="dropdown-item danger" role="menuitem" type="button" id="menuDelete"><?= ui_icon('trash') ?> <span>Delete Chat</span></button>
        </div>
      </div>
    </div>

    <!-- Search inside this conversation (opened from the menu) -->
    <div class="chat-search" id="chatSearch" hidden>
      <input type="search" id="chatSearchInput" placeholder="Search in this conversation" aria-label="Search in this conversation" autocomplete="off">
      <span class="chat-search-count" id="chatSearchCount" aria-live="polite"></span>
      <button type="button" id="chatSearchPrev" aria-label="Previous match" title="Previous">&uarr;</button>
      <button type="button" id="chatSearchNext" aria-label="Next match" title="Next">&darr;</button>
      <button type="button" id="chatSearchClose" aria-label="Close search" title="Close">&times;</button>
    </div>

    <div class="chat-messages" id="chatMessages" aria-live="polite">
      <?= $messagesHtml ?>
    </div>

    <div class="blocked-banner" id="blockedBanner" <?= $sel['chat_blocked'] ? '' : 'hidden' ?>>You blocked this customer. They can't send messages, and you can't reply until you unblock them.</div>
    <div class="chat-status" id="chatStatus" role="status"></div>
    <form class="chat-form" id="chatForm" autocomplete="off">
      <textarea id="chatInput" rows="1" maxlength="<?= (int)MESSAGE_MAX_LENGTH ?>" placeholder="Reply to <?= e($sel['customer_name']) ?>..." aria-label="Reply" <?= $sel['chat_blocked'] ? 'disabled' : '' ?>></textarea>
      <button class="btn" type="submit" id="chatSend" <?= $sel['chat_blocked'] ? 'disabled' : '' ?>>Send</button>
    </form>
  <?php else: ?>
    <div class="inbox-placeholder muted">💬<br>Select a conversation to start replying</div>
  <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
