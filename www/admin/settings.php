<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $settings = [
        'site_name'            => trim(post('site_name')),
        'site_tagline'         => trim(post('site_tagline')),
        'contact_email'        => trim(post('contact_email')),
        'contact_phone'        => trim(post('contact_phone')),
        'commission_rate'      => (float)post('commission_rate') / 100,
        'min_deposit_percent'  => (int)post('min_deposit_percent'),
        'currency_code'        => trim(post('currency_code')),
        'items_per_page'       => (int)post('items_per_page'),
        'maintenance_mode'     => post('maintenance_mode') ? '1' : '0',
        'allow_registration'   => post('allow_registration') ? '1' : '0',
        'require_approval'     => post('require_approval') ? '1' : '0',
        'mpesa_paybill'        => trim(post('mpesa_paybill')),
        'mpesa_account'        => trim(post('mpesa_account')),
        'footer_text'          => trim(post('footer_text')),
        'facebook_url'         => trim(post('facebook_url')),
        'twitter_url'          => trim(post('twitter_url')),
        'instagram_url'        => trim(post('instagram_url')),
    ];
    foreach ($settings as $key => $val) {
        $exists = db()->fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
        if ($exists) db()->update('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$val, $key]);
        else          db()->insert('INSERT INTO settings (setting_key, setting_value) VALUES (?,?)', [$key, $val]);
    }
    flash('success', 'Settings saved successfully!');
    redirect(APP_URL . '/admin/settings.php');
}

// Load all settings
$allSettings = [];
$rows = db()->fetchAll('SELECT setting_key, setting_value FROM settings');
foreach ($rows as $r) { $allSettings[$r['setting_key']] = $r['setting_value']; }
$s = fn($key, $default = '') => $allSettings[$key] ?? $default;

$isDashboard = true;
$pageTitle   = 'Platform Settings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Platform Settings</h2><p>Configure global settings for the <?= APP_NAME ?> platform.</p></div>
</div>

