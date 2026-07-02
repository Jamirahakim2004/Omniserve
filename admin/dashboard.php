<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

$user = currentUser();

// Platform stats
$stats = [
    'total_users'     => db()->count('users', "role != 'admin'"),
    'total_clients'   => db()->count('users', "role = 'client'"),
    'total_providers' => db()->count('provider_profiles', '1=1'),
    'approved_prov'   => db()->count('provider_profiles', 'is_approved = 1'),
    'pending_prov'    => db()->count('provider_profiles', 'is_approved = 0'),
    'total_bookings'  => db()->count('bookings', '1=1'),
    'pending_book'    => db()->count('bookings', "booking_status = 'pending'"),
    'confirmed_book'  => db()->count('bookings', "booking_status = 'confirmed'"),
    'completed_book'  => db()->count('bookings', "booking_status = 'completed'"),
    'total_appointments' => db()->count('consultation_appointments', '1=1'),
    'pending_appointments' => db()->count('consultation_appointments', "status = 'pending'"),
    'confirmed_appointments' => db()->count('consultation_appointments', "status = 'confirmed'"),
    'total_revenue'   => db()->fetch("SELECT SUM(amount) AS s FROM payments WHERE status = 'completed'")['s'] ?? 0,
];

// Recent bookings
$recentBookings = db()->fetchAll(
    "SELECT b.*, u.name AS client_name, pp.category, pu.name AS provider_name
     FROM bookings b
     JOIN users u ON u.id = b.client_id
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users pu ON pu.id = pp.user_id
     ORDER BY b.created_at DESC LIMIT 8"
);

// Recent consultation appointments
$recentAppointments = db()->fetchAll(
    "SELECT ca.*, b.event_title, uc.name AS client_name, up.name AS provider_name
     FROM consultation_appointments ca
     JOIN bookings b ON b.id = ca.booking_id
     JOIN users uc ON uc.id = ca.client_id
     JOIN provider_profiles pp ON pp.id = ca.provider_id
     JOIN users up ON up.id = pp.user_id
     ORDER BY ca.created_at DESC LIMIT 8"
);

// Pending providers
$pendingProviders = db()->fetchAll(
    "SELECT pp.*, u.name, u.email, u.avatar, u.created_at AS joined
     FROM provider_profiles pp JOIN users u ON u.id = pp.user_id
     WHERE pp.is_approved = 0
     ORDER BY pp.created_at DESC LIMIT 6"
);

// Monthly bookings (last 6 months)
$monthlyStats = db()->fetchAll(
    "SELECT DATE_FORMAT(created_at, '%b') AS month, COUNT(*) AS total, SUM(agreed_price) AS revenue
     FROM bookings WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(created_at, '%Y-%m'), DATE_FORMAT(created_at, '%b')
     ORDER BY DATE_FORMAT(created_at, '%Y-%m') ASC"
);

// Recent users
$recentUsers = db()->fetchAll(
    "SELECT * FROM users WHERE role != 'admin' ORDER BY created_at DESC LIMIT 6"
);

$isDashboard = true;
$pageTitle   = 'Admin Dashboard';
$extraHead   = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Platform Overview</h2>
    <p>Welcome back, <?= clean($user['name']) ?>! Here's what's happening on Jamila today.</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/admin/reports.php" class="btn btn-primary"><i class="fa fa-chart-bar"></i> View Reports</a>
  </div>
</div>

