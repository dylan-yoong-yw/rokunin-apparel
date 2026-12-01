<?php
// ---------- 1. Load the settings ----------
$configFile = __DIR__ . '/../config/config.php';
if (!file_exists($configFile)) {
    exit('Missing config/config.php. Copy config/config.example.php to config/config.php first.');
}
require_once $configFile;

// ---------- 2. Error display ----------
// Laptop (APP_DEBUG true): show errors so you can fix them.
// Live host (APP_DEBUG false): hide errors from visitors (security).
ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

// ---------- 3. Malaysian time for order dates and reports ----------
date_default_timezone_set('Asia/Kuala_Lumpur');

// ---------- 4. Start a secure session ----------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,   // JavaScript cannot read the session cookie
        'samesite' => 'Lax',  // extra protection against CSRF
        'secure'   => !empty($_SERVER['HTTPS']), // only send over HTTPS when the site uses HTTPS
    ]);
    session_start();
}

// ---------- 5. Load the shared code ----------
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';