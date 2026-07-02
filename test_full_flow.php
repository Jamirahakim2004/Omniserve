<?php
require_once __DIR__ . '/includes/functions.php';

echo "=== Testing Full Payment Flow ===\n\n";

// Reset booking 9 for testing
echo "Stage 1: Reset booking 9 for testing\n";
db()->update(
    "UPDATE bookings SET payment_status = 'unpaid', booking_status = 'confirmed', payment_screenshot = NULL, payment_submitted_at = NULL, payment_confirmed_at = NULL, event_date = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = 9"
);

$booking = db()->fetch('SELECT * FROM bookings WHERE id = 9');
echo "  booking_status: {$booking['booking_status']}\n";
echo "  payment_status: {$booking['payment_status']}\n";
echo "  payment_screenshot: " . ($booking['payment_screenshot'] ?: 'NULL') . "\n";
echo "  event_date: {$booking['event_date']}\n";
echo "✅ Stage 1 complete - Provider should see 'Waiting for client' with locked button\n\n";

// Simulate client submits payment proof
echo "Stage 2: Simulate client submits payment proof\n";
$uploadDir = '/opt/lampp/htdocs/jamila/uploads/payment_proofs/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Create a test image file
$testImage = $uploadDir . 'test_payment.jpg';
file_put_contents($testImage, 'fake image data for testing');
chmod($testImage, 0644);

$relativePath = 'uploads/payment_proofs/test_payment.jpg';
db()->update(
    "UPDATE bookings SET payment_status = 'payment_submitted', payment_screenshot = ?, payment_submitted_at = NOW() WHERE id = 9",
    [$relativePath]
);

$booking = db()->fetch('SELECT * FROM bookings WHERE id = 9');
echo "  payment_status: {$booking['payment_status']}\n";
echo "  payment_screenshot: {$booking['payment_screenshot']}\n";
echo "  File exists: " . (file_exists('/opt/lampp/htdocs/jamila/' . $booking['payment_screenshot']) ? 'YES' : 'NO') . "\n";
echo "✅ Stage 2 complete - Provider should see screenshot and confirm/dispute buttons\n\n";

// Simulate provider confirms payment
echo "Stage 3: Simulate provider confirms payment\n";
db()->update(
    "UPDATE bookings SET payment_status = 'confirmed', booking_status = 'completed', payment_confirmed_at = NOW() WHERE id = 9"
);

$booking = db()->fetch('SELECT * FROM bookings WHERE id = 9');
echo "  booking_status: {$booking['booking_status']}\n";
echo "  payment_status: {$booking['payment_status']}\n";
echo "  payment_confirmed_at: {$booking['payment_confirmed_at']}\n";
echo "✅ Stage 3 complete - Client should see congratulations\n\n";

echo "=== All Stages Complete ===\n";
echo "Now test in browser:\n";
echo "1. provider/booking-detail.php?id=9 - should show 'Booking Completed'\n";
echo "2. client/booking-detail.php?id=9 - should show congratulations banner\n";
