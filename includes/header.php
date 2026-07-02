<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

$currentUser   = currentUser();
$pageRole      = $currentUser['role'] ?? 'guest';
$unreadNotifs  = $currentUser ? unreadNotifCount((int)$currentUser['id']) : 0;
$unreadMsgs    = $currentUser ? unreadMessageCount((int)$currentUser['id']) : 0;

// Avatar logic for reuse in sidebar and topbar
$avatarFile = !empty($currentUser['avatar']) ? '/opt/lampp/htdocs/jamila/' . $currentUser['avatar'] : null;
$avatarExists = $avatarFile && file_exists($avatarFile);
$initials = strtoupper(substr(trim($currentUser['name'] ?? 'U'), 0, 2));

$dashboardUrl  = match($pageRole) {
    'client'   => APP_URL . '/client/dashboard.php',
    'provider' => APP_URL . '/provider/dashboard.php',
    'admin'    => APP_URL . '/admin/dashboard.php',
    default    => APP_URL . '/index.php',
};

$isDashboard   = $isDashboard ?? false;
$pageTitle     = isset($pageTitle) ? $pageTitle . ' | ' . APP_NAME : APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Jamila – Connect with the best MCs, DJs, and performance groups for your events.">
<meta name="app-url" content="<?= APP_URL ?>"><?php // Used by main.js for API calls ?>
<title><?= htmlspecialchars($pageTitle) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
<?php if ($isDashboard): ?>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/dashboard.css">
<?php endif; ?>
<?= $extraHead ?? '' ?>
</head>
<body class="<?= $isDashboard ? 'dashboard-body' : '' ?>">

