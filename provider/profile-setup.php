<?php
require_once __DIR__ . '/../includes/functions.php';
requireRole('provider');

// Ensure subcategory column exists
try {
    db()->update("ALTER TABLE provider_profiles ADD COLUMN subcategory ENUM('dancers','artists','comedians') NULL AFTER category");
} catch (PDOException $e) {
    // 1060 = Duplicate column name — safe to ignore
    if ((int)$e->errorInfo[1] !== 1060) {
        error_log('provider/profile-setup: ALTER TABLE failed: ' . $e->getMessage());
    }
}

$user    = currentUser();
$userId  = (int)$user['id'];
$profile = getProviderProfile($userId);
$errors  = [];

// Create profile record if missing
if (!$profile) {
    $isApproved = setting('require_approval', '1') === '1' ? 0 : 1;
    db()->insert('INSERT INTO provider_profiles (user_id, category, is_approved) VALUES (?, ?, ?)', [$userId, 'mc', $isApproved]);
    $profile = getProviderProfile($userId);
}
$pid = (int)$profile['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action', 'profile');

    if ($action === 'profile') {
        $data = [
            'category'         => post('category'),
            'subcategory'      => post('category') === 'performance_group' && array_key_exists(post('subcategory'), PERFORMANCE_GROUP_SUBCATEGORIES) ? post('subcategory') : null,
            'tagline'          => trim(post('tagline')),
            'bio'              => trim(post('bio')),
            'specializations'  => trim(post('specializations')),
            'experience_years' => (int)post('experience_years'),
            'city'             => trim(post('city')),
            'region'           => trim(post('region')),
            'base_rate'        => (float)post('base_rate') ?: null,
            'rate_type'        => post('rate_type', 'per_event'),
        ];

        if (!array_key_exists($data['category'], PROVIDER_CATEGORIES)) $errors[] = 'Invalid category.';

        // Avatar
        if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $av = uploadFile($_FILES['avatar'], 'avatars', ALLOWED_IMAGE_TYPES);
            if ($av) {
                // Delete old avatar if exists
                $oldAvatar = $user['avatar'];
                if ($oldAvatar && file_exists(UPLOAD_PATH . 'avatars/' . $oldAvatar)) {
                    @unlink(UPLOAD_PATH . 'avatars/' . $oldAvatar);
                }
                db()->update('UPDATE users SET avatar = ? WHERE id = ?', [$av, $userId]);
            } else {
                $errors[] = 'Invalid avatar file. Please upload a valid image (JPG, PNG, WebP, GIF).';
            }
        }

        // Update user name/phone
        $name  = trim(post('name'));
        $phone = trim(post('phone'));
        if ($name) { db()->update('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$name, $phone, $userId]); $_SESSION['user_name'] = $name; }

        if (empty($errors)) {
            $sets   = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
            $values = array_values($data);
            $values[] = $pid;
            db()->update("UPDATE provider_profiles SET {$sets} WHERE id = ?", $values);
            flash('success', 'Profile updated successfully!');
            redirect(APP_URL . '/provider/profile-setup.php');
        }
    }

    if ($action === 'add_package') {
        $name  = trim(post('pkg_name'));
        $price = (float)post('pkg_price');
        $desc  = trim(post('pkg_description'));
        $dur   = (int)post('pkg_duration') ?: null;
        $inc   = trim(post('pkg_inclusions'));
        if (!$name || $price <= 0) $errors[] = 'Package name and price are required.';
        if (empty($errors)) {
            db()->insert('INSERT INTO provider_packages (provider_id, name, description, price, duration_hours, inclusions) VALUES (?,?,?,?,?,?)',
                [$pid, $name, $desc, $price, $dur, $inc]);
            flash('success', 'Package added!');
            redirect(APP_URL . '/provider/profile-setup.php#packages');
        }
    }

    if ($action === 'delete_package') {
        $pkgId = (int)post('pkg_id');
        db()->update('UPDATE provider_packages SET is_active = 0 WHERE id = ? AND provider_id = ?', [$pkgId, $pid]);
        flash('success', 'Package removed.');
        redirect(APP_URL . '/provider/profile-setup.php#packages');
    }

    if ($action === 'update_package') {
        $pkgId = (int)post('pkg_id');
        $name  = trim(post('pkg_name'));
        $price = (float)post('pkg_price');
        $desc  = trim(post('pkg_description'));
        $dur   = (int)post('pkg_duration') ?: null;
        $inc   = trim(post('pkg_inclusions'));
        if (!$name || $price <= 0) $errors[] = 'Package name and price are required.';
        if (empty($errors)) {
            db()->update(
                'UPDATE provider_packages SET name = ?, description = ?, price = ?, duration_hours = ?, inclusions = ? WHERE id = ? AND provider_id = ?',
                [$name, $desc, $price, $dur, $inc, $pkgId, $pid]
            );
            flash('success', 'Package updated.');
            redirect(APP_URL . '/provider/profile-setup.php#packages');
        }
    }

    if ($action === 'upload_media') {
        if (!empty($_FILES['media_files']['name'][0])) {
            $count   = count($_FILES['media_files']['name']);
            $success = 0;
            $failed  = 0;
            $failReasons = [];
            for ($i = 0; $i < $count; $i++) {
                $file = [
                    'name'     => $_FILES['media_files']['name'][$i],
                    'type'     => $_FILES['media_files']['type'][$i],
                    'tmp_name' => $_FILES['media_files']['tmp_name'][$i],
                    'error'    => $_FILES['media_files']['error'][$i],
                    'size'     => $_FILES['media_files']['size'][$i],
                ];
                $result = uploadFileWithError($file, 'media', ALLOWED_MEDIA_TYPES);
                if ($result['success']) {
                    $uploadedPath = UPLOAD_PATH . 'media/' . $result['filename'];
                    $mime  = file_exists($uploadedPath) ? (mime_content_type($uploadedPath) ?: '') : '';
                    $mtype = str_starts_with($mime, 'video') ? 'video' : (str_starts_with($mime, 'audio') ? 'audio' : 'photo');
                    db()->insert('INSERT INTO provider_media (provider_id, media_type, file_path, title) VALUES (?,?,?,?)',
                        [$pid, $mtype, $result['filename'], post('media_title')]);
                    $success++;
                } else {
                    $failed++;
                    $failReasons[] = clean($_FILES['media_files']['name'][$i]) . ': ' . $result['error'];
                }
            }
            if ($success > 0 && $failed === 0) {
                flash('success', $success . ' file(s) uploaded successfully!');
            } elseif ($success > 0 && $failed > 0) {
                flash('warning', $success . ' file(s) uploaded. ' . $failed . ' file(s) failed: ' . implode('; ', $failReasons));
            } else {
                flash('danger', 'All uploads failed: ' . implode('; ', $failReasons));
            }
            redirect(APP_URL . '/provider/profile-setup.php#media');
        }
    }

    if ($action === 'delete_media') {
        $mediaId = (int)post('media_id');
        $media   = db()->fetch('SELECT file_path FROM provider_media WHERE id = ? AND provider_id = ?', [$mediaId, $pid]);
        if ($media) {
            @unlink(UPLOAD_PATH . 'media/' . $media['file_path']);
            db()->update('DELETE FROM provider_media WHERE id = ?', [$mediaId]);
        }
        flash('success', 'Media deleted.');
        redirect(APP_URL . '/provider/profile-setup.php#media');
    }
}

