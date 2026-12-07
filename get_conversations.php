<?php
// FILE LOCATION: bloomshop/api/get_conversations.php
// GET (admin only): the inbox list with preview, time and unread count. Polled by admin-chat.js.
require_once __DIR__ . '/../includes/chat_helpers.php';

api_require_admin();      // customers get 403
session_write_close();    // don't block the admin's other requests while polling

$list  = array_map('conversation_row_to_array', admin_conversation_list());
// muted chats don't count toward the unread badge
$total = array_sum(array_column(array_filter($list, fn($c) => !$c['muted']), 'unread'));

api_json(['conversations' => $list, 'total_unread' => (int)$total]);
