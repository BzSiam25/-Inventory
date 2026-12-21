<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';
inventory_qa_connection();
chdir(dirname(__DIR__, 2));

$fixtures = [
    'dashboard' => ['dashboard.php', ['view' => 'companies']],
    'upload' => ['upload.php', []],
    'logged-home' => ['index.php', []],
    'guest-home' => ['index.php', []],
    'profile' => ['profile.php', []],
    'company-access' => ['company_admins_logs.php', []],
    'column-modal' => ['category_template.php', ['company' => 'HO', 'category' => 'bar-code-scanner', 'action' => 'entry']],
    'old-stock' => ['old_stock_in.php', ['company' => 'HO']],
    'all-table' => ['all_table_data.php', ['company' => 'KTL']],
    'all-table-laptop' => ['all_data.php', ['company' => 'KTL', 'item' => 'laptop', 'ajax' => '1']],
    'server-add' => ['server.php', ['company' => 'HO', 'category' => 'server', 'action' => 'entry']],
    'printer-add' => ['printer.php', ['company' => 'HO', 'category' => 'printer', 'action' => 'entry']],
    'service-form' => ['service_requisition.php', []],
    'returns' => ['employee_returns.php', ['company' => 'HO']],
    'scrap-super' => ['all_data.php', ['item' => 'scrap', 'company' => 'HO', 'ajax' => '1']],
    'scrap-restricted' => ['all_data.php', ['item' => 'scrap', 'company' => 'KTL', 'ajax' => '1']],
    'scrap-guard' => ['all_data.php', ['item' => 'scrap', 'company' => 'HO', 'ajax' => '1', 'delete_all' => 'true']],
];

$fixture = $argv[1] ?? '';
if (!isset($fixtures[$fixture])) {
    throw new InvalidArgumentException('Unknown QA page fixture.');
}
[$page, $_GET] = $fixtures[$fixture];
$_REQUEST = $_GET;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'inventory-qa.test';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = '/' . $page;
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/' . $page;

session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$super = $fixture !== 'scrap-restricted';
$_SESSION = $fixture === 'guest-home' ? [] : [
    'logged_in' => true,
    'emp_id' => '90901901',
    'name' => 'QA Page Admin',
    'role' => $super ? 'super_admin' : 'admin',
    'is_admin' => true,
    'is_super_admin' => $super,
    'factory_name' => 'HO',
];
if ($fixture === 'all-table') {
    $_SESSION['recent_categories'] = ['laptop' => time()];
}

require 'config.php';
if ($fixture === 'server-add') {
    require_once 'custom_columns_helper.php';
    ensure_custom_columns_table($pdo);
    putenv('INVENTORY_SYSTEM_LOGIN_DEFAULT=qa-login-default');
    putenv('INVENTORY_SYSTEM_VNC_DEFAULT=qa-vnc-default');
}
$cleanup = [];
register_shutdown_function(static function () use ($pdo, &$cleanup) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach (array_reverse($cleanup) as [$sql, $params]) {
        $pdo->prepare($sql)->execute($params);
    }
});
$pdo->beginTransaction();
if ($fixture === 'server-add') {
    $pdo->exec("INSERT INTO custom_columns (category_slug, company_code, column_name, label, entry_section, is_required)
        VALUES ('server', 'HO', 'qa_optional_entry', 'QA Optional Field', 'system_info', 0)");
    $cleanup[] = ["DELETE FROM custom_columns WHERE category_slug='server' AND company_code='HO' AND column_name='qa_optional_entry'", []];
}
if ($fixture === 'profile' || $fixture === 'company-access') {
    $pdo->prepare('INSERT INTO admin (emp_id,name,password,role) VALUES (?,?,?,\'super_admin\')')
        ->execute(['90901901', 'QA Page Admin', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $cleanup[] = ['DELETE FROM admin WHERE emp_id=? AND name=?', ['90901901', 'QA Page Admin']];
    $pdo->exec("INSERT INTO employee_info (emp_id, name, email, company, designation, department, section, date_of_joining)
        VALUES (90901901, 'QA Page Admin', 'qa-admin@example.test', 'HO', 'IT Officer', 'IT', 'Support', '2020-01-01')");
    $cleanup[] = ['DELETE FROM employee_info WHERE emp_id=? AND email=?', [90901901, 'qa-admin@example.test']];
}
if ($fixture === 'company-access') {
    $pdo->exec("INSERT INTO employee_info (emp_id, name, company) VALUES (90901902, 'QA Company Moderator', 'HO')");
    $cleanup[] = ['DELETE FROM employee_info WHERE emp_id=? AND name=?', [90901902, 'QA Company Moderator']];
    $pdo->exec("INSERT INTO admin (emp_id, name, password, role, factory_name, module_permissions)
        VALUES (90901902, 'QA Company Moderator', 'unused-qa-account', 'moderator', 'HO', '[\"assets\"]')");
    $cleanup[] = ['DELETE FROM admin WHERE emp_id=? AND name=?', ['90901902', 'QA Company Moderator']];
    $employee = $pdo->prepare('INSERT INTO employee_info (emp_id, name, company) VALUES (?, ?, ?)');
    $account = $pdo->prepare("INSERT INTO admin (emp_id, name, password, role, factory_name, module_permissions)
        VALUES (?, ?, 'unused-qa-account', ?, ?, '[\"assets\"]')");
    foreach ([
        ['90901903', 'QA Company Admin', 'admin', 'HO'],
        ['90901904', 'QA Branch Moderator', 'moderator', 'KTL'],
    ] as [$id, $name, $role, $company]) {
        $employee->execute([$id, $name, $company]);
        $cleanup[] = ['DELETE FROM employee_info WHERE emp_id=? AND name=?', [$id, $name]];
        $account->execute([$id, $name, $role, $company]);
        $cleanup[] = ['DELETE FROM admin WHERE emp_id=? AND name=?', [$id, $name]];
    }
}
if ($fixture === 'all-table' || $fixture === 'all-table-laptop') {
    $pdo->exec("INSERT INTO assets (category_id, company_code, purbani_serial_number, prd_serial_number, item_name, brand_model)
        SELECT id, 'KTL', 'KTL-LP-QA', 'QA-ALL-TABLE-HW', 'Laptop', 'QA Laptop' FROM categories WHERE slug='laptop'");
    $cleanup[] = ['DELETE FROM assets WHERE id=? AND prd_serial_number=?', [(int) $pdo->lastInsertId(), 'QA-ALL-TABLE-HW']];
}
if (in_array($fixture, ['scrap-super', 'scrap-restricted'], true)) {
    $pdo->exec("INSERT INTO scrap (company_code, purbani_serial_number, item_name, brand_model)
        VALUES ('HO', 'HO-QA-SCRAP', 'Laptop', 'QA Scrap Device')");
    $cleanup[] = ['DELETE FROM scrap WHERE purbani_serial_number=? AND brand_model=?', ['HO-QA-SCRAP', 'QA Scrap Device']];
}
require $page;
