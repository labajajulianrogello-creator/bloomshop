<?php
// FILE LOCATION: bloomshop/api/send_message.php
// POST: body, csrf
//   customers: product_id (optional)  -> every customer has exactly ONE conversation
//   admin:     conversation_id        -> reply inside that customer's conversation
require_once __DIR__ . '/../includes/chat_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Method not allowed.'], 405);
$user = api_require_user();
if (!verify_csrf()) api_json(['error' => 'Session expired. Please refresh the page.'], 419);

// ---- validate the message text ----
$body = str_replace("\r\n", "\n", trim((string)($_POST['body'] ?? '')));
if ($body === '')                        api_json(['error' => 'Type a message first.'], 422);
if (!mb_check_encoding($body, 'UTF-8'))  api_json(['error' => 'Invalid characters in message.'], 422);
if (mb_strlen($body) > MESSAGE_MAX_LENGTH) api_json(['error' => 'Message is too long (max ' . MESSAGE_MAX_LENGTH . ' characters).'], 422);

// ---- rate limit: seconds since THIS user's last message (works across tabs/sessions) ----
$st = db()->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM messages WHERE sender_id = ?');
$st->execute([$user['id']]);
$since = $st->fetchColumn();
if ($since !== null && $since !== false && (int)$since < MESSAGE_MIN_INTERVAL) {
    api_json(['error' => 'You are sending messages too fast. Please wait a moment.'], 429);
}

$pdo     = db();
$isAdmin = $user['role'] === 'admin';

// Blocked customers can't send anything
if (!$isAdmin && is_chat_blocked((int)$user['id'])) {
    api_json(['error' => 'You can no longer send messages in this chat.'], 403);
}

// Product the customer is asking about (customers only). The browser only sends it when a NEW product card is needed.
$productId = null;
if (!$isAdmin) {
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($pid > 0) {
        $p = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $p->execute([$pid]);
        if (!$p->fetch()) api_json(['error' => 'That product no longer exists.'], 422);
        $productId = $pid;
    }
}

try {
    $pdo->beginTransaction();

    if ($isAdmin) {
        // Admin replies into an existing conversation (owner/admin check)
        $conv = load_conversation_for($user, (int)($_POST['conversation_id'] ?? 0));
        if (!$conv) { $pdo->rollBack(); api_json(['error' => 'Conversation not found.'], 404); }
        if (is_chat_blocked((int)$conv['user_id'])) { $pdo->rollBack(); api_json(['error' => 'This customer is blocked. Unblock them to reply.'], 403); }
        $convId = (int)$conv['id'];
    } else {
        // ONE conversation per customer: find it, or create it with the first message.
        // Any conversation_id sent by a customer is ignored, so nobody can write into someone else's chat.
        $find = $pdo->prepare('SELECT id FROM conversations WHERE user_id = ? LIMIT 1');
        $find->execute([$user['id']]);
        $convId = (int)$find->fetchColumn();
        if ($convId === 0) {
            try {
                $pdo->prepare('INSERT INTO conversations (user_id, product_id, status) VALUES (?, ?, \'open\')')
                    ->execute([$user['id'], $productId]);
                $convId = (int)$pdo->lastInsertId();
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') throw $ex;     // 23000 = another request just created it (UNIQUE user_id)
                $find->execute([$user['id']]);
                $convId = (int)$find->fetchColumn();
                if ($convId === 0) throw $ex;
            }
        }
    }

    // is_read = 0: the OTHER side hasn't seen it yet. product_id = which product this message is about (or NULL).
    $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body, product_id, is_read) VALUES (?, ?, ?, ?, 0)')
        ->execute([$convId, $user['id'], $body, $productId]);
    $msgId = (int)$pdo->lastInsertId();

    if ($productId !== null) {
        // remember the latest product being discussed (shown in the admin list)
        $pdo->prepare('UPDATE conversations SET last_message_at = NOW(), product_id = ? WHERE id = ?')->execute([$productId, $convId]);
    } else {
        $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);
    }

    $pdo->commit();
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($ex->getMessage());
    api_json(['error' => 'Could not send your message. Please try again.'], 500);
}

$row = $pdo->prepare(MSG_SELECT . ' WHERE m.id = ?');
$row->execute([$msgId]);
api_json([
    'ok'              => true,
    'conversation_id' => $convId,
    'message'         => message_to_array($row->fetch(), (int)$user['id']),
]);
