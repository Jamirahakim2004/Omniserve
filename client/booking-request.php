<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user       = currentUser();
$providerId = (int)get('provider_id');
$packageId  = (int)get('package_id');

if (!$providerId) redirect(APP_URL . '/client/search.php');

$provider = db()->fetch(
    "SELECT pp.*, u.name, u.avatar FROM provider_profiles pp
     JOIN users u ON u.id = pp.user_id
     WHERE pp.id = ? AND pp.is_approved = 1",
    [$providerId]
);
if (!$provider) redirect(APP_URL . '/client/search.php');

$selectedPackage = null;
if ($packageId) {
    $selectedPackage = db()->fetch('SELECT * FROM provider_packages WHERE id = ? AND provider_id = ?', [$packageId, $providerId]);
}

$packages = db()->fetchAll('SELECT * FROM provider_packages WHERE provider_id = ? AND is_active = 1 ORDER BY price', [$providerId]);

$errors = [];
$values = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $values['event_title']    = trim(post('event_title'));
    $values['event_date']     = post('event_date');
    $values['event_time']     = post('event_time');
    $values['event_duration'] = (int)post('event_duration', 2);
    $values['event_location'] = trim(post('event_location'));
    $values['event_type']     = trim(post('event_type'));
    $values['requirements']   = trim(post('requirements'));
    $values['package_id']     = (int)post('package_id') ?: null;

    if (!$values['event_title'])    $errors[] = 'Event title is required.';
    if (!$values['event_date'])     $errors[] = 'Event date is required.';
    if ($values['event_date'] < date('Y-m-d')) $errors[] = 'Event date must be in the future.';
    if (!$values['event_time'])     $errors[] = 'Event time is required.';
    if (!$values['event_location']) $errors[] = 'Event location is required.';
    if (!empty($packages) && !$values['package_id']) $errors[] = 'Please select one of the available packages.';

    $selectedPackage = null;
    if ($values['package_id']) {
        $selectedPackage = db()->fetch('SELECT * FROM provider_packages WHERE id = ? AND provider_id = ? AND is_active = 1', [$values['package_id'], $providerId]);
        if (!$selectedPackage) $errors[] = 'Selected package is not available.';
    }

    // Check provider availability
    if (empty($errors) && $values['event_date']) {
        $availability = db()->fetch(
            "SELECT is_available, time_slots FROM provider_availability 
             WHERE provider_id = ? AND avail_date = ?",
            [$providerId, $values['event_date']]
        );
        
        if ($availability && $availability['is_available'] == 0) {
            $errors[] = 'This date is blocked by the provider. Please choose another date.';
        }
        
        // Check if provider already has a booking on this date
        $existingBooking = db()->fetch(
            "SELECT COUNT(*) as count FROM bookings 
             WHERE provider_id = ? AND event_date = ? AND booking_status NOT IN ('cancelled', 'declined')",
            [$providerId, $values['event_date']]
        );
        
        if ($existingBooking && $existingBooking['count'] > 0) {
            $errors[] = 'This date is already booked. Please choose another date.';
        }
    }

    if (empty($errors)) {
        $ref     = generateBookingRef();
        $price   = $selectedPackage['price'] ?? ($provider['base_rate'] ?? null);

        $bookingId = db()->insert(
            "INSERT INTO bookings (booking_ref, client_id, provider_id, package_id, event_title, event_date, event_time,
             event_duration, event_location, event_type, requirements, agreed_price, deposit_amount, booking_status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'pending')",
            [
                $ref, $user['id'], $providerId, $values['package_id'],
                $values['event_title'], $values['event_date'], $values['event_time'],
                $values['event_duration'], $values['event_location'], $values['event_type'],
                $values['requirements'], $price, null
            ]
        );

        // Notify provider
        $providerUser = db()->fetch('SELECT user_id FROM provider_profiles WHERE id = ?', [$providerId]);
        if ($providerUser) {
            createNotification(
                $providerUser['user_id'],
                NOTIF_BOOKING_REQUEST,
                'New Booking Request',
                "You have a new booking request for \"{$values['event_title']}\" from {$user['name']}.",
                APP_URL . '/provider/booking-detail.php?id=' . $bookingId
            );
        }

        flash('success', "Booking request sent! Reference: {$ref}. The provider will respond shortly.");
        redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId);
    }
}