<?php if ($isDashboard && $currentUser): ?>
<!-- ═══════════════ DASHBOARD LAYOUT ═══════════════ -->
<div class="dashboard-wrapper">

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <a href="<?= APP_URL ?>/?home" class="brand-logo">
                <span class="brand-icon">🎭</span>
                <span class="brand-name"><?= APP_NAME ?></span>
            </a>
            <button class="sidebar-close" id="sidebarClose"><i class="fa fa-times"></i></button>
        </div>

        <div class="sidebar-user">
            <?php
            $avatarFile = !empty($currentUser['avatar'])
                ? '/opt/lampp/htdocs/jamila/' . $currentUser['avatar']
                : null;
            $avatarExists = $avatarFile && file_exists($avatarFile);
            $initials = strtoupper(substr(trim($currentUser['name'] ?? 'U'), 0, 2));
            $isProvider = ($pageRole === 'provider');
            $uploadEndpoint = $isProvider ? '/jamila/provider/upload-avatar.php' : '/jamila/client/upload-avatar.php';
            ?>

            <!-- TOP LEFT sidebar avatar — click to upload -->
            <div id="sidebarAvatarWrapper"
                 style="position:relative;width:60px;height:60px;cursor:pointer;flex-shrink:0;"
                 onclick="document.getElementById('sidebarAvatarInput').click()"
                 title="Click to update profile photo">

                <?php if ($avatarExists): ?>
                    <img id="sidebarAvatarImg"
                         src="/jamila/<?= htmlspecialchars($currentUser['avatar']) ?>?v=<?= time() ?>"
                         alt="Profile Photo"
                         style="width:60px;height:60px;border-radius:50%;object-fit:cover;object-position:center;display:block;">
                <?php else: ?>
                    <div id="sidebarAvatarImg"
                         style="width:60px;height:60px;border-radius:50%;background:#7c3aed;color:#fff;font-size:20px;font-weight:700;display:flex;align-items:center;justify-content:center;">
                        <?= htmlspecialchars($initials) ?>
                    </div>
                <?php endif; ?>

                <!-- Camera badge -->
                <div style="position:absolute;bottom:0;right:0;width:20px;height:20px;background:#7c3aed;border-radius:50%;border:2px solid #fff;display:flex;align-items:center;justify-content:center;pointer-events:none;">
                    <svg width="10" height="10" fill="white" viewBox="0 0 24 24">
                        <path d="M12 15.2A3.2 3.2 0 1 0 12 8.8a3.2 3.2 0 0 0 0 6.4z"/>
                        <path d="M9 3L7.17 5H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.17L15 3H9zm3 14a5 5 0 1 1 0-10 5 5 0 0 1 0 10z"/>
                    </svg>
                </div>

                <!-- Hidden file input — all image types -->
                <input type="file"
                       id="sidebarAvatarInput"
                       accept="image/*"
                       style="display:none;"
                       data-upload-url="<?= $uploadEndpoint ?>">
            </div>

            <!-- Upload status message -->
            <p id="sidebarAvatarMsg"
               style="font-size:11px;text-align:center;margin-top:4px;min-height:16px;color:#a78bfa;"></p>

            <div>
                <p class="sidebar-username"><?= clean($currentUser['name']) ?></p>
                <span class="badge-role"><?= ucfirst($pageRole) ?></span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <?php if ($pageRole === 'client'): ?>
            <a href="<?= APP_URL ?>/client/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>"><i class="fa fa-home"></i> Dashboard</a>
            <a href="<?= APP_URL ?>/client/search.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'search.php' ? 'active' : '' ?>"><i class="fa fa-search"></i> Find Talent</a>
            <a href="<?= APP_URL ?>/client/my-bookings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'my-bookings.php' ? 'active' : '' ?>"><i class="fa fa-calendar-check"></i> My Bookings</a>
            <a href="<?= APP_URL ?>/client/messages.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'messages.php' ? 'active' : '' ?>">
                <i class="fa fa-comments"></i> Messages <?= $unreadMsgs > 0 ? "<span class='nav-badge'>{$unreadMsgs}</span>" : '' ?>
            </a>
            <a href="<?= APP_URL ?>/client/profile.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'profile.php' ? 'active' : '' ?>"><i class="fa fa-user"></i> Profile</a>

            <?php elseif ($pageRole === 'provider'): ?>
            <a href="<?= APP_URL ?>/provider/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>"><i class="fa fa-home"></i> Dashboard</a>
            <a href="<?= APP_URL ?>/provider/bookings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'bookings.php' ? 'active' : '' ?>"><i class="fa fa-calendar-alt"></i> Bookings</a>
            <a href="<?= APP_URL ?>/provider/messages.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'messages.php' ? 'active' : '' ?>">
                <i class="fa fa-comments"></i> Messages <?= $unreadMsgs > 0 ? "<span class='nav-badge'>{$unreadMsgs}</span>" : '' ?>
            </a>
            <a href="<?= APP_URL ?>/provider/availability.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'availability.php' ? 'active' : '' ?>"><i class="fa fa-calendar"></i> Availability</a>
            <a href="<?= APP_URL ?>/provider/profile-setup.php#packages" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'profile-setup.php' ? 'active' : '' ?>"><i class="fa fa-box"></i> Packages</a>
            <a href="<?= APP_URL ?>/provider/earnings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'earnings.php' ? 'active' : '' ?>"><i class="fa fa-dollar-sign"></i> Earnings</a>
            <a href="<?= APP_URL ?>/provider/profile-setup.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'profile-setup.php' ? 'active' : '' ?>"><i class="fa fa-user-edit"></i> My Profile</a>

            <?php elseif ($pageRole === 'admin'): ?>
            <a href="<?= APP_URL ?>/admin/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>"><i class="fa fa-chart-line"></i> Dashboard</a>
            <a href="<?= APP_URL ?>/admin/users.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>"><i class="fa fa-users"></i> Users</a>
            <a href="<?= APP_URL ?>/admin/providers.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'providers.php' ? 'active' : '' ?>"><i class="fa fa-star"></i> Providers</a>
            <a href="<?= APP_URL ?>/admin/bookings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'bookings.php' ? 'active' : '' ?>"><i class="fa fa-book"></i> Bookings</a>
            <a href="<?= APP_URL ?>/admin/reports.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'active' : '' ?>"><i class="fa fa-chart-bar"></i> Reports</a>
            <a href="<?= APP_URL ?>/admin/settings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>"><i class="fa fa-cog"></i> Settings</a>
            <?php endif; ?>

            <div class="sidebar-divider"></div>
            <a href="<?= APP_URL ?>/auth/logout.php" class="nav-link nav-link-danger"><i class="fa fa-sign-out-alt"></i> Logout</a>
        </nav>
    </aside>

    <!-- Main -->
    <div class="dashboard-main">
        <!-- Top bar -->
        <header class="topbar">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="fa fa-bars"></i></button>
            <div class="topbar-title"><?= $pageTitle ?? APP_NAME ?></div>
            <div class="topbar-actions">
                <!-- Notifications -->
                <div class="topbar-icon-wrap" id="notifWrap">
                    <button class="topbar-icon-btn" id="notifBtn">
                        <i class="fa fa-bell"></i>
                        <?php if ($unreadNotifs > 0): ?>
                        <span class="icon-badge"><?= $unreadNotifs ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-panel" id="notifPanel" style="display:none;">
                        <div class="dropdown-header">Notifications</div>
                        <div id="notifList"><div class="dropdown-empty">Loading…</div></div>
                        <div class="dropdown-footer"><a href="#" onclick="fetch('<?= APP_URL ?>/api/notifications.php?action=mark_read');this.closest('.dropdown-panel').querySelectorAll('.notif-dot').forEach(e=>e.remove());return false;">Mark all read</a></div>
                    </div>
                </div>
                <!-- User menu -->
                <div class="topbar-icon-wrap" id="userMenuWrap">
                    <!-- TOP RIGHT header avatar — display only, NO upload -->
                    <?php
                    $avatarFile = !empty($currentUser['avatar'])
                        ? '/opt/lampp/htdocs/jamila/' . $currentUser['avatar']
                        : null;
                    $avatarExists = $avatarFile && file_exists($avatarFile);
                    $initials = strtoupper(substr(trim($currentUser['name'] ?? 'U'), 0, 2));
                    ?>
                    <?php if ($avatarExists): ?>
                        <img id="topbarAvatarImg"
                             src="/jamila/<?= htmlspecialchars($currentUser['avatar']) ?>?v=<?= time() ?>"
                             alt="avatar"
                             class="topbar-avatar"
                             style="width:36px;height:36px;border-radius:50%;object-fit:cover;object-position:center;">
                    <?php else: ?>
                        <div id="topbarAvatarImg"
                             class="topbar-avatar"
                             style="width:36px;height:36px;border-radius:50%;background:#7c3aed;color:#fff;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;">
                            <?= htmlspecialchars($initials) ?>
                        </div>
                    <?php endif; ?>

                    <button class="topbar-user-btn" id="userMenuBtn">
                        <span><?= clean(explode(' ', $currentUser['name'])[0]) ?></span>
                        <i class="fa fa-chevron-down fa-xs"></i>
                    </button>
                    <div class="dropdown-panel" id="userMenu" style="display:none;">
                        <a href="<?= $dashboardUrl ?>"><i class="fa fa-home"></i> Dashboard</a>
                        <?php if ($pageRole !== 'admin'): ?>
                        <a href="<?= APP_URL ?>/<?= $pageRole ?>/profile<?= $pageRole === 'provider' ? '-setup' : '' ?>.php"><i class="fa fa-user"></i> Profile</a>
                        <?php endif; ?>
                        <hr>
                        <a href="<?= APP_URL ?>/auth/logout.php"><i class="fa fa-sign-out-alt"></i> Logout</a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Flash messages -->
        <?php foreach (getFlash() as $f): ?>
        <div class="alert alert-<?= $f['type'] ?> alert-dismissible">
            <?= clean($f['message']) ?>
            <button class="alert-close" onclick="this.parentElement.remove()">×</button>
        </div>
        <?php endforeach; ?>

        <script>
        // Sidebar avatar upload
        document.getElementById('sidebarAvatarInput').addEventListener('change', function() {
            const file = this.files[0];
            if (!file) return;

            const msg = document.getElementById('sidebarAvatarMsg');
            const uploadUrl = this.dataset.uploadUrl;

            // Show preview and ask for confirmation
            const reader = new FileReader();
            reader.onload = function(e) {
                const old = document.getElementById('sidebarAvatarImg');
                const img = document.createElement('img');
                img.id = 'sidebarAvatarImg';
                img.src = e.target.result;
                img.style = 'width:60px;height:60px;border-radius:50%;object-fit:cover;object-position:center;display:block;';
                old.replaceWith(img);

                // Update topbar avatar preview too
                const topbar = document.querySelector('.topbar-avatar');
                if (topbar && topbar.tagName === 'IMG') topbar.src = e.target.result;

                // Ask for confirmation before upload
                if (confirm('Use this photo as your profile picture?')) {
                    msg.style.color = '#a78bfa';
                    msg.textContent = 'Uploading...';

                    // Upload to server
                    const formData = new FormData();
                    formData.append('avatar', file);

                    fetch(uploadUrl, {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.text().then(text => {
                        console.log('Avatar upload server response:', text);
                        try {
                            return JSON.parse(text);
                        } catch(e) {
                            throw new Error('Server returned non-JSON: ' + text.substring(0, 300));
                        }
                    }))
                    .then(data => {
                        if (data.success) {
                            msg.style.color = '#10b981';
                            msg.textContent = '✅ Photo updated!';

                            // Update EVERY avatar circle on the page
                            const allAvatarImages = document.querySelectorAll(
                                '#sidebarAvatarImg, #topbarAvatarImg, .topbar-avatar, .sidebar-avatar, img[alt="avatar"], img[alt="Profile Photo"]'
                            );
                            allAvatarImages.forEach(el => {
                                if (el.tagName === 'IMG') {
                                    el.src = data.avatar_url;
                                } else {
                                    // Replace initials div with image
                                    const img = document.createElement('img');
                                    img.src = data.avatar_url;
                                    img.style.cssText = el.style.cssText;
                                    img.style.objectFit = 'cover';
                                    img.style.objectPosition = 'center';
                                    el.replaceWith(img);
                                }
                            });

                            setTimeout(() => msg.textContent = '', 4000);
                        } else {
                            msg.style.color = '#ef4444';
                            msg.textContent = '❌ ' + (data.error || 'Upload failed');
                        }
                    })
                    .catch(err => {
                        msg.style.color = '#ef4444';
                        msg.textContent = '❌ ' + err.message;
                        console.error('Avatar upload failed:', err);
                    });
                } else {
                    // User cancelled, reset the input
                    msg.style.color = '#f59e0b';
                    msg.textContent = 'Upload cancelled';
                    setTimeout(() => msg.textContent = '', 2000);
                    this.value = ''; // Clear file input
                }
            };
            reader.readAsDataURL(file);
        });
        </script>

        <main class="dashboard-content">

<?php else: ?>
<!-- ═══════════════ PUBLIC LAYOUT ═══════════════ -->
<header class="site-header" id="siteHeader">
    <div class="container">
        <nav class="site-nav">
            <a href="<?= APP_URL ?>/?home" class="brand-logo">
                <span class="brand-icon">🎭</span>
                <strong><?= APP_NAME ?></strong>
            </a>

            <div class="nav-links" id="navLinks">
                <a href="<?= APP_URL ?>/?home">Home</a>
                <a href="<?= APP_URL ?>/client/search.php">Browse</a>
                <a href="<?= APP_URL ?>/index.php#how-it-works">How It Works</a>
                <a href="<?= APP_URL ?>/index.php#categories">Categories</a>
                <?php if ($currentUser): ?>
                <a href="<?= $dashboardUrl ?>" class="nav-cta-outline">Dashboard</a>
                <a href="<?= APP_URL ?>/auth/logout.php" class="nav-cta">Logout</a>
                <?php else: ?>
                <a href="<?= APP_URL ?>/auth/login.php" class="nav-cta-outline">Login</a>
                <a href="<?= APP_URL ?>/auth/register.php" class="nav-cta">Get Started</a>
                <?php endif; ?>
            </div>

            <button class="mobile-menu-btn" id="mobileMenuBtn">
                <i class="fa fa-bars"></i>
            </button>
        </nav>
    </div>
</header>

<!-- Flash messages -->
<?php foreach (getFlash() as $f): ?>
<div class="alert alert-<?= $f['type'] ?> alert-dismissible container" style="margin-top:1rem;">
    <?= clean($f['message']) ?>
    <button class="alert-close" onclick="this.parentElement.remove()">×</button>
</div>
<?php endforeach; ?>

<main>
<?php endif; ?>
