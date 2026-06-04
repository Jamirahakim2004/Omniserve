<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

$user = currentUser();

$statusFilter = get('status', 'all');
$page = (int)get('page', 1);
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Build query
$where = "1=1";
$params = [];
if ($statusFilter !== 'all') {
    $where .= " AND ca.status = ?";
    $params[] = $statusFilter;
}

$total = db()->count('consultation_appointments', $where, $params);
$appointments = db()->fetchAll(
    "SELECT ca.*, b.event_title, b.event_date as booking_date, uc.name AS client_name, uc.email AS client_email,
            up.name AS provider_name, pp.category
     FROM consultation_appointments ca
     JOIN bookings b ON b.id = ca.booking_id
     JOIN users uc ON uc.id = ca.client_id
     JOIN provider_profiles pp ON pp.id = ca.provider_id
     JOIN users up ON up.id = pp.user_id
     WHERE $where
     ORDER BY ca.created_at DESC
     LIMIT $offset, $perPage",
    $params
);

$pageTitle = 'Consultation Appointments';
$isDashboard = false;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Consultation Appointments</h2>
    <p>View and manage all consultation appointments between clients and providers.</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/admin/dashboard.php" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Dashboard</a>
  </div>
</div>

<!-- Filter Tabs -->
<div class="card" style="margin-bottom:24px;">
  <div class="card-body" style="padding:16px;">
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="?status=all" class="btn <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline' ?>">All (<?= $total ?>)</a>
      <a href="?status=pending" class="btn <?= $statusFilter === 'pending' ? 'btn-primary' : 'btn-outline' ?>">Pending</a>
      <a href="?status=confirmed" class="btn <?= $statusFilter === 'confirmed' ? 'btn-primary' : 'btn-outline' ?>">Confirmed</a>
      <a href="?status=completed" class="btn <?= $statusFilter === 'completed' ? 'btn-primary' : 'btn-outline' ?>">Completed</a>
      <a href="?status=cancelled" class="btn <?= $statusFilter === 'cancelled' ? 'btn-primary' : 'btn-outline' ?>">Cancelled</a>
    </div>
  </div>
</div>

<!-- Appointments Table -->
<div class="card">
  <div class="card-header">
    <h4>Appointments List</h4>
  </div>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Event</th>
          <th>Client</th>
          <th>Provider</th>
          <th>Appointment Date</th>
          <th>Type</th>
          <th>Status</th>
          <th>Confirmed By</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($appointments)): ?>
        <tr>
          <td colspan="9" style="text-align:center;padding:32px;color:var(--muted);">
            <i class="fa fa-calendar-alt" style="font-size:2rem;margin-bottom:12px;"></i>
            <p>No appointments found.</p>
          </td>
        </tr>
        <?php else: ?>
        <?php foreach ($appointments as $a): ?>
        <tr>
          <td><code style="font-size:.75rem;"><?= $a['id'] ?></code></td>
          <td style="font-size:.85rem;max-width:150px;overflow:hidden;text-overflow:ellipsis;"><?= clean($a['event_title']) ?></td>
          <td style="font-size:.85rem;"><?= clean($a['client_name']) ?></td>
          <td style="font-size:.85rem;"><?= clean($a['provider_name']) ?></td>
          <td style="font-size:.8rem;">
            <div><?= date('M j, Y', strtotime($a['appointment_date'])) ?></div>
            <div style="color:var(--muted);font-size:.75rem;"><?= date('g:i A', strtotime($a['appointment_time'])) ?></div>
          </td>
          <td style="font-size:.85rem;"><?= ucfirst($a['appointment_type']) ?></td>
          <td><?= statusBadge($a['status']) ?></td>
          <td style="font-size:.8rem;">
            <?php if ($a['client_confirmed']): ?><span class="text-success">✓ Client</span><?php endif; ?>
            <?php if ($a['provider_confirmed']): ?><span class="text-success">✓ Provider</span><?php endif; ?>
            <?php if (!$a['client_confirmed'] && !$a['provider_confirmed']): ?><span class="text-muted">None</span><?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:4px;">
              <a href="<?= APP_URL ?>/admin/appointment-detail.php?id=<?= $a['id'] ?>" class="btn btn-ghost btn-sm" title="View Details">
                <i class="fa fa-eye"></i>
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  
  <!-- Pagination -->
  <?php if ($total > $perPage): ?>
  <div class="card-body" style="padding:16px;">
    <div style="display:flex;justify-content:space-between;align-items:center;">
      <div style="font-size:.85rem;color:var(--muted);">
        Showing <?= $offset + 1 ?> to <?= min($offset + $perPage, $total) ?> of <?= $total ?> appointments
      </div>
      <div style="display:flex;gap:4px;">
        <?php if ($page > 1): ?>
        <a href="?status=<?= $statusFilter ?>&page=<?= $page - 1 ?>" class="btn btn-outline btn-sm">Previous</a>
        <?php endif; ?>
        <?php if ($page * $perPage < $total): ?>
        <a href="?status=<?= $statusFilter ?>&page=<?= $page + 1 ?>" class="btn btn-outline btn-sm">Next</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
