<?php
// FILE LOCATION: bloomshop/includes/chat_helpers.php
// Shared by chat.php and the files in api/. Handles JSON replies, access checks, formatting.
require_once __DIR__ . '/functions.php';

/* ---------- JSON replies for the api/ files ---------- */
function api_json(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Must be logged in, otherwise 401 (chat.js sends the visitor to the login page)
function api_require_user(): array {
    $u = current_user();
    if (!$u) api_json(['error' => 'Please log in again.'], 401);
    return $u;
}

/* ---------- ACCESS CONTROL: the key security check ----------
   Returns the conversation only if the user owns it, or is an admin.
   Everyone else gets null, which the API turns into 404 (so IDs can't be probed). */
function load_conversation_for(array $user, int $convId): ?array {
    if ($convId <= 0) return null;
    $st = db()->prepare('SELECT * FROM conversations WHERE id = ?');
    $st->execute([$convId]);
    $c = $st->fetch();
    if (!$c) return null;
    if ($user['role'] !== 'admin' && (int)$c['user_id'] !== (int)$user['id']) return null;
    return $c;
}

/* ---------- messages ---------- */
function format_msg_time(string $dt): string {
    $ts = strtotime($dt);
    if (!$ts) return '';
    if (date('Y-m-d', $ts) === date('Y-m-d')) return date('g:i A', $ts);          // today: 3:42 PM
    if (date('Y', $ts) === date('Y'))         return date('M j, g:i A', $ts);     // this year: Dec 5, 3:42 PM
    return date('M j, Y g:i A', $ts);
}

// Every message query uses this SELECT, so each row also carries its product (if any)
const MSG_SELECT = 'SELECT m.id, m.sender_id, m.body, m.is_read, m.created_at, m.product_id,
                           p.name AS product_name, p.price AS product_price, p.image AS product_image
                      FROM messages m LEFT JOIN products p ON p.id = m.product_id';

// New messages after $afterId, oldest first (used by polling)
function fetch_messages_after(int $convId, int $afterId, int $limit = 100): array {
    $st = db()->prepare(MSG_SELECT . ' WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT ' . (int)$limit);
    $st->execute([$convId, $afterId]);
    return $st->fetchAll();
}

// The latest $limit messages, oldest first (used for the first page render)
function fetch_latest_messages(int $convId, int $limit = 100): array {
    $st = db()->prepare('SELECT * FROM (' . MSG_SELECT . ' WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT ' . (int)$limit . ') t ORDER BY id ASC');
    $st->execute([$convId]);
    return $st->fetchAll();
}

// Product info for the chat card, or null when the message has no product
function message_product(array $m): ?array {
    if (empty($m['product_id']) || $m['product_name'] === null) return null;
    return [
        'id'    => (int)$m['product_id'],
        'name'  => $m['product_name'],
        'price' => money($m['product_price']),
        'image' => product_image_url($m['product_image']),
        'url'   => BASE_URL . '/product.php?id=' . (int)$m['product_id'],
    ];
}

// Shape sent to the browser. "mine" is computed per viewer, so the same row shows on the right for the sender.
// The browser shows a product card when 'product' differs from the last product it displayed.
function message_to_array(array $m, int $viewerId): array {
    return [
        'id'      => (int)$m['id'],
        'body'    => $m['body'],            // raw text; JS inserts it with textContent (XSS-safe)
        'mine'    => (int)$m['sender_id'] === $viewerId,
        'time'    => format_msg_time($m['created_at']),
        'product' => message_product($m),
    ];
}

/* ---------- server-side HTML for the first page render (JS builds the same markup later) ---------- */
function chat_product_link_html(array $p): string {
    $img = $p['image']
        ? '<img class="thumb" src="' . e($p['image']) . '" alt="" loading="lazy">'
        : '<div class="thumb img-placeholder" aria-hidden="true">🌸</div>';
    return '<a class="chat-product" href="' . e($p['url']) . '" target="_blank" rel="noopener">' . $img
         . '<span class="chat-product-info"><strong>' . e($p['name']) . '</strong><span class="price">' . e($p['price']) . '</span></span></a>';
}

function chat_product_card_html(array $p, bool $mine): string {
    return '<div class="msg card-msg ' . ($mine ? 'mine' : 'theirs') . '">' . chat_product_link_html($p) . '</div>';
}

// Messages as HTML. A product card is drawn whenever the product changes.
// $lastProduct is updated so the caller can pass it on to JavaScript.
function render_chat_messages(array $rows, int $viewerId, int &$lastProduct): string {
    $html = '';
    foreach ($rows as $m) {
        $mine = (int)$m['sender_id'] === $viewerId;
        $p = message_product($m);
        if ($p && $p['id'] !== $lastProduct) {
            $html .= chat_product_card_html($p, $mine);
            $lastProduct = $p['id'];
        }
        $html .= '<div class="msg ' . ($mine ? 'mine' : 'theirs') . '" data-id="' . (int)$m['id'] . '">'
               . '<div class="bubble">' . e($m['body']) . '</div>'
               . '<span class="time">' . e(format_msg_time($m['created_at'])) . '</span></div>';
    }
    return $html;
}

// Marks messages written by the OTHER side as read. Only the exact ids the viewer just received.
function mark_read_ids(int $convId, int $viewerId, array $ids): void {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("UPDATE messages SET is_read = 1
                          WHERE conversation_id = ? AND sender_id <> ? AND is_read = 0 AND id IN ($in)");
    $st->execute(array_merge([$convId, $viewerId], $ids));
}

/* ================= Phase 4: admin inbox helpers ================= */

// Like api_require_user(), but only admins pass (403 for customers)
function api_require_admin(): array {
    $u = api_require_user();
    if ($u['role'] !== 'admin') api_json(['error' => 'Forbidden.'], 403);
    return $u;
}

// All conversations that have at least one message, newest activity first.
// "unread" = messages written by the CUSTOMER that nobody has read yet.
function admin_conversation_list(): array {
    return db()->query(
        'SELECT c.id, c.user_id, c.last_message_at,
                u.name AS customer_name, u.email AS customer_email, u.avatar AS customer_avatar, c.is_muted, p.name AS product_name,
                (SELECT m.body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                (SELECT m.sender_id FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender_id,
                (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id AND m.sender_id = c.user_id AND m.is_read = 0) AS unread
           FROM conversations c
           JOIN users u ON u.id = c.user_id
           LEFT JOIN products p ON p.id = c.product_id
          WHERE c.last_message_at IS NOT NULL
          ORDER BY c.last_message_at DESC, c.id DESC'
    )->fetchAll();
}

function admin_unread_total(): int {
    return (int)db()->query(
        'SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id = m.conversation_id
          WHERE m.sender_id = c.user_id AND m.is_read = 0 AND c.is_muted = 0'   // muted chats don't count
    )->fetchColumn();
}

// Shape used by BOTH the PHP first render (inbox.php) and the JSON polling (get_conversations.php)
function conversation_row_to_array(array $r): array {
    $prefix = ((int)$r['last_sender_id'] !== (int)$r['user_id']) ? 'You: ' : '';
    $preview = mb_strimwidth(str_replace(["\r", "\n"], ' ', (string)$r['last_body']), 0, 80, '…');
    return [
        'id'       => (int)$r['id'],
        'customer' => $r['customer_name'],
        'avatar'   => product_image_url($r['customer_avatar'] ?? null),
        'email'    => $r['customer_email'],
        'muted'    => (bool)$r['is_muted'],
        'product'  => $r['product_name'] ?? 'General question',
        'preview'  => $prefix . $preview,
        'time'     => format_msg_time($r['last_message_at']),
        'unread'   => (int)$r['unread'],
    ];
}

// Blocked customers can't send messages. The flag lives on the user, so deleting a chat doesn't lift the block.
function is_chat_blocked(int $userId): bool {
    $st = db()->prepare('SELECT chat_blocked FROM users WHERE id = ?');
    $st->execute([$userId]);
    return (int)$st->fetchColumn() === 1;
}
