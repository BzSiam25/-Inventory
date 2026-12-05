<?php

if (PHP_SAPI !== 'cli-server' || getenv('INVENTORY_QA_CUSTODY') !== '1') {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(?:css|js)/[a-zA-Z0-9_.-]+$#D', $path) && is_file(getcwd() . $path)) {
    return false;
}
if ($path !== '/product_journey.php') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/database.php';
inventory_qa_connection();
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$_SESSION = ['logged_in' => true, 'is_super_admin' => true, 'role' => 'super_admin', 'factory_name' => 'HO', 'emp_id' => '90900001', 'auth_source' => 'admin'];
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path;
$_SERVER['SCRIPT_FILENAME'] = getcwd() . $path;
define('INVENTORY_DUE_LIVE_READ', true);
require 'product_journey.php';
