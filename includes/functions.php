<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// ─── Session ────────────────────────────────────────────────
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function currentUser(): ?array {
    startSession();
    if (empty($_SESSION['user_id'])) return null;
    return db()->fetch('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['user_id']]);
}

function isLoggedIn(): bool {
    startSession();
    return !empty($_SESSION['user_id']);
}

function userRole(): ?string {
    startSession();
    return $_SESSION['user_role'] ?? null;
}

function isClient(): bool   { return userRole() === 'client'; }
function isProvider(): bool { return userRole() === 'provider'; }
function isAdmin(): bool    { return userRole() === 'admin'; }

function requireLogin(string $redirect = '/auth/login.php'): void {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        redirect(APP_URL . $redirect);
    }
}

function requireRole(string $role): void {
    requireLogin();
    if (userRole() !== $role) {
        redirect(APP_URL . '/auth/login.php');
    }
}

function loginUser(array $user): void {
    startSession();
    session_regenerate_id(true);
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['name'];
    db()->update('UPDATE users SET last_login = NOW() WHERE id = ?', [$user['id']]);
}

function logoutUser(): void {
    startSession();
    session_unset();
    session_destroy();
}

// ─── CSRF ────────────────────────────────────────────────────
function csrfToken(): string {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(): void {
    startSession();
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    
    if (empty($sessionToken)) {
        error_log('CSRF token missing from session');
        http_response_code(403);
        die('CSRF token expired. Please refresh the page and try again.');
    }
    
    if (empty($token)) {
        error_log('CSRF token missing from request');
        http_response_code(403);
        die('CSRF token missing. Please refresh the page and try again.');
    }
    
    if (!hash_equals($sessionToken, $token)) {
        error_log('CSRF token mismatch: session=' . substr($sessionToken, 0, 8) . '..., post=' . substr($token, 0, 8) . '...');
        http_response_code(403);
        die('Invalid CSRF token. Please refresh the page and try again.');
    }
}

// ─── Flash messages ──────────────────────────────────────────
function flash(string $type, string $message): void {
    startSession();
    $_SESSION['flash'][] = compact('type', 'message');
}

function getFlash(): array {
    startSession();
    $msgs = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $msgs;
}

// ─── Redirect ────────────────────────────────────────────────
function redirect(string $url): never {
    header("Location: $url");
    exit;
}

// ─── Input Sanitization ──────────────────────────────────────
function clean(mixed $val): string {
    return htmlspecialchars(trim((string)$val), ENT_QUOTES, 'UTF-8');
}

function post(string $key, mixed $default = ''): mixed {
    return $_POST[$key] ?? $default;
}

function get(string $key, mixed $default = ''): mixed {
    return $_GET[$key] ?? $default;
}

// ─── Formatting ──────────────────────────────────────────────
function money(float $amount): string {
    return APP_CURRENCY_SYMBOL . ' ' . number_format($amount, 2);
}

function dateHuman(string $date): string {
    return date('D, j M Y', strtotime($date));
}

function timeHuman(string $time): string {
    return date('g:i A', strtotime($time));
}

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)       return 'just now';
    if ($diff < 3600)     return floor($diff / 60) . ' min ago';
    if ($diff < 86400)    return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800)   return floor($diff / 86400) . ' days ago';
    return date('j M Y', strtotime($datetime));
}

// ─── Booking Reference ───────────────────────────────────────
function generateBookingRef(): string {
    do {
        $ref = 'JML-' . strtoupper(substr(uniqid(), -6)) . rand(10, 99);
    } while (db()->fetch('SELECT id FROM bookings WHERE booking_ref = ?', [$ref]));
    return $ref;
}

// ─── Avatar URL ──────────────────────────────────────────────
function avatarUrl(?string $avatar, string $name = ''): string {
    if ($avatar && file_exists(UPLOAD_PATH . 'avatars/' . $avatar)) {
        return UPLOAD_URL . 'avatars/' . $avatar;
    }
    $initials = urlencode(substr($name, 0, 2));
    return "https://ui-avatars.com/api/?name={$initials}&background=7C3AED&color=fff&size=128";
}

function coverUrl(?string $cover): string {
    if ($cover && file_exists(UPLOAD_PATH . 'covers/' . $cover)) {
        return UPLOAD_URL . 'covers/' . $cover;
    }
    return APP_URL . '/assets/images/default-cover.jpg';
}

