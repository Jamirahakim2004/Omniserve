<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

$bookingId = (int)get('id');
$booking   = db()->fetch(
    "SELECT b.*,
            uc.name AS client_name, uc.email AS client_email, uc.phone AS client_phone, uc.avatar AS client_avatar,
            up.name AS provider_name, up.email AS provider_email, up.phone AS provider_phone, up.avatar AS provider_avatar,
            pp.category, pp.city
     FROM bookings b
     JOIN users uc ON uc.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users up ON up.id = pp.user_id
     WHERE b.id = ?",
    [$bookingId]
);
if (!$booking) redirect(APP_URL . '/admin/bookings.php');

// Admin can force-complete or cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'force_complete') {
        db()->update("UPDATE bookings SET status = 'completed', admin_note = ? WHERE id = ?", [trim(post('note')), $bookingId]);
        flash('success', 'Booking marked as completed.');
    }
    if ($action === 'force_cancel') {
        db()->update("UPDATE bookings SET status = 'cancelled', cancelled_by = 'admin', cancellation_reason = ?, admin_note = ? WHERE id = ?",
            [trim(post('reason')), trim(post('note')), $bookingId]);
        flash('success', 'Booking cancelled by admin.');
    }
    if ($action === 'add_note') {
        db()->update('UPDATE bookings SET admin_note = ? WHERE id = ?', [trim(post('note')), $bookingId]);
        flash('success', 'Note saved.');
    }
    redirect(APP_URL . '/admin/booking-detail.php?id=' . $bookingId);
}