$isDashboard = false;
$pageTitle   = 'Book ' . clean($provider['name']);
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width:900px;padding-top:40px;padding-bottom:60px;">
  <div class="mb-24">
    <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $providerId ?>" style="color:var(--muted);font-size:.9rem;"><i class="fa fa-arrow-left"></i> Back to profile</a>
  </div>

  <h2 style="margin-bottom:6px;">Book <?= clean($provider['name']) ?></h2>
  <p style="color:var(--muted);margin-bottom:32px;">Fill in your event details and the provider will respond within 24 hours.</p>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul style="margin:0;padding-left:18px;">
      <?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:1fr 300px;gap:24px;" class="booking-grid">
    <!-- Form -->
    <div class="card">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>

          <!-- Booking Steps indicator -->
          <div class="booking-steps mb-24">
            <div class="booking-step active"><div class="step-circle">1</div><div class="step-label">Event Details</div></div>
            <div class="booking-step"><div class="step-circle">2</div><div class="step-label">Review</div></div>
            <div class="booking-step"><div class="step-circle">3</div><div class="step-label">Payment</div></div>
          </div>

          <div class="form-group">
            <label class="form-label">Event Title <span class="req">*</span></label>
            <input type="text" name="event_title" class="form-control" placeholder="e.g., Annual Company Gala 2025" value="<?= clean($values['event_title'] ?? '') ?>" required>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Event Date <span class="req">*</span></label>
              <input type="date" name="event_date" class="form-control" value="<?= clean($values['event_date'] ?? '') ?>" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label">Start Time <span class="req">*</span></label>
              <input type="time" name="event_time" class="form-control" value="<?= clean($values['event_time'] ?? '') ?>" required>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Duration (hours) <span class="req">*</span></label>
              <select name="event_duration" class="form-control" id="event_duration">
                <?php for ($h = 1; $h <= 12; $h++): ?>
                <option value="<?= $h ?>" <?= ($values['event_duration'] ?? 2) == $h ? 'selected' : '' ?>><?= $h ?> hour<?= $h > 1 ? 's' : '' ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Event Type</label>
              <select name="event_type" class="form-control">
                <option value="">Select type…</option>
                <?php foreach (['Wedding','Corporate Event','Birthday Party','Concert','Graduation','Cultural Event','Product Launch','Religious Event','Other'] as $et): ?>
                <option value="<?= $et ?>" <?= ($values['event_type'] ?? '') === $et ? 'selected' : '' ?>><?= $et ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Event Location / Venue <span class="req">*</span></label>
            <div class="input-group">
              <i class="fa fa-map-marker-alt input-group-icon"></i>
              <input type="text" name="event_location" class="form-control" placeholder="Venue name and address" value="<?= clean($values['event_location'] ?? '') ?>" required>
            </div>
          </div>

          <?php if (!empty($packages)): ?>
          <div class="form-group">
            <label class="form-label">Select Package <span class="req">*</span></label>
            <select name="package_id" class="form-control" id="package_select">
              <option value="">Choose an available package…</option>
              <?php foreach ($packages as $pkg): ?>
              <option value="<?= $pkg['id'] ?>" data-price-label="<?= money((float)$pkg['price']) ?>" <?= ($values['package_id'] ?? $packageId) == $pkg['id'] ? 'selected' : '' ?>><?= clean($pkg['name']) ?> — <?= money((float)$pkg['price']) ?><?= $pkg['duration_hours'] ? ' · ' . (int)$pkg['duration_hours'] . ' hours' : '' ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-hint">The booking price will be taken from the package selected here.</div>
          </div>
          <?php else: ?>
          <div class="alert alert-warning">This provider has not uploaded packages yet. You can still send a request using their base rate.</div>
          <?php endif; ?>

          <div class="form-group" style="background:var(--light);border-radius:var(--radius-sm);padding:14px;">
            <label class="form-label">Booking Price</label>
            <div style="font-size:1.2rem;font-weight:800;color:var(--primary);" id="selected_package_price">
              <?php if ($selectedPackage): ?>
              <?= money((float)$selectedPackage['price']) ?>
              <?php else: ?>
              <?= $provider['base_rate'] ? money((float)$provider['base_rate']) : 'Select a package' ?>
              <?php endif; ?>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Special Requirements</label>
            <textarea name="requirements" class="form-control" rows="4" placeholder="Any specific requirements, theme, songs, dress code, setup needs…"><?= clean($values['requirements'] ?? '') ?></textarea>
            <div class="form-hint">Be as detailed as possible so the provider can best serve you.</div>
          </div>

          <button type="submit" class="btn btn-primary btn-block btn-lg"><i class="fa fa-calendar-plus"></i> Send Booking Request</button>
        </form>
      </div>
    </div>

    <!-- Provider Summary -->
    <div>
      <div class="card" style="position:sticky;top:90px;">
        <div class="card-body">
          <img src="<?= avatarUrl($provider['avatar'], $provider['name']) ?>" style="width:72px;height:72px;border-radius:50%;object-fit:cover;margin-bottom:12px;">
          <h4 style="margin-bottom:2px;"><?= clean($provider['name']) ?></h4>
          <p style="font-size:.85rem;color:var(--muted);margin-bottom:8px;"><?= categoryIcon($provider['category'], $provider['subcategory'] ?? null) ?> <?= categoryLabel($provider['category'], $provider['subcategory'] ?? null) ?></p>
          <?php if ($provider['city']): ?><p style="font-size:.85rem;color:var(--muted);margin-bottom:8px;"><i class="fa fa-map-marker-alt"></i> <?= clean($provider['city']) ?></p><?php endif; ?>
          <div style="display:flex;align-items:center;gap:6px;margin-bottom:16px;"><?= renderStars((float)$provider['rating']) ?> <span style="font-size:.85rem;color:var(--muted);">(<?= $provider['total_reviews'] ?> reviews)</span></div>
          <div class="divider"></div>
          <div style="font-size:.85rem;color:var(--muted);">
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span>Base rate:</span><strong style="color:var(--dark);"><?= $provider['base_rate'] ? money((float)$provider['base_rate']) : 'Custom' ?></strong></div>
            <div style="display:flex;justify-content:space-between;"><span>Events done:</span><strong style="color:var(--dark);"><?= $provider['total_bookings'] ?></strong></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .booking-grid{ grid-template-columns:1fr !important; } }
</style>

<?php $extraScript = <<<'HTML'
<script>
document.getElementById('package_select')?.addEventListener('change', function () {
  const selected = this.options[this.selectedIndex];
  const priceBox = document.getElementById('selected_package_price');
  if (priceBox) priceBox.textContent = selected?.dataset.priceLabel || 'Select a package';
});
</script>
HTML; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
