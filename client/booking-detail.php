<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user      = currentUser();
$bookingId = (int)get('id');

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, u.email AS provider_email, u.phone AS provider_phone,
            u.id AS provider_user_id, pp.category, pp.city
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ?",
    [$bookingId, $user['id']]
);
if (!$booking) redirect(APP_URL . '/client/my-bookings.php');

// Handle cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'cancel') {
    verifyCsrf();
    if (in_array($booking['status'], ['pending', 'confirmed'])) {
        db()->update(
            "UPDATE bookings SET status = 'cancelled', cancelled_by = 'client', cancellation_reason = ? WHERE id = ?",
            [trim(post('reason')), $bookingId]
        );
        createNotification($booking['provider_user_id'], NOTIF_BOOKING_CANCEL, 'Booking Cancelled',
            "Client {$user['name']} cancelled booking {$booking['booking_ref']}.",
            APP_URL . '/provider/booking-detail.php?id=' . $bookingId
        );
        flash('info', 'Booking has been cancelled.');
        redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId);
    }
}

// Payment
$payment = db()->fetch('SELECT * FROM payments WHERE booking_id = ? ORDER BY created_at DESC LIMIT 1', [$bookingId]);
// Review
$review  = db()->fetch('SELECT * FROM reviews WHERE booking_id = ?', [$bookingId]);

// Messages (last 10)
$messages = db()->fetchAll(
    "SELECT m.*, u.name AS sender_name, u.avatar AS sender_avatar FROM messages m
     JOIN users u ON u.id = m.sender_id
     WHERE m.booking_id = ? ORDER BY m.created_at ASC LIMIT 50",
    [$bookingId]
);

// Send message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'message') {
    verifyCsrf();
    $msg = trim(post('message_text'));
    if ($msg) {
        db()->insert(
            'INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
            [$bookingId, $user['id'], $booking['provider_user_id'], $msg]
        );
        createNotification($booking['provider_user_id'], NOTIF_MESSAGE, 'New Message',
            "{$user['name']} sent you a message about booking {$booking['booking_ref']}.",
            APP_URL . '/provider/booking-detail.php?id=' . $bookingId
        );
        redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId . '#messages');
    }
}

// Mark messages as read
db()->update('UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?', [$bookingId, $user['id']]);

