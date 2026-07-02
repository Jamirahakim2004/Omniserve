<?php
// Auto-update booking status to 'in_progress' when event start time is reached
// Run this via cron: */5 * * * * php /opt/lampp/htdocs/jamila/cron/auto_update_in_progress.php

require_once __DIR__ . '/../includes/functions.php';

// Find confirmed bookings where event date/time has arrived
// but status is still 'confirmed' (not yet in_progress, completed, or cancelled)
$bookings = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, u.email AS client_email, u.id AS client_user_id,
            p.name AS provider_name, p.email AS provider_email, p.id AS provider_user_id
     FROM bookings b
     JOIN users u ON u.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users p ON p.id = pp.user_id
     WHERE b.booking_status = 'confirmed'
     AND CONCAT(b.event_date, ' ', b.event_time) <= NOW()"
);

$count = 0;
foreach ($bookings as $booking) {
    // Update status to in_progress
    db()->update(
        "UPDATE bookings SET booking_status = 'in_progress' WHERE id = ?",
        [$booking['id']]
    );
    
    // Notify client
    createNotification(
        $booking['client_user_id'],
        NOTIF_BOOKING_CONFIRM,
        'Event Started',
        "Your event '{$booking['event_title']}' has started. Status updated to 'In Progress'.",
        APP_URL . '/client/booking-detail.php?id=' . $booking['id']
    );
    
    // Notify provider
    createNotification(
        $booking['provider_user_id'],
        NOTIF_BOOKING_CONFIRM,
        'Event Started',
        "Event '{$booking['event_title']}' has started. Status updated to 'In Progress'.",
        APP_URL . '/provider/booking-detail.php?id=' . $booking['id']
    );
    
    $count++;
}

// Log the result
error_log("Auto-update in_progress: {$count} bookings updated to 'in_progress' at " . date('Y-m-d H:i:s'));
