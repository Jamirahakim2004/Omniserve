<?php
// Disable error display to prevent HTML in JSON response
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

ob_start(); // Capture ALL accidental output

// Use the exact session name from config
session_name('jamila_sess');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';

// MUST clear all output before JSON
ob_clean();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

// Log session for debugging
error_log('Upload avatar session keys: ' . json_encode(array_keys($_SESSION)));
error_log('Upload avatar session data: ' . json_encode($_SESSION));

// Find user ID from any possible session key
$userId = $_SESSION['user_id'] ?? $_SESSION['provider_id'] ?? $_SESSION['id'] ?? null;

if (!$userId) {
    error_log('Avatar upload: No user in session. Available keys: ' . implode(', ', array_keys($_SESSION)));
    echo json_encode(['success' => false, 'error' => 'Session expired. Please log out and log in again.']);
    exit;
}

$userId = (int)$userId;

// Check file upload
if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
    $errors = [1=>'File too large',2=>'File too large',3=>'Partial upload',4=>'No file selected',6=>'No temp folder',7=>'Write failed'];
    $code = $_FILES['avatar']['error'] ?? 4;
    echo json_encode(['success' => false, 'error' => $errors[$code] ?? 'Upload error ' . $code]);
    exit;
}

// Validate with finfo
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $_FILES['avatar']['tmp_name']);
finfo_close($finfo);

$allowedMimes = [
    'image/jpeg'=>'jpg','image/jpg'=>'jpg','image/png'=>'png',
    'image/webp'=>'webp','image/gif'=>'gif','image/bmp'=>'bmp',
    'image/tiff'=>'tiff','image/heic'=>'heic','image/heif'=>'heif',
];

if (!isset($allowedMimes[$mimeType])) {
    echo json_encode(['success'=>false,'error'=>'Unsupported type: '.$mimeType.'. Use JPG, PNG, WebP, GIF or BMP']);
    exit;
}

if ($_FILES['avatar']['size'] > 10 * 1024 * 1024) {
    echo json_encode(['success'=>false,'error'=>'File too large. Max 10MB']);
    exit;
}

// Create upload directory
$uploadDir = UPLOAD_PATH . 'avatars/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// Unique filename
$ext = $allowedMimes[$mimeType];
$filename = 'avatar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$fullPath = $uploadDir . $filename;
$relativePath = 'uploads/avatars/' . $filename;

// Delete old avatar
try {
    $oldUser = $db->fetch('SELECT avatar FROM users WHERE id = ?', [$userId]);
    $oldAvatar = ltrim($oldUser['avatar'] ?? '', '/');
    if ($oldAvatar !== '') {
        if (str_starts_with($oldAvatar, 'uploads/')) {
            $oldAvatar = substr($oldAvatar, strlen('uploads/'));
        }
        $old = UPLOAD_PATH . $oldAvatar;
        if (file_exists($old) && is_file($old)) unlink($old);
    }
} catch (Exception $e) {
    error_log('Old avatar delete: ' . $e->getMessage());
}

// Save file
if (!move_uploaded_file($_FILES['avatar']['tmp_name'], $fullPath)) {
    echo json_encode(['success'=>false,'error'=>'Failed to save. Check permissions on: '.$uploadDir]);
    exit;
}

chmod($fullPath, 0644);

// Update database
try {
    $db->update('UPDATE users SET avatar = ? WHERE id = ?', [$relativePath, $userId]);
    $_SESSION['user_avatar'] = $relativePath;
    $avatarUrl = '/jamila/' . $relativePath . '?v=' . time();
    echo json_encode(['success'=>true, 'avatar_url'=>$avatarUrl, 'message'=>'Photo updated!']);
} catch (Exception $e) {
    error_log('Avatar DB error: ' . $e->getMessage());
    echo json_encode(['success'=>false,'error'=>'File saved but DB failed: '.$e->getMessage()]);
}
