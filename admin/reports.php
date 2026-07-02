<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

$period = get('period', '30'); // days
$from   = get('from') ?: date('Y-m-d', strtotime("-{$period} days"));
$to     = get('to')   ?: date('Y-m-d');

// Revenue
$revenue = db()->fetch(
    "SELECT SUM(p.amount) AS gross, COUNT(p.id) AS payment_count
     FROM payments p WHERE p.status = 'completed' AND DATE(p.paid_at) BETWEEN ? AND ?",
    [$from, $to]
);
$gross      = (float)($revenue['gross'] ?? 0);
$commission = $gross * COMMISSION_RATE;
$net        = $gross - $commission;

// Bookings in period
$bookingSummary = db()->fetch(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN booking_status='completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN booking_status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN booking_status='pending'   THEN 1 ELSE 0 END) AS pending
     FROM bookings WHERE DATE(created_at) BETWEEN ? AND ?",
    [$from, $to]
);

// New users in period
$newUsers = db()->fetch(
    "SELECT COUNT(*) AS total, SUM(CASE WHEN role='client' THEN 1 ELSE 0 END) AS clients, SUM(CASE WHEN role='provider' THEN 1 ELSE 0 END) AS providers
     FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?",
    [$from, $to]
);

// Daily revenue (last 30 days)
$dailyRevenue = db()->fetchAll(
    "SELECT DATE(p.paid_at) AS day, SUM(p.amount) AS amount
     FROM payments p WHERE p.status = 'completed' AND DATE(p.paid_at) BETWEEN ? AND ?
     GROUP BY day ORDER BY day ASC",
    [$from, $to]
);

// Top providers by bookings
$topProviders = db()->fetchAll(
    "SELECT u.name, u.avatar, pp.category, pp.city,
            COUNT(b.id) AS booking_count,
            SUM(b.agreed_price) AS total_revenue,
            pp.rating
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.status = 'completed' AND DATE(b.created_at) BETWEEN ? AND ?
     GROUP BY pp.id, u.name, u.avatar, pp.category, pp.city, pp.rating ORDER BY booking_count DESC LIMIT 10",
    [$from, $to]
);

// Category breakdown
$categoryBreakdown = db()->fetchAll(
    "SELECT pp.category, COUNT(b.id) AS bookings, SUM(b.agreed_price) AS revenue
     FROM bookings b JOIN provider_profiles pp ON pp.id = b.provider_id
     WHERE DATE(b.created_at) BETWEEN ? AND ?
     GROUP BY pp.category ORDER BY bookings DESC",
    [$from, $to]
);

$isDashboard = true;
$pageTitle   = 'Reports & Analytics';
$extraHead   = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Reports & Analytics</h2><p>Platform performance for <?= date('d M Y', strtotime($from)) ?> – <?= date('d M Y', strtotime($to)) ?></p></div>
  <div class="page-actions">
    <a href="?period=7" class="btn btn-<?= $period==='7'?'primary':'ghost' ?> btn-sm">7 Days</a>
    <a href="?period=30" class="btn btn-<?= $period==='30'?'primary':'ghost' ?> btn-sm">30 Days</a>
    <a href="?period=90" class="btn btn-<?= $period==='90'?'primary':'ghost' ?> btn-sm">90 Days</a>
  </div>
</div>

<!-- Custom date range -->
<div class="card mb-20">
  <div class="card-body" style="padding:14px;">
    <form method="GET" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
      <div class="form-group" style="margin:0;">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= $from ?>">
      </div>
      <div class="form-group" style="margin:0;">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= $to ?>">
      </div>
      <button type="submit" class="btn btn-primary">Apply Range</button>
    </form>
  </div>
</div>

