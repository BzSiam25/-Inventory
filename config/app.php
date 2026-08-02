<?php
// Suppress PHP 8.4+ deprecation warnings from vendor libraries
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Centralized configuration for LAN deployment

define('APP_NAME', 'Inventory Management System');
define('PROJECT_NAME', 'inventory');
define('SERVER_IP', '192.168.123.43');

// Automatically detect the protocol (HTTP or HTTPS)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';

// Automatically detect request host to support localhost, local domain, or SERVER_IP dynamically
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : SERVER_IP;

// Define BASE_URL and APP_URL
define('BASE_URL', $protocol . $host . '/' . PROJECT_NAME);
define('APP_URL', BASE_URL);
