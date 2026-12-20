<?php

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
putenv('ASSET_APPROVAL_PAYLOAD_KEY=' . bin2hex(random_bytes(32)));
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

function approval_check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function approval_refused(callable $operation, string $expected): void
{
    try {
        $operation();
    } catch (DomainException $error) {
        approval_check(str_contains($error->getMessage(), $expected), $error->getMessage());
        return;
    }
    throw new RuntimeException('An invalid approval operation was accepted.');
}

$token = 'QA-APP-' . strtoupper(bin2hex(random_bytes(4)));
$employeeId = (string)random_int(93300000, 93399999);
$reviewerId = (string)random_int(93400000, 93499999);
$pendingBefore = asset_approval_pending_count($pdo);
$requestIds = [];
$product = 0;
$submit = function (string $category, string $office, string $code, string $hardware, array $post) use ($pdo, &$requestIds, $token, $employeeId): int {
    $stmt = $pdo->prepare("INSERT INTO `$category` (company_code, unique_code, item_name, brand_model, prd_serial_number, present_condition, emp_id)
        VALUES (?,?,?,?,?,'Running',?)");
    $id = asset_approval_submit($pdo, $stmt, $office, [$office, $code, ucfirst($category), $token, $hardware, $employeeId], $post);
    $requestIds[] = $id;
    return $id;
};
$scalar = function (string $sql, array $params = []) use ($pdo) {
    $query = $pdo->prepare($sql);
    $query->execute($params);
    return $query->fetchColumn();
};

try {
    $pdo->prepare("INSERT INTO employee_info (emp_id,name,company,department,section,designation) VALUES (?,?,'HO','IT','Infrastructure','Officer')")
        ->execute([$employeeId, $token]);
    $_SESSION = ['logged_in' => true, 'emp_id' => $employeeId, 'name' => $token, 'role' => 'admin', 'factory_name' => 'HO'];
    $product = stock_catalog_product($pdo, $token, 'Printer', 'Serialized Asset');
    $pdo->prepare("INSERT INTO branch_stocks (product_id,company_name,current_stock) VALUES (?,'HO',2)")->execute([$product]);
    $stockTag = 'HO-' . $token . '-1';
    $hardware = $token . '-P';
    $pdo->prepare("INSERT INTO stock_in (product_id,company_code,purbani_serial_number,prd_serial_number,quantity,present_status)
        VALUES (?,'HO',?,?,1,'In Stock')")->execute([$product, $stockTag, $hardware]);
    $stockId = (int)$pdo->lastInsertId();
    $input = ['assignment_type'=>'department','assigned_department'=>'IT','assigned_section'=>'Infrastructure',
        'stock_in_id'=>$stockId,'stock_in_ref_serial'=>$stockTag, 'system_info_enabled'=>'1',
        'system_info'=>['pc_name'=>$token,'vnc_password'=>'sensitive-test-value-' . $token]];
    $pending = $submit('printer', 'HO', 'PNTR', $hardware, $input);
    approval_check(asset_approval_pending_count($pdo) === $pendingBefore + 1, 'Pending approval count did not increase.');
    approval_check((int)$scalar('SELECT COUNT(*) FROM assets WHERE brand_model=?', [$token]) === 0, 'A pending assignment created an asset.');
    approval_check((int)$scalar('SELECT quantity FROM stock_in WHERE id=?', [$stockId]) === 1, 'A pending assignment consumed stock.');
    $encrypted = $scalar('SELECT payload FROM asset_assignment_approvals WHERE id=?', [$pending]);
    approval_check(!str_contains($encrypted, 'sensitive-test-value') && asset_approval_open($encrypted)['context']['system_info']['pc_name'] === $token,
        'Sensitive draft data was not protected.');
    approval_refused(fn() => $submit('printer', 'HO', 'PNTR', $hardware, $input), 'already pending');
    approval_refused(fn() => asset_approval_decide($pdo, $pending, 'approved', ''), 'Super Admin');
    approval_check(!in_array('AA-' . $pending, array_column(get_recent_notifications($pdo, 100), 'reference_no'), true), 'The company admin could see the approval notification.');
    $declined = $submit('laptop', 'HO', 'LP', $token . '-L', ['existing_user_id'=>$employeeId, 'existing_user'=>$token]);

    $_SESSION = ['logged_in'=>true, 'emp_id'=>$reviewerId, 'role'=>'super_admin', 'is_super_admin'=>1];
    approval_check(in_array('AA-' . $pending, array_column(get_recent_notifications($pdo, 100), 'reference_no'), true), 'The Super Admin did not receive the notification.');
    asset_approval_decide($pdo, $declined, 'rejected', 'QA rejection');
    approval_check((int)$scalar('SELECT COUNT(*) FROM assets WHERE brand_model=?', [$token]) === 0, 'Rejecting a request changed the asset inventory.');
    $pdo->prepare('UPDATE stock_in SET quantity=0 WHERE id=?')->execute([$stockId]);
    approval_refused(fn() => asset_approval_decide($pdo, $pending, 'approved', ''), 'Stock In');
    approval_check($scalar('SELECT status FROM asset_assignment_approvals WHERE id=?', [$pending]) === 'pending', 'Failed approval closed its request.');
    $pdo->prepare('UPDATE stock_in SET quantity=1 WHERE id=?')->execute([$stockId]);
    asset_approval_decide($pdo, $pending, 'approved', '');
    approval_refused(fn() => asset_approval_decide($pdo, $pending, 'approved', ''), 'no longer pending');
    $id = (int)$scalar('SELECT asset_id FROM asset_assignment_approvals WHERE id=?', [$pending]);
    $fields = json_decode($scalar('SELECT custom_fields FROM assets WHERE id=?', [$id]), true, 512, JSON_THROW_ON_ERROR);
    approval_check($fields['allocation_scope']==='department' && $fields['allocation_department']==='IT' && $fields['allocation_section']==='Infrastructure', 'Wrong department custody after approval.');
    approval_check((int)$scalar('SELECT COUNT(*) FROM stock_out WHERE product_id=?', [$product]) === 1
        && (int)$scalar('SELECT quantity FROM stock_in WHERE id=?', [$stockId]) === 0, 'Approval did not consume one unit and create one issue.');
    approval_check($scalar('SELECT payload FROM asset_assignment_approvals WHERE id=?', [$pending]) === null, 'Decided request retained its draft.');

    $employeeRequest = $submit('laptop', 'HO', 'LP', $token . '-E', ['existing_user_id'=>$employeeId, 'existing_user'=>$token]);
    asset_approval_decide($pdo, $employeeRequest, 'approved', '');
    $employeeFields = json_decode($scalar('SELECT custom_fields FROM assets WHERE prd_serial_number=?', [$token . '-E']), true);
    approval_check(($employeeFields['allocation_scope'] ?? '') === 'employee' && (string)$employeeFields['existing_user_id'] === $employeeId,
        'Approved employee custody was not saved.');
    approval_check(asset_approval_pending_count($pdo) === $pendingBefore, 'Closed requests remained in the pending count.');
} finally {
    foreach ($requestIds as $id) {
        $pdo->prepare("DELETE FROM notifications WHERE module='Asset Approvals' AND related_id=?")->execute([$id]);
        $pdo->prepare('DELETE FROM asset_assignment_approvals WHERE id=?')->execute([$id]);
    }
    $pdo->prepare('DELETE FROM assets WHERE brand_model=?')->execute([$token]);
    if ($product) {
        foreach (['stock_out','stock_in','branch_stocks'] as $table) $pdo->prepare("DELETE FROM `$table` WHERE product_id=?")->execute([$product]);
        $pdo->prepare('DELETE FROM branch_stocks WHERE id=?')->execute([$product]);
    }
    $pdo->prepare('DELETE FROM employee_info WHERE emp_id=?')->execute([$employeeId]);
}

echo "PASS: approval gating, scoped notifications, department and employee custody, stock rollback and duplicate protection.\n";
