<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

$status  = get('status', 'all');
$search  = trim(get('q'));
$page    = max(1, (int)get('page', 1));

$where  = ['1=1'];
$params = [];
if ($status !== 'all' && array_key_exists($status, BOOKING_STATUSES)) { $where[] = 'b.booking_status = ?'; $params[] = $status; }
if ($search) {
    $where[] = '(b.booking_ref LIKE ? OR b.event_title LIKE ? OR uc.name LIKE ? OR up.name LIKE ?)';
    $s = "%{$search}%"; $params = array_merge($params, [$s,$s,$s,$s]);
}
$whereStr  = implode(' AND ', $where);

$total     = db()->fetchAll("SELECT COUNT(*) AS cnt FROM bookings b JOIN users uc ON uc.id = b.client_id JOIN provider_profiles pp ON pp.id = b.provider_id JOIN users up ON up.id = pp.user_id WHERE {$whereStr}", $params)[0]['cnt'] ?? 0;
$paginData = paginate((int)$total, 15, $page, APP_URL . '/admin/bookings.php?' . http_build_query(array_diff_key($_GET, ['page'=>''])));

$bookings = db()->fetchAll(
    "SELECT b.*, uc.name AS client_name, uc.avatar AS client_avatar,
            up.name AS provider_name, up.avatar AS provider_avatar, pp.category
     FROM bookings b
     JOIN users uc ON uc.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users up ON up.id = pp.user_id
     WHERE {$whereStr}
     ORDER BY b.created_at DESC
     LIMIT 15 OFFSET " . $paginData['offset'],
    $params
);

// Status counts
$counts = [];
foreach (['all','pending','confirmed','completed','cancelled'] as $s) {
    $w = $s === 'all' ? '1=1' : "booking_status = '$s'";
    $counts[$s] = db()->count('bookings', $w);
}

$isDashboard = true;
$pageTitle   = 'Booking Management';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Booking Management</h2><p>Monitor and manage all platform bookings.</p></div>
</div>

<!-- Tabs -->
<div class="tabs mb-20">
  <?php foreach (['all'=>'All','pending'=>'Pending','confirmed'=>'Confirmed','completed'=>'Completed','cancelled'=>'Cancelled','declined'=>'Declined'] as $s => $label): ?>
  <a href="?status=<?= $s ?><?= $search ? '&q='.urlencode($search) : '' ?>" class="tab-btn <?= $status===$s?'active':'' ?>" style="text-decoration:none;">
    <?= $label ?> <span class="badge badge-<?= $status===$s?'primary':'dark' ?>" style="font-size:.7rem;"><?= $counts[$s] ?></span>
  </a>
  <?php endforeach; ?>
</div>

<!-- Search -->
<div class="card mb-20">
  <div class="card-body" style="padding:14px;">
    <form method="GET" style="display:flex;gap:10px;">
      <input type="hidden" name="status" value="<?= clean($status) ?>">
      <div style="flex:1;">
        <div class="input-group">
          <i class="fa fa-search input-group-icon"></i>
          <input type="text" name="q" class="form-control" placeholder="Search by ref, event title, client or provider…" value="<?= clean($search) ?>">
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Search</button>
      <?php if ($search): ?><a href="?status=<?= clean($status) ?>" class="btn btn-ghost">Clear</a><?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Ref</th><th>Client</th><th>Provider</th><th>Event</th><th>Date</th><th>Price</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
      <?php if (empty($bookings)): ?>
      <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--muted);">No bookings found.</td></tr>
      <?php else: ?>
      <?php foreach ($bookings as $b): ?>
      <tr>
        <td><code style="font-size:.75rem;color:var(--primary);"><?= clean($b['booking_ref']) ?></code></td>
        <td>
          <div style="display:flex;align-items:center;gap:8px;">
            <img src="<?= avatarUrl($b['client_avatar'],$b['client_name']) ?>" style="width:30px;height:30px;border-radius:50%;object-fit:cover;">
            <span style="font-size:.85rem;"><?= clean($b['client_name']) ?></span>
          </div>
        </td>
        <td>
          <div style="display:flex;align-items:center;gap:8px;">
            <img src="<?= avatarUrl($b['provider_avatar'],$b['provider_name']) ?>" style="width:30px;height:30px;border-radius:50%;object-fit:cover;">
            <div>
              <div style="font-size:.85rem;"><?= clean($b['provider_name']) ?></div>
              <div style="font-size:.75rem;color:var(--muted);"><?= categoryLabel($b['category']) ?></div>
            </div>
          </div>
        </td>
        <td style="font-size:.85rem;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= clean($b['event_title']) ?></td>
        <td style="font-size:.82rem;white-space:nowrap;"><?= dateHuman($b['event_date']) ?></td>
        <td style="font-weight:700;font-size:.85rem;"><?= $b['agreed_price'] ? money((float)$b['agreed_price']) : '—' ?></td>
        <td><?= statusBadge($b['booking_status']) ?></td>
        <td>
          <a href="<?= APP_URL ?>/admin/booking-detail.php?id=<?= $b['id'] ?>" class="btn btn-ghost btn-sm">View</a>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?= renderPagination($paginData) ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
