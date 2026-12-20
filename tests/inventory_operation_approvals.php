<?php
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
require __DIR__ . '/../config.php';
require __DIR__ . '/../inventory_operation_approval_helper.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$rejects = static function (callable $operation, string $message) use ($check): void {
    $failed = false;
    try { $operation(); } catch (DomainException|RuntimeException $expected) { $failed = true; }
    $check($failed, $message);
};
$actor = static function (string $role, string $company, string $id): void {
    $_SESSION = ['logged_in'=>true, 'role'=>$role, 'factory_name'=>$company, 'emp_id'=>$id, 'auth_source'=>'company'];
    InventoryCompanyScope::$initialized = false;
    InventoryCompanyScope::$active = $role !== 'super_admin';
    InventoryCompanyScope::$aliases = employee_company_aliases($company);
};
$actor('super_admin', 'HO', '89989700');
$tag = 'QA-APPROVAL-' . bin2hex(random_bytes(5));
$current = '89989701';
$receiver = '89989702';
$foreign = '89989703';
$asset = 0;
$requests = [];
try {
    $employees = $pdo->prepare('INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,?)');
    $employees->execute([$current, 'Approval holder', 'HO']);
    $employees->execute([$receiver, 'Approval receiver', 'HO']);
    $employees->execute([$foreign, 'Approval destination receiver', 'KTL']);
    $pdo->prepare("INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,'Approval holder','unused','moderator','HO',?)")
        ->execute([$current, inventory_encode_permissions(['transfers'])]);
    $pdo->prepare("INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES ('89989704','Approval reviewer','unused','admin','HO',?)")
        ->execute([inventory_encode_permissions(['transfers'])]);
    $pdo->prepare("INSERT INTO assets(category_id,company_code,unique_code,purbani_serial_number,item_name,custom_fields,present_condition)
        SELECT id,'HO',?,?,'Laptop',?,'Running' FROM categories WHERE slug='laptop'")
        ->execute([$tag, $tag, json_encode(['existing_user'=>'Approval holder','existing_user_id'=>$current,'allocation_scope'=>'employee'])]);
    $asset = (int)$pdo->lastInsertId();
    $read = static fn() => asset_upgrade_query($pdo, 'SELECT * FROM assets WHERE id=?', [$asset])->fetch(PDO::FETCH_ASSOC);
    $status = static fn(int $id) => asset_upgrade_query($pdo, 'SELECT status FROM inventory_operation_approvals WHERE id=?', [$id])->fetchColumn();
    $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    $actor('moderator', 'HO', $current);
    $input = ['mode'=>'employee','employee_id'=>$receiver,'version'=>internal_asset_version($read()),'date'=>$date,'note'=>'QA handover'];
    $internal = operation_approval_request_transfer($pdo, 'internal', 'HO', $asset, $input);
    $requests[] = $internal;
    $check(internal_asset_holder(json_decode($read()['custom_fields'], true))['emp_id'] === $current, 'Pending internal transfer changed custody.');
    $rejects(fn() => operation_approval_request_transfer($pdo, 'internal', 'HO', $asset, $input), 'Duplicate request was queued.');
    $rejects(fn() => operation_approval_decide($pdo, $internal, 'approved', ''), 'Moderator approved their own request.');
    $actor('admin', 'KTL', $foreign);
    $rejects(fn() => operation_approval_decide($pdo, $internal, 'approved', ''), 'A different company approved the internal transfer.');
    $actor('admin', 'HO', '89989704');
    $check(operation_approval_pending_count($pdo) === 1, 'Company Admin pending count is wrong.');
    operation_approval_decide($pdo, $internal, 'approved', 'QA approval');
    $check($status($internal) === 'approved' && internal_asset_holder(json_decode($read()['custom_fields'], true))['emp_id'] === $receiver,
        'Company Admin approval did not apply the handover.');
    $rejects(fn() => operation_approval_decide($pdo, $internal, 'approved', ''), 'A reviewed request could be applied twice.');

    $officeInput = ['destination'=>'KTL','employee_id'=>$foreign,'version'=>internal_asset_version($read()),'date'=>$date,'note'=>'QA office transfer'];
    $office = operation_approval_request_transfer($pdo, 'office', 'HO', $asset, $officeInput);
    $requests[] = $office;
    $check($read()['company_code'] === 'HO' && operation_approval_pending_count($pdo) === 0, 'Pending office transfer changed location or appeared as reviewable by Company Admin.');
    $rejects(fn() => operation_approval_decide($pdo, $office, 'approved', ''), 'Company Admin approved an office transfer.');
    $actor('super_admin', 'HO', '89989700');
    operation_approval_decide($pdo, $office, 'rejected', 'QA rejection');
    $check($status($office) === 'rejected' && $read()['company_code'] === 'HO', 'Rejected office transfer modified the device.');
    $stale = operation_approval_request_transfer($pdo, 'office', 'HO', $asset, $officeInput);
    $requests[] = $stale;
    $pdo->prepare("UPDATE assets SET custom_fields=JSON_SET(custom_fields,'$.qa_version',1) WHERE id=?")->execute([$asset]);
    $rejects(fn() => operation_approval_decide($pdo, $stale, 'approved', ''), 'A stale office transfer was approved.');
    $check($status($stale) === 'pending' && $read()['company_code'] === 'HO', 'Failed application changed request or asset.');
    operation_approval_decide($pdo, $stale, 'rejected', 'Device updated');
    $officeInput['version'] = internal_asset_version($read());
    $final = operation_approval_request_transfer($pdo, 'office', 'HO', $asset, $officeInput);
    $requests[] = $final;
    operation_approval_decide($pdo, $final, 'approved', 'QA final approval');
    $check($status($final) === 'approved' && $read()['company_code'] === 'KTL', 'Super Admin approval did not move the asset.');
    echo "PASS: transfer approvals, company isolation, duplicate submission and review, rejection, stale request and verified final move.\n";
} finally {
    $actor('super_admin', 'HO', '89989700');
    foreach ($requests as $id) $pdo->prepare('DELETE FROM inventory_operation_approvals WHERE id=?')->execute([$id]);
    if ($asset) {
        $pdo->prepare('DELETE FROM notifications WHERE reference_no=? AND title=?')->execute([$read()['purbani_serial_number'], 'Asset Transferred']);
        $pdo->prepare("DELETE FROM transfer_history WHERE JSON_VALID(internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.asset_id'))=?")->execute([(string)$asset]);
        $pdo->prepare('DELETE FROM assets WHERE id=?')->execute([$asset]);
    }
    $pdo->prepare('DELETE FROM admin WHERE emp_id=? AND name=?')->execute([$current, 'Approval holder']);
    $pdo->exec("DELETE FROM admin WHERE emp_id='89989704' AND name='Approval reviewer'");
    $pdo->prepare("DELETE FROM employee_info WHERE emp_id IN (?,?,?) AND name LIKE 'Approval %'")->execute([$current, $receiver, $foreign]);
}