// Reload fresh data
$profile  = getProviderProfile($userId);
$packages = db()->fetchAll('SELECT * FROM provider_packages WHERE provider_id = ? AND is_active = 1 ORDER BY price', [$pid]);
$media    = db()->fetchAll('SELECT * FROM provider_media WHERE provider_id = ? ORDER BY sort_order, created_at DESC', [$pid]);
$completionFields = [
    'Bio'           => !empty($profile['bio']),
    'Tagline'       => !empty($profile['tagline']),
    'City'          => !empty($profile['city']),
    'Base Rate'     => !empty($profile['base_rate']),
    'Profile Photo' => !empty($user['avatar']),
];
$completionDone = count(array_filter($completionFields));
$completionTotal = count($completionFields);
$completionPct = round($completionDone / $completionTotal * 100);

$isDashboard = true;
$pageTitle   = 'Edit Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div><h2>Edit Provider Profile</h2><p>Complete your profile to attract more clients and get approved faster.</p></div>
  <div class="page-actions">
    <?php if ($profile['is_approved']): ?>
    <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $pid ?>" class="btn btn-ghost" target="_blank"><i class="fa fa-eye"></i> Preview</a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger"><ul style="margin:0;padding-left:18px;"><?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="card mb-24">
  <div class="card-header"><h4>Profile Completion</h4></div>
  <div class="card-body">
    <div style="margin-bottom:10px;font-size:.88rem;font-weight:600;"><?= $completionPct ?>% complete</div>
    <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;margin-bottom:14px;">
      <div style="height:100%;background:var(--primary);border-radius:4px;width:<?= $completionPct ?>%;transition:width .4s;"></div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px 16px;">
      <?php foreach ($completionFields as $label => $done): ?>
      <div style="display:flex;align-items:center;gap:8px;font-size:.83rem;">
        <i class="fa fa-<?= $done ? 'check-circle' : 'circle' ?>" style="color:<?= $done ? 'var(--success)' : 'var(--border-dark)' ?>;"></i>
        <?= $label ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="tabs-container">
  <div class="tabs">
    <button class="tab-btn" data-tab="basic">Basic Info</button>
    <button class="tab-btn" data-tab="packages">Packages</button>
    <button class="tab-btn" data-tab="media">Media Gallery</button>
  </div>

  <!-- Basic Info -->
  <div class="tab-panel" data-tab-content="basic">
    <div class="card">
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="profile">

          <h4 style="margin-bottom:20px;">Personal Details</h4>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Full Name</label>
              <input type="text" name="name" class="form-control" value="<?= clean($user['name']) ?>">
            </div>
            <div class="form-group">
              <label class="form-label">Phone</label>
              <input type="tel" name="phone" class="form-control" value="<?= clean($user['phone'] ?? '') ?>" placeholder="+254 700 000000">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Profile Photo</label>
            <div class="upload-area" data-input-id="avatarInput" style="padding:16px;">
              <?php if ($user['avatar']): ?>
              <img src="<?= avatarUrl($user['avatar'], $user['name']) ?>" style="width:60px;height:60px;border-radius:50%;margin:0 auto 8px;object-fit:cover;">
              <?php endif; ?>
              <p style="font-size:.82rem;">Click to change photo</p>
              <input type="file" id="avatarInput" name="avatar" accept="image/*" style="display:none;">
            </div>
          </div>

          <div class="divider"></div>
          <h4 style="margin-bottom:20px;">Professional Details</h4>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Entertainment Category <span class="req">*</span></label>
              <select name="category" id="categorySelect" class="form-control">
                <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
                <option value="<?= $key ?>" <?= $profile['category'] === $key ? 'selected' : '' ?>><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" id="performanceSubcategoryGroup" style="<?= $profile['category'] === 'performance_group' ? '' : 'display:none;' ?>">
              <label class="form-label">Performance Group Type</label>
              <select name="subcategory" class="form-control">
                <option value="">Select type</option>
                <?php foreach (PERFORMANCE_GROUP_SUBCATEGORIES as $key => $subcat): ?>
                <option value="<?= $key ?>" <?= ($profile['subcategory'] ?? '') === $key ? 'selected' : '' ?>><?= $subcat['icon'] ?> <?= $subcat['label'] ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Years of Experience</label>
              <input type="number" name="experience_years" class="form-control" value="<?= (int)$profile['experience_years'] ?>" min="0" max="50">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Professional Tagline</label>
            <input type="text" name="tagline" class="form-control" placeholder="e.g., 'Dar es Salaam's Most Electrifying DJ'" value="<?= clean($profile['tagline'] ?? '') ?>" maxlength="200">
            <div class="form-hint">A short, catchy phrase that describes you (max 200 chars)</div>
          </div>

          <div class="form-group">
            <label class="form-label">Professional Bio</label>
            <textarea name="bio" class="form-control" rows="6" placeholder="Tell clients about your experience, style, notable events you've performed at…"><?= clean($profile['bio'] ?? '') ?></textarea>
          </div>

          <div class="form-group">
            <label class="form-label">Specializations</label>
            <input type="text" name="specializations" class="form-control" placeholder="e.g., Weddings, Corporate Events, Live Beats, Comedy" value="<?= clean($profile['specializations'] ?? '') ?>">
            <div class="form-hint">Comma-separated list of your specialties</div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">City</label>
              <input type="text" name="city" class="form-control" value="<?= clean($profile['city'] ?? '') ?>" placeholder="Dar es Salaam">
            </div>
            <div class="form-group">
              <label class="form-label">Region / County</label>
              <input type="text" name="region" class="form-control" value="<?= clean($profile['region'] ?? '') ?>" placeholder="Dar es Salaam Region">
            </div>
          </div>

          <div class="divider"></div>
          <h4 style="margin-bottom:20px;">Pricing</h4>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Base Rate (TZS)</label>
              <div class="input-group">
                <i class="fa fa-dollar-sign input-group-icon"></i>
                <input type="number" name="base_rate" class="form-control" value="<?= $profile['base_rate'] ?? '' ?>" min="0" step="500" placeholder="50000">
              </div>
              <div class="form-hint">Your starting price — clients can see this on your profile</div>
            </div>
            <div class="form-group">
              <label class="form-label">Rate Type</label>
              <select name="rate_type" class="form-control">
                <option value="per_event" <?= ($profile['rate_type'] ?? '') === 'per_event' ? 'selected' : '' ?>>Per Event</option>
                <option value="hourly"    <?= ($profile['rate_type'] ?? '') === 'hourly'    ? 'selected' : '' ?>>Hourly</option>
              </select>
            </div>
          </div>

          <button type="submit" class="btn btn-primary btn-lg">Save Profile</button>
        </form>
      </div>
    </div>
  </div>

  <!-- Packages -->
  <div class="tab-panel" data-tab-content="packages" id="packages">
    <div style="display:grid;grid-template-columns:1fr 360px;gap:24px;" class="pkg-grid">
      <!-- Existing packages -->
      <div>
        <h4 style="margin-bottom:16px;">Your Packages (<?= count($packages) ?>)</h4>
        <?php if (empty($packages)): ?>
        <div class="empty-state card"><i class="fa fa-box-open"></i><h4>No packages yet</h4><p>Create service packages to make it easy for clients to book you.</p></div>
        <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:12px;">
          <?php foreach ($packages as $pkg): ?>
          <div class="card">
            <div class="card-body">
              <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_package">
                <input type="hidden" name="pkg_id" value="<?= $pkg['id'] ?>">
                <div class="form-row">
                  <div class="form-group">
                    <label class="form-label">Package Name</label>
                    <input type="text" name="pkg_name" class="form-control" value="<?= clean($pkg['name']) ?>" required>
                  </div>
                  <div class="form-group">
                    <label class="form-label">Price (TZS)</label>
                    <input type="number" name="pkg_price" class="form-control" value="<?= clean($pkg['price']) ?>" min="0" step="500" required>
                  </div>
                </div>
                <div class="form-group">
                  <label class="form-label">Duration (hours)</label>
                  <input type="number" name="pkg_duration" class="form-control" value="<?= clean($pkg['duration_hours'] ?? '') ?>" min="1">
                </div>
                <div class="form-group">
                  <label class="form-label">Description</label>
                  <textarea name="pkg_description" class="form-control" rows="2"><?= clean($pkg['description'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                  <label class="form-label">Inclusions (one per line)</label>
                  <textarea name="pkg_inclusions" class="form-control" rows="3"><?= clean($pkg['inclusions'] ?? '') ?></textarea>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;">
                  <button type="submit" class="btn btn-primary btn-sm">Update Package</button>
                </div>
              </form>
              <form method="POST" style="margin-top:8px;text-align:right;" onsubmit="return confirm('Remove this package?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_package">
                <input type="hidden" name="pkg_id" value="<?= $pkg['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Delete Package</button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Add package form -->
      <div>
        <div class="card" style="position:sticky;top:90px;">
          <div class="card-header"><h4>Add New Package</h4></div>
          <div class="card-body">
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="add_package">
              <div class="form-group">
                <label class="form-label">Package Name <span class="req">*</span></label>
                <input type="text" name="pkg_name" class="form-control" placeholder="e.g., Basic, Premium, Custom" required>
              </div>
              <div class="form-group">
                <label class="form-label">Price (TZS) <span class="req">*</span></label>
                <input type="number" name="pkg_price" class="form-control" placeholder="75000" min="0" step="500" required>
              </div>
              <div class="form-group">
                <label class="form-label">Duration (hours)</label>
                <input type="number" name="pkg_duration" class="form-control" placeholder="4" min="1">
              </div>
              <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="pkg_description" class="form-control" rows="3" placeholder="What does this package include?"></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">Inclusions (one per line)</label>
                <textarea name="pkg_inclusions" class="form-control" rows="4" placeholder="Sound system&#10;Lighting rig&#10;1 hour setup time&#10;MC for 4 hours"></textarea>
              </div>
              <button type="submit" class="btn btn-primary btn-block">Add Package</button>
            </form>
          </div>
        </div>
      </div>
    </div>
    <style>@media(max-width:768px){.pkg-grid{grid-template-columns:1fr !important;}}</style>
  </div>

  <!-- Media -->
  <div class="tab-panel" data-tab-content="media" id="media">
    <div style="margin-bottom:24px;">
      <div class="card">
        <div class="card-header"><h4>Upload Media</h4></div>
        <div class="card-body">
          <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="upload_media">
            <div class="form-row">
              <div class="form-group" style="grid-column:1/-1;">
                <label class="form-label">Select Files</label>
                <div class="upload-area" data-input-id="mediaInput">
                  <i class="fa fa-cloud-upload-alt"></i>
                  <p>Click or drag to upload photos, videos, or audio samples</p>
                  <p style="font-size:.78rem;">Max 10MB per file · JPG, PNG, MP4, MP3</p>
                  <input type="file" id="mediaInput" name="media_files[]" multiple accept="image/*,video/mp4,audio/mpeg" style="display:none;">
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">Caption / Title</label>
                <input type="text" name="media_title" class="form-control" placeholder="e.g., Dar es Salaam Wedding 2024">
              </div>
            </div>
            <button type="submit" class="btn btn-primary">Upload</button>
          </form>
        </div>
      </div>
    </div>

    <h4 style="margin-bottom:16px;">Your Gallery (<?= count($media) ?> files)</h4>
    <?php if (empty($media)): ?>
    <div class="empty-state card"><i class="fa fa-images"></i><h4>No media yet</h4><p>Upload photos, videos, and audio samples to showcase your talent.</p></div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;">
      <?php foreach ($media as $m): ?>
      <div class="card" style="overflow:visible;">
        <div style="aspect-ratio:1;border-radius:var(--radius-sm);overflow:hidden;background:var(--light);">
          <?php if ($m['media_type'] === 'photo'): ?>
          <img src="<?= UPLOAD_URL ?>media/<?= clean($m['file_path']) ?>" style="width:100%;height:100%;object-fit:cover;" loading="lazy">
          <?php elseif ($m['media_type'] === 'video'): ?>
          <video src="<?= UPLOAD_URL ?>media/<?= clean($m['file_path']) ?>" style="width:100%;height:100%;object-fit:cover;" controls></video>
          <?php else: ?>
          <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;"><i class="fa fa-music" style="font-size:2rem;color:var(--primary);"></i><div style="font-size:.78rem;margin-top:6px;">Audio</div></div>
          <?php endif; ?>
        </div>
        <div style="padding:8px;display:flex;justify-content:space-between;align-items:center;">
          <span style="font-size:.75rem;color:var(--muted);text-transform:capitalize;"><?= $m['media_type'] ?></span>
          <form method="POST" onsubmit="return confirm('Delete this file?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete_media">
            <input type="hidden" name="media_id" value="<?= $m['id'] ?>">
            <button type="submit" class="btn btn-danger btn-sm" style="padding:4px 8px;font-size:.72rem;"><i class="fa fa-trash"></i></button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php $extraScript = <<<'HTML'
<script>
document.getElementById('categorySelect')?.addEventListener('change', function () {
  const group = document.getElementById('performanceSubcategoryGroup');
  if (group) group.style.display = this.value === 'performance_group' ? '' : 'none';
});

// Activate tab based on URL hash
window.addEventListener('DOMContentLoaded', function() {
  const hash = window.location.hash.replace('#', '');
  if (hash) {
    const tabBtn = document.querySelector(`.tab-btn[data-tab="${hash}"]`);
    if (tabBtn) {
      tabBtn.click();
    }
  }
});
</script>
HTML; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
