<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user     = currentUser();
$userId   = (int)$user['id'];
$profile  = getProviderProfile($userId);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

// Stats
$totalBookings    = db()->count('bookings', 'provider_id = ?', [$pid]);
$pendingRequests  = db()->count('bookings', "provider_id = ? AND status = 'pending'", [$pid]);
$confirmedEvents  = db()->count('bookings', "provider_id = ? AND status = 'confirmed'", [$pid]);
$completedEvents  = db()->count('bookings', "provider_id = ? AND status = 'completed'", [$pid]);
$unreadMessages   = unreadMessageCount($userId);

// Total earnings
$earnings = db()->fetch(
    "SELECT SUM(p.amount) AS total FROM payments p JOIN bookings b ON b.id = p.booking_id
     WHERE b.provider_id = ? AND p.status = 'completed'",
    [$pid]
);
$totalEarned = (float)($earnings['total'] ?? 0);
$platformFee = $totalEarned * COMMISSION_RATE;
$netEarnings = $totalEarned - $platformFee;

// Pending booking requests
$pendingBookings = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar, u.email AS client_email
     FROM bookings b JOIN users u ON u.id = b.client_id
     WHERE b.provider_id = ? AND b.status = 'pending'
     ORDER BY b.created_at DESC LIMIT 5",
    [$pid]
);

// Upcoming confirmed
$upcoming = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, u.avatar AS client_avatar
     FROM bookings b JOIN users u ON u.id = b.client_id
     WHERE b.provider_id = ? AND b.status = 'confirmed' AND b.event_date >= CURDATE()
     ORDER BY b.event_date ASC LIMIT 5",
    [$pid]
);

// Recent reviews
$recentReviews = db()->fetchAll(
    "SELECT r.*, u.name AS client_name, u.avatar AS client_avatar
     FROM reviews r JOIN users u ON u.id = r.client_id
     WHERE r.provider_id = ? AND r.is_approved = 1
     ORDER BY r.created_at DESC LIMIT 3",
    [$pid]
);

$isDashboard = true;
$pageTitle   = 'Provider Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Welcome back, <?= clean(explode(' ',$user['name'])[0]) ?>! 🎤</h2>
    <p>Manage your bookings, update your profile, and grow your entertainment business.</p>
  </div>
  <div class="page-actions">
    <?php if (!$profile['is_approved']): ?>
    <span class="badge badge-warning" style="padding:8px 14px;font-size:.85rem;"><i class="fa fa-clock"></i> Awaiting Approval</span>
    <?php else: ?>
    <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $pid ?>" class="btn btn-outline" target="_blank"><i class="fa fa-eye"></i> View Profile</a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/provider/profile-setup.php" class="btn btn-primary"><i class="fa fa-edit"></i> Edit Profile</a>
  </div>
</div>

<?php if (!$profile['is_approved']): ?>
<div class="alert alert-warning">
  <i class="fa fa-info-circle"></i> <strong>Profile Under Review:</strong> Your profile is being reviewed by our team. You'll receive a notification once approved. Meanwhile, complete your profile to speed up the process.
  <a href="<?= APP_URL ?>/provider/profile-setup.php" style="font-weight:700;margin-left:8px;">Complete Profile →</a>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="stat-cards">
  <div class="stat-card">
    <div class="stat-card-icon purple"><i class="fa fa-calendar"></i></div>
    <div><div class="stat-val"><?= $totalBookings ?></div><div class="stat-label">Total Bookings</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon amber"><i class="fa fa-bell"></i></div>
    <div><div class="stat-val"><?= $pendingRequests ?></div><div class="stat-label">New Requests</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon green"><i class="fa fa-dollar-sign"></i></div>
    <div><div class="stat-val"><?= money($netEarnings) ?></div><div class="stat-label">Net Earnings</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon blue"><i class="fa fa-star"></i></div>
    <div><div class="stat-val"><?= number_format((float)$profile['rating'], 1) ?></div><div class="stat-label">Rating (<?= $profile['total_reviews'] ?> reviews)</div></div>
  </div>
</div>

