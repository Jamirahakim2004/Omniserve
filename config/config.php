<?php
// Application
define('APP_NAME', 'Omniserve');
define('APP_TAGLINE', 'Connect With The Best Entertainment Talent');
define('APP_URL', 'http://localhost/jamila');
define('APP_VERSION', '1.0.0');

// Database — read from environment; fall back to safe defaults for local dev
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'jamila_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// File Uploads
define('UPLOAD_PATH', dirname(__DIR__) . '/uploads/');
define('UPLOAD_URL', APP_URL . '/uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
define('ALLOWED_MEDIA_TYPES', ['image/jpeg', 'image/png', 'video/mp4', 'audio/mpeg', 'audio/wav']);

// Session
define('SESSION_NAME', 'jamila_sess');
define('SESSION_LIFETIME', 7 * 24 * 60 * 60); // 7 days

// Platform financials
define('COMMISSION_RATE', 0.10); // 10%
define('MIN_DEPOSIT_PERCENT', 0.30); // 30% min deposit

// Timezone
define('TIMEZONE', 'Africa/Dar_es_Salaam');
date_default_timezone_set(TIMEZONE);

// Currency
define('CURRENCY_CODE', 'TZS');
define('APP_CURRENCY_SYMBOL', 'TZS');

// Pagination
define('ITEMS_PER_PAGE', 12);

// Rating categories
define('RATING_CATEGORIES', [
    'professionalism' => 'Professionalism',
    'quality'         => 'Quality',
    'punctuality'     => 'Punctuality',
    'value'           => 'Value for Money',
]);

// Entertainment categories
define('PROVIDER_CATEGORIES', [
    'mc'                => ['label' => 'Master of Ceremony', 'short' => 'MC',    'icon' => '🎤', 'color' => '#7C3AED'],
    'dj'                => ['label' => 'DJ',                  'short' => 'DJ',    'icon' => '🎧', 'color' => '#2563EB'],
    'performance_group' => ['label' => 'Performance Group',   'short' => 'Group', 'icon' => '🎭', 'color' => '#D97706'],
]);

define('PERFORMANCE_GROUP_SUBCATEGORIES', [
    'dancers'   => ['label' => 'Dancers',   'icon' => '💃'],
    'artists'   => ['label' => 'Artists',   'icon' => '🎨'],
    'comedians' => ['label' => 'Comedians', 'icon' => '😂'],
]);

// Booking statuses
define('BOOKING_STATUSES', [
    'pending'   => ['label' => 'Pending',   'color' => 'warning'],
    'confirmed' => ['label' => 'Confirmed', 'color' => 'success'],
    'declined'  => ['label' => 'Declined',  'color' => 'danger'],
    'cancelled' => ['label' => 'Cancelled', 'color' => 'secondary'],
    'completed' => ['label' => 'Completed', 'color' => 'info'],
]);

// Notification types
define('NOTIF_BOOKING_REQUEST',  'booking_request');
define('NOTIF_BOOKING_CONFIRM',  'booking_confirmed');
define('NOTIF_BOOKING_DECLINE',  'booking_declined');
define('NOTIF_BOOKING_CANCEL',   'booking_cancelled');
define('NOTIF_BOOKING_COMPLETE', 'booking_completed');
define('NOTIF_PAYMENT',          'payment');
define('NOTIF_MESSAGE',          'message');
define('NOTIF_REVIEW',           'review');
define('NOTIF_APPROVAL',         'approval');

// Email Settings — read from environment; fall back to safe defaults
define('SMTP_HOST', getenv('SMTP_HOST') ?: 'localhost');
define('SMTP_PORT', (int)(getenv('SMTP_PORT') ?: 25));
define('SMTP_USER', getenv('SMTP_USER') ?: '');
define('SMTP_PASS', getenv('SMTP_PASS') ?: '');
define('SMTP_FROM_EMAIL', getenv('SMTP_FROM_EMAIL') ?: 'noreply@jamila.co.tz');
define('SMTP_FROM_NAME', APP_NAME);

// Aliases for convenience
define('CURRENCY', CURRENCY_CODE);
define('MAX_UPLOAD_SIZE', MAX_FILE_SIZE);
