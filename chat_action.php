<?php
// FILE LOCATION: bloomshop/api/chat_action.php
// POST (ADMIN ONLY): conversation_id, action = mute | unmute | block | unblock | delete, csrf
require_once __DIR__ . '/../includes/chat_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Method not allowed.'], 405);
$admin = api_require_admin();                      // customers get 403
if (!verify_csrf()) api_json(['error' => 'Session expired. Please refresh the page.'], 419);

$conv = load_conversation_for($admin, (int)($_POST['conversation_id'] ?? 0));
if (!$conv) api_json(['error' => 'Conversation not found.'], 404);

$action = (string)($_POST['action'] ?? '');
$pdo = db();

switch ($action) {
    case 'mute':    // muted chats don't count toward the unread badges (messages still arrive)
    case 'unmute':
        $pdo->prepare('UPDATE conversations SET is_muted = ? WHERE id = ?')->execute([$action === 'mute' ? 1 : 0, $conv['id']]);
        break;
    case 'block':   // the customer can no longer send messages; stored on the user so deleting the chat doesn't undo it
    case 'unblock':
        $pdo->prepare('UPDATE users SET chat_blocked = ? WHERE id = ? AND role = \'customer\'')->execute([$action === 'block' ? 1 : 0, $conv['user_id']]);
        break;
    case 'delete':  // removes the conversation and (ON DELETE CASCADE) all of its messages
        $pdo->prepare('DELETE FROM conversations WHERE id = ?')->execute([$conv['id']]);
        break;
    default:
        api_json(['error' => 'Unknown action.'], 422);
}

api_json(['ok' => true, 'action' => $action]);
