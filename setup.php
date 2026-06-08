<?php
/**
 * Jamila Platform — Setup / Installer
 * Run once at: http://yourdomain.com/setup.php
 * DELETE this file after setup is complete!
 */

define('SETUP_MODE', true);

// Block access if the platform is already installed (settings table exists)
if (file_exists(__DIR__ . '/config/config.php')) {
    try {
        require_once __DIR__ . '/config/config.php';
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $testPdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $installed = $testPdo->query("SELECT COUNT(*) FROM settings")->fetchColumn();
        if ($installed > 0) {
            http_response_code(403);
            die('Setup has already been completed. Delete setup.php for security.');
        }
    } catch (PDOException $e) {
        // DB not yet configured — allow setup to proceed
    }
}

$step    = (int)($_GET['step'] ?? 1);
$errors  = [];
$success = [];

// ── Step 1: Check requirements ───────────────────────────────────────────────
function checkRequirements(): array {
    $checks = [];
    $checks[] = ['PHP >= 8.0',         version_compare(PHP_VERSION, '8.0.0', '>='), PHP_VERSION];
    $checks[] = ['PDO extension',      extension_loaded('pdo'),         ''];
    $checks[] = ['PDO MySQL driver',   extension_loaded('pdo_mysql'),   ''];
    $checks[] = ['GD extension',       extension_loaded('gd'),          ''];
    $checks[] = ['fileinfo extension', extension_loaded('fileinfo'),    ''];
    $checks[] = ['mbstring extension', extension_loaded('mbstring'),    ''];
    $checks[] = ['uploads/ writable',  is_writable(__DIR__ . '/uploads') || mkdir(__DIR__ . '/uploads', 0775, true), ''];
    $checks[] = ['config/ readable',   is_readable(__DIR__ . '/config/config.php'), ''];
    return $checks;
}

