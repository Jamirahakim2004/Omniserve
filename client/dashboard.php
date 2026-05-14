<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user   = currentUser();
$userId = (int)$user['id'];

// Stats
$totalBookings    = db()->count('bookings', 'client_id = ?', [$userId]);
$pendingBookings  = db()->count('bookings', 'client_id = ? AND status = ?', [$userId, 'pending']);
$completedEvents  = db()->count('bookings', 'client_id = ? AND status = ?', [$userId, 'completed']);
$unreadMessages   = unreadMessageCount($userId);

// Upcoming bookings (next 30 days)
$upcomingBookings = db()->fetchAll(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, pp.category, pp.city
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.client_id = ? AND b.status IN ('pending','confirmed') AND b.event_date >= CURDATE()
     ORDER BY b.event_date ASC LIMIT 5",
    [$userId]
);

// Recent bookings
$recentBookings = db()->fetchAll(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, pp.category
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.client_id = ?
     ORDER BY b.created_at DESC LIMIT 6",
    [$userId]
);

// Suggested providers
$suggested = db()->fetchAll(
    "SELECT pp.*, u.name, u.avatar FROM provider_profiles pp
     JOIN users u ON u.id = pp.user_id
     WHERE pp.is_approved = 1
     ORDER BY pp.rating DESC, RAND() LIMIT 4"
);

$isDashboard = true;
$pageTitle   = 'Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page header -->
<div class="page-header">
  <div>
    <h2>Welcome back, <?= clean(explode(' ', $user['name'])[0]) ?>! 👋</h2>
    <p>Manage your bookings, explore talent, and plan your next unforgettable event.</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/search.php" class="btn btn-primary"><i class="fa fa-search"></i> Find Talent</a>
  </div>
</div>

<!-- Stats -->
<div class="stat-cards">
  <div class="stat-card">
    <div class="stat-card-icon purple"><i class="fa fa-calendar-check"></i></div>
    <div><div class="stat-val"><?= $totalBookings ?></div><div class="stat-label">Total Bookings</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon amber"><i class="fa fa-clock"></i></div>
    <div><div class="stat-val"><?= $pendingBookings ?></div><div class="stat-label">Pending</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon green"><i class="fa fa-check-circle"></i></div>
    <div><div class="stat-val"><?= $completedEvents ?></div><div class="stat-label">Events Completed</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon blue"><i class="fa fa-comments"></i></div>
    <div><div class="stat-val"><?= $unreadMessages ?></div><div class="stat-label">Unread Messages</div></div>
  </div>
</div>

<!-- Quick Actions -->
<div class="quick-actions mb-24">
  <a href="<?= APP_URL ?>/client/search.php?category=mc" class="quick-action"><i class="fa fa-microphone">🎤</i><span>Find an MC</span></a>
  <a href="<?= APP_URL ?>/client/search.php?category=dj" class="quick-action"><i>🎧</i><span>Find a DJ</span></a>
  <a href="<?= APP_URL ?>/client/search.php?category=performance_group" class="quick-action"><i>🎭</i><span>Performance Group</span></a>
  <a href="<?= APP_URL ?>/client/my-bookings.php" class="quick-action"><i class="fa fa-calendar-alt"></i><span>My Bookings</span></a>
  <a href="<?= APP_URL ?>/client/messages.php" class="quick-action"><i class="fa fa-comments"></i><span>Messages <?= $unreadMessages > 0 ? "({$unreadMessages})" : '' ?></span></a>
  <a href="<?= APP_URL ?>/client/profile.php" class="quick-action"><i class="fa fa-user-edit"></i><span>Edit Profile</span></a>
</div>

