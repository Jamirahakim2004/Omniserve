<?php
require_once __DIR__ . '/includes/functions.php';

echo "=== Checking Earnings Data ===\n\n";

// Check bookings table structure
echo "Bookings table columns:\n";
$columns = db()->fetchAll("DESCRIBE bookings");
foreach ($columns as $col) {
    echo "  {$col['Field']} ({$col['Type']})\n";
}

echo "\n";

// Check completed bookings for providers
echo "Completed bookings with confirmed payments:\n";
$bookings = db()->fetchAll(
    "SELECT b.id, b.provider_id, b.payment_status, b.booking_status, b.agreed_price, b.payment_confirmed_at
     FROM bookings b
     WHERE b.payment_status = 'confirmed'
     ORDER BY b.payment_confirmed_at DESC"
);

if (empty($bookings)) {
    echo "  No confirmed payments found\n";
} else {
    foreach ($bookings as $b) {
        echo "  ID: {$b['id']}, Provider: {$b['provider_id']}, Status: {$b['payment_status']}, Price: {$b['agreed_price']}, Confirmed: {$b['payment_confirmed_at']}\n";
    }
}

echo "\n";

// Check pending payments
echo "Pending payments (payment_submitted):\n";
$pending = db()->fetchAll(
    "SELECT b.id, b.provider_id, b.payment_status, b.agreed_price
     FROM bookings b
     WHERE b.payment_status = 'payment_submitted'"
);

if (empty($pending)) {
    echo "  No pending payments found\n";
} else {
    foreach ($pending as $p) {
        echo "  ID: {$p['id']}, Provider: {$p['provider_id']}, Price: {$p['agreed_price']}\n";
    }
}
