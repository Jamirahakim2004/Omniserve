<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user = currentUser();
$bookingId = (int)get('id');

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, u.email AS provider_email,
            u.id AS provider_user_id, pp.category, pp.city
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ?",
    [$bookingId, $user['id']]
);

if (!$booking || $booking['payment_status'] !== 'confirmed' || $booking['booking_status'] !== 'completed') {
    flash('error', 'Payment not confirmed or booking not completed.');
    redirect(APP_URL . '/client/my-bookings.php');
}

// Check if review already exists
$review = db()->fetch('SELECT * FROM reviews WHERE booking_id = ?', [$bookingId]);

$isDashboard = true;
$pageTitle = 'Payment Successful';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>🎉 Payment Successful!</h2>
    <p>Your event has been completed successfully</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/my-bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> Back to Bookings</a>
  </div>
</div>

<div style="max-width:600px;margin:0 auto;">
  <div class="card" style="text-align:center;padding:40px 20px;">
    <div style="width:100px;height:100px;border-radius:50%;background:#D1FAE5;margin:0 auto 24px;display:flex;align-items:center;justify-content:center;">
      <i class="fa fa-check" style="font-size:3rem;color:#10B981;"></i>
    </div>
    
    <h3 style="margin-bottom:12px;">Congratulations!</h3>
    <p style="color:var(--muted);margin-bottom:24px;">
      Your event has been completed successfully! We hope you had an amazing experience with <strong><?= clean($booking['provider_name']) ?></strong>.
    </p>
    
    <div style="background:var(--light);padding:24px;border-radius:8px;text-align:left;margin-bottom:24px;">
      <div style="font-weight:600;margin-bottom:16px;">Booking Summary</div>
      <div style="display:flex;flex-direction:column;gap:12px;font-size:.9rem;">
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Provider</span>
          <span style="font-weight:600;"><?= clean($booking['provider_name']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Event</span>
          <span><?= clean($booking['event_title']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Date</span>
          <span><?= dateHuman($booking['event_date']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Amount Paid</span>
          <span style="font-weight:700;color:#10B981;"><?= money((float)$booking['agreed_price']) ?></span>
        </div>
      </div>
    </div>
    
    <div style="display:flex;flex-direction:column;gap:12px;">
      <?php if (!$review): ?>
      <a href="<?= APP_URL ?>/client/review.php?booking_id=<?= $bookingId ?>" class="btn btn-primary">
        <i class="fa fa-star"></i> Leave a Review
      </a>
      <?php endif; ?>
      <a href="<?= APP_URL ?>/client/search.php" class="btn btn-secondary">
        <i class="fa fa-search"></i> Book Again
      </a>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
