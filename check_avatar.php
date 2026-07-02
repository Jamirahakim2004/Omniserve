<?php
require_once __DIR__ . '/includes/functions.php';

echo "=== Checking Avatar Status ===\n\n";

$userId = 3; // Client user ID
$user = db()->fetch('SELECT id, name, avatar FROM users WHERE id = ?', [$userId]);

echo "User ID: {$user['id']}\n";
echo "Name: {$user['name']}\n";
echo "Avatar: " . ($user['avatar'] ?: 'NULL') . "\n";

if (!empty($user['avatar'])) {
    $avatarPath = '/opt/lampp/htdocs/jamila/' . $user['avatar'];
    echo "File exists: " . (file_exists($avatarPath) ? 'YES' : 'NO') . "\n";
}

echo "\n✅ Ready for avatar upload test\n";
echo "Navigate to client/profile.php and click the purple circle to upload\n";
