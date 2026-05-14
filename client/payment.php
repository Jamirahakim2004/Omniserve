<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user      = currentUser();
$bookingId = (int)get('booking_id');

$booking = db()->fetch(
    "SELECT b.*, u.name AS provider_name, u.avatar AS provider_avatar, pp.category
     FROM bookings b
     JOIN provider_profiles pp ON pp.id = b.provider_id
     JOIN users u ON u.id = pp.user_id
     WHERE b.id = ? AND b.client_id = ? AND b.status = 'confirmed'",
    [$bookingId, $user['id']]
);
if (!$booking) redirect(APP_URL . '/client/my-bookings.php');

// Already paid?
$existingPay = db()->fetch(
    "SELECT * FROM payments WHERE booking_id = ? AND status = 'completed'",
    [$bookingId]
);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $method = post('payment_method');
    $amount = (float)post('amount');
    $type   = post('payment_type', 'deposit');

    $allowedMethods = ['mobile_money', 'card', 'bank_transfer'];
    if (!in_array($method, $allowedMethods)) $errors[] = 'Please select a payment method.';
    if ($amount <= 0) $errors[] = 'Invalid payment amount.';
    if ($type === 'deposit' && $booking['deposit_amount'] && $amount < (float)$booking['deposit_amount']) {
        $errors[] = 'Minimum deposit is ' . money((float)$booking['deposit_amount']) . '.';
    }

    if (empty($errors)) {
        // Simulate payment (in production: integrate M-Pesa/Stripe/etc.)
        $txnId    = 'TXN-' . strtoupper(uniqid());
        $payId    = db()->insert(
            "INSERT INTO payments (booking_id, amount, payment_type, payment_method, transaction_id, status, paid_at)
             VALUES (?,?,?,?,?,'completed',NOW())",
            [$bookingId, $amount, $type, $method, $txnId]
        );

        // Notify provider
        $providerUser = db()->fetch(
            'SELECT u.id FROM provider_profiles pp JOIN users u ON u.id = pp.user_id WHERE pp.id = ?',
            [$booking['provider_id']]
        );
        if ($providerUser) {
            createNotification(
                $providerUser['id'],
                NOTIF_PAYMENT,
                'Payment Received 💰',
                "Payment of " . money($amount) . " received for booking {$booking['booking_ref']}.",
                APP_URL . '/provider/booking-detail.php?id=' . $bookingId
            );
        }

        flash('success', "Payment of " . money($amount) . " confirmed! Transaction ID: {$txnId}");
        redirect(APP_URL . '/client/booking-detail.php?id=' . $bookingId);
    }
}

$depositAmt = (float)($booking['deposit_amount'] ?? ($booking['agreed_price'] * 0.3));
$fullAmt    = (float)$booking['agreed_price'];
$remaining  = $existingPay ? max(0, $fullAmt - (float)$existingPay['amount']) : $fullAmt;

