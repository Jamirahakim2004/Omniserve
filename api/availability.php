<?php
require_once __DIR__ . '/../includes/functions.php';

['user' => $user, 'userId' => $userId] = apiInit('provider');
$profile = getProviderProfile($userId);
if (!$profile) {
    jsonError('Provider profile not found', 403);
}
$pid = (int)$profile['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}

$date   = trim(post('date'));
$status = post('status', 'not_set');
$note   = trim(post('note'));

if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    jsonError('Invalid date format. Use YYYY-MM-DD');
}

// Prevent modifying booked dates
$isBooked = db()->fetch(
    "SELECT id FROM bookings WHERE provider_id = ? AND event_date = ? AND status IN ('pending','confirmed')",
    [$pid, $date]
);
if ($isBooked) {
    jsonError('Cannot modify a date with an existing booking');
}

if (!in_array($status, ['available', 'not_set', 'blocked'], true)) {
    jsonError('Invalid availability status');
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

jsonSuccess([
    'date'   => $date,
    'status' => $status,
]);
