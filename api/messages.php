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
$userId    = (int)$user['id'];
$method    = $_SERVER['REQUEST_METHOD'];
$action    = get('action', 'list');

// POST — send a message
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: $_POST;

    $bookingId  = (int)($data['booking_id'] ?? 0);
    $message    = trim($data['message'] ?? '');
    $csrf       = $data['csrf_token'] ?? '';

    if (!$bookingId || !$message) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'booking_id and message are required']);
        exit;
    }

    // Verify user has access to this booking
    $booking = db()->fetch(
        "SELECT b.*, pp.user_id AS provider_user_id FROM bookings b
         JOIN provider_profiles pp ON pp.id = b.provider_id
         WHERE b.id = ? AND (b.client_id = ? OR pp.user_id = ?)",
        [$bookingId, $userId, $userId]
    );
    if (!$booking) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied']);
        exit;
    }

    $receiverId = ($userId === (int)$booking['client_id'])
        ? (int)$booking['provider_user_id']
        : (int)$booking['client_id'];

    $msgId = db()->insert(
        'INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
        [$bookingId, $userId, $receiverId, $message]
    );

    createNotification($receiverId, NOTIF_MESSAGE, 'New Message',
        "{$user['name']} sent you a message.",
        APP_URL . '/client/booking-detail.php?id=' . $bookingId
    );

    echo json_encode([
        'success'    => true,
        'message_id' => $msgId,
        'sent_at'    => date('Y-m-d H:i:s'),
    ]);
    exit;
}

// GET — list messages for a booking
if ($action === 'list') {
    $bookingId = (int)get('booking_id');
    $since     = get('since'); // ISO datetime for polling
    $limit     = min(100, max(1, (int)get('limit', 50)));

    if (!$bookingId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'booking_id required']);
        exit;
    }

    // Verify access
    $hasAccess = db()->fetch(
        "SELECT b.id FROM bookings b JOIN provider_profiles pp ON pp.id = b.provider_id
         WHERE b.id = ? AND (b.client_id = ? OR pp.user_id = ?)",
        [$bookingId, $userId, $userId]
    );
    if (!$hasAccess) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied']);
        exit;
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
    db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?', [$bookingId, $userId]);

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
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'booking_id required']);
        exit;
    }

    $hasAccess = db()->fetch(
        "SELECT b.id FROM bookings b JOIN provider_profiles pp ON pp.id = b.provider_id
         WHERE b.id = ? AND (b.client_id = ? OR pp.user_id = ?)",
        [$bookingId, $userId, $userId]
    );
    if (!$hasAccess) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Access denied']); exit; }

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

    echo json_encode(['success' => true, 'messages' => $messages]);
    exit;
}

// GET — unread count
if ($action === 'unread_count') {
    $count = unreadMessageCount($userId);
    echo json_encode(['success' => true, 'unread_count' => $count]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid action']);
