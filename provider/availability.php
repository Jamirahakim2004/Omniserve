<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

$user    = currentUser();
$profile = getProviderProfile((int)$user['id']);
if (!$profile) redirect(APP_URL . '/provider/profile-setup.php');
$pid = (int)$profile['id'];

// Load availability for the next 3 months
$startDate = date('Y-m-01');
$endDate   = date('Y-m-t', strtotime('+2 months'));

$avail = db()->fetchAll(
    'SELECT avail_date, is_available, note FROM provider_availability WHERE provider_id = ? AND avail_date BETWEEN ? AND ?',
    [$pid, $startDate, $endDate]
);

// Build a keyed lookup
$availMap = [];
foreach ($avail as $a) {
    $availMap[$a['avail_date']] = $a;
}

// Booked dates
$booked = db()->fetchAll(
    "SELECT event_date FROM bookings WHERE provider_id = ? AND booking_status IN ('pending','confirmed') AND event_date >= CURDATE()",
    [$pid]
);
$bookedDates = array_column($booked, 'event_date');

// Build JSON for JS calendar
$markedDates = [];
foreach ($availMap as $date => $a) {
    $markedDates[$date] = $a['is_available'] ? 'available' : 'blocked';
}
foreach ($bookedDates as $d) {
    $markedDates[$d] = 'booked';
}

// Handle bulk save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'toggle') {
        $date    = post('date');
        $status  = post('status') === 'available' ? 1 : 0;
        $note    = trim(post('note'));

        // Validate date
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { jsonResponse(['success' => false, 'message' => 'Invalid date']); }

        // Upsert
        $existing = db()->fetch('SELECT id FROM provider_availability WHERE provider_id = ? AND avail_date = ?', [$pid, $date]);
        if ($existing) {
            db()->update('UPDATE provider_availability SET is_available = ?, note = ? WHERE provider_id = ? AND avail_date = ?', [$status, $note, $pid, $date]);
        } else {
            db()->insert('INSERT INTO provider_availability (provider_id, avail_date, is_available, note) VALUES (?,?,?,?)', [$pid, $date, $status, $note]);
        }
        jsonResponse(['success' => true]);
    }

    if ($action === 'bulk_block') {
        $from = post('from');
        $to   = post('to');
        $note = trim(post('note'));
        if ($from && $to && $from <= $to) {
            $cur = new DateTime($from);
            $end = new DateTime($to);
            while ($cur <= $end) {
                $d = $cur->format('Y-m-d');
                $e = db()->fetch('SELECT id FROM provider_availability WHERE provider_id = ? AND avail_date = ?', [$pid, $d]);
                if ($e) db()->update('UPDATE provider_availability SET is_available = 0, note = ? WHERE provider_id = ? AND avail_date = ?', [$note, $pid, $d]);
                else    db()->insert('INSERT INTO provider_availability (provider_id, avail_date, is_available, note) VALUES (?,?,0,?)', [$pid, $d, $note]);
                $cur->modify('+1 day');
            }
            flash('success', 'Dates blocked successfully.');
        } else {
            flash('error', 'Invalid date range.');
        }
        redirect(APP_URL . '/provider/availability.php');
    }
}

$isDashboard = true;
$pageTitle   = 'Manage Availability';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h2>Availability Calendar</h2>
    <p>Set your available and unavailable dates so clients know when to book you.</p>
  </div>
</div>

<!-- Legend -->
<div style="display:flex;gap:16px;margin-bottom:20px;flex-wrap:wrap;">
  <div style="display:flex;align-items:center;gap:8px;font-size:.85rem;"><div style="width:16px;height:16px;border-radius:3px;background:#D1FAE5;"></div> Available</div>
  <div style="display:flex;align-items:center;gap:8px;font-size:.85rem;"><div style="width:16px;height:16px;border-radius:3px;background:#F3F4F6;border:1px solid #E5E7EB;"></div> Not Set</div>
  <div style="display:flex;align-items:center;gap:8px;font-size:.85rem;"><div style="width:16px;height:16px;border-radius:3px;background:#EDE9FE;"></div> Blocked</div>
  <div style="display:flex;align-items:center;gap:8px;font-size:.85rem;"><div style="width:16px;height:16px;border-radius:3px;background:#FEE2E2;"></div> Booked</div>
</div>

<input type="hidden" id="csrf_token" value="<?= csrfToken() ?>" data-api-url="<?= APP_URL ?>/api/availability.php">

