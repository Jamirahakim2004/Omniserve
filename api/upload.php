<?php
require_once __DIR__ . '/../includes/functions.php';

['user' => $user, 'userId' => $userId] = apiInit();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}
$type   = post('type', 'media'); // avatar | cover | media

// Map type to allowed MIME types and target folder
$typeMap = [
    'avatar' => ['folder' => 'avatars', 'allowed' => ALLOWED_IMAGE_TYPES],
    'cover'  => ['folder' => 'covers',  'allowed' => ALLOWED_IMAGE_TYPES],
    'media'  => ['folder' => 'media',   'allowed' => ALLOWED_MEDIA_TYPES],
];

if (!array_key_exists($type, $typeMap)) {
    jsonError('Invalid upload type. Use: avatar, cover, media');
}

$config = $typeMap[$type];

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errMsg = match($_FILES['file']['error'] ?? -1) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File too large',
        UPLOAD_ERR_PARTIAL   => 'File only partially uploaded',
        UPLOAD_ERR_NO_FILE   => 'No file provided',
        default              => 'Upload failed',
    };
    jsonError($errMsg);
}

$filename = uploadFile($_FILES['file'], $config['folder'], $config['allowed']);

if (!$filename) {
    jsonError('Invalid file type or file too large (max ' . (MAX_UPLOAD_SIZE / 1048576) . 'MB)', 422);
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
    $mimeCheck = mime_content_type($_FILES['file']['tmp_name']);
    $mediaType = str_starts_with($mimeCheck, 'video') ? 'video'
               : (str_starts_with($mimeCheck, 'audio') ? 'audio' : 'photo');
    $title     = trim(post('title'));
    if ($profile) {
        $mediaId = db()->insert(
            'INSERT INTO provider_media (provider_id, media_type, file_path, title) VALUES (?,?,?,?)',
            [$profile['id'], $mediaType, $filename, $title ?: null]
        );
    }
}

jsonSuccess([
    'filename'   => $filename,
    'url'        => $url,
    'type'       => $type,
    'media_type' => $mediaType ?? null,
    'media_id'   => $mediaId ?? null,
]);
