<?php
// FILE LOCATION: bloomshop/api/mark_read.php
// POST: conversation_id, up_to_id, csrf
// Marks the OTHER side's messages up to up_to_id as read. Only what the user has actually seen,
// so a message that arrived a moment ago is never marked read by mistake.
require_once __DIR__ . '/../includes/chat_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Method not allowed.'], 405);
$user = api_require_user();
if (!verify_csrf()) api_json(['error' => 'Session expired. Please refresh the page.'], 419);

$convId = (int)($_POST['conversation_id'] ?? 0);
$upTo   = (int)($_POST['up_to_id'] ?? 0);

if (!load_conversation_for($user, $convId)) api_json(['error' => 'Conversation not found.'], 404);   // owner/admin check

$st = db()->prepare(
    'UPDATE messages SET is_read = 1
      WHERE conversation_id = ? AND sender_id <> ? AND is_read = 0 AND id <= ?'
);
$st->execute([$convId, $user['id'], $upTo]);

api_json(['ok' => true, 'marked' => $st->rowCount()]);