// Load full thread
$messages = db()->fetchAll(
    "SELECT m.*, u.name AS sender_name, u.avatar AS sender_avatar FROM messages m
     JOIN users u ON u.id = m.sender_id
     WHERE m.booking_id = ? ORDER BY m.created_at ASC",
    [$bookingId]
);
$payment = db()->fetch('SELECT * FROM payments WHERE booking_id = ? ORDER BY created_at DESC LIMIT 1', [$bookingId]);
$review  = db()->fetch('SELECT r.*, u.name AS client_name FROM reviews r JOIN users u ON u.id = r.client_id WHERE r.booking_id = ?', [$bookingId]);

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
    <a href="<?= APP_URL ?>/admin/bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> Back</a>
    <?php if ($booking['status'] === 'confirmed'): ?>
    <button class="btn btn-success" data-modal-open="completeModal"><i class="fa fa-flag-checkered"></i> Mark Complete</button>
    <?php endif; ?>
    <?php if (in_array($booking['status'], ['pending','confirmed'])): ?>
    <button class="btn btn-danger" data-modal-open="cancelModal"><i class="fa fa-ban"></i> Cancel</button>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;" class="admin-detail-top">
  <!-- Client -->
  <div class="card">
    <div class="card-header"><h4>👤 Client</h4></div>
    <div class="card-body" style="display:flex;gap:14px;align-items:center;">
      <img src="<?= avatarUrl($booking['client_avatar'],$booking['client_name']) ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;">
      <div style="font-size:.88rem;">
        <div style="font-weight:700;font-size:1rem;"><?= clean($booking['client_name']) ?></div>
        <div><i class="fa fa-envelope" style="color:var(--primary);width:16px;"></i> <?= clean($booking['client_email']) ?></div>
        <?php if ($booking['client_phone']): ?><div><i class="fa fa-phone" style="color:var(--primary);width:16px;"></i> <?= clean($booking['client_phone']) ?></div><?php endif; ?>
        <a href="<?= APP_URL ?>/admin/users.php?q=<?= urlencode($booking['client_email']) ?>" class="btn btn-ghost btn-sm mt-8">View User</a>
      </div>
    </div>
  </div>
  <!-- Provider -->
  <div class="card">
    <div class="card-header"><h4>🎤 Provider</h4></div>
    <div class="card-body" style="display:flex;gap:14px;align-items:center;">
      <img src="<?= avatarUrl($booking['provider_avatar'],$booking['provider_name']) ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;">
      <div style="font-size:.88rem;">
        <div style="font-weight:700;font-size:1rem;"><?= clean($booking['provider_name']) ?></div>
        <div><i class="fa fa-tag" style="color:var(--secondary);width:16px;"></i> <?= categoryLabel($booking['category']) ?></div>
        <div><i class="fa fa-envelope" style="color:var(--primary);width:16px;"></i> <?= clean($booking['provider_email']) ?></div>
        <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $booking['provider_id'] ?>" class="btn btn-ghost btn-sm mt-8" target="_blank">View Profile</a>
      </div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:24px;" class="admin-detail-grid">
  <!-- Main -->
  <div>
    <!-- Event details -->
    <div class="card mb-16">
      <div class="card-header"><h4>📅 Event Details</h4></div>
      <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div><div style="font-size:.75rem;color:var(--muted);">Event Title</div><div style="font-weight:600;"><?= clean($booking['event_title']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Type</div><div style="font-weight:600;"><?= clean($booking['event_type'] ?: '—') ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Date</div><div style="font-weight:600;"><?= dateHuman($booking['event_date']) ?></div></div>
          <div><div style="font-size:.75rem;color:var(--muted);">Time / Duration</div><div style="font-weight:600;"><?= timeHuman($booking['event_time']) ?> · <?= $booking['event_duration'] ?>hr</div></div>
          <div style="grid-column:1/-1;"><div style="font-size:.75rem;color:var(--muted);">Location</div><div style="font-weight:600;"><?= clean($booking['event_location']) ?></div></div>
          <?php if ($booking['requirements']): ?><div style="grid-column:1/-1;"><div style="font-size:.75rem;color:var(--muted);">Requirements</div><div style="font-size:.9rem;line-height:1.7;"><?= nl2br(clean($booking['requirements'])) ?></div></div><?php endif; ?>
          <?php if ($booking['cancellation_reason']): ?><div style="grid-column:1/-1;"><div style="font-size:.75rem;color:var(--danger);">Cancellation Reason</div><div style="font-size:.9rem;color:var(--danger);"><?= clean($booking['cancellation_reason']) ?></div></div><?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Messages -->
    <div class="card mb-16">
      <div class="card-header"><h4>💬 Message Thread</h4></div>
      <?php if (empty($messages)): ?>
      <div class="empty-state" style="padding:20px;"><i class="fa fa-comments"></i><p>No messages.</p></div>
      <?php else: ?>
      <div style="max-height:360px;overflow-y:auto;padding:16px;background:var(--light);display:flex;flex-direction:column;gap:10px;">
        <?php foreach ($messages as $m): ?>
        <div style="display:flex;gap:10px;align-items:flex-start;">
          <img src="<?= avatarUrl($m['sender_avatar'],$m['sender_name']) ?>" style="width:30px;height:30px;border-radius:50%;object-fit:cover;flex-shrink:0;">
          <div style="background:#fff;padding:8px 12px;border-radius:8px;flex:1;box-shadow:0 1px 3px rgba(0,0,0,.05);">
            <div style="font-size:.75rem;color:var(--muted);margin-bottom:4px;"><strong><?= clean($m['sender_name']) ?></strong> · <?= timeAgo($m['created_at']) ?></div>
            <div style="font-size:.88rem;"><?= nl2br(clean($m['message'])) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- Review -->
    <?php if ($review): ?>
    <div class="card">
      <div class="card-header"><h4>⭐ Review</h4></div>
      <div class="card-body">
        <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;">
          <span style="font-weight:700;"><?= clean($review['client_name']) ?></span>
          <?= renderStars((float)$review['overall_rating']) ?>
          <span style="font-size:.8rem;color:var(--muted);"><?= timeAgo($review['created_at']) ?></span>
          <?php if (!$review['is_approved']): ?><span class="badge badge-warning">Pending Moderation</span><?php endif; ?>
        </div>
        <?php if ($review['comment']): ?><p style="font-size:.9rem;line-height:1.7;"><?= clean($review['comment']) ?></p><?php endif; ?>
        <?php if (!$review['is_approved']): ?>
        <div style="margin-top:12px;display:flex;gap:8px;">
          <a href="?id=<?= $bookingId ?>&review_action=approve&review_id=<?= $review['id'] ?>&csrf=<?= csrfToken() ?>" class="btn btn-success btn-sm" onclick="return confirm('Approve this review?')">Approve</a>
          <a href="?id=<?= $bookingId ?>&review_action=reject&review_id=<?= $review['id'] ?>&csrf=<?= csrfToken() ?>" class="btn btn-danger btn-sm" onclick="return confirm('Reject this review?')">Reject</a>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Sidebar -->
  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>💰 Financial</h4></div>
      <div class="card-body" style="font-size:.88rem;">
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Agreed Price</span><strong><?= $booking['agreed_price'] ? money((float)$booking['agreed_price']) : 'TBD' ?></strong></div>
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Deposit</span><strong><?= $booking['deposit_amount'] ? money((float)$booking['deposit_amount']) : '—' ?></strong></div>
        <?php if ($booking['agreed_price']): ?>
        <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Platform Commission (<?= (int)(COMMISSION_RATE*100) ?>%)</span><strong style="color:var(--primary);"><?= money((float)$booking['agreed_price'] * COMMISSION_RATE) ?></strong></div>
        <?php endif; ?>
        <?php if ($payment): ?>
        <div class="divider"></div>
        <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Paid</span><strong style="color:var(--success);"><?= money((float)$payment['amount']) ?></strong></div>
        <div style="font-size:.75rem;color:var(--muted);margin-top:4px;">via <?= ucfirst(str_replace('_',' ',$payment['payment_method'])) ?> · <?= $payment['status'] ?></div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Admin note -->
    <div class="card">
      <div class="card-header"><h4>🗒 Admin Note</h4></div>
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_note">
          <textarea name="note" class="form-control" rows="4" placeholder="Internal notes about this booking…" style="margin-bottom:12px;"><?= clean($booking['admin_note'] ?? '') ?></textarea>
          <button type="submit" class="btn btn-primary btn-sm btn-block">Save Note</button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Complete Modal -->
<?php if ($booking['status'] === 'confirmed'): ?>
<div class="modal-overlay" id="completeModal" hidden>
  <div class="modal">
    <div class="modal-header"><h4>Mark as Completed</h4><button class="modal-close" data-modal-close>×</button></div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="force_complete">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Admin Note (optional)</label>
          <textarea name="note" class="form-control" rows="3" placeholder="Reason for manual completion…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-success">Mark Complete</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Cancel Modal -->
<?php if (in_array($booking['status'], ['pending','confirmed'])): ?>
<div class="modal-overlay" id="cancelModal" hidden>
  <div class="modal">
    <div class="modal-header"><h4>Cancel Booking</h4><button class="modal-close" data-modal-close>×</button></div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="force_cancel">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Reason for cancellation</label>
          <textarea name="reason" class="form-control" rows="3"></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Admin Note</label>
          <textarea name="note" class="form-control" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-danger">Cancel Booking</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<style>@media(max-width:900px){.admin-detail-top,.admin-detail-grid{grid-template-columns:1fr !important;}}</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
