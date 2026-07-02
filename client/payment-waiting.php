<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user = currentUser();
$bookingId = (int)get('id');

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, u.email AS provider_email,
            u.id AS provider_user_id, pp.category, pp.city, pp.lipa_namba, pp.lipa_name
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ?",
    [$bookingId, $user['id']]
);

if (!$booking || $booking['payment_status'] !== 'payment_submitted') {
    flash('error', 'Payment not found or already processed.');
    redirect(APP_URL . '/client/my-bookings.php');
}

$isDashboard = true;
$pageTitle = 'Payment Submitted';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Payment Submitted</h2>
    <p>Waiting for provider confirmation</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/my-bookings.php" class="btn btn-ghost"><i class="fa fa-arrow-left"></i> Back to Bookings</a>
  </div>
</div>

<div style="max-width:600px;margin:0 auto;">
  <div class="card" style="text-align:center;padding:40px 20px;">
    <div style="width:80px;height:80px;border-radius:50%;background:#FEF3C7;margin:0 auto 20px;display:flex;align-items:center;justify-content:center;">
      <i class="fa fa-clock" style="font-size:2.5rem;color:#F59E0B;"></i>
    </div>
    
    <h3 style="margin-bottom:12px;">Payment Proof Submitted Successfully!</h3>
    <p style="color:var(--muted);margin-bottom:24px;">
      We are waiting for <strong><?= clean($booking['provider_name']) ?></strong> to confirm they received your payment.
    </p>
    
    <div style="background:var(--light);padding:20px;border-radius:8px;text-align:left;margin-bottom:24px;">
      <div style="font-weight:600;margin-bottom:12px;">Booking Details</div>
      <div style="display:flex;flex-direction:column;gap:8px;font-size:.9rem;">
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Event</span>
          <span><?= clean($booking['event_title']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Date</span>
          <span><?= dateHuman($booking['event_date']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Amount</span>
          <span style="font-weight:600;color:#7C3AED;"><?= money((float)$booking['agreed_price']) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--muted);">Submitted</span>
          <span><?= timeAgo($booking['payment_submitted_at']) ?></span>
        </div>
      </div>
    </div>
    
    <?php if ($booking['payment_screenshot']): ?>
    <div style="background:var(--light);padding:20px;border-radius:8px;margin-bottom:24px;">
      <div style="font-weight:600;margin-bottom:12px;">Payment Proof</div>
      <img src="<?= UPLOAD_URL . $booking['payment_screenshot'] ?>" 
           alt="Payment Screenshot" 
           style="max-width:100%;border-radius:4px;border:1px solid var(--border);">
    </div>
    <?php endif; ?>
    
    <div class="alert alert-info">
      <i class="fa fa-info-circle"></i> You will be notified once the provider confirms your payment.
    </div>
    
    <div style="margin-top:24px;">
      <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $bookingId ?>" class="btn btn-secondary">
        View Booking Details
      </a>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
