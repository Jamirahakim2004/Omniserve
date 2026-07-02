<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user      = currentUser();
$bookingId = (int)get('booking_id');

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, pp.category
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ? AND b.booking_status = 'completed'",
    [$bookingId, $user['id']]
);
if (!$booking) redirect(APP_URL . '/client/my-bookings.php');

// Already reviewed?
if (db()->fetch('SELECT id FROM reviews WHERE booking_id = ?', [$bookingId])) {
    flash('info', 'You have already reviewed this booking.');
    redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId);
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $overall = (int)post('overall_rating');
    $prof    = (int)post('professionalism_rating');
    $qual    = (int)post('quality_rating');
    $punct   = (int)post('punctuality_rating');
    $val     = (int)post('value_rating');
    $comment = trim(post('comment'));

    if ($overall < 1 || $overall > 5) $errors[] = 'Please select an overall rating.';
    if (empty($errors)) {
        db()->insert(
            "INSERT INTO reviews (booking_id, client_id, provider_id, overall_rating, professionalism_rating, quality_rating, punctuality_rating, value_rating, comment)
             VALUES (?,?,?,?,?,?,?,?,?)",
            [$bookingId, $user['id'], $booking['provider_id'], $overall, $prof ?: null, $qual ?: null, $punct ?: null, $val ?: null, $comment ?: null]
        );

        // Update provider average rating
        $avg = db()->fetch(
            'SELECT AVG(overall_rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE provider_id = ? AND is_approved = 1',
            [$booking['provider_id']]
        );
        db()->update('UPDATE provider_profiles SET rating = ?, total_reviews = ? WHERE id = ?',
            [round($avg['avg_r'], 2), $avg['cnt'], $booking['provider_id']]);

        // Notify provider
        $pu = db()->fetch('SELECT user_id FROM provider_profiles WHERE id = ?', [$booking['provider_id']]);
        if ($pu) createNotification($pu['user_id'], NOTIF_REVIEW, 'New Review', "{$user['name']} left you a {$overall}-star review!", APP_URL . '/provider/bookings.php');

        flash('success', 'Thank you for your review! Your feedback helps the community.');
        redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId);
    }
}

$isDashboard = true;
$pageTitle   = 'Leave a Review';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Leave a Review</h2><p>Share your experience to help other clients make great choices.</p></div>
</div>

<div style="max-width:640px;">
  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <!-- Provider info -->
  <div class="card mb-20">
    <div class="card-body" style="display:flex;gap:16px;align-items:center;">
      <img src="<?= avatarUrl($booking['provider_avatar'], $booking['provider_name']) ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;">
      <div>
        <h4 style="margin-bottom:2px;"><?= clean($booking['provider_name']) ?></h4>
        <p style="color:var(--muted);font-size:.85rem;"><?= categoryLabel($booking['category']) ?></p>
        <p style="font-size:.85rem;margin-top:4px;">Event: <strong><?= clean($booking['event_title']) ?></strong> on <?= dateHuman($booking['event_date']) ?></p>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <form method="POST">
        <?= csrfField() ?>

        <!-- Overall rating -->
        <div class="form-group">
          <label class="form-label">Overall Rating <span class="req">*</span></label>
          <div class="stars stars-editable" data-input-id="overall_rating" style="font-size:2.5rem;gap:6px;">
            <?php for ($i = 1; $i <= 5; $i++): ?>
            <span class="star" data-value="<?= $i ?>">★</span>
            <?php endfor; ?>
          </div>
          <input type="hidden" name="overall_rating" id="overall_rating" value="0">
          <div class="form-hint">Click a star to rate</div>
        </div>

        <div class="divider"></div>
        <p style="font-size:.88rem;font-weight:600;margin-bottom:16px;">Rate specific aspects (optional):</p>

        <?php foreach ([
          ['professionalism_rating', 'Professionalism'],
          ['quality_rating',         'Quality of Performance'],
          ['punctuality_rating',     'Punctuality & Reliability'],
          ['value_rating',           'Value for Money'],
        ] as [$name, $label]): ?>
        <div class="form-group" style="display:flex;align-items:center;gap:16px;">
          <label style="width:180px;font-size:.88rem;font-weight:500;flex-shrink:0;"><?= $label ?></label>
          <div class="stars stars-editable" data-input-id="<?= $name ?>">
            <?php for ($i = 1; $i <= 5; $i++): ?>
            <span class="star" data-value="<?= $i ?>">★</span>
            <?php endfor; ?>
          </div>
          <input type="hidden" name="<?= $name ?>" id="<?= $name ?>" value="0">
        </div>
        <?php endforeach; ?>

        <div class="divider"></div>

        <div class="form-group">
          <label class="form-label">Your Review</label>
          <textarea name="comment" class="form-control" rows="5" placeholder="Describe your experience — what impressed you? Would you recommend them?"><?= clean(post('comment')) ?></textarea>
          <div class="form-hint">Your review will be publicly visible on the provider's profile.</div>
        </div>

        <div style="display:flex;gap:12px;">
          <button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-star"></i> Submit Review</button>
          <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $bookingId ?>" class="btn btn-ghost btn-lg">Cancel</a>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