// ─── Stars ───────────────────────────────────────────────────
function renderStars(float $rating, bool $editable = false): string {
    $html = '<span class="stars' . ($editable ? ' stars-editable' : '') . '" data-rating="' . $rating . '">';
    for ($i = 1; $i <= 5; $i++) {
        $class = $i <= round($rating) ? 'star filled' : 'star';
        $html .= "<span class=\"{$class}\" data-value=\"{$i}\">★</span>";
    }
    $html .= '</span>';
    return $html;
}

// ─── Notifications ───────────────────────────────────────────
function createNotification(int $userId, string $type, string $title, string $body = '', string $link = ''): void {
    db()->insert(
        'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)',
        [$userId, $type, $title, $body, $link]
    );
}

function unreadNotifCount(int $userId): int {
    return db()->count('notifications', 'user_id = ? AND is_read = 0', [$userId]);
}

function unreadMessageCount(int $userId): int {
    return db()->count('messages', 'receiver_id = ? AND is_read = 0', [$userId]);
}

// ─── Provider profile helper ─────────────────────────────────
function getProviderProfile(?int $userId = null): ?array {
    startSession();
    $uid = $userId ?? ($_SESSION['user_id'] ?? 0);
    return db()->fetch('SELECT pp.*, u.name, u.email, u.phone, u.avatar FROM provider_profiles pp JOIN users u ON u.id = pp.user_id WHERE pp.user_id = ?', [$uid]);
}

// ─── File Upload ─────────────────────────────────────────────
function uploadFile(array $file, string $subdir, array $allowedTypes = []): string|false {
    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > MAX_FILE_SIZE) return false;
    $mime = mime_content_type($file['tmp_name']);
    $types = empty($allowedTypes) ? ALLOWED_IMAGE_TYPES : $allowedTypes;
    if (!in_array($mime, $types)) return false;
    $ext  = pathinfo($file['name'], PATHINFO_EXTENSION);
    $name = uniqid() . '_' . time() . '.' . strtolower($ext);
    $dir  = UPLOAD_PATH . $subdir . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (move_uploaded_file($file['tmp_name'], $dir . $name)) {
        return $name;
    }
    return false;
}

// ─── Pagination ──────────────────────────────────────────────
function paginate(int $total, int $perPage, int $currentPage, string $url): array {
    $totalPages = (int)ceil($total / $perPage);
    $offset     = ($currentPage - 1) * $perPage;
    return compact('totalPages', 'offset', 'currentPage', 'total', 'perPage', 'url');
}

function renderPagination(array $p): string {
    if ($p['totalPages'] <= 1) return '';
    $sep  = str_contains($p['url'], '?') ? '&' : '?';
    $html = '<nav class="pagination">';
    if ($p['currentPage'] > 1) {
        $html .= '<a class="page-btn" href="' . $p['url'] . $sep . 'page=' . ($p['currentPage'] - 1) . '">‹ Prev</a>';
    }
    for ($i = max(1, $p['currentPage'] - 2); $i <= min($p['totalPages'], $p['currentPage'] + 2); $i++) {
        $active = $i === $p['currentPage'] ? ' active' : '';
        $html  .= "<a class=\"page-btn{$active}\" href=\"{$p['url']}{$sep}page={$i}\">{$i}</a>";
    }
    if ($p['currentPage'] < $p['totalPages']) {
        $html .= '<a class="page-btn" href="' . $p['url'] . $sep . 'page=' . ($p['currentPage'] + 1) . '">Next ›</a>';
    }
    $html .= '</nav>';
    return $html;
}

// ─── Category helpers ─────────────────────────────────────────
function categoryLabel(string $cat, ?string $subcategory = null): string {
    if ($cat === 'performance_group' && $subcategory && array_key_exists($subcategory, PERFORMANCE_GROUP_SUBCATEGORIES)) {
        return PERFORMANCE_GROUP_SUBCATEGORIES[$subcategory]['label'];
    }
    return PROVIDER_CATEGORIES[$cat]['label'] ?? ucfirst($cat);
}
function categoryIcon(string $cat, ?string $subcategory = null): string {
    if ($cat === 'performance_group' && $subcategory && array_key_exists($subcategory, PERFORMANCE_GROUP_SUBCATEGORIES)) {
        return PERFORMANCE_GROUP_SUBCATEGORIES[$subcategory]['icon'];
    }
    return PROVIDER_CATEGORIES[$cat]['icon'] ?? '🎵';
}
function categoryColor(string $cat): string {
    return PROVIDER_CATEGORIES[$cat]['color'] ?? '#6B7280';
}