<!-- Summary stats -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px;margin-bottom:24px;">
  <div class="stat-card"><div class="stat-card-icon green"><i class="fa fa-dollar-sign"></i></div><div><div class="stat-val"><?= money($gross) ?></div><div class="stat-label">Gross Revenue</div></div></div>
  <div class="stat-card"><div class="stat-card-icon purple"><i class="fa fa-hand-holding-usd"></i></div><div><div class="stat-val"><?= money($commission) ?></div><div class="stat-label">Platform Earnings</div></div></div>
  <div class="stat-card"><div class="stat-card-icon blue"><i class="fa fa-calendar-check"></i></div><div><div class="stat-val"><?= $bookingSummary['total'] ?></div><div class="stat-label">Bookings</div></div></div>
  <div class="stat-card"><div class="stat-card-icon amber"><i class="fa fa-users"></i></div><div><div class="stat-val"><?= $newUsers['total'] ?></div><div class="stat-label">New Users</div></div></div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;" class="report-grid">
  <!-- Revenue chart -->
  <div class="card">
    <div class="card-header"><h4>Daily Revenue Trend</h4></div>
    <div class="card-body">
      <?php if (empty($dailyRevenue)): ?>
      <div class="empty-state" style="padding:20px;"><i class="fa fa-chart-area"></i><p>No revenue data in this period.</p></div>
      <?php else: ?>
      <div class="chart-container"><canvas id="revenueChart"></canvas></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Category breakdown -->
  <div class="card">
    <div class="card-header"><h4>Bookings by Category</h4></div>
    <div class="card-body">
      <?php if (empty($categoryBreakdown)): ?>
      <div class="empty-state" style="padding:20px;"><i class="fa fa-chart-pie"></i><p>No bookings in this period.</p></div>
      <?php else: ?>
      <div class="chart-container"><canvas id="categoryChart"></canvas></div>
      <div style="margin-top:12px;display:flex;flex-direction:column;gap:8px;">
        <?php foreach ($categoryBreakdown as $cb): ?>
        <div style="display:flex;justify-content:space-between;font-size:.85rem;">
          <span><?= categoryIcon($cb['category']) ?> <?= categoryLabel($cb['category']) ?></span>
          <span><strong><?= $cb['bookings'] ?> bookings</strong> · <?= $cb['revenue'] ? money((float)$cb['revenue']) : '—' ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Booking summary -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;" class="report-grid">
  <div class="card">
    <div class="card-header"><h4>Booking Outcomes</h4></div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <?php foreach ([
          ['label'=>'Total Bookings', 'val'=>$bookingSummary['total'],    'color'=>'var(--primary)'],
          ['label'=>'Completed',      'val'=>$bookingSummary['completed'],'color'=>'var(--success)'],
          ['label'=>'Pending',        'val'=>$bookingSummary['pending'],  'color'=>'var(--warning)'],
          ['label'=>'Cancelled',      'val'=>$bookingSummary['cancelled'],'color'=>'var(--danger)'],
        ] as $item): ?>
        <div style="text-align:center;padding:16px;background:var(--light);border-radius:var(--radius-sm);">
          <div style="font-size:1.8rem;font-weight:800;color:<?= $item['color'] ?>;"><?= $item['val'] ?></div>
          <div style="font-size:.82rem;color:var(--muted);"><?= $item['label'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><h4>New User Signups</h4></div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;">
        <?php foreach ([
          ['label'=>'Total',     'val'=>$newUsers['total'],    'color'=>'var(--primary)'],
          ['label'=>'Clients',   'val'=>$newUsers['clients'],  'color'=>'var(--info)'],
          ['label'=>'Providers', 'val'=>$newUsers['providers'],'color'=>'var(--secondary)'],
        ] as $item): ?>
        <div style="text-align:center;padding:16px;background:var(--light);border-radius:var(--radius-sm);">
          <div style="font-size:1.8rem;font-weight:800;color:<?= $item['color'] ?>;"><?= $item['val'] ?></div>
          <div style="font-size:.82rem;color:var(--muted);"><?= $item['label'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Top Providers -->
<div class="card">
  <div class="card-header"><h4>Top Performing Providers</h4></div>
  <?php if (empty($topProviders)): ?>
  <div class="empty-state" style="padding:24px;"><i class="fa fa-trophy"></i><p>No completed bookings in this period.</p></div>
  <?php else: ?>
  <div class="table-wrapper">
    <table>
      <thead><tr><th>#</th><th>Provider</th><th>Category</th><th>Location</th><th>Bookings</th><th>Revenue</th><th>Rating</th></tr></thead>
      <tbody>
      <?php foreach ($topProviders as $i => $p): ?>
      <tr>
        <td style="font-weight:700;font-size:.9rem;color:var(--muted);"><?= $i+1 ?></td>
        <td><div style="display:flex;align-items:center;gap:8px;"><img src="<?= avatarUrl($p['avatar'],$p['name']) ?>" style="width:32px;height:32px;border-radius:50%;object-fit:cover;"><span style="font-weight:600;font-size:.88rem;"><?= clean($p['name']) ?></span></div></td>
        <td style="font-size:.85rem;"><?= categoryLabel($p['category']) ?></td>
        <td style="font-size:.85rem;"><?= clean($p['city'] ?? '—') ?></td>
        <td style="font-weight:700;"><?= $p['booking_count'] ?></td>
        <td style="font-weight:700;color:var(--success);"><?= $p['total_revenue'] ? money((float)$p['total_revenue']) : '—' ?></td>
        <td><?= renderStars((float)$p['rating']) ?> <?= number_format((float)$p['rating'],1) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<style>@media(max-width:900px){.report-grid{grid-template-columns:1fr !important;}}</style>

<?php if (!empty($dailyRevenue)): ?>
<script>
new Chart(document.getElementById('revenueChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode(array_map(fn($r) => date('d M', strtotime($r['day'])), $dailyRevenue)) ?>,
    datasets: [{ label: 'Revenue (TZS)', data: <?= json_encode(array_column($dailyRevenue,'amount')) ?>, borderColor: '#10B981', backgroundColor: 'rgba(16,185,129,.1)', tension: 0.4, fill: true }]
  },
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: v => 'TZS '+v.toLocaleString() } } } }
});
</script>
<?php endif; ?>

<?php if (!empty($categoryBreakdown)): ?>
<script>
new Chart(document.getElementById('categoryChart'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_map(fn($c) => categoryLabel($c['category']), $categoryBreakdown)) ?>,
    datasets: [{ data: <?= json_encode(array_column($categoryBreakdown,'bookings')) ?>, backgroundColor: ['#7C3AED','#F59E0B','#10B981','#3B82F6','#EF4444'], borderWidth: 0 }]
  },
  options: { responsive: true, maintainAspectRatio: false, cutout: '60%', plugins: { legend: { position: 'bottom' } } }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
