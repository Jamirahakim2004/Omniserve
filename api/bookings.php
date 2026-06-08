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
$method = $_SERVER['REQUEST_METHOD'];
$action = get('action', 'list');

// ── GET: list or single booking ─────────────────────────────────────────────
if ($method === 'GET') {
    if ($action === 'get') {
        $bookingId = (int)get('id');
        $booking   = db()->fetch(
            "SELECT b.*, uc.name AS client_name, up.name AS provider_name, pp.category
             FROM bookings b
             JOIN users uc ON uc.id = b.client_id
             JOIN provider_profiles pp ON pp.id = b.provider_id
             JOIN users up ON up.id = pp.user_id
             WHERE b.id = ? AND (b.client_id = ? OR pp.user_id = ?)",
            [$bookingId, $userId, $userId]
        );
        if (!$booking) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Booking not found']);
            exit;
        }
        echo json_encode(['success' => true, 'booking' => $booking]);
        exit;
    }

    // List bookings for the current user
    $status = get('status', 'all');
    $page   = max(1, (int)get('page', 1));
    $limit  = min(50, max(1, (int)get('limit', 10)));
    $offset = ($page - 1) * $limit;

    if (isClient()) {
        $where  = 'b.client_id = ?';
        $params = [$userId];
    } elseif (isProvider()) {
        $profile = getProviderProfile($userId);
        if (!$profile) { echo json_encode(['success' => true, 'bookings' => [], 'total' => 0]); exit; }
        $where  = 'b.provider_id = ?';
        $params = [(int)$profile['id']];
    } else {
        $where  = '1=1';
        $params = [];
    }

    if ($status !== 'all' && array_key_exists($status, BOOKING_STATUSES)) {
        $where   .= ' AND b.status = ?';
        $params[] = $status;
    }

    $total    = db()->count('bookings b', $where, $params);
    $bookings = db()->fetchAll(
        "SELECT b.id, b.booking_ref, b.event_title, b.event_date, b.event_time,
                b.event_duration, b.event_location, b.event_type, b.agreed_price,
                b.deposit_amount, b.status, b.created_at,
                uc.name AS client_name, uc.avatar AS client_avatar,
                up.name AS provider_name, up.avatar AS provider_avatar, pp.category
         FROM bookings b
         JOIN users uc ON uc.id = b.client_id
         JOIN provider_profiles pp ON pp.id = b.provider_id
         JOIN users up ON up.id = pp.user_id
         WHERE {$where}
         ORDER BY b.created_at DESC
         LIMIT {$limit} OFFSET {$offset}",
        $params
    );

    foreach ($bookings as &$b) {
        $b['client_avatar_url']   = avatarUrl($b['client_avatar'], $b['client_name']);
        $b['provider_avatar_url'] = avatarUrl($b['provider_avatar'], $b['provider_name']);
        $b['category_label']      = categoryLabel($b['category']);
        $b['event_date_human']    = dateHuman($b['event_date']);
        $b['event_time_human']    = timeHuman($b['event_time']);
    }

    echo json_encode([
        'success'  => true,
        'total'    => $total,
        'page'     => $page,
        'limit'    => $limit,
        'pages'    => (int)ceil($total / $limit),
        'bookings' => $bookings,
    ]);
    exit;
}

// ── POST: update booking status ─────────────────────────────────────────────
if ($method === 'POST') {
    $raw    = file_get_contents('php://input');
    $data   = json_decode($raw, true) ?: $_POST;
    $action = $data['action'] ?? '';
    $bookingId = (int)($data['booking_id'] ?? 0);

    if (!$bookingId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'booking_id required']);
        exit;
    }

    if ($action === 'cancel') {
        $booking = db()->fetch('SELECT * FROM bookings WHERE id = ? AND client_id = ?', [$bookingId, $userId]);
        if (!$booking || !in_array($booking['status'], ['pending','confirmed'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Cannot cancel this booking']);
            exit;
        }
        $reason = trim($data['reason'] ?? '');
        db()->update("UPDATE bookings SET status='cancelled', cancelled_by='client', cancellation_reason=? WHERE id=?", [$reason, $bookingId]);

        $pu = db()->fetch('SELECT pp.user_id FROM provider_profiles pp WHERE pp.id = ?', [$booking['provider_id']]);
        if ($pu) createNotification($pu['user_id'], NOTIF_BOOKING_CANCEL, 'Booking Cancelled',
            "{$user['name']} cancelled booking {$booking['booking_ref']}.",
            APP_URL . '/provider/booking-detail.php?id=' . $bookingId);

        echo json_encode(['success' => true, 'message' => 'Booking cancelled']);
        exit;
    }

    if ($action === 'confirm' && isProvider()) {
        $profile = getProviderProfile($userId);
        $booking = $profile ? db()->fetch('SELECT * FROM bookings WHERE id = ? AND provider_id = ? AND status = ?', [$bookingId, $profile['id'], 'pending']) : null;
        if (!$booking) { http_response_code(403); echo json_encode(['success' => false, 'message' => 'Not allowed']); exit; }
        db()->update("UPDATE bookings SET status='confirmed' WHERE id=?", [$bookingId]);
        db()->update('UPDATE provider_profiles SET total_bookings = total_bookings + 1 WHERE id = ?', [$profile['id']]);
        createNotification($booking['client_id'], NOTIF_BOOKING_CONFIRM, 'Booking Confirmed! 🎉',
            "Your booking for \"{$booking['event_title']}\" is confirmed!",
            APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        echo json_encode(['success' => true, 'message' => 'Booking confirmed']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action or insufficient permissions']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed']);
