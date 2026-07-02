<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

$status = get('status', 'all');
$page   = max(1, (int)get('page', 1));

$where  = ['b.provider_id = ?'];
$params = [$pid];
if ($status !== 'all' && array_key_exists($status, BOOKING_STATUSES)) {
    $where[] = 'b.booking_status = ?';
    $params[] = $status;
}
$whereStr = implode(' AND ', $where);

$total     = db()->count('bookings b', $whereStr, $params);
$paginData = paginate($total, 12, $page, APP_URL . '/provider/bookings.php?status=' . $status);

$bookings = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar, u.email AS client_email
     FROM bookings b JOIN users u ON u.id = b.client_id
     WHERE {$whereStr}
     ORDER BY FIELD(b.booking_status,'pending','confirmed','completed','cancelled'), b.event_date ASC
     LIMIT 12 OFFSET " . $paginData['offset'],
    $params
);

// Counts
$counts = [];
foreach (['all','pending','confirmed','completed','cancelled'] as $s) {
    $w = $s === 'all' ? 'provider_id = ?' : 'provider_id = ? AND booking_status = ?';
    $p = $s === 'all' ? [$pid] : [$pid, $s];
    $counts[$s] = db()->count('bookings', $w, $p);
}

// Handle accept/decline
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action    = post('action');
    $bookingId = (int)post('booking_id');
    $booking   = db()->fetch('SELECT * FROM bookings WHERE id = ? AND provider_id = ?', [$bookingId, $pid]);

    if ($booking && $action === 'confirm' && $booking['booking_status'] === 'pending') {
        db()->update("UPDATE bookings SET booking_status = 'confirmed' WHERE id = ?", [$bookingId]);
        db()->update('UPDATE provider_profiles SET total_bookings = total_bookings + 1 WHERE id = ?', [$pid]);
        createNotification($booking['client_id'], NOTIF_BOOKING_CONFIRM, 'Booking Confirmed! 🎉',
            "Your booking for \"{$booking['event_title']}\" has been confirmed by the provider.",
            APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        flash('success', 'Booking confirmed! The client has been notified.');
    }

    if ($booking && $action === 'decline' && $booking['booking_status'] === 'pending') {
        $reason = trim(post('reason'));
        db()->update("UPDATE bookings SET booking_status = 'cancelled', cancelled_by = 'provider', cancellation_reason = ? WHERE id = ?", [$reason, $bookingId]);
        createNotification($booking['client_id'], NOTIF_BOOKING_DECLINE, 'Booking Declined',
            "Unfortunately, your booking for \"{$booking['event_title']}\" was declined.",
            APP_URL . '/client/booking-detail.php?id=' . $bookingId);
        flash('info', 'Booking declined. The client has been notified.');
    }

    if ($booking && $action === 'complete' && $booking['booking_status'] === 'confirmed') {
        db()->update("UPDATE bookings SET booking_status = 'completed' WHERE id = ?", [$bookingId]);
        createNotification($booking['client_id'], NOTIF_BOOKING_COMPLETE, 'Event Completed ✅',
            "Your event \"{$booking['event_title']}\" has been marked as completed. Please leave a review!",
            APP_URL . '/client/review.php?booking_id=' . $bookingId);
        flash('success', 'Event marked as completed!');
    }

    redirect(APP_URL . '/provider/bookings.php?status=' . $status);
}

$isDashboard = true;
$pageTitle   = 'Bookings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Booking Management</h2><p>Review requests, confirm bookings, and manage your event schedule.</p></div>
</div>

<!-- Status tabs -->
<div class="tabs">
  <?php foreach (['all'=>'All','pending'=>'Pending','confirmed'=>'Confirmed','completed'=>'Completed','cancelled'=>'Cancelled','declined'=>'Declined'] as $s => $label): ?>
  <a href="?status=<?= $s ?>" class="tab-btn <?= $status === $s ? 'active' : '' ?>" style="text-decoration:none;">
    <?= $label ?> <span class="badge badge-<?= $status === $s ? 'primary' : 'dark' ?>" style="font-size:.7rem;"><?= $counts[$s] ?></span>
  </a>
  <?php endforeach; ?>
</div>

