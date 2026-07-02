<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    flash('error', 'Invalid request method.');
    redirect(APP_URL . '/provider/bookings.php');
}

verifyCsrf();

$bookingId = (int)post('booking_id');
$action    = post('action');

// Security: verify logged in provider owns this booking
$booking = db()->fetch(
    'SELECT b.*, u.name AS client_name FROM bookings b JOIN users u ON u.id = b.client_id WHERE b.id = ? AND b.provider_id = ?',
    [$bookingId, $pid]
);

if (!$booking) {
    flash('error', 'Booking not found or you do not have permission to access it.');
    redirect(APP_URL . '/provider/bookings.php');
}

if ($action === 'confirm') {
    if ($booking['payment_status'] !== 'payment_submitted') {
        flash('error', 'Payment has already been processed.');
        redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
    }

    db()->update(
        "UPDATE bookings SET payment_status = 'confirmed', booking_status = 'completed', payment_confirmed_at = NOW() WHERE id = ? AND provider_id = ?",
        [$bookingId, $pid]
    );

    createNotification($booking['client_id'], NOTIF_PAYMENT, 'Payment Confirmed! 🎉',
        "Your payment has been confirmed! Your event is now complete. Thank you for using Omniserve!",
        APP_URL . '/client/payment-success.php?id=' . $bookingId
    );

    flash('success', 'Payment confirmed successfully!');
    redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
}

if ($action === 'dispute') {
    if ($booking['payment_status'] !== 'payment_submitted') {
        flash('error', 'Payment has already been processed.');
        redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
    }

    db()->update(
        "UPDATE bookings SET payment_status = 'disputed' WHERE id = ? AND provider_id = ?",
        [$bookingId, $pid]
    );

    createNotification($booking['client_id'], NOTIF_PAYMENT, 'Payment Disputed ⚠️',
        "Provider could not confirm your payment. Please contact support or resubmit your proof.",
        APP_URL . '/client/booking-detail.php?id=' . $bookingId
    );

    flash('info', 'Payment disputed. Client has been notified.');
    redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
}

// If no valid action, redirect back
flash('error', 'Invalid action.');
redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
