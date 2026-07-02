<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user   = currentUser();
$userId = (int)$user['id'];
$status = get('status', 'all');
$page   = max(1, (int)get('page', 1));

$where  = ['b.client_id = ?'];
$params = [$userId];
if ($status !== 'all' && array_key_exists($status, BOOKING_STATUSES)) {
    $where[] = 'b.booking_status = ?';
    $params[] = $status;
}
$whereStr = implode(' AND ', $where);

$total    = db()->count('bookings b', $whereStr, $params);
$paginData = paginate($total, 10, $page, APP_URL . '/client/my-bookings.php?status=' . $status);

$bookings = db()->fetchAll(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, pp.category, pp.city
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE {$whereStr}
     ORDER BY b.created_at DESC
     LIMIT 10 OFFSET " . $paginData['offset'],
    $params
);

// Tab counts
$counts = [];
foreach (['all', 'pending', 'confirmed', 'completed', 'cancelled'] as $s) {
    $w = $s === 'all' ? 'client_id = ?' : 'client_id = ? AND booking_status = ?';
    $p = $s === 'all' ? [$userId] : [$userId, $s];
    $counts[$s] = db()->count('bookings', $w, $p);
}

$isDashboard = true;
$pageTitle   = 'My Bookings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>My Bookings</h2><p>Track all your entertainment booking requests and event history.</p></div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/client/search.php" class="btn btn-primary"><i class="fa fa-plus"></i> New Booking</a>
  </div>
</div>

<!-- Status tabs -->
<div class="tabs" style="margin-bottom:24px;">
  <?php foreach ([
    'all'       => 'All',
    'pending'   => 'Pending',
    'confirmed' => 'Confirmed',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
  ] as $s => $label): ?>
  <a href="?status=<?= $s ?>" class="tab-btn <?= $status === $s ? 'active' : '' ?>" style="text-decoration:none;">
    <?= $label ?> <span class="badge badge-<?= $status === $s ? 'primary' : 'dark' ?>" style="font-size:.7rem;"><?= $counts[$s] ?></span>
  </a>
  <?php endforeach; ?>
</div>

<?php if (empty($bookings)): ?>
<div class="empty-state card">
  <i class="fa fa-calendar-times"></i>
  <h4>No <?= $status !== 'all' ? $status . ' ' : '' ?>bookings found</h4>
  <p>Start by finding the perfect entertainment provider for your next event.</p>
  <a href="<?= APP_URL ?>/client/search.php" class="btn btn-primary mt-16">Browse Providers</a>
</div>
<?php else: ?>
<div class="card">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>Ref</th>
          <th>Provider</th>
          <th>Event</th>
          <th>Date & Time</th>
          <th>Location</th>
          <th>Price</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($bookings as $b): ?>
        <tr>
          <td><code style="font-size:.78rem;color:var(--primary);"><?= clean($b['booking_ref']) ?></code></td>
          <td>
            <div style="display:flex;align-items:center;gap:10px;">
              <img src="<?= avatarUrl($b['provider_avatar'], $b['provider_name']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
              <div>
                <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $b['provider_id'] ?>" style="font-weight:600;font-size:.88rem;"><?= clean($b['provider_name']) ?></a>
                <div style="font-size:.78rem;color:var(--muted);"><?= categoryLabel($b['category']) ?></div>
              </div>
            </div>
          </td>
          <td>
            <div style="font-weight:500;font-size:.88rem;"><?= clean(truncate($b['event_title'], 35)) ?></div>
            <?php if ($b['event_type']): ?><div style="font-size:.78rem;color:var(--muted);"><?= clean($b['event_type']) ?></div><?php endif; ?>
          </td>
          <td style="font-size:.85rem;white-space:nowrap;">
            <?= dateHuman($b['event_date']) ?><br>
            <span style="color:var(--muted);"><?= timeHuman($b['event_time']) ?> · <?= $b['event_duration'] ?>hr</span>
          </td>
          <td style="font-size:.82rem;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= clean($b['event_location']) ?></td>
          <td style="font-weight:700;font-size:.88rem;"><?= $b['agreed_price'] ? money($b['agreed_price']) : '—' ?></td>
          <td>
            <?php
            // Calculate event end time (start time + duration in hours)
            $eventStart = strtotime($b['event_date'] . ' ' . $b['event_time']);
            $eventEnd = strtotime('+' . $b['event_duration'] . ' hours', $eventStart);
            $eventPassed = time() > $eventEnd;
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
          </td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-ghost btn-sm">View</a>
              <?php if ($b['booking_status'] === 'completed' && !db()->fetch('SELECT id FROM reviews WHERE booking_id = ?', [$b['id']])): ?>
              <a href="<?= APP_URL ?>/client/review.php?booking_id=<?= $b['id'] ?>" class="btn btn-secondary btn-sm">Review</a>
              <?php endif; ?>
              <?php if (in_array($b['booking_status'], ['pending','confirmed'])): ?>
              <a href="<?= APP_URL ?>/client/messages.php?booking_id=<?= $b['id'] ?>" class="btn btn-outline btn-sm">Message</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?= renderPagination($paginData) ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
