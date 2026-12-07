<?php
// FILE LOCATION: bloomshop/api/get_messages.php
// GET: conversation_id, after_id  ->  messages with id > after_id (this is what the browser polls)
require_once __DIR__ . '/../includes/chat_helpers.php';

$user    = api_require_user();
$convId  = (int)($_GET['conversation_id'] ?? 0);
$afterId = max(0, (int)($_GET['after_id'] ?? 0));
$peek    = isset($_GET['peek']);   // peek=1: just look (e.g. browser tab hidden), do NOT mark as read

// Release the session lock now. Otherwise polling requests would block other pages of the same user.
session_write_close();

// Owner-or-admin check. Anyone else gets 404.
$conv = load_conversation_for($user, $convId);
if (!$conv) api_json(['error' => 'Conversation not found.'], 404);

$rows = fetch_messages_after($convId, $afterId);

$out = [];
$unreadIds = [];
foreach ($rows as $r) {
    $out[] = message_to_array($r, (int)$user['id']);
    if ((int)$r['sender_id'] !== (int)$user['id'] && !(int)$r['is_read']) $unreadIds[] = (int)$r['id'];
}
if (!$peek) mark_read_ids($convId, (int)$user['id'], $unreadIds);   // viewer has now received them

api_json([
    'messages' => $out,
    'last_id'  => $rows ? (int)end($rows)['id'] : $afterId,
]);