<div style="display:grid;grid-template-columns:1fr 300px;gap:24px;" class="avail-grid">
  <!-- Calendar -->
  <div>
    <div class="calendar-wrap" data-marked='<?= htmlspecialchars(json_encode($markedDates), ENT_QUOTES) ?>'>
      <div class="calendar-header">
        <button class="btn btn-ghost btn-sm cal-prev"><i class="fa fa-chevron-left"></i></button>
        <h3 class="cal-month-title"></h3>
        <button class="btn btn-ghost btn-sm cal-next"><i class="fa fa-chevron-right"></i></button>
      </div>
      <div class="calendar-grid">
        <?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $d): ?>
        <div class="calendar-day-name"><?= $d ?></div>
        <?php endforeach; ?>
      </div>
      <div id="availabilityPicker" class="availability-picker" style="display:none;">
        <div class="availability-picker-title">Set status for <span id="availabilityPickerDate"></span></div>
        <button type="button" data-status="available"><span style="background:#D1FAE5;"></span> Available</button>
        <button type="button" data-status="not_set"><span style="background:#F3F4F6;border:1px solid #E5E7EB;"></span> Not Set</button>
        <button type="button" data-status="booked"><span style="background:#FEE2E2;"></span> Booked</button>
        <button type="button" data-status="blocked"><span style="background:#EDE9FE;"></span> Blocked</button>
      </div>
    </div>

    <div class="card mt-16" style="padding:16px;font-size:.85rem;color:var(--muted);">
      <strong>💡 Tip:</strong> Click a date, then choose Available, Not Set, Booked, or Blocked. Booked dates are set automatically by client bookings.
    </div>
  </div>

  <div>
    <div class="card mb-16">
      <div class="card-header"><h4>Block Date Range</h4></div>
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="bulk_block">
          <div class="form-group">
            <label class="form-label">From Date</label>
            <input type="date" name="from" class="form-control" min="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">To Date</label>
            <input type="date" name="to" class="form-control" min="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Reason (optional)</label>
            <input type="text" name="note" class="form-control" placeholder="e.g., Holiday, Private event">
          </div>
          <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('Block these dates?')">
            <i class="fa fa-ban"></i> Block Range
          </button>
        </form>
      </div>
    </div>

    <!-- Booked dates -->
    <div class="card">
      <div class="card-header"><h4>Upcoming Bookings</h4></div>
      <?php if (empty($bookedDates)): ?>
      <div class="card-body"><p style="color:var(--muted);font-size:.88rem;">No upcoming bookings.</p></div>
      <?php else: ?>
      <div class="card-body" style="display:flex;flex-direction:column;gap:8px;">
        <?php
        $upcomingB = db()->fetchAll(
            "SELECT b.event_date, b.event_title, b.status, u.name AS client_name
             FROM bookings b JOIN users u ON u.id = b.client_id
             WHERE b.provider_id = ? AND b.status IN ('pending','confirmed') AND b.event_date >= CURDATE()
             ORDER BY b.event_date ASC LIMIT 10",
            [$pid]
        );
        foreach ($upcomingB as $b):
        ?>
        <div style="display:flex;gap:10px;align-items:center;padding:8px;background:var(--light);border-radius:var(--radius-sm);">
          <div style="background:#FEE2E2;border-radius:4px;padding:4px 8px;font-size:.78rem;font-weight:700;white-space:nowrap;"><?= date('d M', strtotime($b['event_date'])) ?></div>
          <div style="flex:1;min-width:0;">
            <div style="font-size:.82rem;font-weight:600;"><?= clean(truncate($b['event_title'],30)) ?></div>
            <div style="font-size:.75rem;color:var(--muted);"><?= clean($b['client_name']) ?> · <?= statusBadge($b['status']) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .avail-grid{ grid-template-columns:1fr !important; } }
.calendar-wrap{ position:relative; }
.availability-picker{ position:absolute; z-index:20; background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm); box-shadow:var(--shadow-lg); padding:10px; min-width:180px; }
.availability-picker-title{ font-size:.78rem; color:var(--muted); margin-bottom:8px; font-weight:600; }
.availability-picker button{ width:100%; border:0; background:transparent; display:flex; align-items:center; gap:8px; padding:8px; border-radius:var(--radius-xs); cursor:pointer; font-weight:600; font-size:.85rem; text-align:left; }
.availability-picker button:hover{ background:var(--light); }
.availability-picker span{ width:14px; height:14px; border-radius:3px; display:inline-block; }
</style>

<?php $extraScript = <<<'HTML'
<script>
(function () {
  const picker = document.getElementById('availabilityPicker');
  const pickerDate = document.getElementById('availabilityPickerDate');
  const csrfToken = document.getElementById('csrf_token');
  let selectedCell = null;

  function applyStatusClass(cell, status) {
    cell.dataset.status = status;
    cell.classList.toggle('available', status === 'available');
    cell.classList.toggle('unavailable', status === 'blocked');
    cell.classList.toggle('booked', status === 'booked');
  }

  document.addEventListener('click', function (event) {
    const cell = event.target.closest('.calendar-cell[data-date]');
    if (!cell || cell.classList.contains('other-month')) return;
    selectedCell = cell;
    if (pickerDate) pickerDate.textContent = cell.dataset.date;
    if (picker) {
      picker.style.display = 'block';
      picker.style.left = cell.offsetLeft + 'px';
      picker.style.top = (cell.offsetTop + cell.offsetHeight + 6) + 'px';
    }
  });

  document.addEventListener('click', async function (event) {
    const button = event.target.closest('#availabilityPicker button[data-status]');
    if (!button || !selectedCell) return;
    event.stopPropagation();
    const status = button.dataset.status;
    if (status === 'booked') {
      alert('Booked status is set automatically when a client has a pending or confirmed booking.');
      if (picker) picker.style.display = 'none';
      return;
    }

    const formData = new FormData();
    formData.append('date', selectedCell.dataset.date);
    formData.append('status', status);
    formData.append('csrf_token', csrfToken ? csrfToken.value : '');

    try {
      const response = await fetch(csrfToken ? csrfToken.dataset.apiUrl : 'api/availability.php', {
        method: 'POST',
        body: formData
      });
      const data = await response.json();
      if (data.success) {
        applyStatusClass(selectedCell, data.status);
        if (picker) picker.style.display = 'none';
      } else {
        alert(data.message || 'Could not update availability.');
      }
    } catch (error) {
      alert('Network error. Please try again.');
    }
  });
})();
</script>
HTML; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
