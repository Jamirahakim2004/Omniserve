<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

if (isLoggedIn()) redirect(APP_URL . '/' . userRole() . '/dashboard.php');

$step    = 'email'; // email | sent | reset | done
$message = '';
$error   = '';

// Step 1: submit email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['token'])) {
    verifyCsrf();
    $email = strtolower(trim(post('email')));
    $user  = db()->fetch('SELECT * FROM users WHERE email = ?', [$email]);
    if ($user) {
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        db()->update('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?', [$token, $expires, $user['id']]);
        $resetLink = APP_URL . '/auth/forgot-password.php?token=' . $token;
        // Send email with reset link
        try {
            sendPasswordResetEmail($user['email'], $user['name'], $resetLink);
            $message = "If that email is registered, you'll receive a reset link shortly.";
        } catch (Exception $e) {
            // Log error but don't reveal to user
            error_log('Password reset email failed: ' . $e->getMessage());
            $message = "If that email is registered, you'll receive a reset link shortly.";
        }
    } else {
        $message = "If that email is registered, you'll receive a reset link shortly.";
    }
    $step = 'sent';
}

// Step 2: token submitted — show new password form
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    $user  = db()->fetch('SELECT * FROM users WHERE reset_token = ? AND reset_expires > NOW()', [$token]);
    if (!$user) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
        $step  = 'email';
    } else {
        $step = 'reset';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $pass  = post('password');
            $pass2 = post('password_confirm');
            if (strlen($pass) < 8) {
                $error = 'Password must be at least 8 characters.';
            } elseif ($pass !== $pass2) {
                $error = 'Passwords do not match.';
            } else {
                $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
                db()->update('UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?', [$hash, $user['id']]);
                $step = 'done';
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
<title>Reset Password | <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body style="background:var(--light);display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;">
<div class="card" style="max-width:440px;width:100%;">
  <div class="card-body" style="padding:36px;">
    <a href="<?= APP_URL ?>" class="brand-logo" style="margin-bottom:24px;display:inline-flex;">
      <span class="brand-icon">🎭</span><strong><?= APP_NAME ?></strong>
    </a>

    <?php if ($step === 'email'): ?>
    <h2 style="margin-bottom:6px;">Forgot Password?</h2>
    <p style="color:var(--muted);margin-bottom:24px;">Enter your email and we'll send you a reset link.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= clean($error) ?></div><?php endif; ?>
    <form method="POST">
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <div class="input-group">
          <i class="fa fa-envelope input-group-icon"></i>
          <input type="email" name="email" class="form-control" placeholder="you@example.com" required autofocus>
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
    </form>

    <?php elseif ($step === 'sent'): ?>
    <div class="text-center">
      <div style="font-size:3rem;margin-bottom:16px;">📧</div>
      <h2 style="margin-bottom:8px;">Check Your Email</h2>
      <p style="color:var(--muted);margin-bottom:20px;">We've sent password reset instructions to your email address.</p>
      <div class="alert alert-info" style="text-align:left;"><?= $message ?></div>
    </div>

    <?php elseif ($step === 'reset'): ?>
    <h2 style="margin-bottom:6px;">Set New Password</h2>
    <p style="color:var(--muted);margin-bottom:24px;">Choose a strong, secure password for your account.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= clean($error) ?></div><?php endif; ?>
    <form method="POST">
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">New Password</label>
        <div class="input-group">
          <i class="fa fa-lock input-group-icon"></i>
          <input type="password" name="password" id="passInput" class="form-control" placeholder="Min. 8 characters" required>
          <button type="button" class="password-toggle"><i class="fa fa-eye"></i></button>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Confirm Password</label>
        <div class="input-group">
          <i class="fa fa-lock input-group-icon"></i>
          <input type="password" name="password_confirm" class="form-control" placeholder="Repeat password" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Update Password</button>
    </form>

    <?php elseif ($step === 'done'): ?>
    <div class="text-center">
      <div style="font-size:3rem;margin-bottom:16px;">✅</div>
      <h2 style="margin-bottom:8px;">Password Updated!</h2>
      <p style="color:var(--muted);margin-bottom:24px;">Your password has been successfully reset.</p>
      <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-primary btn-block">Sign In Now</a>
    </div>
    <?php endif; ?>

    <?php if (in_array($step, ['email','sent'])): ?>
    <p style="text-align:center;margin-top:20px;font-size:.9rem;color:var(--muted);">
      Remember it? <a href="<?= APP_URL ?>/auth/login.php">Back to Login</a>
    </p>
    <?php endif; ?>
  </div>
</div>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
