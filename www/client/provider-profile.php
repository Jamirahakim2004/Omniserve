<?php
require_once __DIR__ . '/../includes/functions.php';

$id = (int)get('id');
if (!$id) redirect(APP_URL . '/client/search.php');

$provider = db()->fetch(
    "SELECT pp.*, u.name, u.email, u.phone, u.avatar, u.created_at AS member_since
     FROM provider_profiles pp JOIN users u ON u.id = pp.user_id
     WHERE pp.id = ? AND pp.is_approved = 1",
    [$id]
);
if (!$provider) { http_response_code(404); die('Provider not found.'); }

// Media
$media    = db()->fetchAll('SELECT * FROM provider_media WHERE provider_id = ? ORDER BY sort_order ASC, created_at DESC', [$id]);
$photos   = array_filter($media, fn($m) => $m['media_type'] === 'photo');
$videos   = array_filter($media, fn($m) => $m['media_type'] === 'video');

// Packages
$packages = db()->fetchAll('SELECT * FROM provider_packages WHERE provider_id = ? AND is_active = 1 ORDER BY price ASC', [$id]);

// Reviews (latest 6)
$reviews = db()->fetchAll(
    "SELECT r.*, u.name AS client_name, u.avatar AS client_avatar
     FROM reviews r JOIN users u ON u.id = r.client_id
     WHERE r.provider_id = ? AND r.is_approved = 1
     ORDER BY r.created_at DESC LIMIT 6",
    [$id]
);

// Rating breakdown
$ratingBreakdown = db()->fetch(
    "SELECT AVG(professionalism_rating) AS prof, AVG(quality_rating) AS qual,
            AVG(punctuality_rating) AS punct, AVG(value_rating) AS val,
            COUNT(*) AS cnt
     FROM reviews WHERE provider_id = ? AND is_approved = 1",
    [$id]
);

// Is this provider already booked by current user (pending/confirmed)?
$existingBooking = null;
if (isLoggedIn() && isClient()) {
    $existingBooking = db()->fetch(
        "SELECT id FROM bookings WHERE client_id = ? AND provider_id = ? AND status IN ('pending','confirmed')",
        [(int)currentUser()['id'], $id]
    );
}

$pageTitle = clean($provider['name']) . ' | Provider Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Cover -->
<div class="profile-hero">
  <div class="profile-cover">
    <?php if ($provider['cover_image']): ?>
    <img src="<?= coverUrl($provider['cover_image']) ?>" alt="cover">
    <?php endif; ?>
  </div>

  <div class="profile-info-bar">
    <div class="container">
      <div class="profile-info-inner">
        <div class="profile-avatar-wrap">
          <img src="<?= avatarUrl($provider['avatar'], $provider['name']) ?>" class="profile-avatar" alt="<?= clean($provider['name']) ?>">
        </div>
        <div class="profile-main-info">
          <h1><?= clean($provider['name']) ?></h1>
          <div class="profile-meta">
            <span><i class="fa fa-tag"></i> <?= categoryIcon($provider['category']) ?> <?= categoryLabel($provider['category']) ?></span>
            <?php if ($provider['city']): ?>
            <span><i class="fa fa-map-marker-alt"></i> <?= clean($provider['city']) ?><?= $provider['region'] ? ', ' . clean($provider['region']) : '' ?></span>
            <?php endif; ?>
            <span><?= renderStars((float)$provider['rating']) ?> <strong><?= number_format((float)$provider['rating'], 1) ?></strong> (<?= $provider['total_reviews'] ?> reviews)</span>
            <?php if ($provider['experience_years']): ?>
            <span><i class="fa fa-briefcase"></i> <?= $provider['experience_years'] ?> years experience</span>
            <?php endif; ?>
            <span><i class="fa fa-check-circle" style="color:var(--success);"></i> <?= $provider['total_bookings'] ?> events completed</span>
          </div>
        </div>
        <div class="profile-actions">
          <?php if (!isLoggedIn()): ?>
          <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-primary btn-lg"><i class="fa fa-calendar-plus"></i> Book Now</a>
          <?php elseif (isClient()): ?>
            <?php if ($existingBooking): ?>
            <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $existingBooking['id'] ?>" class="btn btn-outline">View Booking</a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/client/booking-request.php?provider_id=<?= $id ?>" class="btn btn-primary btn-lg"><i class="fa fa-calendar-plus"></i> Book Now</a>
            <?php endif; ?>
          <?php endif; ?>
          <?php if (isLoggedIn()): ?>
          <a href="<?= APP_URL ?>/client/messages.php?provider_id=<?= $id ?>" class="btn btn-outline"><i class="fa fa-comment"></i> Message</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Profile body -->
