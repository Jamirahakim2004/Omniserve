<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user      = currentUser();
$profile   = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

$bookingId = (int)get('id');
$booking   = db()->fetch(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar, u.email AS client_email, u.phone AS client_phone, u.id AS client_user_id
     FROM bookings b JOIN users u ON u.id = b.client_id
     WHERE b.id = ? AND b.provider_id = ?",
    [$bookingId, $pid]
);
if (!$booking) redirect(APP_URL . '/provider/bookings.php');

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'confirm' && $booking['status'] === 'pending') {
        db()->update("UPDATE bookings SET status = 'confirmed' WHERE id = ?", [$bookingId]);
        db()->update('UPDATE provider_profiles SET total_bookings = total_bookings + 1 WHERE id = ?', [$pid]);
        
        // Create consultation appointment
        $appointmentDate = date('Y-m-d', strtotime('+2 days'));
        $appointmentTime = '10:00:00';
        $appointmentCreated = false;
        
        try {
            db()->insert(
                "INSERT INTO consultation_appointments 
                (booking_id, client_id, provider_id, appointment_date, appointment_time, appointment_type, status) 
                VALUES (?, ?, ?, ?, ?, 'physical', 'pending')",
                [$bookingId, $booking['client_user_id'], $pid, $appointmentDate, $appointmentTime]
            );
            $appointmentCreated = true;
        } catch (PDOException $e) {
            error_log('Failed to create consultation appointment for booking ' . $bookingId . ': ' . $e->getMessage());
        }
        
        createNotification($booking['client_user_id'], NOTIF_BOOKING_CONFIRM, 'Booking Confirmed! 🎉',
            "Your booking for \"{$booking['event_title']}\" has been confirmed!",
            APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        
        if ($appointmentCreated) {
            createNotification($booking['client_user_id'], 'consultation_scheduled', 'Consultation Appointment Scheduled',
                "A consultation appointment has been scheduled for " . date('F j, Y', strtotime($appointmentDate)) . " at 10:00 AM.",
                APP_URL . '/client/appointment-detail.php?booking_id=' . $bookingId);
            
            createNotification($user['id'], 'consultation_scheduled', 'Consultation Appointment Scheduled',
                "A consultation appointment has been scheduled for " . date('F j, Y', strtotime($appointmentDate)) . " at 10:00 AM.",
                APP_URL . '/provider/appointment-detail.php?booking_id=' . $bookingId);
            
            flash('success', 'Booking confirmed! Consultation appointment has been scheduled.');
        } else {
            flash('success', 'Booking confirmed! However, the consultation appointment could not be scheduled automatically. Please arrange it manually.');
        }
    }
    if ($action === 'decline' && $booking['status'] === 'pending') {
        db()->update("UPDATE bookings SET status = 'declined', cancelled_by = 'provider', cancellation_reason = ? WHERE id = ?",
            [trim(post('reason')), $bookingId]);
        createNotification($booking['client_user_id'], NOTIF_BOOKING_DECLINE, 'Booking Declined',
            "Your booking was declined.", APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        flash('info', 'Booking declined.');
    }
    if ($action === 'complete' && $booking['status'] === 'confirmed') {
        db()->update("UPDATE bookings SET status = 'completed' WHERE id = ?", [$bookingId]);
        createNotification($booking['client_user_id'], NOTIF_BOOKING_COMPLETE, 'Event Completed ✅',
            "Your event has been marked as completed. Please leave a review!",
            APP_URL . '/client/review.php?booking_id=' . $bookingId);
        flash('success', 'Event marked as completed!');
    }
    if ($action === 'respond_review') {
        $reviewId = (int)post('review_id');
        $response = trim(post('response'));
        if ($reviewId && $response) {
            db()->update('UPDATE reviews SET provider_response = ? WHERE id = ? AND provider_id = ?',
                [$response, $reviewId, $pid]);
            flash('success', 'Response posted.');
        }
        redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
    }
    if ($action === 'message') {
        $msg = trim(post('message_text'));
        if ($msg) {
            db()->insert('INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
                [$bookingId, $user['id'], $booking['client_user_id'], $msg]);
            createNotification($booking['client_user_id'], NOTIF_MESSAGE, 'New Message',
                "{$user['name']} sent a message.", APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        }
    }
    redirect(APP_URL . '/provider/booking-detail.php?id=' . $bookingId);
}

$messages = db()->fetchAll(
    "SELECT m.*, u.name AS sender_name FROM messages m JOIN users u ON u.id = m.sender_id
     WHERE m.booking_id = ? ORDER BY m.created_at ASC",
    [$bookingId]
);
db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?', [$bookingId, $user['id']]);

$payment = db()->fetch('SELECT * FROM payments WHERE booking_id = ? ORDER BY created_at DESC LIMIT 1', [$bookingId]);
$review  = db()->fetch('SELECT * FROM reviews WHERE booking_id = ?', [$bookingId]);

$isDashboard = true;
$pageTitle   = 'Booking ' . $booking['booking_ref'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Booking <code><?= clean($booking['booking_ref']) ?></code></h2>
    <p>From <?= clean($booking['client_name']) ?> · <?= statusBadge($booking['status']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/provider/bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> All Bookings</a>
    <?php if ($booking['status'] === 'pending'): ?>
    <form method="POST" style="display:inline;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="confirm">
      <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> Accept Booking</button>
    </form>
    <button class="btn btn-danger" data-modal-open="declineModal"><i class="fa fa-times"></i> Decline</button>
    <?php endif; ?>
    <?php if ($booking['status'] === 'confirmed' && $booking['event_date'] <= date('Y-m-d')): ?>
    <form method="POST" style="display:inline;" onsubmit="return confirm('Mark this event as completed?')">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="complete">
      <button type="submit" class="btn btn-success"><i class="fa fa-flag-checkered"></i> Mark Complete</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 300px;gap:24px;" class="detail-grid">
  <div>
    <!-- Event info -->
    <div class="card mb-16">
      <div class="card-header"><h4>📅 Event Information</h4></div>
      <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div><div style="font-size:.75rem;color:var(--muted);">Event</div><div style="font-weight:600;"><?= clean($booking['event_title']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Type</div><div style="font-weight:600;"><?= clean($booking['event_type'] ?: '—') ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Date</div><div style="font-weight:600;"><?= dateHuman($booking['event_date']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Time</div><div style="font-weight:600;"><?= timeHuman($booking['event_time']) ?> · <?= $booking['event_duration'] ?>hr</div></div>
          <div style="grid-column:1/-1;"><div style="font-size:.75rem;color:var(--muted);">Location</div><div style="font-weight:600;"><?= clean($booking['event_location']) ?></div></div>
          <?php if ($booking['agreed_price']): ?>
          <div><div style="font-size:.75rem;color:var(--muted);">Agreed Price</div><div style="font-size:1.2rem;font-weight:800;color:var(--primary);"><?= money((float)$booking['agreed_price']) ?></div></div>
          <?php endif; ?>
          <?php if ($booking['requirements']): ?>
          <div style="grid-column:1/-1;">
            <div style="font-size:.75rem;color:var(--muted);">Client Requirements</div>
            <div style="font-size:.9rem;line-height:1.7;background:var(--light);padding:12px;border-radius:var(--radius-sm);margin-top:4px;"><?= nl2br(clean($booking['requirements'])) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Review -->
    <?php if ($review): ?>
    <div class="card mb-16">
      <div class="card-header"><h4>⭐ Client Review</h4></div>
      <div class="card-body">
        <div style="display:flex;gap:12px;margin-bottom:12px;">
          <img src="<?= avatarUrl($booking['client_avatar'],$booking['client_name']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;">
          <div>
            <div style="font-weight:700;"><?= clean($booking['client_name']) ?></div>
            <?= renderStars((float)$review['overall_rating']) ?>
          </div>
        </div>
        <?php if ($review['comment']): ?><p style="font-size:.9rem;line-height:1.7;"><?= clean($review['comment']) ?></p><?php endif; ?>
        <?php if (!$review['provider_response']): ?>
        <div style="margin-top:16px;">
          <form method="POST" id="responseForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="respond_review">
            <input type="hidden" name="review_id" value="<?= $review['id'] ?>">
            <textarea name="response" class="form-control" rows="3" placeholder="Write a response to this review…"></textarea>
            <button type="submit" class="btn btn-primary btn-sm mt-8">Post Response</button>
          </form>
        </div>
        <?php else: ?>
        <div style="background:var(--primary-light);border-radius:var(--radius-sm);padding:12px;margin-top:12px;">
          <p style="font-size:.82rem;font-weight:700;color:var(--primary);margin-bottom:4px;">Your Response:</p>
          <p style="font-size:.88rem;"><?= clean($review['provider_response']) ?></p>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Messages -->
    <div class="card">
      <div class="card-header"><h4>💬 Messages</h4></div>
      <div class="chat-messages" style="max-height:320px;overflow-y:auto;padding:16px;background:var(--light);display:flex;flex-direction:column;gap:10px;" data-booking-id="<?= $bookingId ?>">
        <?php if (empty($messages)): ?>
        <div class="empty-state" style="padding:16px;"><i class="fa fa-comments" style="opacity:.3;"></i><p style="font-size:.85rem;">No messages yet.</p></div>
        <?php else: ?>
        <?php foreach ($messages as $m): ?>
        <div class="msg-bubble <?= $m['sender_id'] == $user['id'] ? 'sent' : 'recv' ?>" data-id="<?= $m['id'] ?>">
          <div class="msg-text"><?= nl2br(clean($m['message'])) ?></div>
          <div class="msg-time"><?= timeAgo($m['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <div class="card-footer">
        <form method="POST" style="display:flex;gap:10px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="message">
          <textarea name="message_text" class="form-control" rows="1" placeholder="Type a reply…" style="resize:none;"></textarea>
          <button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i></button>
        </form>
      </div>
    </div>
  </div>

  <!-- Client sidebar -->
  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>Client Details</h4></div>
      <div class="card-body">
        <div style="text-align:center;margin-bottom:16px;">
          <img src="<?= avatarUrl($booking['client_avatar'],$booking['client_name']) ?>" style="width:72px;height:72px;border-radius:50%;margin:0 auto 10px;object-fit:cover;">
          <div style="font-weight:700;"><?= clean($booking['client_name']) ?></div>
        </div>
        <div style="font-size:.85rem;display:flex;flex-direction:column;gap:8px;">
          <div><i class="fa fa-envelope" style="width:16px;color:var(--primary);"></i> <?= clean($booking['client_email']) ?></div>
          <?php if ($booking['client_phone']): ?>
          <div><i class="fa fa-phone" style="width:16px;color:var(--primary);"></i> <?= clean($booking['client_phone']) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($payment): ?>
    <div class="card">
      <div class="card-header"><h4>Payment</h4></div>
      <div class="card-body" style="font-size:.85rem;">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span style="color:var(--muted);">Amount</span><strong><?= money((float)$payment['amount']) ?></strong></div>
        <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span style="color:var(--muted);">Method</span><span><?= ucfirst(str_replace('_',' ',$payment['payment_method'])) ?></span></div>
        <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Status</span><?= statusBadge($payment['status']) ?></div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Decline Modal -->
<?php if ($booking['status'] === 'pending'): ?>
<div class="modal-overlay" id="declineModal" hidden>
  <div class="modal">
    <div class="modal-header"><h4>Decline Booking</h4><button class="modal-close" data-modal-close>×</button></div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="decline">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Reason for declining</label>
          <textarea name="reason" class="form-control" rows="3" placeholder="e.g., Already booked on that date…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-danger">Decline Booking</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<style>@media(max-width:768px){.detail-grid{grid-template-columns:1fr !important;}}</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