$isDashboard = false;
$pageTitle   = 'Pay for Booking';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width:820px;padding-top:40px;padding-bottom:60px;">
  <div class="mb-24">
    <a href="<?= APP_URL ?>/client/booking-detail.php?id=<?= $bookingId ?>" style="color:var(--muted);font-size:.9rem;"><i class="fa fa-arrow-left"></i> Back to booking</a>
  </div>

  <h2 style="margin-bottom:6px;">Complete Payment</h2>
  <p style="color:var(--muted);margin-bottom:32px;">Secure your booking for <strong><?= clean($booking['event_title']) ?></strong> on <?= dateHuman($booking['event_date']) ?>.</p>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <?php if ($existingPay): ?>
  <div class="alert alert-success"><i class="fa fa-check-circle"></i> Deposit of <?= money((float)$existingPay['amount']) ?> already paid. Remaining balance: <strong><?= money($remaining) ?></strong></div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:1fr 300px;gap:24px;" class="pay-grid">
    <div class="card">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>

          <!-- Payment type -->
          <div class="form-group">
            <label class="form-label">Payment Type</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <?php if (!$existingPay): ?>
              <label style="border:2px solid var(--border);border-radius:var(--radius-sm);padding:14px;cursor:pointer;display:flex;gap:10px;align-items:center;" onclick="document.getElementById('pay_deposit').checked=true;setAmount(<?= $depositAmt ?>);this.parentElement.querySelectorAll('label').forEach(l=>l.style.borderColor='var(--border)');this.style.borderColor='var(--primary)';">
                <input type="radio" name="payment_type" id="pay_deposit" value="deposit" checked style="display:none;">
                <div>
                  <div style="font-weight:700;">Deposit</div>
                  <div style="font-size:.82rem;color:var(--muted);">Min <?= money($depositAmt) ?></div>
                </div>
              </label>
              <?php endif; ?>
              <label style="border:2px solid var(--border);border-radius:var(--radius-sm);padding:14px;cursor:pointer;display:flex;gap:10px;align-items:center;" onclick="document.getElementById('pay_full').checked=true;setAmount(<?= $remaining ?>);this.parentElement.querySelectorAll('label').forEach(l=>l.style.borderColor='var(--border)');this.style.borderColor='var(--primary)';">
                <input type="radio" name="payment_type" id="pay_full" value="full" style="display:none;">
                <div>
                  <div style="font-weight:700;">Full Payment</div>
                  <div style="font-size:.82rem;color:var(--muted);"><?= money($remaining) ?></div>
                </div>
              </label>
            </div>
          </div>

          <!-- Amount -->
          <div class="form-group">
            <label class="form-label">Amount (KSh) <span class="req">*</span></label>
            <div class="input-group">
              <i class="fa fa-dollar-sign input-group-icon"></i>
              <input type="number" name="amount" id="amountInput" class="form-control" value="<?= $depositAmt ?>" min="1" step="100" required>
            </div>
          </div>

          <!-- Payment method -->
          <div class="form-group">
            <label class="form-label">Payment Method <span class="req">*</span></label>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
              <?php foreach ([
                ['mobile_money', '📱', 'M-Pesa',       'Lipa na M-Pesa'],
                ['card',         '💳', 'Card',          'Visa / Mastercard'],
                ['bank_transfer','🏦', 'Bank Transfer', 'Direct bank deposit'],
              ] as [$val, $icon, $label, $sub]): ?>
              <label style="border:2px solid var(--border);border-radius:var(--radius-sm);padding:12px 10px;cursor:pointer;text-align:center;transition:border-color .2s;" onclick="document.getElementById('method_<?= $val ?>').checked=true;this.parentElement.querySelectorAll('label').forEach(l=>l.style.borderColor='var(--border)');this.style.borderColor='var(--primary)';">
                <input type="radio" name="payment_method" id="method_<?= $val ?>" value="<?= $val ?>" style="display:none;" <?= $val==='mobile_money'?'checked':'' ?>>
                <div style="font-size:1.6rem;"><?= $icon ?></div>
                <div style="font-weight:700;font-size:.85rem;"><?= $label ?></div>
                <div style="font-size:.72rem;color:var(--muted);"><?= $sub ?></div>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- M-Pesa instructions -->
          <div id="mpesaInstructions" class="form-group" style="background:#F0FDF4;border-radius:var(--radius-sm);padding:14px;">
            <p style="font-weight:600;font-size:.88rem;margin-bottom:8px;color:#065F46;">M-Pesa Instructions:</p>
            <ol style="font-size:.83rem;color:#047857;padding-left:18px;margin:0;line-height:1.8;">
              <li>Go to M-Pesa → Lipa na M-Pesa → Pay Bill</li>
              <li>Business Number: <strong><?= setting('mpesa_paybill', '174379') ?></strong></li>
              <li>Account Number: <strong><?= setting('mpesa_account', 'Jamila') ?></strong></li>
              <li>Amount: <strong id="displayAmount"><?= money($depositAmt) ?></strong></li>
              <li>Enter your M-Pesa PIN and confirm</li>
            </ol>
            <p style="font-size:.78rem;color:var(--muted);margin-top:10px;">After payment, click "Confirm Payment" below to record your transaction.</p>
          </div>

          <button type="submit" class="btn btn-secondary btn-block btn-lg"><i class="fa fa-lock"></i> Confirm Payment</button>
          <p style="font-size:.78rem;color:var(--muted);text-align:center;margin-top:8px;"><i class="fa fa-shield-alt"></i> Secured by Jamila · All transactions are encrypted</p>
        </form>
      </div>
    </div>

    <!-- Summary -->
    <div>
      <div class="card" style="position:sticky;top:90px;">
        <div class="card-body">
          <img src="<?= avatarUrl($booking['provider_avatar'], $booking['provider_name']) ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;margin-bottom:10px;">
          <h4 style="margin-bottom:2px;"><?= clean($booking['provider_name']) ?></h4>
          <p style="font-size:.83rem;color:var(--muted);margin-bottom:16px;"><?= categoryLabel($booking['category']) ?></p>
          <div class="divider"></div>
          <div style="font-size:.85rem;display:flex;flex-direction:column;gap:10px;">
            <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Event</span><span style="font-weight:600;text-align:right;max-width:150px;"><?= clean(truncate($booking['event_title'],25)) ?></span></div>
            <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Date</span><strong><?= dateHuman($booking['event_date']) ?></strong></div>
            <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Total Price</span><strong><?= money($fullAmt) ?></strong></div>
            <?php if ($existingPay): ?>
            <div style="display:flex;justify-content:space-between;color:var(--success);"><span>Paid</span><strong>- <?= money((float)$existingPay['amount']) ?></strong></div>
            <?php endif; ?>
            <div class="divider"></div>
            <div style="display:flex;justify-content:space-between;font-size:1rem;"><span style="font-weight:700;">Balance Due</span><strong style="color:var(--primary);font-size:1.2rem;"><?= money($remaining) ?></strong></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .pay-grid{ grid-template-columns:1fr !important; } }
</style>

<script>
function setAmount(val) {
  document.getElementById('amountInput').value = val;
  document.getElementById('displayAmount').textContent = 'KSh ' + parseFloat(val).toLocaleString('en-KE', {minimumFractionDigits:2});
}
document.getElementById('amountInput').addEventListener('input', function() {
  document.getElementById('displayAmount').textContent = 'KSh ' + (parseFloat(this.value)||0).toLocaleString('en-KE', {minimumFractionDigits:2});
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
