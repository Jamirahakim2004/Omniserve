<?php
require_once __DIR__ . '/includes/functions.php';

echo "=== Testing Booking 9 Payment Flow ===\n\n";

// Current state
$booking = db()->fetch('SELECT * FROM bookings WHERE id = 9');
echo "Current state:\n";
echo "  booking_status: {$booking['booking_status']}\n";
echo "  payment_status: {$booking['payment_status']}\n";
echo "  payment_screenshot: " . ($booking['payment_screenshot'] ?: 'empty') . "\n\n";

// Simulate client submitted proof
echo "Simulating client submitted payment proof...\n";
db()->update(
    "UPDATE bookings SET payment_status = 'payment_submitted', payment_submitted_at = NOW(), payment_screenshot = 'uploads/payment_proofs/test_booking_9.jpg' WHERE id = 9"
);

// Verify update
$booking = db()->fetch('SELECT * FROM bookings WHERE id = 9');
echo "After update:\n";
echo "  booking_status: {$booking['booking_status']}\n";
echo "  payment_status: {$booking['payment_status']}\n";
echo "  payment_screenshot: {$booking['payment_screenshot']}\n";
echo "  payment_submitted_at: {$booking['payment_submitted_at']}\n\n";

echo "✅ SQL simulation complete.\n";
echo "Now reload provider/booking-detail.php?id=9 to verify:\n";
echo "  - Payment screenshot shows\n";
echo "  - Confirm and Dispute buttons show\n";
echo "  - Clicking Confirm should update database and redirect correctly\n";
echo "  - Client should see congratulations banner after confirmation\n";