<div class="container">
  <div class="profile-layout">
    <!-- Main content -->
    <div>
      <?php if ($provider['tagline']): ?>
      <div class="card mb-24">
        <div class="card-body">
          <p style="font-size:1.1rem;font-style:italic;color:var(--medium);margin:0;">"<?= clean($provider['tagline']) ?>"</p>
        </div>
      </div>
      <?php endif; ?>

      <!-- Tabs -->
      <div class="tabs-container">
        <div class="tabs">
          <button class="tab-btn" data-tab="about">About</button>
          <?php if (!empty($media)): ?><button class="tab-btn" data-tab="gallery">Gallery (<?= count($media) ?>)</button><?php endif; ?>
          <?php if (!empty($packages)): ?><button class="tab-btn" data-tab="packages">Packages (<?= count($packages) ?>)</button><?php endif; ?>
          <button class="tab-btn" data-tab="reviews">Reviews (<?= $provider['total_reviews'] ?>)</button>
        </div>

        <!-- About -->
        <div class="tab-panel" data-tab-content="about">
          <div class="card mb-16">
            <div class="card-header"><h4>About <?= clean($provider['name']) ?></h4></div>
            <div class="card-body">
              <?php if ($provider['bio']): ?>
              <p style="line-height:1.8;"><?= nl2br(clean($provider['bio'])) ?></p>
              <?php else: ?><p class="text-muted">No bio provided yet.</p><?php endif; ?>
            </div>
          </div>

          <?php if ($provider['specializations']): ?>
          <div class="card mb-16">
            <div class="card-header"><h4>Specializations</h4></div>
            <div class="card-body">
              <div style="display:flex;flex-wrap:wrap;gap:8px;">
                <?php foreach (explode(',', $provider['specializations']) as $spec): ?>
                <?php if (trim($spec)): ?>
                <span class="badge badge-primary"><?= clean(trim($spec)) ?></span>
                <?php endif; ?>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <?php endif; ?>

          <?php if ($provider['equipment_list']): ?>
          <div class="card mb-16">
            <div class="card-header"><h4>Equipment & Technical Capabilities</h4></div>
            <div class="card-body"><p style="line-height:1.8;"><?= nl2br(clean($provider['equipment_list'])) ?></p></div>
          </div>
          <?php endif; ?>

          <?php if ($provider['certifications']): ?>
          <div class="card">
            <div class="card-header"><h4>Certifications & Awards</h4></div>
            <div class="card-body"><p style="line-height:1.8;"><?= nl2br(clean($provider['certifications'])) ?></p></div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Gallery -->
        <?php if (!empty($media)): ?>
        <div class="tab-panel" data-tab-content="gallery">
          <?php if (!empty($photos)): ?>
          <h4 style="margin-bottom:12px;">Photos</h4>
          <div class="media-gallery mb-24">
            <?php foreach ($photos as $m): ?>
            <div class="media-thumb">
              <img src="<?= UPLOAD_URL ?>media/<?= clean($m['file_path']) ?>" alt="<?= clean($m['title'] ?? 'Photo') ?>" loading="lazy">
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if (!empty($videos)): ?>
          <h4 style="margin-bottom:12px;">Videos</h4>
          <div class="media-gallery">
            <?php foreach ($videos as $m): ?>
            <div class="media-thumb">
              <video src="<?= UPLOAD_URL ?>media/<?= clean($m['file_path']) ?>" controls style="width:100%;height:100%;object-fit:cover;" loading="lazy"></video>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Packages -->
        <?php if (!empty($packages)): ?>
        <div class="tab-panel" data-tab-content="packages">
          <div style="display:grid;gap:16px;">
            <?php foreach ($packages as $pkg): ?>
            <div class="card">
              <div class="card-body" style="display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap;">
                <div>
                  <h4 style="margin-bottom:4px;"><?= clean($pkg['name']) ?></h4>
                  <?php if ($pkg['duration_hours']): ?><p style="font-size:.85rem;color:var(--muted);margin-bottom:8px;"><i class="fa fa-clock"></i> <?= $pkg['duration_hours'] ?> hours</p><?php endif; ?>
                  <?php if ($pkg['description']): ?><p style="font-size:.9rem;"><?= clean($pkg['description']) ?></p><?php endif; ?>
                  <?php if ($pkg['inclusions']): ?>
                  <div style="margin-top:10px;">
                    <?php foreach (explode("\n", $pkg['inclusions']) as $inc): ?>
                    <?php if (trim($inc)): ?><div style="font-size:.85rem;margin-bottom:4px;">✓ <?= clean(trim($inc)) ?></div><?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                  <?php endif; ?>
                </div>
                <div style="text-align:right;flex-shrink:0;">
                  <div style="font-size:1.5rem;font-weight:800;color:var(--primary);"><?= money($pkg['price']) ?></div>
                  <?php if (isLoggedIn() && isClient()): ?>
                  <a href="<?= APP_URL ?>/client/booking-request.php?provider_id=<?= $id ?>&package_id=<?= $pkg['id'] ?>" class="btn btn-primary btn-sm mt-8">Book This Package</a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- Reviews -->
        <div class="tab-panel" data-tab-content="reviews">
          <!-- Rating overview -->
          <?php if ($provider['total_reviews'] > 0 && $ratingBreakdown): ?>
          <div class="card mb-20">
            <div class="card-body" style="display:flex;gap:32px;flex-wrap:wrap;align-items:center;">
              <div style="text-align:center;">
                <div style="font-size:3.5rem;font-weight:800;color:var(--primary);line-height:1;"><?= number_format((float)$provider['rating'], 1) ?></div>
                <?= renderStars((float)$provider['rating']) ?>
                <div style="font-size:.82rem;color:var(--muted);margin-top:4px;"><?= $provider['total_reviews'] ?> reviews</div>
              </div>
              <div style="flex:1;min-width:200px;">
                <?php foreach ([
                  'Professionalism' => $ratingBreakdown['prof'],
                  'Quality'         => $ratingBreakdown['qual'],
                  'Punctuality'     => $ratingBreakdown['punct'],
                  'Value'           => $ratingBreakdown['val'],
                ] as $label => $val): ?>
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                  <span style="width:110px;font-size:.82rem;color:var(--muted);"><?= $label ?></span>
                  <div style="flex:1;height:6px;background:var(--border);border-radius:3px;overflow:hidden;">
                    <div style="height:100%;background:var(--secondary);border-radius:3px;width:<?= round(($val / 5) * 100) ?>%;"></div>
                  </div>
                  <span style="font-size:.82rem;font-weight:600;width:28px;"><?= number_format((float)$val, 1) ?></span>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <?php endif; ?>

          <?php if (empty($reviews)): ?>
          <div class="empty-state"><i class="fa fa-star"></i><h4>No reviews yet</h4><p>Be the first to leave a review after your event!</p></div>
          <?php else: ?>
          <div style="display:grid;gap:16px;">
            <?php foreach ($reviews as $r): ?>
            <div class="card">
              <div class="card-body">
                <div style="display:flex;gap:12px;margin-bottom:12px;">
                  <img src="<?= avatarUrl($r['client_avatar'], $r['client_name']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;flex-shrink:0;">
                  <div>
                    <div style="font-weight:700;"><?= clean($r['client_name']) ?></div>
                    <div style="display:flex;align-items:center;gap:10px;">
                      <?= renderStars((float)$r['overall_rating']) ?>
                      <span style="font-size:.8rem;color:var(--muted);"><?= timeAgo($r['created_at']) ?></span>
                    </div>
                  </div>
                </div>
                <?php if ($r['comment']): ?><p style="font-size:.9rem;line-height:1.7;"><?= clean($r['comment']) ?></p><?php endif; ?>
                <?php if ($r['provider_response']): ?>
                <div style="background:var(--primary-light);border-radius:var(--radius-sm);padding:12px;margin-top:12px;">
                  <p style="font-size:.82rem;font-weight:700;color:var(--primary);margin-bottom:4px;">Response from <?= clean($provider['name']) ?>:</p>
                  <p style="font-size:.88rem;color:var(--medium);"><?= clean($r['provider_response']) ?></p>
                </div>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Sidebar -->
    <div>
      <!-- Pricing card -->
      <div class="card mb-16">
        <div class="card-body">
          <h4 style="margin-bottom:4px;">Pricing</h4>
          <?php if ($provider['base_rate']): ?>
          <div style="font-size:1.8rem;font-weight:800;color:var(--primary);margin-bottom:4px;"><?= money((float)$provider['base_rate']) ?></div>
          <div style="font-size:.85rem;color:var(--muted);margin-bottom:16px;">Starting price per <?= $provider['rate_type'] === 'hourly' ? 'hour' : 'event' ?></div>
          <?php else: ?>
          <div style="font-size:1.1rem;color:var(--muted);margin-bottom:16px;">Custom pricing — contact for quote</div>
          <?php endif; ?>
          <?php if (isLoggedIn() && isClient()): ?>
          <a href="<?= APP_URL ?>/client/booking-request.php?provider_id=<?= $id ?>" class="btn btn-primary btn-block btn-lg"><i class="fa fa-calendar-plus"></i> Book Now</a>
          <a href="<?= APP_URL ?>/client/messages.php?provider_id=<?= $id ?>" class="btn btn-ghost btn-block mt-8"><i class="fa fa-comment"></i> Send Message</a>
          <?php elseif (!isLoggedIn()): ?>
          <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-primary btn-block btn-lg">Login to Book</a>
          <?php endif; ?>
        </div>
      </div>

      <!-- Details card -->
      <div class="card mb-16">
        <div class="card-header"><h4>Quick Info</h4></div>
        <div class="card-body">
          <div style="display:grid;gap:12px;">
            <div style="display:flex;gap:10px;"><i class="fa fa-tag" style="color:var(--primary);width:18px;"></i><div><div style="font-size:.78rem;color:var(--muted);">Category</div><div style="font-weight:600;"><?= categoryLabel($provider['category']) ?></div></div></div>
            <?php if ($provider['city']): ?><div style="display:flex;gap:10px;"><i class="fa fa-map-marker-alt" style="color:var(--primary);width:18px;"></i><div><div style="font-size:.78rem;color:var(--muted);">Location</div><div style="font-weight:600;"><?= clean($provider['city']) ?></div></div></div><?php endif; ?>
            <?php if ($provider['experience_years']): ?><div style="display:flex;gap:10px;"><i class="fa fa-briefcase" style="color:var(--primary);width:18px;"></i><div><div style="font-size:.78rem;color:var(--muted);">Experience</div><div style="font-weight:600;"><?= $provider['experience_years'] ?> years</div></div></div><?php endif; ?>
            <div style="display:flex;gap:10px;"><i class="fa fa-check-circle" style="color:var(--success);width:18px;"></i><div><div style="font-size:.78rem;color:var(--muted);">Events Done</div><div style="font-weight:600;"><?= $provider['total_bookings'] ?></div></div></div>
            <div style="display:flex;gap:10px;"><i class="fa fa-calendar" style="color:var(--primary);width:18px;"></i><div><div style="font-size:.78rem;color:var(--muted);">Member Since</div><div style="font-weight:600;"><?= date('M Y', strtotime($provider['member_since'])) ?></div></div></div>
          </div>
        </div>
      </div>

      <!-- Availability snippet -->
      <div class="card">
        <div class="card-header"><h4>Availability</h4></div>
        <div class="card-body text-center">
          <p style="font-size:.88rem;color:var(--muted);">Check the provider's calendar when booking to confirm your date is available.</p>
          <?php if (isLoggedIn() && isClient()): ?>
          <a href="<?= APP_URL ?>/client/booking-request.php?provider_id=<?= $id ?>" class="btn btn-outline btn-sm mt-8">Check & Book</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
