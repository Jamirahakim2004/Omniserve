<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (!isLoggedIn() || !isProvider()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Provider profile not found']);
    exit;
}
$pid = (int)$profile['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$date   = trim(post('date'));
$status = post('status', 'not_set');
$note   = trim(post('note'));

if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid date format. Use YYYY-MM-DD']);
    exit;
}

// Prevent modifying booked dates
$isBooked = db()->fetch(
    "SELECT id FROM bookings WHERE provider_id = ? AND event_date = ? AND status IN ('pending','confirmed')",
    [$pid, $date]
);
if ($isBooked) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Cannot modify a date with an existing booking']);
    exit;
}

if (!in_array($status, ['available', 'not_set', 'blocked'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid availability status']);
    exit;
}

$existing = db()->fetch('SELECT id FROM provider_availability WHERE provider_id = ? AND avail_date = ?', [$pid, $date]);
if ($status === 'not_set') {
    if ($existing) {
        db()->update('DELETE FROM provider_availability WHERE provider_id = ? AND avail_date = ?', [$pid, $date]);
    }
} else {
    $isAvailable = $status === 'available' ? 1 : 0;
    if ($existing) {
        db()->update('UPDATE provider_availability SET is_available = ?, note = ? WHERE provider_id = ? AND avail_date = ?',
            [$isAvailable, $note, $pid, $date]);
    } else {
        db()->insert('INSERT INTO provider_availability (provider_id, avail_date, is_available, note) VALUES (?,?,?,?)',
            [$pid, $date, $isAvailable, $note]);
    }
}

echo json_encode([
    'success' => true,
    'date'    => $date,
    'status'  => $status,
]);
