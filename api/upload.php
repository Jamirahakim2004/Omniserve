<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$user = currentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}
$userId = (int)$user['id'];
$type   = post('type', 'media'); // avatar | cover | media

// Map type to allowed MIME types and target folder
$typeMap = [
    'avatar' => ['folder' => 'avatars', 'allowed' => ALLOWED_IMAGE_TYPES],
    'cover'  => ['folder' => 'covers',  'allowed' => ALLOWED_IMAGE_TYPES],
    'media'  => ['folder' => 'media',   'allowed' => ALLOWED_MEDIA_TYPES],
];

if (!array_key_exists($type, $typeMap)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid upload type. Use: avatar, cover, media']);
    exit;
}

$config = $typeMap[$type];

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errMsg = match($_FILES['file']['error'] ?? -1) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File too large',
        UPLOAD_ERR_PARTIAL   => 'File only partially uploaded',
        UPLOAD_ERR_NO_FILE   => 'No file provided',
        default              => 'Upload failed',
    };
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $errMsg]);
    exit;
}

$filename = uploadFile($_FILES['file'], $config['folder'], $config['allowed']);

if (!$filename) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid file type or file too large (max ' . (MAX_UPLOAD_SIZE / 1048576) . 'MB)']);
    exit;
}

$url = UPLOAD_URL . $config['folder'] . '/' . $filename;

// If avatar or cover, auto-update DB
if ($type === 'avatar') {
    db()->update('UPDATE users SET avatar = ? WHERE id = ?', [$filename, $userId]);
    $_SESSION['user_avatar'] = $filename;
} elseif ($type === 'cover' && isProvider()) {
    $profile = getProviderProfile($userId);
    if ($profile) {
        db()->update('UPDATE provider_profiles SET cover_image = ? WHERE id = ?', [$filename, $profile['id']]);
    }
} elseif ($type === 'media' && isProvider()) {
    $profile   = getProviderProfile($userId);
    $uploadedPath = UPLOAD_PATH . $config['folder'] . '/' . $filename;
    $mimeCheck = file_exists($uploadedPath) ? (mime_content_type($uploadedPath) ?: '') : '';
    $mediaType = str_starts_with($mimeCheck, 'video') ? 'video'
               : (str_starts_with($mimeCheck, 'audio') ? 'audio' : 'photo');
    $title     = trim(post('title'));
    if ($profile) {
        $mediaId = db()->insert(
            'INSERT INTO provider_media (provider_id, media_type, file_path, title) VALUES (?,?,?,?)',
            [$profile['id'], $mediaType, $filename, $title ?: null]
        );
    } else {
        error_log('api/upload: media upload by user ' . $userId . ' but no provider profile found');
    }
}

echo json_encode([
    'success'    => true,
    'filename'   => $filename,
    'url'        => $url,
    'type'       => $type,
    'media_type' => $mediaType ?? null,
    'media_id'   => $mediaId ?? null,
]);