<?php if (empty($bookings)): ?>
<div class="empty-state card"><i class="fa fa-calendar-times"></i><h4>No <?= $status !== 'all' ? $status : '' ?> bookings</h4><p>Bookings will appear here once clients start requesting your services.</p></div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:16px;">
<?php foreach ($bookings as $b): ?>
<div class="card">
  <div class="card-body" style="display:grid;grid-template-columns:auto 1fr auto auto;gap:16px;align-items:flex-start;">
    <!-- Client -->
    <img src="<?= avatarUrl($b['client_avatar'],$b['client_name']) ?>" style="width:52px;height:52px;border-radius:50%;object-fit:cover;">

    <!-- Details -->
    <div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:4px;">
        <span style="font-weight:700;"><?= clean($b['client_name']) ?></span>
        <?php
        $eventPassed = strtotime(date('Y-m-d')) > strtotime($b['event_date']);
        $badge = match($b['payment_status'] ?? 'unpaid') {
            'unpaid' => $eventPassed
                ? '<span class="badge badge-warning">⏳ Pending Completion</span>'
                : '<span class="badge badge-info">📅 Upcoming</span>',
            'payment_submitted' => '<span class="badge badge-warning">⌛ Awaiting Confirmation</span>',
            'confirmed' => '<span class="badge badge-success">✅ Completed</span>',
            'disputed' => '<span class="badge badge-danger">⚠️ Payment Disputed</span>',
            default => '<span class="badge badge-secondary">Unknown</span>'
        };
        echo $badge;
        ?>
        <code style="font-size:.75rem;color:var(--muted);"><?= clean($b['booking_ref']) ?></code>
      </div>
      <div style="font-size:.95rem;font-weight:600;color:var(--dark);margin-bottom:6px;"><?= clean($b['event_title']) ?></div>
      <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:.83rem;color:var(--muted);">
        <span><i class="fa fa-calendar"></i> <?= dateHuman($b['event_date']) ?> at <?= timeHuman($b['event_time']) ?> (<?= $b['event_duration'] ?>hr)</span>
        <span><i class="fa fa-map-marker-alt"></i> <?= clean(truncate($b['event_location'],40)) ?></span>
        <?php if ($b['event_type']): ?><span><i class="fa fa-tag"></i> <?= clean($b['event_type']) ?></span><?php endif; ?>
        <?php if ($b['agreed_price']): ?><span><i class="fa fa-dollar-sign"></i> <strong style="color:var(--dark);"><?= money((float)$b['agreed_price']) ?></strong></span><?php endif; ?>
      </div>
      <?php if ($b['requirements']): ?>
      <div style="margin-top:8px;padding:8px;background:var(--light);border-radius:var(--radius-sm);font-size:.82rem;color:var(--medium);">
        <strong>Requirements:</strong> <?= clean(truncate($b['requirements'],120)) ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- Actions -->
    <div style="display:flex;flex-direction:column;gap:8px;flex-shrink:0;">
      <a href="<?= APP_URL ?>/provider/booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-ghost btn-sm">View Details</a>
      <a href="<?= APP_URL ?>/provider/messages.php?booking_id=<?= $b['id'] ?>" class="btn btn-outline btn-sm">Message</a>
    </div>

    <!-- Quick actions -->
    <div style="display:flex;flex-direction:column;gap:8px;flex-shrink:0;">
      <?php if ($b['booking_status'] === 'pending'): ?>
      <form method="POST" style="margin:0;">
        <?= csrfField() ?>
        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
        <input type="hidden" name="action" value="confirm">
        <button type="submit" class="btn btn-success btn-sm" style="width:100%;"><i class="fa fa-check"></i> Accept</button>
      </form>
      <button class="btn btn-danger btn-sm" data-modal-open="declineModal<?= $b['id'] ?>"><i class="fa fa-times"></i> Decline</button>
      <?php endif; ?>
      <?php
      // Calculate event end time (start time + duration)
      $eventStart = strtotime($b['event_date'] . ' ' . $b['event_time']);
      $eventEnd = strtotime('+' . $b['event_duration'] . ' hours', $eventStart);
      $canComplete = $b['booking_status'] === 'confirmed' && time() >= $eventEnd;
      ?>
      <?php if ($canComplete): ?>
      <form method="POST" style="margin:0;" onsubmit="return confirm('Mark this event as completed?')">
        <?= csrfField() ?>
        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
        <input type="hidden" name="action" value="complete">
        <button type="submit" class="btn btn-success btn-sm" style="width:100%;"><i class="fa fa-flag-checkered"></i> Complete</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Decline modal -->
<?php if ($b['booking_status'] === 'pending'): ?>
<div class="modal-overlay" id="declineModal<?= $b['id'] ?>" hidden>
  <div class="modal">
    <div class="modal-header"><h4>Decline Booking</h4><button class="modal-close" data-modal-close>×</button></div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="decline">
      <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
      <div class="modal-body">
        <p style="margin-bottom:16px;">Please let the client know why you can't accept this booking.</p>
        <div class="form-group">
          <label class="form-label">Reason (optional)</label>
          <textarea name="reason" class="form-control" rows="3" placeholder="e.g., Already booked on that date, event type not within our scope…"></textarea>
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
<?php endforeach; ?>
</div>
<?= renderPagination($paginData) ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
