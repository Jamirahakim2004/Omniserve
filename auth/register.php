<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../mailer.php';
startSession();

if (isLoggedIn()) redirect(APP_URL . '/' . userRole() . '/dashboard.php');

$type   = get('type') === 'provider' ? 'provider' : 'client';
$errors = [];
$values = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $values['name']             = trim(post('name'));
    $values['email']            = strtolower(trim(post('email')));
    $values['phone']            = trim(post('phone'));
    $values['password']         = post('password');
    $values['password_confirm'] = post('password_confirm');
    $values['role']             = in_array(post('role'), ['client','provider']) ? post('role') : 'client';

    // Validate
    if (!$values['name'])  $errors[] = 'Full name is required.';
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email address required.';
    if (strlen($values['password']) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($values['password'] !== $values['password_confirm']) $errors[] = 'Passwords do not match.';
    if (db()->fetch('SELECT id FROM users WHERE LOWER(email) = LOWER(?)', [$values['email']])) $errors[] = 'Email already registered.';

    if (empty($errors)) {
        $hash   = password_hash($values['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        $userId = db()->insert(
            'INSERT INTO users (name, email, phone, password, role, is_verified) VALUES (?,?,?,?,?,1)',
            [$values['name'], $values['email'], $values['phone'], $hash, $values['role']]
        );

        if ($values['role'] === 'provider') {
            $cat = post('category');
            if (!array_key_exists($cat, PROVIDER_CATEGORIES)) $cat = 'mc';
            $subcategory = $cat === 'performance_group' && array_key_exists(post('subcategory'), PERFORMANCE_GROUP_SUBCATEGORIES) ? post('subcategory') : null;
            $isApproved = setting('require_approval', '1') === '1' ? 0 : 1;
            try {
                db()->update("ALTER TABLE provider_profiles ADD COLUMN IF NOT EXISTS subcategory ENUM('dancers','artists','comedians') NULL AFTER category");
            } catch (PDOException $e) {
                error_log('register: ALTER TABLE for subcategory failed: ' . $e->getMessage());
            }
            db()->insert(
                'INSERT INTO provider_profiles (user_id, category, subcategory, city, is_approved) VALUES (?,?,?,?,?)',
                [$userId, $cat, $subcategory, trim(post('city')), $isApproved]
            );
        }

        // Auto-login
        $user = db()->fetch('SELECT * FROM users WHERE id = ?', [$userId]);
        loginUser($user);

        // Send welcome email (use PHPMailer implementation)
        $sent = sendWelcomeEmailPHPMailer($values['email'], $values['name'], $values['role']);
        if (!$sent) {
          error_log('Welcome email failed to send to: ' . $values['email']);
        }

        flash('success', 'Welcome to ' . APP_NAME . '! Your account has been created.');

        if ($values['role'] === 'provider') {
            redirect(APP_URL . '/provider/profile-setup.php');
        } else {
            redirect(APP_URL . '/client/dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Account | <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-page">
  <!-- Left -->
  <div class="auth-left">
    <div class="auth-left-content">
      <a href="<?= APP_URL ?>" class="brand-logo" style="margin-bottom:28px;display:inline-flex;">
        <span class="brand-icon">🎭</span>
        <strong style="color:#fff;font-size:1.5rem;"><?= APP_NAME ?></strong>
      </a>
      <h2>Join <?= APP_NAME ?> Today</h2>
      <p>Whether you're planning an event or showcasing your talent, Jamila is your platform to succeed.</p>
      <div class="auth-feature"><div class="auth-feature-icon">🎤</div><div class="auth-feature-text"><strong>500+ Verified Providers</strong><span>MCs, DJs & Performance Groups</span></div></div>
      <div class="auth-feature"><div class="auth-feature-icon">📅</div><div class="auth-feature-text"><strong>Easy Booking System</strong><span>Book talent in minutes, not days</span></div></div>
      <div class="auth-feature"><div class="auth-feature-icon">🛡️</div><div class="auth-feature-text"><strong>Secure Payments</strong><span>M-Pesa, Card & Bank Transfer supported</span></div></div>
      <div class="auth-feature"><div class="auth-feature-icon">⭐</div><div class="auth-feature-text"><strong>Verified Reviews</strong><span>Real ratings from real events</span></div></div>
    </div>
  </div>

  <!-- Right -->
  <div class="auth-right">
    <div class="auth-box" style="max-width:480px;">
      <a href="<?= APP_URL ?>" class="brand-logo" style="margin-bottom:20px;display:inline-flex;">
        <span class="brand-icon">🎭</span>
        <strong><?= APP_NAME ?></strong>
      </a>
      <h1>Create Account</h1>
      <p class="auth-sub">Join thousands of clients and providers on <?= APP_NAME ?></p>

      <?php if (!empty($errors)): ?>
      <div class="alert alert-danger">
        <ul style="margin:0;padding-left:18px;">
          <?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

      <!-- Role Selector -->
      <p style="font-size:.88rem;font-weight:600;margin-bottom:10px;color:var(--dark);">I want to:</p>
      <div class="role-selector">
        <div class="role-option <?= ($values['role'] ?? $type) === 'client' ? 'selected' : '' ?>" data-role="client" onclick="setRole('client')">
          <div class="role-icon">🎉</div>
          <strong>Book Talent</strong>
          <span>I'm planning an event</span>
        </div>
        <div class="role-option <?= ($values['role'] ?? $type) === 'provider' ? 'selected' : '' ?>" data-role="provider" onclick="setRole('provider')">
          <div class="role-icon">🎤</div>
          <strong>Offer Services</strong>
          <span>I'm an entertainer</span>
        </div>
      </div>

      <form method="POST" action="" id="registerForm">
        <?= csrfField() ?>
        <input type="hidden" name="role" id="role" value="<?= clean($values['role'] ?? $type) ?>">

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Full Name <span class="req">*</span></label>
            <div class="input-group">
              <i class="fa fa-user input-group-icon"></i>
              <input type="text" name="name" class="form-control" placeholder="Your full name" value="<?= clean($values['name'] ?? '') ?>" required>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <div class="input-group">
              <i class="fa fa-phone input-group-icon"></i>
              <input type="tel" name="phone" class="form-control" placeholder="+254 700 000000" value="<?= clean($values['phone'] ?? '') ?>">
            </div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Email Address <span class="req">*</span></label>
          <div class="input-group">
            <i class="fa fa-envelope input-group-icon"></i>
            <input type="email" name="email" class="form-control" placeholder="you@example.com" value="<?= clean($values['email'] ?? '') ?>" required>
          </div>
        </div>

        <!-- Provider extras -->
        <div id="providerFields" style="display:<?= ($values['role'] ?? $type) === 'provider' ? 'block' : 'none' ?>">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Entertainment Category <span class="req">*</span></label>
              <select name="category" id="registerCategorySelect" class="form-control">
                <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
                <option value="<?= $key ?>"><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" id="registerSubcategoryGroup" style="display:none;">
              <label class="form-label">Performance Group Type</label>
              <select name="subcategory" class="form-control">
                <option value="">Select type</option>
                <?php foreach (PERFORMANCE_GROUP_SUBCATEGORIES as $key => $subcat): ?>
                <option value="<?= $key ?>"><?= $subcat['icon'] ?> <?= $subcat['label'] ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">City / Location</label>
              <div class="input-group">
                <i class="fa fa-map-marker-alt input-group-icon"></i>
                <input type="text" name="city" class="form-control" placeholder="Dar es Salaam, Arusha…">
              </div>
            </div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Password <span class="req">*</span></label>
            <div class="input-group">
              <i class="fa fa-lock input-group-icon"></i>
              <input type="password" name="password" id="passInput" class="form-control" placeholder="Min. 8 characters" required>
              <button type="button" class="password-toggle"><i class="fa fa-eye"></i></button>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Confirm Password <span class="req">*</span></label>
            <div class="input-group">
              <i class="fa fa-lock input-group-icon"></i>
              <input type="password" name="password_confirm" class="form-control" placeholder="Repeat password" required>
            </div>
          </div>
        </div>

        <div class="form-group" style="display:flex;gap:10px;align-items:flex-start;">
          <input type="checkbox" id="agreeTerms" required style="width:16px;height:16px;margin-top:3px;accent-color:var(--primary);">
          <label for="agreeTerms" style="font-size:.85rem;color:var(--muted);margin:0;cursor:pointer;">
            I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg">Create Account <i class="fa fa-arrow-right"></i></button>
      </form>

      <p class="auth-footer">Already have an account? <a href="<?= APP_URL ?>/auth/login.php"><strong>Sign in →</strong></a></p>
    </div>
  </div>
</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function setRole(role) {
  document.getElementById('role').value = role;
  document.getElementById('providerFields').style.display = role === 'provider' ? 'block' : 'none';
  document.querySelectorAll('.role-option').forEach(o => o.classList.toggle('selected', o.dataset.role === role));
}
document.getElementById('registerCategorySelect')?.addEventListener('change', function () {
  const group = document.getElementById('registerSubcategoryGroup');
  if (group) group.style.display = this.value === 'performance_group' ? '' : 'none';
});
</script>
</body>
</html>
