<?php
// Suppress PHP 8.4+ deprecation warnings from vendor libraries
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Centralized configuration for Production & LAN deployment

if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', getenv('APP_TIMEZONE') ?: 'Asia/Dhaka');
}
date_default_timezone_set(APP_TIMEZONE);

// Secure session cookie parameters across all modules
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

if (!defined('APP_NAME')) {
    define('APP_NAME', getenv('APP_NAME') ?: 'Inventory Management System');
}
if (!defined('PROJECT_NAME')) {
    define('PROJECT_NAME', getenv('PROJECT_NAME') ?: 'inventory');
}
if (!defined('SERVER_IP')) {
    define('SERVER_IP', getenv('SERVER_IP') ?: '192.168.123.43');
}

// Automatically detect the protocol (HTTP or HTTPS)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';

// Automatically detect request host to support localhost, local domain, or SERVER_IP dynamically
$detected_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : SERVER_IP;

// Define BASE_URL and APP_URL
if (!defined('BASE_URL')) {
    define('BASE_URL', getenv('APP_URL') ?: ($protocol . $detected_host . '/' . PROJECT_NAME));
}
if (!defined('APP_URL')) {
    define('APP_URL', BASE_URL);
}