$isDashboard = true;
$pageTitle   = 'Booking ' . $booking['booking_ref'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Booking <code><?= clean($booking['booking_ref']) ?></code></h2>
    <p><?= dateHuman($booking['created_at']) ?> · <?= statusBadge($booking['status']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/my-bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> Back</a>
    <?php if ($booking['status'] === 'completed' && !$review): ?>
    <a href="<?= APP_URL ?>/client/review.php?booking_id=<?= $bookingId ?>" class="btn btn-secondary"><i class="fa fa-star"></i> Leave Review</a>
    <?php endif; ?>
    <?php if (in_array($booking['status'], ['pending','confirmed'])): ?>
    <button class="btn btn-danger" data-modal-open="cancelModal"><i class="fa fa-times"></i> Cancel</button>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 320px;gap:24px;" class="detail-grid">
  <!-- Main -->
  <div>
    <!-- Event details -->
    <div class="card mb-16">
      <div class="card-header"><h4>📅 Event Details</h4></div>
      <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
          <div><div style="font-size:.78rem;color:var(--muted);">Event Title</div><div style="font-weight:600;"><?= clean($booking['event_title']) ?></div></div>
          <div><div style="font-size:.78rem;color:var(--muted);">Event Type</div><div style="font-weight:600;"><?= clean($booking['event_type'] ?: '—') ?></div></div>
          <div><div style="font-size:.78rem;color:var(--muted);">Date</div><div style="font-weight:600;"><?= dateHuman($booking['event_date']) ?></div></div>
          <div><div style="font-size:.78rem;color:var(--muted);">Time</div><div style="font-weight:600;"><?= timeHuman($booking['event_time']) ?> · <?= $booking['event_duration'] ?> hr(s)</div></div>
          <div style="grid-column:1/-1;"><div style="font-size:.78rem;color:var(--muted);">Location</div><div style="font-weight:600;"><?= clean($booking['event_location']) ?></div></div>
          <?php if ($booking['requirements']): ?>
          <div style="grid-column:1/-1;"><div style="font-size:.78rem;color:var(--muted);">Special Requirements</div><div style="line-height:1.7;font-size:.9rem;"><?= nl2br(clean($booking['requirements'])) ?></div></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Messages -->
    <div class="card" id="messages">
      <div class="card-header"><h4>💬 Messages</h4></div>
      <div class="chat-messages" style="max-height:360px;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:10px;background:var(--light);" data-booking-id="<?= $bookingId ?>">
        <?php if (empty($messages)): ?>
        <div class="empty-state" style="padding:20px;"><i class="fa fa-comments" style="font-size:1.5rem;display:block;margin-bottom:8px;opacity:.4;"></i><p style="font-size:.88rem;">No messages yet. Start the conversation!</p></div>
        <?php else: ?>
        <?php foreach ($messages as $m): ?>
        <div class="msg-bubble <?= $m['sender_id'] == $user['id'] ? 'sent' : 'recv' ?>" data-id="<?= $m['id'] ?>">
          <div class="msg-text"><?= nl2br(clean($m['message'])) ?></div>
          <div class="msg-time"><?= timeAgo($m['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if (in_array($booking['status'], ['pending','confirmed','completed'])): ?>
      <div class="card-footer">
        <form method="POST" style="display:flex;gap:10px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="message">
          <textarea name="message_text" class="form-control" rows="1" placeholder="Type a message…" style="resize:none;"></textarea>
          <button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i></button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Sidebar -->
  <div>
    <!-- Provider card -->
    <div class="card mb-16">
      <div class="card-header"><h4>Provider</h4></div>
      <div class="card-body" style="display:flex;gap:12px;align-items:center;">
        <img src="<?= avatarUrl($booking['provider_avatar'], $booking['provider_name']) ?>" style="width:52px;height:52px;border-radius:50%;object-fit:cover;">
        <div>
          <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $booking['provider_id'] ?>" style="font-weight:700;"><?= clean($booking['provider_name']) ?></a>
          <div style="font-size:.82rem;color:var(--muted);"><?= categoryLabel($booking['category']) ?></div>
          <?php if ($booking['city']): ?><div style="font-size:.82rem;color:var(--muted);"><i class="fa fa-map-marker-alt"></i> <?= clean($booking['city']) ?></div><?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Financial -->
    <div class="card mb-16">
      <div class="card-header"><h4>💰 Payment Summary</h4></div>
      <div class="card-body">
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:.9rem;"><span style="color:var(--muted);">Agreed Price</span><strong><?= $booking['agreed_price'] ? money((float)$booking['agreed_price']) : 'TBD' ?></strong></div>
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:.9rem;"><span style="color:var(--muted);">Deposit Required</span><strong><?= $booking['deposit_amount'] ? money((float)$booking['deposit_amount']) : '—' ?></strong></div>
        <?php if ($payment): ?>
        <div class="divider"></div>
        <div style="display:flex;justify-content:space-between;margin-bottom:4px;font-size:.9rem;"><span style="color:var(--muted);">Paid</span><strong style="color:var(--success);"><?= money((float)$payment['amount']) ?></strong></div>
        <div style="font-size:.78rem;color:var(--muted);">via <?= ucfirst(str_replace('_',' ',$payment['payment_method'])) ?> · <?= timeAgo($payment['created_at']) ?></div>
        <?php endif; ?>
        <?php if ($booking['status'] === 'confirmed' && !$payment): ?>
        <div class="divider"></div>
        <a href="<?= APP_URL ?>/client/payment.php?booking_id=<?= $bookingId ?>" class="btn btn-secondary btn-block">Pay Deposit Now</a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Timeline -->
    <div class="card">
      <div class="card-header"><h4>📌 Status Timeline</h4></div>
      <div class="card-body">
        <div style="display:flex;flex-direction:column;gap:12px;">
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <div style="width:10px;height:10px;border-radius:50%;background:var(--success);margin-top:5px;flex-shrink:0;"></div>
            <div><div style="font-size:.85rem;font-weight:600;">Request Submitted</div><div style="font-size:.78rem;color:var(--muted);"><?= timeAgo($booking['created_at']) ?></div></div>
          </div>
          <?php if (in_array($booking['status'], ['confirmed','completed'])): ?>
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <div style="width:10px;height:10px;border-radius:50%;background:var(--success);margin-top:5px;flex-shrink:0;"></div>
            <div><div style="font-size:.85rem;font-weight:600;">Booking Confirmed</div><div style="font-size:.78rem;color:var(--muted);"><?= timeAgo($booking['updated_at']) ?></div></div>
          </div>
          <?php endif; ?>
          <?php if ($booking['status'] === 'declined'): ?>
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <div style="width:10px;height:10px;border-radius:50%;background:var(--danger);margin-top:5px;flex-shrink:0;"></div>
            <div><div style="font-size:.85rem;font-weight:600;">Booking Declined</div><?php if ($booking['cancellation_reason']): ?><div style="font-size:.78rem;color:var(--muted);"><?= clean($booking['cancellation_reason']) ?></div><?php endif; ?></div>
          </div>
          <?php endif; ?>
          <?php if ($booking['status'] === 'cancelled'): ?>
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <div style="width:10px;height:10px;border-radius:50%;background:var(--danger);margin-top:5px;flex-shrink:0;"></div>
            <div><div style="font-size:.85rem;font-weight:600;">Cancelled by <?= ucfirst($booking['cancelled_by']) ?></div><?php if ($booking['cancellation_reason']): ?><div style="font-size:.78rem;color:var(--muted);"><?= clean($booking['cancellation_reason']) ?></div><?php endif; ?></div>
          </div>
          <?php endif; ?>
          <?php if ($booking['status'] === 'completed'): ?>
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <div style="width:10px;height:10px;border-radius:50%;background:var(--info);margin-top:5px;flex-shrink:0;"></div>
            <div><div style="font-size:.85rem;font-weight:600;">Event Completed ✅</div></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Cancel Modal -->
<?php if (in_array($booking['status'], ['pending','confirmed'])): ?>
<div class="modal-overlay" id="cancelModal" hidden>
  <div class="modal">
    <div class="modal-header">
      <h4>Cancel Booking</h4>
      <button class="modal-close" data-modal-close>×</button>
    </div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="cancel">
      <div class="modal-body">
        <div class="alert alert-warning">Are you sure you want to cancel this booking? This action cannot be undone.</div>
        <div class="form-group">
          <label class="form-label">Reason for cancellation (optional)</label>
          <textarea name="reason" class="form-control" rows="3" placeholder="Please let us know why you're cancelling…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-modal-close>Keep Booking</button>
        <button type="submit" class="btn btn-danger">Yes, Cancel Booking</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<style>
@media(max-width:768px){ .detail-grid{ grid-template-columns:1fr !important; } }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
