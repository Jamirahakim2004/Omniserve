<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

// Earnings summary
$summary = db()->fetch(
    "SELECT
        SUM(CASE WHEN b.status = 'completed' AND p.status = 'completed' AND p.payment_type = 'full' THEN p.amount ELSE 0 END) AS total_earned,
        SUM(CASE WHEN p.status = 'pending'   THEN p.amount ELSE 0 END) AS pending_amount,
        COUNT(DISTINCT b.id) AS paid_bookings
     FROM payments p JOIN bookings b ON b.id = p.booking_id
     WHERE b.provider_id = ?",
    [$pid]
);

$totalEarned   = (float)($summary['total_earned'] ?? 0);
$pendingAmount = (float)($summary['pending_amount'] ?? 0);
$commission    = $totalEarned * COMMISSION_RATE;
$netEarnings   = $totalEarned - $commission;

// Monthly earnings (last 6 months)
$monthlyEarnings = db()->fetchAll(
    "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS month,
            DATE_FORMAT(p.paid_at, '%b %Y') AS month_label,
            SUM(p.amount) AS total
     FROM payments p JOIN bookings b ON b.id = p.booking_id
     WHERE b.provider_id = ? AND b.status = 'completed' AND p.status = 'completed' AND p.payment_type = 'full' AND p.paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(p.paid_at, '%Y-%m'), DATE_FORMAT(p.paid_at, '%b %Y') ORDER BY DATE_FORMAT(p.paid_at, '%Y-%m') ASC",
    [$pid]
);

// Recent transactions
$transactions = db()->fetchAll(
    "SELECT p.*, b.event_title, b.event_date, b.booking_ref, u.name AS client_name
     FROM payments p
     JOIN bookings b ON b.id = p.booking_id
     JOIN users u ON u.id = b.client_id
     WHERE b.provider_id = ?
     ORDER BY p.created_at DESC LIMIT 20",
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
      <div class="stat-val"><?= money($totalEarned) ?></div>
      <div class="stat-label">Gross Earnings</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon purple"><i class="fa fa-hand-holding-usd"></i></div>
    <div>
      <div class="stat-val"><?= money($netEarnings) ?></div>
      <div class="stat-label">Net Earnings (after <?= (int)(COMMISSION_RATE*100) ?>% fee)</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon amber"><i class="fa fa-clock"></i></div>
    <div>
      <div class="stat-val"><?= money($pendingAmount) ?></div>
      <div class="stat-label">Pending Payments</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card-icon blue"><i class="fa fa-receipt"></i></div>
    <div>
      <div class="stat-val"><?= money($commission) ?></div>
      <div class="stat-label">Platform Fee Paid</div>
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

    <!-- Transaction list -->
    <div class="card">
      <div class="card-header"><h4>Recent Transactions</h4></div>
      <?php if (empty($transactions)): ?>
      <div class="empty-state" style="padding:24px;"><i class="fa fa-receipt"></i><h4>No transactions yet</h4><p>Payments will appear here once clients pay for bookings.</p></div>
      <?php else: ?>
      <div class="table-wrapper">
        <table>
          <thead><tr><th>Date</th><th>Client</th><th>Event</th><th>Type</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($transactions as $t): ?>
          <tr>
            <td style="font-size:.82rem;white-space:nowrap;"><?= date('d M Y', strtotime($t['created_at'])) ?></td>
            <td style="font-size:.85rem;"><?= clean($t['client_name']) ?></td>
            <td style="font-size:.82rem;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= clean($t['event_title']) ?></td>
            <td><span class="badge badge-<?= $t['payment_type'] === 'refund' ? 'danger' : 'info' ?>"><?= ucfirst($t['payment_type']) ?></span></td>
            <td style="font-weight:700;font-size:.88rem;<?= $t['payment_type'] === 'refund' ? 'color:var(--danger);' : 'color:var(--success);' ?>"><?= $t['payment_type'] === 'refund' ? '-' : '+' ?><?= money((float)$t['amount']) ?></td>
            <td style="font-size:.82rem;"><?= ucfirst(str_replace('_',' ',$t['payment_method'])) ?></td>
            <td><?= $t['status'] === 'completed' ? '<span class="badge badge-success">Paid</span>' : statusBadge($t['status']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Payout sidebar -->
  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>💳 Request Payout</h4></div>
      <div class="card-body">
        <div style="text-align:center;margin-bottom:20px;">
          <div style="font-size:2rem;font-weight:800;color:var(--success);"><?= money($netEarnings) ?></div>
          <div style="font-size:.85rem;color:var(--muted);">Available for withdrawal</div>
        </div>
        <div class="form-group">
          <label class="form-label">Withdrawal Method</label>
          <select class="form-control">
            <option>M-Pesa</option>
            <option>Bank Transfer</option>
            <option>Airtel Money</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Amount (TZS)</label>
          <input type="number" class="form-control" placeholder="Enter amount" max="<?= $netEarnings ?>" min="1000">
        </div>
        <button class="btn btn-success btn-block" onclick="alert('Payout feature coming soon! Contact support to process your withdrawal.')">
          <i class="fa fa-paper-plane"></i> Request Payout
        </button>
        <p style="font-size:.78rem;color:var(--muted);text-align:center;margin-top:10px;">Payouts processed within 1–3 business days.</p>
      </div>
    </div>

    <!-- Fee breakdown -->
    <div class="card">
      <div class="card-header"><h4>Fee Breakdown</h4></div>
      <div class="card-body">
        <div style="font-size:.85rem;">
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span style="color:var(--muted);">Gross Earnings</span><strong><?= money($totalEarned) ?></strong></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;color:var(--danger);"><span>Platform Fee (<?= (int)(COMMISSION_RATE*100) ?>%)</span><strong>- <?= money($commission) ?></strong></div>
          <div class="divider" style="margin:8px 0;"></div>
          <div style="display:flex;justify-content:space-between;"><span style="font-weight:700;">Net Earnings</span><strong style="color:var(--success);font-size:1.1rem;"><?= money($netEarnings) ?></strong></div>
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