<form method="POST">
  <?= csrfField() ?>

  <div class="tabs-container">
    <div class="tabs">
      <button type="button" class="tab-btn" data-tab="general">General</button>
      <button type="button" class="tab-btn" data-tab="financial">Financial</button>
      <button type="button" class="tab-btn" data-tab="payment">Payment</button>
      <button type="button" class="tab-btn" data-tab="social">Social & Footer</button>
    </div>

    <!-- General -->
    <div class="tab-panel" data-tab-content="general">
      <div class="card">
        <div class="card-header"><h4>General Settings</h4></div>
        <div class="card-body" style="max-width:600px;">
          <div class="form-group">
            <label class="form-label">Platform Name</label>
            <input type="text" name="site_name" class="form-control" value="<?= clean($s('site_name', APP_NAME)) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Tagline</label>
            <input type="text" name="site_tagline" class="form-control" value="<?= clean($s('site_tagline', 'Connect with Top Entertainment Providers')) ?>">
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Contact Email</label>
              <input type="email" name="contact_email" class="form-control" value="<?= clean($s('contact_email', 'hello@jamila.co.ke')) ?>">
            </div>
            <div class="form-group">
              <label class="form-label">Contact Phone</label>
              <input type="tel" name="contact_phone" class="form-control" value="<?= clean($s('contact_phone')) ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Items Per Page</label>
              <input type="number" name="items_per_page" class="form-control" value="<?= (int)$s('items_per_page', ITEMS_PER_PAGE) ?>" min="5" max="50">
            </div>
            <div class="form-group">
              <label class="form-label">Currency Code</label>
              <input type="text" name="currency_code" class="form-control" value="<?= clean($s('currency_code', CURRENCY)) ?>" maxlength="10">
            </div>
          </div>
          <div class="divider"></div>
          <h4 style="margin-bottom:16px;">Platform Flags</h4>
          <?php foreach ([
            ['maintenance_mode',   'Maintenance Mode', 'Temporarily take the site offline for maintenance'],
            ['allow_registration', 'Allow New Registrations', 'Enable / disable new user signups'],
            ['require_approval',   'Require Provider Approval', 'New providers must be approved before appearing in search'],
          ] as [$key, $label, $hint]): ?>
          <div class="form-group" style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--light);border-radius:var(--radius-sm);margin-bottom:10px;">
            <input type="checkbox" id="<?= $key ?>" name="<?= $key ?>" value="1" style="width:18px;height:18px;accent-color:var(--primary);" <?= $s($key,'1')==='1'?'checked':'' ?>>
            <div><label for="<?= $key ?>" style="font-weight:600;cursor:pointer;margin:0;"><?= $label ?></label><div style="font-size:.8rem;color:var(--muted);"><?= $hint ?></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Financial -->
    <div class="tab-panel" data-tab-content="financial">
      <div class="card">
        <div class="card-header"><h4>Financial Settings</h4></div>
        <div class="card-body" style="max-width:500px;">
          <div class="form-group">
            <label class="form-label">Platform Commission Rate (%)</label>
            <div class="input-group">
              <input type="number" name="commission_rate" class="form-control" value="<?= (float)$s('commission_rate', COMMISSION_RATE) * 100 ?>" min="0" max="50" step="0.5">
              <span style="padding:0 12px;background:var(--light);border:1px solid var(--border);border-left:none;border-radius:0 var(--radius-sm) var(--radius-sm) 0;display:flex;align-items:center;color:var(--muted);">%</span>
            </div>
            <div class="form-hint">Percentage deducted from provider earnings per completed booking</div>
          </div>
          <div class="form-group">
            <label class="form-label">Minimum Deposit Percentage (%)</label>
            <div class="input-group">
              <input type="number" name="min_deposit_percent" class="form-control" value="<?= (int)$s('min_deposit_percent', 30) ?>" min="10" max="100" step="5">
              <span style="padding:0 12px;background:var(--light);border:1px solid var(--border);border-left:none;border-radius:0 var(--radius-sm) var(--radius-sm) 0;display:flex;align-items:center;color:var(--muted);">%</span>
            </div>
            <div class="form-hint">Minimum deposit required to confirm a booking</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Payment -->
    <div class="tab-panel" data-tab-content="payment">
      <div class="card">
        <div class="card-header"><h4>M-Pesa Integration</h4></div>
        <div class="card-body" style="max-width:500px;">
          <div class="alert alert-info"><i class="fa fa-info-circle"></i> Configure your Safaricom Daraja API credentials in <code>config/config.php</code> for live payments.</div>
          <div class="form-group">
            <label class="form-label">M-Pesa Paybill / Till Number</label>
            <input type="text" name="mpesa_paybill" class="form-control" value="<?= clean($s('mpesa_paybill')) ?>" placeholder="e.g., 174379">
          </div>
          <div class="form-group">
            <label class="form-label">Account Reference</label>
            <input type="text" name="mpesa_account" class="form-control" value="<?= clean($s('mpesa_account', APP_NAME)) ?>" placeholder="Jamila">
          </div>
        </div>
      </div>
    </div>

    <!-- Social -->
    <div class="tab-panel" data-tab-content="social">
      <div class="card">
        <div class="card-header"><h4>Social Media & Footer</h4></div>
        <div class="card-body" style="max-width:600px;">
          <div class="form-group">
            <label class="form-label">Footer Text</label>
            <input type="text" name="footer_text" class="form-control" value="<?= clean($s('footer_text')) ?>" placeholder="© 2025 Jamila. All rights reserved.">
          </div>
          <div class="form-group">
            <label class="form-label"><i class="fab fa-facebook" style="color:#1877F2;"></i> Facebook URL</label>
            <input type="url" name="facebook_url" class="form-control" value="<?= clean($s('facebook_url')) ?>" placeholder="https://facebook.com/jamila">
          </div>
          <div class="form-group">
            <label class="form-label"><i class="fab fa-twitter" style="color:#1DA1F2;"></i> Twitter/X URL</label>
            <input type="url" name="twitter_url" class="form-control" value="<?= clean($s('twitter_url')) ?>" placeholder="https://twitter.com/jamila">
          </div>
          <div class="form-group">
            <label class="form-label"><i class="fab fa-instagram" style="color:#E1306C;"></i> Instagram URL</label>
            <input type="url" name="instagram_url" class="form-control" value="<?= clean($s('instagram_url')) ?>" placeholder="https://instagram.com/jamila">
          </div>
        </div>
      </div>
    </div>
  </div>

  <div style="margin-top:24px;">
    <button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-save"></i> Save All Settings</button>
  </div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
