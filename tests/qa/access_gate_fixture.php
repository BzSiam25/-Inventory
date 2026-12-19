<?php

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/module_access.php';
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$_SESSION = isset($_GET['guest']) ? [] : ['logged_in' => true, 'emp_id' => 'fixture', 'role' => 'moderator'];

function is_super_admin() { return false; }
function is_company_admin() { return false; }

class QaAccessStatement {
    public function execute($params) {}
    public function fetchColumn() { return '["assets"]'; }
}

class QaAccessDb {
    public function prepare($sql) { return new QaAccessStatement(); }
}

$_SERVER['SCRIPT_FILENAME'] = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_FILENAME'];
inventory_enforce_route(new QaAccessDb());
echo 'Allowed';
