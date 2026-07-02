<?php
// Auto-complete bookings where payment was submitted 48+ hours ago
// and provider has not confirmed or disputed
// Run this via cron: 0 * * * * php /opt/lampp/htdocs/jamila/cron/auto_complete_bookings.php

require_once __DIR__ . '/../includes/functions.php';

// Find bookings where payment was submitted 48+ hours ago
// and provider has not confirmed or disputed
$bookings = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, u.email AS client_email, u.id AS client_user_id,
            p.name AS provider_name, p.email AS provider_email, p.id AS provider_user_id
     FROM bookings b
     JOIN users u ON u.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users p ON p.id = pp.user_id
     WHERE b.payment_status = 'payment_submitted'
     AND b.payment_submitted_at < DATE_SUB(NOW(), INTERVAL 48 HOUR)"
);

$count = 0;
foreach ($bookings as $booking) {
    // Auto-confirm payment
    db()->update(
        "UPDATE bookings SET payment_status = 'confirmed', booking_status = 'completed', payment_confirmed_at = NOW() WHERE id = ?",
        [$booking['id']]
    );
    
    // Notify client
    createNotification(
        $booking['client_user_id'],
        NOTIF_PAYMENT,
        'Payment Auto-Confirmed',
        "Your payment for booking {$booking['booking_ref']} has been automatically confirmed after 48 hours.",
        APP_URL . '/client/payment-success.php?id=' . $booking['id']
    );
    
    // Notify provider
    createNotification(
        $booking['provider_user_id'],
        NOTIF_PAYMENT,
        'Payment Auto-Confirmed',
        "Payment for booking {$booking['booking_ref']} has been automatically confirmed after 48 hours.",
        APP_URL . '/provider/booking-detail.php?id=' . $booking['id']
    );
    
    $count++;
}

// Log the result
error_log("Auto-complete bookings: {$count} bookings auto-confirmed at " . date('Y-m-d H:i:s'));