<!-- Quick Actions -->
<div class="quick-actions mb-24">
  <a href="<?= APP_URL ?>/provider/bookings.php?status=pending" class="quick-action">
    <i class="fa fa-bell"></i><span>Requests <?= $pendingRequests > 0 ? "($pendingRequests)" : '' ?></span>
  </a>
  <a href="<?= APP_URL ?>/provider/messages.php" class="quick-action">
    <i class="fa fa-comments"></i><span>Messages <?= $unreadMessages > 0 ? "($unreadMessages)" : '' ?></span>
  </a>
  <a href="<?= APP_URL ?>/provider/availability.php" class="quick-action">
    <i class="fa fa-calendar-check"></i><span>Availability</span>
  </a>
  <a href="<?= APP_URL ?>/provider/earnings.php" class="quick-action">
    <i class="fa fa-chart-line"></i><span>Earnings</span>
  </a>
  <a href="<?= APP_URL ?>/provider/profile-setup.php" class="quick-action">
    <i class="fa fa-user-edit"></i><span>Edit Profile</span>
  </a>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:24px;" class="prov-dash-grid">
  <!-- Left -->
  <div>
    <!-- Pending Requests -->
    <?php if (!empty($pendingBookings)): ?>
    <div class="card mb-20">
      <div class="card-header">
        <h4><span class="badge badge-warning" style="margin-right:8px;"><?= count($pendingBookings) ?></span>Pending Requests</h4>
        <a href="<?= APP_URL ?>/provider/bookings.php?status=pending" class="btn btn-ghost btn-sm">View All</a>
      </div>
      <div class="card-body" style="padding:0;">
        <?php foreach ($pendingBookings as $b): ?>
        <div style="display:flex;gap:14px;padding:16px;border-bottom:1px solid var(--border);align-items:flex-start;">
          <img src="<?= avatarUrl($b['client_avatar'], $b['client_name']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;flex-shrink:0;">
          <div style="flex:1;">
            <div style="font-weight:600;"><?= clean($b['client_name']) ?></div>
            <div style="font-size:.85rem;color:var(--muted);margin-bottom:4px;"><?= clean($b['event_title']) ?></div>
            <div style="font-size:.82rem;"><i class="fa fa-calendar" style="color:var(--primary);"></i> <?= dateHuman($b['event_date']) ?> · <?= timeHuman($b['event_time']) ?></div>
            <div style="font-size:.82rem;"><i class="fa fa-map-marker-alt" style="color:var(--muted);"></i> <?= clean(truncate($b['event_location'], 40)) ?></div>
          </div>
          <div style="display:flex;gap:6px;flex-direction:column;flex-shrink:0;">
            <a href="<?= APP_URL ?>/provider/booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-primary btn-sm">Review</a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Upcoming events -->
    <div class="card">
      <div class="card-header">
        <h4>📅 Upcoming Confirmed Events</h4>
        <a href="<?= APP_URL ?>/provider/bookings.php?status=confirmed" class="btn btn-ghost btn-sm">View All</a>
      </div>
      <?php if (empty($upcoming)): ?>
      <div class="empty-state"><i class="fa fa-calendar"></i><h4>No upcoming events</h4><p>Confirmed bookings will appear here.</p></div>
      <?php else: ?>
      <div class="table-wrapper">
        <table>
          <thead><tr><th>Client</th><th>Event</th><th>Date</th><th>Amount</th></tr></thead>
          <tbody>
          <?php foreach ($upcoming as $b): ?>
          <tr>
            <td><div style="display:flex;align-items:center;gap:8px;"><img src="<?= avatarUrl($b['client_avatar'],$b['client_name']) ?>" style="width:30px;height:30px;border-radius:50%;object-fit:cover;"><span style="font-size:.88rem;"><?= clean($b['client_name']) ?></span></div></td>
            <td style="font-size:.85rem;"><?= clean(truncate($b['event_title'],35)) ?></td>
            <td style="font-size:.82rem;white-space:nowrap;"><?= dateHuman($b['event_date']) ?><br><span style="color:var(--muted);"><?= timeHuman($b['event_time']) ?></span></td>
            <td style="font-weight:700;font-size:.88rem;"><?= $b['agreed_price'] ? money($b['agreed_price']) : '—' ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right column -->
  <div>
    <!-- Profile completion -->
    <div class="card mb-16">
      <div class="card-header"><h4>Profile Completion</h4></div>
      <div class="card-body">
        <?php
        $fields = [
            'Bio'           => !empty($profile['bio']),
            'Tagline'       => !empty($profile['tagline']),
            'City'          => !empty($profile['city']),
            'Base Rate'     => !empty($profile['base_rate']),
            'Profile Photo' => !empty($user['avatar']),
            'Cover Image'   => !empty($profile['cover_image']),
        ];
        $done    = count(array_filter($fields));
        $total_f = count($fields);
        $pct     = round($done / $total_f * 100);
        ?>
        <div style="margin-bottom:10px;font-size:.88rem;font-weight:600;"><?= $pct ?>% complete</div>
        <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;margin-bottom:14px;">
          <div style="height:100%;background:var(--primary);border-radius:4px;width:<?= $pct ?>%;transition:width .4s;"></div>
        </div>
        <?php foreach ($fields as $label => $done_f): ?>
        <div style="display:flex;align-items:center;gap:8px;font-size:.83rem;margin-bottom:6px;">
          <i class="fa fa-<?= $done_f ? 'check-circle' : 'circle' ?>" style="color:<?= $done_f ? 'var(--success)' : 'var(--border-dark)' ?>;"></i>
          <?= $label ?>
        </div>
        <?php endforeach; ?>
        <?php if ($pct < 100): ?>
        <a href="<?= APP_URL ?>/provider/profile-setup.php" class="btn btn-outline btn-sm btn-block mt-8">Complete Profile</a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Recent Reviews -->
    <div class="card">
      <div class="card-header"><h4>⭐ Recent Reviews</h4></div>
      <?php if (empty($recentReviews)): ?>
      <div class="empty-state" style="padding:24px;"><i class="fa fa-star" style="opacity:.3;"></i><p style="font-size:.85rem;">No reviews yet. Complete events to earn reviews!</p></div>
      <?php else: ?>
      <div class="card-body" style="padding:12px;display:flex;flex-direction:column;gap:12px;">
        <?php foreach ($recentReviews as $r): ?>
        <div style="padding:10px;background:var(--light);border-radius:var(--radius-sm);">
          <div style="display:flex;gap:10px;margin-bottom:8px;align-items:center;">
            <img src="<?= avatarUrl($r['client_avatar'],$r['client_name']) ?>" style="width:34px;height:34px;border-radius:50%;object-fit:cover;">
            <div>
              <div style="font-weight:600;font-size:.85rem;"><?= clean($r['client_name']) ?></div>
              <div style="font-size:.75rem;"><?= renderStars((float)$r['overall_rating']) ?></div>
            </div>
            <span style="margin-left:auto;font-size:.75rem;color:var(--muted);"><?= timeAgo($r['created_at']) ?></span>
          </div>
          <?php if ($r['comment']): ?><p style="font-size:.82rem;color:var(--medium);"><?= clean(truncate($r['comment'], 80)) ?></p><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<style>
@media(max-width:900px){ .prov-dash-grid{ grid-template-columns:1fr !important; } }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
