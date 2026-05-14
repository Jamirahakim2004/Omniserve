<?php
require_once __DIR__ . '/../includes/functions.php';
startSession();
logoutUser();
redirect(APP_URL . '/auth/login.php');
