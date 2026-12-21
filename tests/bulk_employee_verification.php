<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
chdir(dirname(__DIR__));

session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$_SESSION = [
    'logged_in' => true, 'emp_id' => '90901901', 'name' => 'QA Upload Admin', 'role' => 'super_admin',
    'is_admin' => true, 'is_super_admin' => true, 'factory_name' => 'HO',
];
require 'config.php';
require_once 'bulk_employee_verification.php';

function bulk_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function bulk_import(string $category, array $rows, array $assignments = [], string $mode = 'import'): array
{
    global $pdo;
    // Every uploaded row carries the same columns, like a real sheet.
    $columns = array_fill_keys(array_merge(...array_map('array_keys', $rows)), '');
    foreach ($rows as $index => &$row) {
        $row = array_merge($columns, $row, ['_origIndex' => $index]);
    }
    unset($row);
    $cli_data = ['category' => $category, 'company' => 'HO', 'rows' => $rows, 'assignments' => $assignments, 'mode' => $mode];
    ob_start();
    include 'import_batch.php';
    $result = json_decode(ob_get_clean(), true);
    bulk_check(($result['status'] ?? '') === 'success', 'Import did not run: ' . json_encode($result));
    return $result;
}

$token = strtoupper(bin2hex(random_bytes(4)));
$first = (string) random_int(93000000, 93499999);
$second = (string) random_int(93500000, 93999999);
$twinA = (string) random_int(94000000, 94499999);
$twinB = (string) random_int(94500000, 94999999);
$people = [
    [$first, "Md. Verify Karim $token", 'Manager', 'IT', 'Infrastructure', 'HO'],
    [$second, "Rahima Verify $token", 'Executive', 'Accounts', 'Payables', 'HO'],
    [$twinA, "Twin Verify $token", 'Officer', "Office Only $token", 'Internal', 'KTL'],
    [$twinB, "Twin Verify $token", 'Officer', 'Audit', 'Internal', 'STML'],
];
$directoryBefore = null;
$tags = [];
try {
    $add = $pdo->prepare('INSERT INTO employee_info (emp_id, name, designation, department, section, company) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($people as $person) {
        $add->execute($person);
    }
    $snapshot = static fn() => $pdo->query("SELECT emp_id, name, designation, department, section, company FROM employee_info
        WHERE emp_id IN ($first, $second, $twinA, $twinB) ORDER BY emp_id")->fetchAll(PDO::FETCH_ASSOC);
    $directoryBefore = $snapshot();

    $row = static function (int $n, array $fields) use ($token, &$tags): array {
        $tag = "HO-QAV-$token-$n";
        $tags[] = $tag;
        return ['purbani_serial_number' => $tag, 'prd_serial_number' => "QAV-$token-$n", 'brand_model' => 'Verify Fixture',
            'present_condition' => 'Running'] + $fields;
    };
    $rows = [
        // 0: every field matches (letter case and spacing differ only)
        $row(0, ['existing_user' => strtolower("md. verify  karim $token"), 'existing_user_id' => $first,
            'existing_user_designation' => 'manager', 'existing_dept' => 'IT', 'existing_section' => 'infrastructure']),
        // 1: name spelled wrong
        $row(1, ['existing_user' => "Md Verify Karim $token", 'existing_user_id' => $first]),
        // 2: department wrong
        $row(2, ['existing_user' => "Md. Verify Karim $token", 'existing_user_id' => $first, 'existing_dept' => 'Accounts']),
        // 3: unknown ID
        $row(3, ['existing_user' => "Md. Verify Karim $token", 'existing_user_id' => '99999999931']),
        // 4: name only, found once: ID and details come from Manage Employees
        $row(4, ['existing_user' => "Rahima Verify $token"]),
        // 5: name only, misspelled
        $row(5, ['existing_user' => "Rahima Verifi $token"]),
        // 6: name only, two employees with that name
        $row(6, ['existing_user' => "Twin Verify $token"]),
        // 7: a place instead of an employee
        $row(7, ['purchased_for_user' => 'Head office']),
        // 8: no employee data
        $row(8, ['existing_user' => 'N/A', 'existing_user_id' => '0']),
        // 9: purchased-for user designation wrong
        $row(9, ['purchased_for_user_id' => $second, 'purchased_for_user_designation' => 'Manager']),
        // 10: section given without a person
        $row(10, ['existing_section' => 'Infrastructure']),
    ];
    $result = bulk_import('laptop', $rows);

    $failed = [];
    foreach ($result['errors'] as $error) {
        $failed[$error['index']] = $error['reason'];
    }
    ksort($failed);
    bulk_check(array_keys($failed) === [1, 2, 3, 5, 6, 7, 9, 10], 'Wrong rows failed: ' . json_encode($failed));
    bulk_check($result['failed'] === 8 && $result['imported'] === 3, 'Wrong counts: ' . json_encode($result));
    bulk_check(str_contains($failed[1], 'Name') && str_contains($failed[1], "Md. Verify Karim $token"), 'Name mismatch not explained.');
    bulk_check(str_contains($failed[2], 'Department "Accounts"'), 'Department mismatch not explained.');
    bulk_check(str_contains($failed[3], 'not found'), 'Unknown ID not explained.');
    bulk_check(str_contains($failed[6], 'more than one'), 'Ambiguous name not explained.');
    bulk_check(str_contains($failed[7], 'Head office'), 'Place name not rejected.');
    bulk_check(str_contains($failed[9], 'Designation "Manager"'), 'Purchased-for designation not checked.');

    $saved = $pdo->prepare('SELECT * FROM laptop WHERE purbani_serial_number = ? AND delete_flag = 0');
    $saved->execute([$tags[0]]);
    $asset = $saved->fetch(PDO::FETCH_ASSOC);
    bulk_check($asset['existing_user'] === "Md. Verify Karim $token" && $asset['existing_user_designation'] === 'Manager'
        && $asset['existing_section'] === 'Infrastructure', 'Manage Employees spelling was not stored.');
    $saved->execute([$tags[4]]);
    $asset = $saved->fetch(PDO::FETCH_ASSOC);
    bulk_check((string) $asset['existing_user_id'] === $second && $asset['existing_dept'] === 'Accounts',
        'Name-only row was not linked to Manage Employees.');
    $saved->execute([$tags[1]]);
    bulk_check($saved->fetch() === false, 'A failed row was saved.');

    $employee = ['type' => 'employee'];
    $department = ['type' => 'department', 'department' => 'Accounts'];
    $explicit = [
        $row(11, ['existing_user' => 'Accounts', 'existing_dept' => 'accounts']),
        $row(12, ['existing_user' => "Rahima Verify $token", 'existing_user_id' => $second]),
        $row(13, ['existing_user' => "Twin Verify $token", 'existing_user_id' => $twinA]),
        $row(14, ['existing_user' => 'Unknown holder']),
        $row(15, ['existing_dept' => 'IT']),
        $row(16, ['existing_user' => "Rahima Verify $token", 'existing_user_id' => $first]),
        $row(17, ['company_code' => 'KTL', 'existing_dept' => 'Accounts']),
    ];
    $choices = [$department, $employee, $employee,
        ['type' => 'department', 'department' => "Office Only $token"], $department, $employee, $department];
    $options = bulk_import('laptop', [], [], 'assignment_options')['departments'];
    bulk_check(in_array('Accounts', $options, true) && !in_array("Office Only $token", $options, true), 'Department options leaked another office.');
    $beforePreview = $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
    $preview = bulk_import('laptop', $explicit, $choices, 'assignment_preview')['results'];
    bulk_check(array_keys(array_filter($preview, fn($result) => $result['errors'])) === [2, 3, 4, 5, 6], 'Preview accepted invalid assignments.');
    bulk_check($beforePreview === $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(), 'Preview wrote asset data.');
    $result = bulk_import('laptop', $explicit, $choices);
    bulk_check($result['imported'] === 2 && $result['failed'] === 5, 'Import did not repeat assignment verification: ' . json_encode($result));
    $assetFields = $pdo->prepare('SELECT custom_fields FROM assets WHERE purbani_serial_number = ?');
    $assetFields->execute([$tags[11]]);
    $fields = json_decode($assetFields->fetchColumn(), true);
    bulk_check($fields['allocation_scope'] === 'department' && $fields['allocation_department'] === 'Accounts'
        && empty($fields['existing_user_id']), 'The department asset has an incorrect holder.');
    $assetFields->execute([$tags[12]]);
    $fields = json_decode($assetFields->fetchColumn(), true);
    $saved->execute([$tags[12]]);
    $asset = $saved->fetch(PDO::FETCH_ASSOC);
    bulk_check($fields['allocation_scope'] === 'employee' && (string) $asset['existing_user_id'] === $second,
        'The employee asset has an incorrect holder.');

    $fromLedger = ['type' => 'ledger_department'];
    $serverRows = [
        $row(18, ['Department' => ' it ', 'Section' => 'infrastructure']),
        $row(19, ['Department' => 'Accounts', 'Section' => 'Payables']),
        $row(20, ['Department' => 'Accounts', 'Section' => '']),
        $row(21, ['existing_user_designation'=>'Wrong', 'existing_user_id'=>'wrong', 'existing_user'=>'Unknown', 'purchased_for_user'=>'Unknown', 'Department' => 'IT', 'Section' => 'Payables']),
        $row(22, ['Department' => "Office Only $token", 'Section' => 'Internal']),
        $row(23, ['Department' => '', 'Section' => 'Infrastructure']),
        $row(24, ['Department' => 'Accountz', 'Section' => 'Payablez']),
    ];
    $serverChoices = array_fill(0, count($serverRows), $fromLedger);
    $serverChoices[6] = ['type' => 'department', 'department' => 'Accounts', 'section' => 'Payables', 'override' => true];
    $preview = bulk_import('server', $serverRows, $serverChoices, 'assignment_preview')['results'];
    bulk_check(array_keys(array_filter($preview, fn($result) => $result['errors'])) === [4, 5], 'Ledger department-only preview failed the wrong rows.');
    bulk_check($preview[0]['department'] === 'IT' && $preview[0]['section'] === 'infrastructure'
        && $preview[2]['section'] === '', 'Preview did not resolve each server’s department and section.');
    $result = bulk_import('server', $serverRows, $serverChoices);
    bulk_check($result['imported'] === 5 && $result['failed'] === 2, 'Ledger department verification differed at import: ' . json_encode($result));
    foreach ([18 => ['IT', 'infrastructure'], 21 => ['IT', 'Payables'], 19 => ['Accounts', 'Payables'], 20 => ['Accounts', ''], 24 => ['Accounts', 'Payables']] as $index => [$dept, $section]) {
        $assetFields->execute([$tags[$index]]);
        $fields = json_decode($assetFields->fetchColumn(), true);
        bulk_check($fields['allocation_scope'] === 'department' && $fields['allocation_department'] === $dept
            && $fields['allocation_section'] === $section && $fields['existing_section'] === $section, 'The wrong department or section was saved.');
    }
    foreach ([22, 23] as $index) {
        $assetFields->execute([$tags[$index]]);
        bulk_check($assetFields->fetchColumn() === false, 'A failed department row was saved.');
    }
    $automatic = [
        $row(32, ['existing_user_id' => $first]),
        $row(33, ['Department' => 'IT', 'Section' => 'Infrastructure']),
        $row(34, ['Department' => 'IT', 'Section' => 'Payables']),
        $row(35, []),
        ['present_condition'=>'Stock in Hand'] + $row(36, []),
        ['present_condition'=>'Out of Order'] + $row(37, []),
    ];
    $auto = array_fill(0, count($automatic), ['type'=>'auto']);
    $results = bulk_import('server', $automatic, $auto, 'assignment_preview')['results'];
    bulk_check(array_column($results, 'assignmentType') === ['employee','ledger_department','ledger_department','','old_stock_in','scrap'], 'Wrong inferred assignments.');
    bulk_check(array_keys(array_filter($results, fn($r) => $r['errors'])) === [3], 'Only the missing holder should fail.');
    $rerouted = bulk_import('server', [$automatic[0], $automatic[1]], [['type'=>'scrap'],['type'=>'old_stock_in']], 'assignment_preview')['results'];
    bulk_check(array_column($rerouted, 'destination') === ['scrap','old_stock_in'], 'Explicit type override ignored.');
    $person = ['existing_user_id'=>$first, 'existing_user'=>"Md. Verify Karim $token", 'existing_dept'=>'IT',
        'existing_section'=>'Infrastructure', 'existing_user_designation'=>'Manager'];
    $checks = [];
    foreach ([[], ['existing_user_id'=>$second], ['existing_user'=>'Wrong'], ['existing_dept'=>'Accounts'], ['existing_section'=>'Wrong'], ['existing_user_designation'=>'Old title']] as $i=>$override) {
        $checks[] = $row(38+$i, $override + $person);
    }
    $types = array_fill(0, count($checks), $employee);
    $verified = bulk_import('server', $checks, $types, 'assignment_preview')['results'];
    bulk_check(array_keys(array_filter($verified, fn($r) => $r['errors'])) === [1,2,3,4,5], 'Employee assignment checks failed.');
    $verified = bulk_import('server', $checks, $types);
    bulk_check($verified['imported'] === 1 && $verified['failed'] === 5, 'Employee import differed from preview.');
    $validationRows = [
        $row(25, ['purchase_date'=>'2026-02-29']),
        $row(26, ['serial_no'=>'1a']),
        $row(27, []),
        $row(28, []),
        $row(29, []),
        $row(30, []),
        $row(31, ['purchase_date'=>'29/02/2024']),
    ];
    $validationRows[2]['prd_serial_number'] = $validationRows[3]['prd_serial_number'];
    $validationRows[4]['prd_serial_number'] = $rows[0]['prd_serial_number'];
    $validationRows[5]['prd_serial_number'] = $validationRows[5]['purbani_serial_number'] = '';
    $preview = bulk_import('laptop', $validationRows, [], 'assignment_preview')['results'];
    bulk_check(array_keys(array_filter($preview, fn($r) => $r['errors'])) === [0,1,2,3,4,5], 'Invalid date, serial format, duplicate or missing identity passed preview.');
    $result = bulk_import('laptop', $validationRows);
    bulk_check($result['failed'] === 6 && $result['imported'] === 1, 'Import must enforce the same asset validation as preview.');
    $saved->execute([$validationRows[6]['purbani_serial_number']]);
    $new = $saved->fetch(PDO::FETCH_ASSOC);
    bulk_check($new['purchase_date'] === '2024-02-29', 'Valid leap date was not saved.');
    $update = $validationRows[6] + ['serial_no'=>$new['serial_no']];
    $preview = bulk_import('laptop', [$update], [], 'assignment_preview')['results'][0];
    bulk_check(!$preview['errors'] && $preview['warnings'], 'Existing unit update must show a warning.');
    $update['prd_serial_number'] = 'OTHER-' . $token;
    bulk_check(bulk_import('laptop', [$update])['failed'] === 1, 'A conflicting serial overwrote an existing unit.');
    bulk_check($snapshot() === $directoryBefore, 'The upload changed Manage Employees.');
} finally {
    if ($tags) {
        $marks = implode(',', array_fill(0, count($tags), '?'));
        $pdo->prepare("DELETE FROM assets WHERE purbani_serial_number IN ($marks)")->execute($tags);
    }
    $pdo->prepare('DELETE FROM employee_info WHERE emp_id IN (?, ?, ?, ?)')->execute([$first, $second, $twinA, $twinB]);
}

echo "PASS: bulk upload verifies employee and office department assignments in preview and import.\n";
