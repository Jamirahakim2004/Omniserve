<?php
require_once __DIR__ . '/includes/functions.php';

$bookingId = 9;

$booking = db()->fetch(
    "SELECT b.*, u.name as client_name, u.email as client_email
     FROM bookings b
     JOIN users u ON b.client_id = u.id
     WHERE b.id = ?",
    [$bookingId]
);

if ($booking) {
    echo "=== Booking ID 9 Found ===\n\n";
    foreach ($booking as $key => $value) {
        echo "$key: $value\n";
    }
} else {
    echo "Booking ID 9 not found\n";
}
