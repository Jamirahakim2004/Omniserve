<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('client');

$user   = currentUser();
$errors = [];
$success = false;
$initials = strtoupper(substr($user['name'] ?? 'U', 0, 2));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('Profile POST received: ' . print_r($_POST, true));
    error_log('Profile FILES received: ' . print_r($_FILES, true));
    verifyCsrf();
    $action = post('action');

    if ($action === 'update_profile') {
        $name  = trim(post('name'));
        $phone = trim(post('phone'));
        $location = trim(post('location'));
        if (!$name) $errors[] = 'Name is required.';

        if (empty($errors)) {
            db()->update('UPDATE users SET name = ?, phone = ?, location = ? WHERE id = ?', [$name, $phone, $location, $user['id']]);
            $_SESSION['user_name'] = $name;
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
        <!-- AVATAR CIRCLE — click to upload -->
        <div id="avatarWrapper"
             style="position:relative;width:100px;height:100px;margin:0 auto 12px;cursor:pointer;"
             onclick="document.getElementById('avatarFileInput').click()"
             title="Click to change profile photo">

            <?php
            $avatarFile = !empty($user['avatar']) ? '/opt/lampp/htdocs/jamila/' . $user['avatar'] : null;
            $avatarExists = $avatarFile && file_exists($avatarFile);
            ?>

            <?php if ($avatarExists): ?>
                <img id="avatarImg"
                     src="/jamila/<?= htmlspecialchars($user['avatar']) ?>?v=<?= time() ?>"
                     alt="Profile Photo"
                     style="width:100px;height:100px;border-radius:50%;object-fit:cover;display:block;">
            <?php else: ?>
                <div id="avatarImg"
                     style="width:100px;height:100px;border-radius:50%;background:#7c3aed;color:#fff;font-size:32px;font-weight:700;display:flex;align-items:center;justify-content:center;">
                    <?= htmlspecialchars($initials) ?>
                </div>
            <?php endif; ?>

            <!-- Camera badge -->
            <div style="position:absolute;bottom:2px;right:2px;width:28px;height:28px;background:#7c3aed;border-radius:50%;border:2px solid #fff;display:flex;align-items:center;justify-content:center;">
                <svg width="14" height="14" fill="white" viewBox="0 0 24 24">
                    <path d="M12 15.2A3.2 3.2 0 1 0 12 8.8a3.2 3.2 0 0 0 0 6.4z"/>
                    <path d="M9 3L7.17 5H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.17L15 3H9zm3 14a5 5 0 1 1 0-10 5 5 0 0 1 0 10z"/>
                </svg>
            </div>

            <!-- Hidden file input — accepts ALL image types -->
            <input type="file"
                   id="avatarFileInput"
                   accept="image/*"
                   style="display:none;">
        </div>

        <!-- Status message -->
        <p id="avatarMsg" style="text-align:center;font-size:13px;min-height:20px;margin-top:4px;"></p>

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
        $cb  = db()->count('bookings', "client_id = ? AND booking_status = 'completed'", [$uid]);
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

              <div class="form-group">
                <label class="form-label">Location / City</label>
                <div class="input-group">
                  <i class="fa fa-map-marker input-group-icon"></i>
                  <input type="text" name="location" class="form-control" value="<?= clean($user['location'] ?? '') ?>" placeholder="e.g., Dar es Salaam">
                </div>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
  // Tab switching
  const tabBtns = document.querySelectorAll('.tab-btn');
  const tabPanels = document.querySelectorAll('.tab-panel');

  tabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
      const tab = this.dataset.tab;

      tabBtns.forEach(b => b.classList.remove('active'));
      tabPanels.forEach(p => p.style.display = 'none');

      this.classList.add('active');
      document.querySelector(`[data-tab-content="${tab}"]`).style.display = 'block';
    });
  });

  // Activate first tab
  if (tabBtns.length > 0) {
    tabBtns[0].classList.add('active');
    tabPanels[0].style.display = 'block';
  }

  // Password toggle
  document.querySelectorAll('.password-toggle').forEach(btn => {
    btn.addEventListener('click', function() {
      const input = this.previousElementSibling;
      const icon = this.querySelector('i');
      if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
      } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
      }
    });
  });

  // Avatar upload
  document.getElementById('avatarFileInput').addEventListener('change', function() {
    const fileInput = this;
    const file = fileInput.files[0];
    if (!file) return;

    const msg = document.getElementById('avatarMsg');
    msg.style.color = '#6b7280';
    msg.textContent = 'Uploading...';

    // Show instant local preview
    const reader = new FileReader();
    reader.onload = function(e) {
      const wrapper = document.getElementById('avatarWrapper');
      const oldImg = document.getElementById('avatarImg');
      const newImg = document.createElement('img');
      newImg.id = 'avatarImg';
      newImg.src = e.target.result;
      newImg.alt = 'Profile Photo';
      newImg.style = 'width:100px;height:100px;border-radius:50%;object-fit:cover;display:block;';
      oldImg.replaceWith(newImg);

      // Also update topbar avatar if exists
      const topbar = document.querySelector('.topbar-avatar, .sidebar-avatar, img.avatar');
      if (topbar) topbar.src = e.target.result;
    };
    reader.readAsDataURL(file);

    // Upload to server
    const formData = new FormData();
    formData.append('avatar', file);

    fetch('upload-avatar.php', {
      credentials: 'include',
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        msg.style.color = '#10b981';
        msg.textContent = '✅ Profile photo updated!';
        // Update all avatar images on page with server URL
        document.querySelectorAll('.topbar-avatar, .sidebar-avatar, img[alt="avatar"]').forEach(img => {
          img.src = data.avatar_url;
        });
        setTimeout(() => msg.textContent = '', 4000);
      } else {
        msg.style.color = '#ef4444';
        msg.textContent = '❌ ' + (data.error || 'Upload failed');
      }
    })
    .catch(err => {
      msg.style.color = '#ef4444';
      msg.textContent = '❌ Network error. Please try again.';
      console.error('Upload error:', err);
    })
    .finally(() => {
      fileInput.value = '';
    });
  });

  // Hover effect
  document.getElementById('avatarWrapper').addEventListener('mouseenter', function() {
    this.style.opacity = '0.85';
  });
  document.getElementById('avatarWrapper').addEventListener('mouseleave', function() {
    this.style.opacity = '1';
  });

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
