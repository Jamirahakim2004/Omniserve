<?php
require_once __DIR__ . '/../includes/functions.php';

['user' => $user, 'userId' => $userId] = apiInit();
$method    = $_SERVER['REQUEST_METHOD'];
$action    = get('action', 'list');

// POST — send a message
if ($method === 'POST') {
    $data = parseRequestBody();

    $bookingId  = (int)($data['booking_id'] ?? 0);
    $message    = trim($data['message'] ?? '');
    $csrf       = $data['csrf_token'] ?? '';

    if (!$bookingId || !$message) {
        jsonError('booking_id and message are required');
    }

    // Verify user has access to this booking
    $booking = verifyBookingAccess($bookingId, $userId);
    if (!$booking) {
        jsonError('Access denied', 403);
    }

    $receiverId = ($userId === (int)$booking['client_id'])
        ? (int)$booking['provider_user_id']
        : (int)$booking['client_id'];

    $msgId = sendBookingMessage($bookingId, $userId, $receiverId, $message, $user['name']);

    jsonSuccess([
        'message_id' => $msgId,
        'sent_at'    => date('Y-m-d H:i:s'),
    ]);
}

// GET — list messages for a booking
if ($action === 'list') {
    $bookingId = (int)get('booking_id');
    $since     = get('since'); // ISO datetime for polling
    $limit     = min(100, max(1, (int)get('limit', 50)));

    if (!$bookingId) {
        jsonError('booking_id required');
    }

    // Verify access
    if (!verifyBookingAccess($bookingId, $userId)) {
        jsonError('Access denied', 403);
    }

    $where  = 'm.booking_id = ?';
    $params = [$bookingId];
    if ($since) { $where .= ' AND m.created_at > ?'; $params[] = $since; }

    $messages = db()->fetchAll(
        "SELECT m.id, m.sender_id, m.receiver_id, m.message, m.is_read, m.created_at,
                u.name AS sender_name, u.avatar AS sender_avatar
         FROM messages m JOIN users u ON u.id = m.sender_id
         WHERE {$where}
         ORDER BY m.created_at ASC LIMIT {$limit}",
        $params
    );

    // Mark as read
    markMessagesRead($bookingId, $userId);

    // Format
    foreach ($messages as &$m) {
        $m['sender_avatar'] = avatarUrl($m['sender_avatar'], $m['sender_name']);
        $m['is_mine']       = ((int)$m['sender_id'] === $userId);
        $m['time_ago']      = timeAgo($m['created_at']);
    }

    echo json_encode([
        'success'  => true,
        'messages' => $messages,
        'count'    => count($messages),
    ]);
    exit;
}

// GET — poll for new messages since last_id (used by JS poller)
if ($action === 'poll') {
    $bookingId = (int)get('booking_id');
    $lastId    = (int)get('last_id', 0);

    if (!$bookingId) {
        jsonError('booking_id required');
    }

    if (!verifyBookingAccess($bookingId, $userId)) {
        jsonError('Access denied', 403);
    }

    $messages = db()->fetchAll(
        "SELECT m.id, m.sender_id, m.message, m.created_at,
                u.name AS sender_name, u.avatar AS sender_avatar
         FROM messages m JOIN users u ON u.id = m.sender_id
         WHERE m.booking_id = ? AND m.id > ?
         ORDER BY m.created_at ASC LIMIT 50",
        [$bookingId, $lastId]
    );

    db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ? AND id > ?', [$bookingId, $userId, $lastId]);

    foreach ($messages as &$m) {
        $m['is_mine'] = ((int)$m['sender_id'] === $userId);
        $m['time']    = timeAgo($m['created_at']);
    }

    jsonSuccess(['messages' => $messages]);
}

// GET — unread count
if ($action === 'unread_count') {
    jsonSuccess(['unread_count' => unreadMessageCount($userId)]);
}

jsonError('Invalid action');
