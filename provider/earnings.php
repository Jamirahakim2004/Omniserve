<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

// Total earnings — confirmed payments only
$totalEarnings = db()->fetch(
    'SELECT COALESCE(SUM(agreed_price), 0) as total
     FROM bookings
     WHERE provider_id = ? AND payment_status = "confirmed"',
    [$pid]
)['total'];

// This month earnings
$monthEarnings = db()->fetch(
    'SELECT COALESCE(SUM(agreed_price), 0) as total
     FROM bookings
     WHERE provider_id = ?
     AND payment_status = "confirmed"
     AND MONTH(payment_confirmed_at) = MONTH(NOW())
     AND YEAR(payment_confirmed_at) = YEAR(NOW())',
    [$pid]
)['total'];

// Pending payments
$pendingEarnings = db()->fetch(
    'SELECT COALESCE(SUM(agreed_price), 0) as total
     FROM bookings
     WHERE provider_id = ? AND payment_status = "payment_submitted"',
    [$pid]
)['total'];

// Total completed events
$completedEvents = db()->count(
    'bookings',
    'provider_id = ? AND payment_status = "confirmed"',
    [$pid]
);

// Earnings table
$earnings = db()->fetchAll(
    "SELECT
        b.id,
        b.booking_ref,
        u.name as client_name,
        b.event_title,
        b.event_date,
        b.agreed_price,
        b.payment_status,
        b.payment_confirmed_at
     FROM bookings b
     JOIN users u ON u.id = b.client_id
     WHERE b.provider_id = ?
     AND b.payment_status IN ('confirmed', 'payment_submitted')
     ORDER BY b.payment_confirmed_at DESC",
    [$pid]
);

// Monthly earnings for chart (last 6 months)
$monthlyEarnings = db()->fetchAll(
    "SELECT DATE_FORMAT(payment_confirmed_at, '%Y-%m') AS month,
            DATE_FORMAT(payment_confirmed_at, '%b %Y') AS month_label,
            SUM(agreed_price) AS total
     FROM bookings
     WHERE provider_id = ?
     AND payment_status = 'confirmed'
     AND payment_confirmed_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(payment_confirmed_at, '%Y-%m'), DATE_FORMAT(payment_confirmed_at, '%b %Y')
     ORDER BY DATE_FORMAT(payment_confirmed_at, '%Y-%m') ASC",
    [$pid]
);

$isDashboard = true;
$pageTitle   = 'Earnings';
$extraHead   = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Earnings Dashboard</h2><p>Track your income, payments, and financial performance.</p></div>
</div>

<!-- Summary Stats -->
<div class="stat-cards">
  <div class="stat-card">
    <div class="stat-card-icon green"><i class="fa fa-dollar-sign"></i></div>
    <div>
      <div class="stat-val">TZS <?= number_format($totalEarnings, 0, '.', ',') ?></div>
      <div class="stat-label">Total Earnings</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon purple"><i class="fa fa-calendar"></i></div>
    <div>
      <div class="stat-val">TZS <?= number_format($monthEarnings, 0, '.', ',') ?></div>
      <div class="stat-label">This Month</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon amber"><i class="fa fa-clock"></i></div>
    <div>
      <div class="stat-val">TZS <?= number_format($pendingEarnings, 0, '.', ',') ?></div>
      <div class="stat-label">Pending Payments</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon blue"><i class="fa fa-check-circle"></i></div>
    <div>
      <div class="stat-val"><?= $completedEvents ?></div>
      <div class="stat-label">Completed Events</div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 300px;gap:24px;margin-top:24px;" class="earn-grid">
  <!-- Chart + Transactions -->
  <div>
    <!-- Monthly chart -->
    <div class="card mb-20">
      <div class="card-header"><h4>Monthly Earnings (Last 6 Months)</h4></div>
      <div class="card-body">
        <?php if (empty($monthlyEarnings)): ?>
        <div class="empty-state" style="padding:20px;"><i class="fa fa-chart-bar"></i><p>No earnings data yet. Complete bookings to see your chart.</p></div>
        <?php else: ?>
        <div class="chart-container">
          <canvas id="earningsChart"></canvas>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Earnings table -->
    <div class="card">
      <div class="card-header"><h4>Earnings History</h4></div>
      <?php if (empty($earnings)): ?>
      <div class="empty-state" style="padding:24px;"><i class="fa fa-dollar-sign"></i><h4>💰 No earnings yet</h4><p>Complete your first booking to see earnings here.</p></div>
      <?php else: ?>
      <div class="table-wrapper">
        <table>
          <thead><tr><th>Booking Ref</th><th>Client</th><th>Event</th><th>Date</th><th>Amount</th><th>Status</th><th>Confirmed</th></tr></thead>
          <tbody>
          <?php foreach ($earnings as $e): ?>
          <tr>
            <td style="font-size:.82rem;white-space:nowrap;"><?= clean($e['booking_ref']) ?></td>
            <td style="font-size:.85rem;"><?= clean($e['client_name']) ?></td>
            <td style="font-size:.82rem;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= clean($e['event_title']) ?></td>
            <td style="font-size:.82rem;"><?= date('d M Y', strtotime($e['event_date'])) ?></td>
            <td style="font-weight:700;font-size:.88rem;color:var(--success);">TZS <?= number_format($e['agreed_price'], 0, '.', ',') ?></td>
            <td><?= $e['payment_status'] === 'confirmed' ? '<span class="badge badge-success">✅ Confirmed</span>' : '<span class="badge badge-warning">⌛ Pending</span>' ?></td>
            <td style="font-size:.82rem;"><?= $e['payment_confirmed_at'] ? date('d M Y H:i', strtotime($e['payment_confirmed_at'])) : '—' ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Summary -->
  <div>
    <div class="card">
      <div class="card-header"><h4>Earnings Summary</h4></div>
      <div class="card-body">
        <div style="font-size:.85rem;">
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Total Earnings</span><strong>TZS <?= number_format($totalEarnings, 0, '.', ',') ?></strong></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">This Month</span><strong>TZS <?= number_format($monthEarnings, 0, '.', ',') ?></strong></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Pending</span><strong>TZS <?= number_format($pendingEarnings, 0, '.', ',') ?></strong></div>
          <div class="divider" style="margin:8px 0;"></div>
          <div style="display:flex;justify-content:space-between;"><span style="font-weight:700;">Completed Events</span><strong style="color:var(--success);font-size:1.1rem;"><?= $completedEvents ?></strong></div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .earn-grid{ grid-template-columns:1fr !important; } }
</style>

<?php if (!empty($monthlyEarnings)): ?>
<script>
const ctx = document.getElementById('earningsChart');
if (ctx) {
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($monthlyEarnings, 'month_label')) ?>,
      datasets: [{
        label: 'Earnings (TZS)',
        data: <?= json_encode(array_column($monthlyEarnings, 'total')) ?>,
        backgroundColor: 'rgba(124,58,237,0.7)',
        borderColor: '#7C3AED',
        borderWidth: 2,
        borderRadius: 6,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { callback: v => 'TZS ' + v.toLocaleString() } }
      }
    }
  });
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