<!-- Stats Grid -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:28px;">
  <div class="stat-card"><div class="stat-card-icon purple"><i class="fa fa-users"></i></div><div><div class="stat-val"><?= number_format($stats['total_users']) ?></div><div class="stat-label">Total Users</div></div></div>
  <div class="stat-card"><div class="stat-card-icon blue"><i class="fa fa-user-tie"></i></div><div><div class="stat-val"><?= number_format($stats['total_clients']) ?></div><div class="stat-label">Clients</div></div></div>
  <div class="stat-card"><div class="stat-card-icon amber"><i class="fa fa-star"></i></div><div><div class="stat-val"><?= number_format($stats['total_providers']) ?></div><div class="stat-label">Providers</div></div></div>
  <div class="stat-card"><div class="stat-card-icon green"><i class="fa fa-calendar-check"></i></div><div><div class="stat-val"><?= number_format($stats['total_bookings']) ?></div><div class="stat-label">Total Bookings</div></div></div>
  <div class="stat-card"><div class="stat-card-icon indigo"><i class="fa fa-calendar-alt"></i></div><div><div class="stat-val"><?= number_format($stats['total_appointments']) ?></div><div class="stat-label">Consultations</div></div></div>
  <div class="stat-card"><div class="stat-card-icon green"><i class="fa fa-dollar-sign"></i></div><div><div class="stat-val"><?= money((float)$stats['total_revenue']) ?></div><div class="stat-label">Platform Revenue</div></div></div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;" class="admin-top-grid">
  <!-- Bookings chart -->
  <div class="card">
    <div class="card-header"><h4>Booking Trend (Last 6 Months)</h4></div>
    <div class="card-body"><div class="chart-container"><canvas id="bookingChart"></canvas></div></div>
  </div>

  <!-- Booking status breakdown -->
  <div class="card">
    <div class="card-header"><h4>Booking Status Breakdown</h4></div>
    <div class="card-body">
      <div class="chart-container"><canvas id="statusChart"></canvas></div>
      <div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:12px;font-size:.82rem;">
        <span><span style="color:#F59E0B;">●</span> Pending: <?= $stats['pending_book'] ?></span>
        <span><span style="color:#10B981;">●</span> Confirmed: <?= $stats['confirmed_book'] ?></span>
        <span><span style="color:#3B82F6;">●</span> Completed: <?= $stats['completed_book'] ?></span>
      </div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;" class="admin-bot-grid">
  <!-- Recent Bookings -->
  <div class="card">
    <div class="card-header"><h4>Recent Bookings</h4><a href="<?= APP_URL ?>/admin/bookings.php" class="btn btn-ghost btn-sm">View All</a></div>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Ref</th><th>Client</th><th>Provider</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recentBookings as $b): ?>
        <tr>
          <td><code style="font-size:.75rem;"><?= clean($b['booking_ref']) ?></code></td>
          <td style="font-size:.85rem;"><?= clean($b['client_name']) ?></td>
          <td style="font-size:.85rem;"><?= clean($b['provider_name']) ?></td>
          <td style="font-size:.8rem;"><?= dateHuman($b['event_date']) ?></td>
          <td><?= statusBadge($b['booking_status']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Recent Consultation Appointments -->
  <div class="card">
    <div class="card-header"><h4>Consultation Appointments</h4><a href="<?= APP_URL ?>/admin/appointments.php" class="btn btn-ghost btn-sm">View All</a></div>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Event</th><th>Client</th><th>Provider</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recentAppointments as $a): ?>
        <tr>
          <td style="font-size:.8rem;max-width:150px;overflow:hidden;text-overflow:ellipsis;"><?= clean($a['event_title']) ?></td>
          <td style="font-size:.85rem;"><?= clean($a['client_name']) ?></td>
          <td style="font-size:.85rem;"><?= clean($a['provider_name']) ?></td>
          <td style="font-size:.8rem;"><?= dateHuman($a['appointment_date']) ?></td>
          <td><?= statusBadge($a['status']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<style>
@media(max-width:900px){ .admin-top-grid, .admin-bot-grid{ grid-template-columns:1fr !important; } }
</style>

<script>
// Booking trend chart
const bCtx = document.getElementById('bookingChart');
if (bCtx) {
  new Chart(bCtx, {
    type: 'line',
    data: {
      labels: <?= json_encode(array_column($monthlyStats, 'month')) ?>,
      datasets: [{
        label: 'Bookings',
        data: <?= json_encode(array_column($monthlyStats, 'total')) ?>,
        borderColor: '#7C3AED', backgroundColor: 'rgba(124,58,237,.1)',
        tension: 0.4, fill: true, pointBackgroundColor: '#7C3AED'
      }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
  });
}

// Status pie chart
const sCtx = document.getElementById('statusChart');
if (sCtx) {
  new Chart(sCtx, {
    type: 'doughnut',
    data: {
      labels: ['Pending','Confirmed','Completed','Cancelled'],
      datasets: [{ data: [<?= $stats['pending_book'] ?>,<?= $stats['confirmed_book'] ?>,<?= $stats['completed_book'] ?>,<?= db()->count('bookings',"booking_status='cancelled'") ?>], backgroundColor: ['#F59E0B','#10B981','#3B82F6','#6B7280'], borderWidth: 0 }]
    },
    options: { responsive: true, maintainAspectRatio: false, cutout: '65%', plugins: { legend: { position: 'right' } } }
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