<div style="display:grid;grid-template-columns:1fr 360px;gap:24px;" class="dashboard-main-grid">
  <!-- Left column -->
  <div>
    <!-- Upcoming Bookings -->
    <div class="card mb-24">
      <div class="card-header">
        <h4><i class="fa fa-calendar-check" style="color:var(--primary);margin-right:8px;"></i>Upcoming Events</h4>
        <a href="<?= APP_URL ?>/client/my-bookings.php" class="btn btn-ghost btn-sm">View All</a>
      </div>
      <?php if (empty($upcomingBookings)): ?>
      <div class="empty-state">
        <i class="fa fa-calendar"></i>
        <h4>No upcoming events</h4>
        <p>Start by finding the perfect entertainment for your next event.</p>
        <a href="<?= APP_URL ?>/client/search.php" class="btn btn-primary mt-16">Browse Providers</a>
      </div>
      <?php else: ?>
      <div class="table-wrapper">
        <table>
          <thead><tr><th>Provider</th><th>Event</th><th>Date</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($upcomingBookings as $b): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px;">
                <img src="<?= avatarUrl($b['provider_avatar'], $b['provider_name']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
                <div>
                  <div style="font-weight:600;font-size:.88rem;"><?= clean($b['provider_name']) ?></div>
                  <div style="font-size:.78rem;color:var(--muted);"><?= categoryLabel($b['category']) ?></div>
                </div>
              </div>
            </td>
            <td style="font-size:.88rem;"><?= clean($b['event_title']) ?></td>
            <td style="font-size:.85rem;white-space:nowrap;"><?= dateHuman($b['event_date']) ?><br><span style="color:var(--muted);"><?= timeHuman($b['event_time']) ?></span></td>
            <td><?= statusBadge($b['status']) ?></td>
            <td><a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-ghost btn-sm">View</a></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Recent Bookings -->
    <?php if (!empty($recentBookings)): ?>
    <div class="card">
      <div class="card-header">
        <h4><i class="fa fa-history" style="color:var(--primary);margin-right:8px;"></i>Booking History</h4>
        <a href="<?= APP_URL ?>/client/my-bookings.php" class="btn btn-ghost btn-sm">See All</a>
      </div>
      <div class="table-wrapper">
        <table>
          <thead><tr><th>Provider</th><th>Event</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentBookings as $b): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px;">
                <img src="<?= avatarUrl($b['provider_avatar'], $b['provider_name']) ?>" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
                <span style="font-size:.88rem;font-weight:500;"><?= clean($b['provider_name']) ?></span>
              </div>
            </td>
            <td style="font-size:.85rem;"><?= clean(truncate($b['event_title'],40)) ?></td>
            <td style="font-size:.82rem;color:var(--muted);"><?= dateHuman($b['event_date']) ?></td>
            <td style="font-size:.88rem;font-weight:600;"><?= $b['agreed_price'] ? money($b['agreed_price']) : '—' ?></td>
            <td><?= statusBadge($b['status']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Right column -->
  <div>
    <!-- Suggested Providers -->
    <div class="card">
      <div class="card-header">
        <h4>✨ Suggested for You</h4>
        <a href="<?= APP_URL ?>/client/search.php" class="btn btn-ghost btn-sm">Browse All</a>
      </div>
      <div class="card-body" style="padding:12px;">
        <?php foreach ($suggested as $p): ?>
        <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $p['id'] ?>" style="text-decoration:none;">
          <div style="display:flex;gap:12px;padding:10px;border-radius:var(--radius-sm);transition:background .2s;" onmouseover="this.style.background='var(--light)'" onmouseout="this.style.background=''">
            <img src="<?= avatarUrl($p['avatar'], $p['name']) ?>" style="width:46px;height:46px;border-radius:50%;object-fit:cover;flex-shrink:0;">
            <div style="flex:1;min-width:0;">
              <div style="font-weight:600;font-size:.9rem;color:var(--dark);"><?= clean($p['name']) ?></div>
              <div style="font-size:.78rem;color:var(--muted);"><?= categoryIcon($p['category']) ?> <?= categoryLabel($p['category']) ?> · <?= clean($p['city'] ?? '') ?></div>
              <div style="font-size:.78rem;margin-top:2px;"><?= renderStars((float)$p['rating']) ?> <span style="color:var(--muted);">(<?= $p['total_reviews'] ?>)</span></div>
            </div>
            <div style="font-size:.82rem;font-weight:700;color:var(--primary);flex-shrink:0;align-self:center;"><?= $p['base_rate'] ? money((float)$p['base_rate']) : 'Custom' ?></div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Profile completion nudge -->
    <?php if (!$user['avatar']): ?>
    <div class="card mt-16" style="border:2px dashed var(--primary-light);">
      <div class="card-body text-center">
        <div style="font-size:2rem;margin-bottom:8px;">📸</div>
        <h4 style="margin-bottom:6px;">Complete Your Profile</h4>
        <p style="font-size:.85rem;">Add a photo and details to make communication easier with providers.</p>
        <a href="<?= APP_URL ?>/client/profile.php" class="btn btn-outline btn-sm mt-16">Update Profile</a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<style>
@media(max-width:900px){ .dashboard-main-grid{ grid-template-columns:1fr !important; } }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
