<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

$currentUser   = currentUser();
$pageRole      = $currentUser['role'] ?? 'guest';
$unreadNotifs  = $currentUser ? unreadNotifCount((int)$currentUser['id']) : 0;
$unreadMsgs    = $currentUser ? unreadMessageCount((int)$currentUser['id']) : 0;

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
            <a href="<?= APP_URL ?>" class="brand-logo">
                <span class="brand-icon">🎭</span>
                <span class="brand-name"><?= APP_NAME ?></span>
            </a>
            <button class="sidebar-close" id="sidebarClose"><i class="fa fa-times"></i></button>
        </div>

        <div class="sidebar-user">
            <img src="<?= avatarUrl($currentUser['avatar'], $currentUser['name']) ?>" alt="avatar" class="sidebar-avatar">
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
                    <button class="topbar-user-btn" id="userMenuBtn">
                        <img src="<?= avatarUrl($currentUser['avatar'], $currentUser['name']) ?>" alt="avatar" class="topbar-avatar">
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

        <main class="dashboard-content">

<?php else: ?>
<!-- ═══════════════ PUBLIC LAYOUT ═══════════════ -->
<header class="site-header" id="siteHeader">
    <div class="container">
        <nav class="site-nav">
            <a href="<?= APP_URL ?>" class="brand-logo">
                <span class="brand-icon">🎭</span>
                <strong><?= APP_NAME ?></strong>
            </a>

            <div class="nav-links" id="navLinks">
                <a href="<?= APP_URL ?>">Home</a>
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