// ─── Setting helper ──────────────────────────────────────────
function setting(string $key, mixed $default = null): mixed {
    static $cache = [];
    if (!isset($cache[$key])) {
        $row = db()->fetch('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        $cache[$key] = $row ? $row['setting_value'] : $default;
    }
    return $cache[$key];
}

// ─── JSON response ───────────────────────────────────────────
function jsonResponse(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ─── Truncate ────────────────────────────────────────────────
function truncate(string $text, int $length = 120): string {
    if (mb_strlen($text) <= $length) return $text;
    return mb_substr($text, 0, $length) . '…';
}

// ─── Status badge ────────────────────────────────────────────
function statusBadge(string $status): string {
    $map = BOOKING_STATUSES;
    $label = $map[$status]['label'] ?? ucfirst($status);
    $color = $map[$status]['color'] ?? 'secondary';
    return "<span class=\"badge badge-{$color}\">{$label}</span>";
}

// ─── Email ───────────────────────────────────────────────────
function sendEmail(string $to, string $subject, string $message, bool $isHtml = true): bool {
    $headers = [
        'From' => SMTP_FROM_NAME . ' <' . SMTP_FROM_EMAIL . '>',
        'Reply-To' => SMTP_FROM_EMAIL,
        'MIME-Version' => '1.0',
        'Content-Type' => $isHtml ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8',
        'X-Mailer' => 'PHP/' . phpversion()
    ];
    
    $headerString = '';
    foreach ($headers as $key => $value) {
        $headerString .= $key . ': ' . $value . "\r\n";
    }
    
    $additionalParams = '-f' . escapeshellarg(SMTP_FROM_EMAIL);
    return mail($to, $subject, $message, $headerString, $additionalParams);
}

function sendWelcomeEmail(string $to, string $name, string $role): bool {
    $subject = 'Welcome to ' . APP_NAME . '!';
    $roleLabel = ucfirst($role);
    $safeName = htmlspecialchars($name);

    $body = "
                <p>Hi {$safeName},</p>
                <p>Welcome to " . APP_NAME . "! We're excited to have you as a {$roleLabel} on our platform.</p>
                <p>Your account has been successfully created. You can now log in and start using our platform.</p>
                <p><a href='" . APP_URL . "/auth/login.php' class='button'>Login to Your Account</a></p>
                <p>If you have any questions, feel free to contact our support team.</p>
                <p>Best regards,<br>The " . APP_NAME . " Team</p>
    ";
    $message = buildEmailHtml('🎭 Welcome to ' . APP_NAME . '!', $body);
    return sendEmail($to, $subject, $message, true);
}

function sendPasswordResetEmail(string $to, string $name, string $resetLink): bool {
    $subject = 'Reset Your Password - ' . APP_NAME;
    $safeName = htmlspecialchars($name);

    $body = "
                <p>Hi {$safeName},</p>
                <p>We received a request to reset your password for your " . APP_NAME . " account.</p>
                <p>Click the button below to reset your password:</p>
                <p><a href='{$resetLink}' class='button'>Reset My Password</a></p>
                <p>Or copy and paste this link into your browser:</p>
                <p style='word-break: break-all; color: #7C3AED;'>{$resetLink}</p>
                <div class='warning'>
                    <strong>⚠️ Important:</strong> This link will expire in 1 hour for your security.
                </div>
                <p>If you didn't request this password reset, please ignore this email. Your password will remain unchanged.</p>
                <p>Best regards,<br>The " . APP_NAME . " Team</p>
    ";
    $message = buildEmailHtml('🔐 Password Reset Request', $body);
    return sendEmail($to, $subject, $message, true);
}

// ─── Shared Utilities (refactored from duplicated patterns) ──

/**
 * Initialize an API endpoint: set JSON headers, verify auth,
 * and return the current user row + user id.
 */
function apiInit(?string $requiredRole = null): array {
    startSession();
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');

    if (!isLoggedIn()) {
        jsonError('Unauthorized', 401);
    }
    if ($requiredRole !== null && userRole() !== $requiredRole) {
        jsonError('Unauthorized', 401);
    }

    $user = currentUser();
    return ['user' => $user, 'userId' => (int)$user['id']];
}

/**
 * Set JSON response headers for public (unauthenticated) API endpoints.
 */
function apiHeaders(): void {
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
}

function jsonError(string $message, int $code = 400): never {
    jsonResponse(['success' => false, 'message' => $message], $code);
}

function jsonSuccess(array $data = []): never {
    jsonResponse(array_merge(['success' => true], $data));
}

function parseRequestBody(): array {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?: $_POST;
}

function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Verify the current user has access to a booking (as client or provider).
 */
function verifyBookingAccess(int $bookingId, int $userId): ?array {
    return db()->fetch(
        "SELECT b.*, pp.user_id AS provider_user_id
         FROM bookings b
         JOIN provider_profiles pp ON pp.id = b.provider_id
         WHERE b.id = ? AND (b.client_id = ? OR pp.user_id = ?)",
        [$bookingId, $userId, $userId]
    );
}

/**
 * Insert a message for a booking, notify the receiver, and return the message id.
 */
function sendBookingMessage(int $bookingId, int $senderId, int $receiverId, string $message, string $senderName): string {
    $msgId = db()->insert(
        'INSERT INTO messages (booking_id, sender_id, receiver_id, message) VALUES (?,?,?,?)',
        [$bookingId, $senderId, $receiverId, $message]
    );
    createNotification($receiverId, NOTIF_MESSAGE, 'New Message',
        "{$senderName} sent you a message.",
        APP_URL . '/client/booking-detail.php?id=' . $bookingId
    );
    return $msgId;
}

/**
 * Mark all messages in a booking as read for a given receiver.
 */
function markMessagesRead(int $bookingId, int $receiverId): void {
    db()->update(
        'UPDATE messages SET is_read = 1 WHERE booking_id = ? AND receiver_id = ?',
        [$bookingId, $receiverId]
    );
}

/**
 * Count bookings by each status for a given WHERE constraint.
 */
function bookingStatusCounts(string $ownerColumn, int $ownerId): array {
    $statuses = ['all', 'pending', 'confirmed', 'completed', 'cancelled', 'declined'];
    $counts = [];
    foreach ($statuses as $s) {
        $where  = $s === 'all' ? "{$ownerColumn} = ?" : "{$ownerColumn} = ? AND status = ?";
        $params = $s === 'all' ? [$ownerId] : [$ownerId, $s];
        $counts[$s] = db()->count('bookings', $where, $params);
    }
    return $counts;
}

/**
 * Render booking-status filter tabs HTML.
 */
function renderStatusTabs(string $currentStatus, array $counts, string $extraQuery = ''): string {
    $labels = [
        'all'       => 'All',
        'pending'   => 'Pending',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'declined'  => 'Declined',
    ];
    $html = '<div class="tabs" style="margin-bottom:24px;">';
    foreach ($labels as $s => $label) {
        $active   = $currentStatus === $s ? 'active' : '';
        $badgeVar = $currentStatus === $s ? 'primary' : 'dark';
        $count    = $counts[$s] ?? 0;
        $html .= "<a href=\"?status={$s}{$extraQuery}\" class=\"tab-btn {$active}\" style=\"text-decoration:none;\">";
        $html .= "{$label} <span class=\"badge badge-{$badgeVar}\" style=\"font-size:.7rem;\">{$count}</span>";
        $html .= '</a>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Build a WHERE clause + params for booking lists with optional status filter.
 */
function buildBookingWhere(string $ownerClause, array $baseParams, string $status): array {
    $where  = [$ownerClause];
    $params = $baseParams;
    if ($status !== 'all' && array_key_exists($status, BOOKING_STATUSES)) {
        $where[]  = 'b.status = ?';
        $params[] = $status;
    }
    return ['whereStr' => implode(' AND ', $where), 'params' => $params];
}

/**
 * Wrap an email body in the standard branded HTML template.
 */
function buildEmailHtml(string $headerText, string $bodyHtml): string {
    $year = date('Y');
    return "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #7C3AED; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; background: #f9f9f9; }
            .button { display: inline-block; padding: 12px 24px; background: #7C3AED; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
            .warning { background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px; margin: 16px 0; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>{$headerText}</h1>
            </div>
            <div class='content'>
                {$bodyHtml}
            </div>
            <div class='footer'>
                <p>&copy; {$year} " . APP_NAME . ". All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
}