// ── Step 2: Database installation ────────────────────────────────────────────
$dbInstalled = false;
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = trim($_POST['db_host'] ?? 'localhost');
    $port = trim($_POST['db_port'] ?? '3306');
    $name = trim($_POST['db_name'] ?? 'jamila_db');
    $user = trim($_POST['db_user'] ?? '');
    $pass = $_POST['db_pass'] ?? '';

    try {
        // Validate database name to prevent injection via exec()
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            throw new Exception('Invalid database name. Use only letters, numbers, and underscores.');
        }

        $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        // Create database if not exists
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$name}`");

        // Run schema
        $schema = file_get_contents(__DIR__ . '/database/schema.sql');
        if (!$schema) throw new Exception('Could not read database/schema.sql');

        // Execute each statement
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
            if ($stmt) $pdo->exec($stmt);
        }

        $success[] = 'Database created and schema installed successfully.';

        // Update config.php with credentials
        $configPath = __DIR__ . '/config/config.php';
        $config     = file_get_contents($configPath);
        $config     = preg_replace("/'DB_HOST',\s*'[^']*'/", "'DB_HOST', '{$host}'", $config);
        $config     = preg_replace("/'DB_PORT',\s*'[^']*'/", "'DB_PORT', '{$port}'", $config);
        $config     = preg_replace("/'DB_NAME',\s*'[^']*'/", "'DB_NAME', '{$name}'", $config);
        $config     = preg_replace("/'DB_USER',\s*'[^']*'/", "'DB_USER', '{$user}'", $config);
        $config     = preg_replace("/'DB_PASS',\s*'[^']*'/", "'DB_PASS', '{$pass}'", $config);
        file_put_contents($configPath, $config);
        $success[] = 'Config file updated with database credentials.';

        $dbInstalled = true;
        $step        = 3;
    } catch (Exception $e) {
        $errors[] = 'Database error: ' . $e->getMessage();
    }
}

// ── Step 3: Create admin user ─────────────────────────────────────────────────
if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_email'])) {
    $aName  = trim($_POST['admin_name']  ?? 'Admin');
    $aEmail = strtolower(trim($_POST['admin_email'] ?? ''));
    $aPass  = $_POST['admin_password'] ?? '';

    if (!$aEmail || !filter_var($aEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid admin email required.';
    if (strlen($aPass) < 8) $errors[] = 'Admin password must be at least 8 characters.';

    if (empty($errors)) {
        require_once __DIR__ . '/config/config.php';
        require_once __DIR__ . '/config/database.php';
        try {
            $existing = db()->fetch('SELECT id FROM users WHERE email = ?', [$aEmail]);
            if ($existing) {
                db()->update('UPDATE users SET role = ?, is_active = 1 WHERE email = ?', ['admin', $aEmail]);
                $success[] = 'Existing user promoted to admin.';
            } else {
                $hash = password_hash($aPass, PASSWORD_BCRYPT, ['cost' => 12]);
                db()->insert(
                    'INSERT INTO users (name, email, password, role, is_verified, is_active) VALUES (?,?,?,?,1,1)',
                    [$aName, $aEmail, $hash, 'admin']
                );
                $success[] = 'Admin account created successfully.';
            }
            // Default settings
            $defaults = [
                'site_name'           => APP_NAME,
                'commission_rate'     => (string)COMMISSION_RATE,
                'min_deposit_percent' => '30',
                'currency_code'       => CURRENCY,
                'allow_registration'  => '1',
                'require_approval'    => '1',
                'items_per_page'      => (string)ITEMS_PER_PAGE,
            ];
            foreach ($defaults as $k => $v) {
                $e = db()->fetch('SELECT id FROM settings WHERE setting_key = ?', [$k]);
                if (!$e) db()->insert('INSERT INTO settings (setting_key, setting_value) VALUES (?,?)', [$k, $v]);
            }
            $success[] = 'Default platform settings saved.';
            $step       = 4;
        } catch (Exception $e) {
            $errors[] = 'Error: ' . $e->getMessage();
        }
    }
}

// ── Create upload directories ─────────────────────────────────────────────────
foreach (['uploads','uploads/avatars','uploads/covers','uploads/media'] as $dir) {
    $path = __DIR__ . '/' . $dir;
    if (!is_dir($path)) { mkdir($path, 0775, true); }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jamila Platform Setup</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,sans-serif;background:#F3F4F6;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;min-height:100vh;padding:40px 20px;}
.setup-box{background:#fff;border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.08);max-width:640px;width:100%;}
.setup-header{background:linear-gradient(135deg,#7C3AED,#5B21B6);color:#fff;padding:36px;border-radius:16px 16px 0 0;text-align:center;}
.setup-header h1{font-size:2rem;margin-bottom:6px;}
.setup-header p{opacity:.8;font-size:.95rem;}
.setup-body{padding:36px;}
.steps{display:flex;gap:0;margin-bottom:32px;}
.step-item{flex:1;text-align:center;position:relative;}
.step-item:not(:last-child)::after{content:'';position:absolute;top:14px;left:50%;width:100%;height:2px;background:#E5E7EB;z-index:0;}
.step-circle{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700;margin:0 auto 6px;position:relative;z-index:1;}
.step-circle.done{background:#10B981;color:#fff;}
.step-circle.active{background:#7C3AED;color:#fff;}
.step-circle.todo{background:#E5E7EB;color:#9CA3AF;}
.step-label{font-size:.72rem;color:#9CA3AF;font-weight:500;}
.step-label.active{color:#7C3AED;font-weight:700;}
.form-group{margin-bottom:18px;}
label{display:block;font-size:.85rem;font-weight:600;margin-bottom:6px;color:#374151;}
input[type=text],input[type=email],input[type=password],input[type=number]{width:100%;padding:10px 14px;border:1px solid #E5E7EB;border-radius:8px;font-size:.9rem;font-family:inherit;transition:border .2s;}
input:focus{outline:none;border-color:#7C3AED;box-shadow:0 0 0 3px rgba(124,58,237,.15);}
.btn{display:inline-flex;align-items:center;gap:8px;padding:12px 24px;border-radius:8px;font-size:.9rem;font-weight:600;cursor:pointer;border:none;font-family:inherit;}
.btn-primary{background:#7C3AED;color:#fff;}
.btn-primary:hover{background:#6D28D9;}
.alert{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:.88rem;}
.alert-danger{background:#FEE2E2;color:#991B1B;border:1px solid #FECACA;}
.alert-success{background:#D1FAE5;color:#065F46;border:1px solid #A7F3D0;}
.check-row{display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #F3F4F6;font-size:.88rem;}
.check-icon{width:20px;text-align:center;}
.form-hint{font-size:.78rem;color:#6B7280;margin-top:4px;}
</style>
</head>
<body>
<div class="setup-box">
  <div class="setup-header">
    <h1>🎭 Jamila Setup</h1>
    <p>Entertainment Service Platform Installation</p>
  </div>
  <div class="setup-body">

    <!-- Progress Steps -->
    <div class="steps">
      <?php
      $stepLabels = ['Requirements','Database','Admin','Complete'];
      foreach ($stepLabels as $i => $label):
        $n = $i + 1;
        $cls = $n < $step ? 'done' : ($n === $step ? 'active' : 'todo');
        $icon = $n < $step ? '✓' : $n;
      ?>
      <div class="step-item">
        <div class="step-circle <?= $cls ?>"><?= $icon ?></div>
        <div class="step-label <?= $cls === 'active' ? 'active' : '' ?>"><?= $label ?></div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php foreach ($errors as $e): ?><div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> <?= htmlspecialchars($e) ?></div><?php endforeach; ?>
    <?php foreach ($success as $s): ?><div class="alert alert-success"><i class="fa fa-check-circle"></i> <?= htmlspecialchars($s) ?></div><?php endforeach; ?>

    <?php if ($step === 1): ?>
    <h3 style="margin-bottom:20px;">System Requirements</h3>
    <?php $checks = checkRequirements(); $allOk = true; ?>
    <?php foreach ($checks as [$label, $ok, $detail]): $allOk = $allOk && $ok; ?>
    <div class="check-row">
      <div class="check-icon" style="color:<?= $ok ? '#10B981' : '#EF4444' ?>"><?= $ok ? '✓' : '✗' ?></div>
      <span><?= $label ?></span>
      <?php if ($detail): ?><span style="margin-left:auto;font-size:.78rem;color:#9CA3AF;"><?= htmlspecialchars($detail) ?></span><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div style="margin-top:24px;">
      <?php if ($allOk): ?>
      <a href="?step=2" class="btn btn-primary"><i class="fa fa-arrow-right"></i> Continue to Database Setup</a>
      <?php else: ?>
      <p style="color:#EF4444;font-size:.88rem;margin-bottom:12px;">Please fix the failed requirements before continuing.</p>
      <a href="?step=1" class="btn btn-primary"><i class="fa fa-refresh"></i> Re-check</a>
      <?php endif; ?>
    </div>

    <?php elseif ($step === 2): ?>
    <h3 style="margin-bottom:20px;">Database Configuration</h3>
    <form method="POST" action="?step=2">
      <div style="display:grid;grid-template-columns:1fr auto;gap:12px;">
        <div class="form-group"><label>Database Host</label><input type="text" name="db_host" value="localhost" required><div class="form-hint">Usually "localhost"</div></div>
        <div class="form-group"><label>Port</label><input type="number" name="db_port" value="3306" style="width:90px;" required></div>
      </div>
      <div class="form-group"><label>Database Name</label><input type="text" name="db_name" value="jamila_db" required><div class="form-hint">Will be created if it doesn't exist</div></div>
      <div class="form-group"><label>MySQL Username</label><input type="text" name="db_user" value="root" required></div>
      <div class="form-group"><label>MySQL Password</label><input type="password" name="db_pass"><div class="form-hint">Leave blank if no password</div></div>
      <button type="submit" class="btn btn-primary"><i class="fa fa-database"></i> Install Database</button>
    </form>

    <?php elseif ($step === 3): ?>
    <h3 style="margin-bottom:20px;">Create Admin Account</h3>
    <form method="POST" action="?step=3">
      <div class="form-group"><label>Admin Name</label><input type="text" name="admin_name" value="Admin" required></div>
      <div class="form-group"><label>Admin Email</label><input type="email" name="admin_email" placeholder="admin@jamila.co.ke" required></div>
      <div class="form-group"><label>Admin Password</label><input type="password" name="admin_password" placeholder="Min. 8 characters" required></div>
      <button type="submit" class="btn btn-primary"><i class="fa fa-user-shield"></i> Create Admin & Finish</button>
    </form>

    <?php elseif ($step === 4): ?>
    <div style="text-align:center;padding:20px 0;">
      <div style="font-size:4rem;margin-bottom:16px;">🎉</div>
      <h3 style="margin-bottom:12px;color:#065F46;">Setup Complete!</h3>
      <p style="color:#6B7280;margin-bottom:28px;">Jamila platform is installed and ready to go.</p>

      <div style="background:#F3F4F6;border-radius:12px;padding:20px;text-align:left;margin-bottom:28px;">
        <h4 style="margin-bottom:12px;font-size:.9rem;">⚠️ Important Next Steps:</h4>
        <div style="font-size:.85rem;display:flex;flex-direction:column;gap:8px;color:#374151;">
          <div>1. <strong>DELETE</strong> this <code>setup.php</code> file immediately</div>
          <div>2. Update <code>APP_URL</code> in <code>config/config.php</code> to your domain</div>
          <div>3. Configure M-Pesa credentials in <code>config/config.php</code></div>
          <div>4. Set up email (SMTP) for notifications</div>
          <div>5. Point web server root to the <code>jamila/</code> directory</div>
          <div>6. Ensure <code>uploads/</code> directory has write permissions (775)</div>
        </div>
      </div>

      <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
        <a href="/" class="btn btn-primary"><i class="fa fa-home"></i> Go to Homepage</a>
        <a href="/admin/dashboard.php" class="btn" style="background:#059669;color:#fff;"><i class="fa fa-tachometer-alt"></i> Admin Dashboard</a>
        <a href="/auth/login.php" class="btn" style="background:#E5E7EB;color:#374151;"><i class="fa fa-sign-in-alt"></i> Login</a>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>
<p style="margin-top:16px;font-size:.78rem;color:#9CA3AF;">Jamila v1.0 · Setup Wizard</p>
</body>
</html>
