<?php
require_once __DIR__ . '/includes/functions.php';

echo "Clearing all avatar values from users table...\n";
db()->update('UPDATE users SET avatar = NULL');
echo "✅ Done\n";
