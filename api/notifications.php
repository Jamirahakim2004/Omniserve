<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user = currentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}
$userId = (int)$user['id'];
$action = get('action', 'list');

if ($action === 'list') {
    $limit   = min(50, max(1, (int)get('limit', 15)));
    $page    = max(1, (int)get('page', 1));
    $offset  = ($page - 1) * $limit;
    $unread  = (int)get('unread_only', 0);

    $where = 'user_id = ?';
    $params = [$userId];
    if ($unread) { $where .= ' AND is_read = 0'; }

    $notifs = db()->fetchAll(
        "SELECT id, type, title, body AS message, link, is_read, created_at
         FROM notifications WHERE {$where}
         ORDER BY created_at DESC LIMIT {$limit} OFFSET {$offset}",
        $params
    );
    $unreadCount = db()->count('notifications', 'user_id = ? AND is_read = 0', [$userId]);

    echo json_encode([
        'success'      => true,
        'notifications'=> $notifs,
        'unread_count' => $unreadCount,
    ]);
    exit;
}

if ($action === 'mark_read') {
    $notifId = (int)get('id', 0);
    if ($notifId) {
        db()->update('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$notifId, $userId]);
    } else {
        db()->update('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$userId]);
    }
    echo json_encode(['success' => true, 'unread_count' => 0]);
    exit;
}

if ($action === 'count') {
    $count = db()->count('notifications', 'user_id = ? AND is_read = 0', [$userId]);
    echo json_encode(['success' => true, 'unread_count' => $count]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid action']);
