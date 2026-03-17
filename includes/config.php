<?php
// Central configuration — Mwambo Accounts

// Absolute filesystem path to project root
define('BASE_PATH', realpath(__DIR__ . '/..'));

// Detect the folder name dynamically from the URL
$script = $_SERVER['SCRIPT_NAME'] ?? '/Mwambo_accounts/';
$parts = explode('/', trim($script, '/'));
$folder = $parts[0] ?? 'Mwambo_accounts';
define('BASE_URL', '/' . $folder . '/');

// Upload paths
define('UPLOAD_DIR', BASE_PATH . '/uploads/');
define('PROFILE_PIC_DIR', UPLOAD_DIR . 'profile_pictures/');
define('PROFILE_PIC_URL', BASE_URL . 'uploads/profile_pictures/');

// App info
define('APP_NAME', 'Mwambo Accounts');
define('APP_VERSION', '1.0.0');

// Create upload directories if they do not exist
if (!is_dir(UPLOAD_DIR))
    mkdir(UPLOAD_DIR, 0755, true);
if (!is_dir(PROFILE_PIC_DIR))
    mkdir(PROFILE_PIC_DIR, 0755, true);