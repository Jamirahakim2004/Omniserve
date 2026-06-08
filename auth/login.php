<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

if (isLoggedIn()) redirect(APP_URL . '/' . userRole() . '/dashboard.php');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = trim(post('email'));
    $password = post('password');
    $remember = !empty($_POST['remember']);

    // Brute-force protection: limit login attempts per session
    $maxAttempts = 5;
    $lockoutTime = 900; // 15 minutes
    if (!isset($_SESSION['login_attempts'])) $_SESSION['login_attempts'] = 0;
    if (!isset($_SESSION['login_lockout'])) $_SESSION['login_lockout'] = 0;

    if ($_SESSION['login_lockout'] > time()) {
        $remaining = (int)ceil(($_SESSION['login_lockout'] - time()) / 60);
        $error = "Too many failed attempts. Please try again in {$remaining} minute(s).";
    } elseif (!$email || !$password) {
        $error = 'Please enter your email and password.';
    } else {
        $user = db()->fetch('SELECT * FROM users WHERE email = ? AND is_active = 1', [$email]);
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_lockout'] = 0;
            loginUser($user);
            if ($remember) {
                session_set_cookie_params(['lifetime' => 30 * 24 * 3600]);
                session_write_close();
                session_start();
            }
            $redirectTo = $_SESSION['redirect_after_login'] ?? '';
            unset($_SESSION['redirect_after_login']);
            // Prevent open redirect — only allow internal paths
            if (!$redirectTo || !str_starts_with($redirectTo, '/') || str_starts_with($redirectTo, '//')) {
                $redirectTo = APP_URL . '/' . $user['role'] . '/dashboard.php';
            } else {
                $redirectTo = APP_URL . $redirectTo;
            }
            redirect($redirectTo);
        } else {
            $_SESSION['login_attempts']++;
            if ($_SESSION['login_attempts'] >= $maxAttempts) {
                $_SESSION['login_lockout'] = time() + $lockoutTime;
                $_SESSION['login_attempts'] = 0;
                $error = 'Too many failed attempts. Please try again in 15 minutes.';
            } else {
                $error = 'Invalid email or password. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-page">
  <!-- Left panel -->
  <div class="auth-left">
    <div class="auth-left-content">
      <a href="<?= APP_URL ?>" class="brand-logo" style="margin-bottom:28px;display:inline-flex;">
        <span class="brand-icon">🎭</span>
        <strong style="color:#fff;font-size:1.5rem;"><?= APP_NAME ?></strong>
      </a>
      <h2>Welcome Back!</h2>
      <p>Sign in to manage your bookings, connect with talent, and make every event extraordinary.</p>
      <div class="auth-feature">
        <div class="auth-feature-icon">🔒</div>
        <div class="auth-feature-text">
          <strong>Secure & Private</strong>
          <span>Your data is encrypted and protected at all times</span>
        </div>
      </div>
      <div class="auth-feature">
        <div class="auth-feature-icon">⚡</div>
        <div class="auth-feature-text">
          <strong>Instant Access</strong>
          <span>Manage bookings, messages, and payments in one place</span>
        </div>
      </div>
      <div class="auth-feature">
        <div class="auth-feature-icon">🌍</div>
        <div class="auth-feature-text">
          <strong>Nationwide Network</strong>
          <span>Access talent across all major cities in East Africa</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Right panel -->
  <div class="auth-right">
    <div class="auth-box">
      <a href="<?= APP_URL ?>" class="brand-logo" style="margin-bottom:28px;display:inline-flex;">
        <span class="brand-icon">🎭</span>
        <strong><?= APP_NAME ?></strong>
      </a>
      <h1>Sign In</h1>
      <p class="auth-sub">Enter your credentials to access your account</p>

      <?php if ($error): ?>
      <div class="alert alert-danger"><?= clean($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <?= csrfField() ?>

        <div class="form-group">
          <label class="form-label">Email Address</label>
          <div class="input-group">
            <i class="fa fa-envelope input-group-icon"></i>
            <input type="email" name="email" class="form-control" placeholder="you@example.com" value="<?= clean(post('email')) ?>" required autofocus autocomplete="username">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Password</label>
          <div class="input-group">
            <i class="fa fa-lock input-group-icon"></i>
            <input type="password" name="password" id="passwordInput" class="form-control" placeholder="••••••••" required autocomplete="current-password">
            <button type="button" class="password-toggle"><i class="fa fa-eye"></i></button>
          </div>
        </div>

        <div class="form-group" style="display:flex;align-items:center;gap:8px;margin-bottom:20px;">
          <input type="checkbox" name="remember" id="remember" style="width:16px;height:16px;cursor:pointer;">
          <label for="remember" style="font-size:.88rem;color:var(--muted);cursor:pointer;">Remember me</label>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg">Sign In <i class="fa fa-arrow-right"></i></button>
      </form>

      <p class="auth-footer">
        Don't have an account? <a href="<?= APP_URL ?>/auth/register.php"><strong>Create one free →</strong></a>
      </p>
      <p class="auth-footer" style="margin-top:8px;">
        Forgot your password? <a href="<?= APP_URL ?>/auth/forgot-password.php"><strong>Reset it here →</strong></a>
      </p>
    </div>
  </div>
</div>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
