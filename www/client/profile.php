<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user   = currentUser();
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'update_profile') {
        $name  = trim(post('name'));
        $phone = trim(post('phone'));
        if (!$name) $errors[] = 'Name is required.';

        // Avatar upload
        $avatarFile = null;
        if (!empty($_FILES['avatar']['name'])) {
            $avatarFile = uploadFile($_FILES['avatar'], 'avatars', ALLOWED_IMAGE_TYPES);
            if (!$avatarFile) $errors[] = 'Invalid avatar file. Use JPG, PNG or WebP under 10MB.';
        }

        if (empty($errors)) {
            if ($avatarFile) {
                db()->update('UPDATE users SET name = ?, phone = ?, avatar = ? WHERE id = ?', [$name, $phone, $avatarFile, $user['id']]);
                $_SESSION['user_name'] = $name;
            } else {
                db()->update('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$name, $phone, $user['id']]);
                $_SESSION['user_name'] = $name;
            }
            flash('success', 'Profile updated successfully!');
            redirect(APP_URL . '/client/profile.php');
        }
    }

    if ($action === 'change_password') {
        $current  = post('current_password');
        $new      = post('new_password');
        $confirm  = post('confirm_password');
        if (!password_verify($current, $user['password'])) $errors[] = 'Current password is incorrect.';
        if (strlen($new) < 8) $errors[] = 'New password must be at least 8 characters.';
        if ($new !== $confirm) $errors[] = 'New passwords do not match.';
        if (empty($errors)) {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
            db()->update('UPDATE users SET password = ? WHERE id = ?', [$hash, $user['id']]);
            flash('success', 'Password changed successfully!');
            redirect(APP_URL . '/client/profile.php');
        }
    }
}

$isDashboard = true;
$pageTitle   = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>My Profile</h2><p>Manage your account information and preferences.</p></div>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger"><ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:260px 1fr;gap:24px;" class="profile-edit-grid">
  <!-- Left -->
  <div>
    <div class="card mb-16">
      <div class="card-body text-center">
        <img src="<?= avatarUrl($user['avatar'], $user['name']) ?>" style="width:100px;height:100px;border-radius:50%;object-fit:cover;margin:0 auto 12px;box-shadow:var(--shadow-md);">
        <h4 style="margin-bottom:2px;"><?= clean($user['name']) ?></h4>
        <p style="color:var(--muted);font-size:.85rem;"><?= clean($user['email']) ?></p>
        <span class="badge badge-primary mt-8">Client</span>
        <div class="divider"></div>
        <div style="font-size:.82rem;color:var(--muted);">Member since <?= date('M Y', strtotime($user['created_at'])) ?></div>
      </div>
    </div>

    <!-- Stats -->
    <div class="card">
      <div class="card-body">
        <?php
        $uid = (int)$user['id'];
        $tb  = db()->count('bookings', 'client_id = ?', [$uid]);
        $cb  = db()->count('bookings', "client_id = ? AND status = 'completed'", [$uid]);
        $rv  = db()->count('reviews',  'client_id = ?', [$uid]);
        ?>
        <div style="display:flex;flex-direction:column;gap:12px;font-size:.88rem;">
          <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Total Bookings</span><strong><?= $tb ?></strong></div>
          <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Events Completed</span><strong><?= $cb ?></strong></div>
          <div style="display:flex;justify-content:space-between;"><span style="color:var(--muted);">Reviews Given</span><strong><?= $rv ?></strong></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Right -->
  <div>
    <div class="tabs-container">
      <div class="tabs">
        <button class="tab-btn" data-tab="personal">Personal Info</button>
        <button class="tab-btn" data-tab="security">Security</button>
      </div>

      <!-- Personal Info -->
      <div class="tab-panel" data-tab-content="personal">
        <div class="card">
          <div class="card-header"><h4>Personal Information</h4></div>
          <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="update_profile">

              <!-- Avatar upload -->
              <div class="form-group">
                <label class="form-label">Profile Photo</label>
                <div class="upload-area" data-input-id="avatarInput" style="padding:20px;">
                  <i class="fa fa-camera" style="font-size:1.8rem;margin-bottom:8px;display:block;"></i>
                  <p style="font-size:.85rem;">Click to upload or drag & drop<br><span style="font-size:.78rem;">JPG, PNG, WebP — Max 10MB</span></p>
                  <input type="file" id="avatarInput" name="avatar" accept="image/*" style="display:none;">
                </div>
              </div>

              <div class="form-row">
                <div class="form-group">
                  <label class="form-label">Full Name <span class="req">*</span></label>
                  <div class="input-group">
                    <i class="fa fa-user input-group-icon"></i>
                    <input type="text" name="name" class="form-control" value="<?= clean($user['name']) ?>" required>
                  </div>
                </div>
                <div class="form-group">
                  <label class="form-label">Phone Number</label>
                  <div class="input-group">
                    <i class="fa fa-phone input-group-icon"></i>
                    <input type="tel" name="phone" class="form-control" value="<?= clean($user['phone'] ?? '') ?>">
                  </div>
                </div>
              </div>

              <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" class="form-control" value="<?= clean($user['email']) ?>" disabled style="opacity:.6;">
                <div class="form-hint">Email cannot be changed. Contact support if needed.</div>
              </div>

              <button type="submit" class="btn btn-primary">Save Changes</button>
            </form>
          </div>
        </div>
      </div>

      <!-- Security -->
      <div class="tab-panel" data-tab-content="security">
        <div class="card">
          <div class="card-header"><h4>Change Password</h4></div>
          <div class="card-body">
            <form method="POST" style="max-width:440px;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="change_password">

              <div class="form-group">
                <label class="form-label">Current Password</label>
                <div class="input-group">
                  <i class="fa fa-lock input-group-icon"></i>
                  <input type="password" name="current_password" class="form-control" placeholder="Your current password" required>
                  <button type="button" class="password-toggle"><i class="fa fa-eye"></i></button>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">New Password</label>
                <div class="input-group">
                  <i class="fa fa-lock input-group-icon"></i>
                  <input type="password" name="new_password" class="form-control" placeholder="Min. 8 characters" required>
                  <button type="button" class="password-toggle"><i class="fa fa-eye"></i></button>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">Confirm New Password</label>
                <div class="input-group">
                  <i class="fa fa-lock input-group-icon"></i>
                  <input type="password" name="confirm_password" class="form-control" placeholder="Repeat new password" required>
                </div>
              </div>

              <button type="submit" class="btn btn-primary">Update Password</button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
@media(max-width:768px){ .profile-edit-grid{ grid-template-columns:1fr !important; } }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
