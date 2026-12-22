<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

session_set_save_handler(
    static fn() => true,
    static fn() => true,
    static fn() => '',
    static fn() => true,
    static fn() => true,
    static fn() => 0
);
session_start();

require __DIR__ . '/../config.php';
require_once __DIR__ . '/../operation_audit_helper.php';
require_once __DIR__ . '/../internal_transfer_helper.php';
require_once __DIR__ . '/../return_stock_helper.php';
require_once __DIR__ . '/../product_journey_helper.php';
require_once __DIR__ . '/../employee_devices_helper.php';
require_once __DIR__ . '/../asset_view_fields_helper.php';

ensure_internal_transfer_schema($pdo);
inventory_operation_install_schema($pdo);

function oat_check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$token = 'OAT-' . bin2hex(random_bytes(5));
$actorEmpId = '9900' . random_int(1000, 9999);
$actorName = 'QA Operator ' . $token;
$_SESSION = [
    'logged_in' => true,
    'is_super_admin' => true,
    'role' => 'super_admin',
    'factory_name' => 'HO',
    'emp_id' => $actorEmpId,
    'name' => $actorName,
];

$pdo->beginTransaction();
try {
    $categoryId = (int)$pdo->query("SELECT id FROM categories WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
    oat_check($categoryId > 0, 'No active category available.');

    $empIds = [];
    foreach (['Alpha', 'Beta'] as $label) {
        do {
            $id = (string)random_int(81000000, 89999999);
            $chk = $pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id = ?');
            $chk->execute([$id]);
        } while ($chk->fetchColumn());
        $pdo->prepare('INSERT INTO employee_info (emp_id, name, designation, department, section, company) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, "$token $label", 'Executive', 'IT', 'Systems', 'HO']);
        $empIds[] = $id;
    }

    $fields = [
        'existing_user' => "$token Alpha",
        'existing_user_id' => $empIds[0],
        'existing_user_designation' => 'Executive',
        'existing_dept' => 'IT',
        'existing_section' => 'Systems',
        'existing_company' => 'HO',
    ];
    $tag = $token . '-TAG';
    $hw = $token . '-HW';
    $pdo->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, custom_fields)
                   VALUES (?, 'HO', ?, ?, ?, ?, 'Running', ?)")
        ->execute([$categoryId, $tag, $hw, 'Desktop PC', 'Dell OptiPlex', json_encode($fields, JSON_THROW_ON_ERROR)]);
    $assetId = (int)$pdo->lastInsertId();

    $readAsset = static function () use ($pdo, $assetId): array {
        $q = $pdo->prepare('SELECT * FROM assets WHERE id = ?');
        $q->execute([$assetId]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: [];
    };

    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    $version = internal_asset_version($readAsset());
    $historyId = process_internal_asset_transfer($pdo, $assetId, 'HO', $empIds[1], $version, $today, 'QA actor handover');

    $after = $readAsset();
    $custom = json_decode((string)$after['custom_fields'], true);
    oat_check(($custom['assigned_by']['emp_id'] ?? '') === $actorEmpId, 'assigned_by emp_id not stamped on asset.');
    oat_check(($custom['last_updated_by']['emp_id'] ?? '') === $actorEmpId, 'last_updated_by emp_id not stamped on asset.');

    $qHist = $pdo->prepare('SELECT internal_transfer_details FROM transfer_history WHERE id = ?');
    $qHist->execute([$historyId]);
    $details = json_decode((string)$qHist->fetchColumn(), true);
    oat_check(($details['performed_by']['emp_id'] ?? '') === $actorEmpId, 'performed_by not stored in transfer_history.');

    $qAudit = $pdo->prepare("SELECT actor_emp_id, actor_name FROM operation_audit_logs WHERE target_id = ? AND module = 'internal_transfer' ORDER BY id DESC LIMIT 1");
    $qAudit->execute([$assetId]);
    $auditRow = $qAudit->fetch(PDO::FETCH_ASSOC);
    oat_check(($auditRow['actor_emp_id'] ?? '') === $actorEmpId, 'operation_audit_logs missing internal_transfer actor.');

    $transfers = journey_custody_transfers($pdo, [$assetId]);
    $journeyEvents = journey_transfer_events($transfers[$assetId] ?? [], $assetId, ['HO'], $pdo);
    $foundTransferActor = false;
    foreach ($journeyEvents as $ev) {
        if (($ev['type'] ?? '') === 'transfer' && str_contains((string)($ev['details']['Performed By'] ?? ''), $actorEmpId)) {
            $foundTransferActor = true;
            break;
        }
    }
    oat_check($foundTransferActor, 'Product Journey timeline missing Performed By for internal transfer.');

    $report = employee_device_report($pdo, $empIds[1], 'HO');
    $foundAssignedBy = false;
    foreach ($report['devices'] ?? [] as $dev) {
        if ((int)($dev['id'] ?? 0) === $assetId) {
            foreach ($dev['full_details'] ?? [] as $row) {
                if (($row['key'] ?? '') === 'assigned_by' && str_contains((string)($row['value'] ?? ''), $actorEmpId)) {
                    $foundAssignedBy = true;
                    break 2;
                }
            }
        }
    }
    oat_check($foundAssignedBy, 'Employee Devices report missing Assigned By detail.');

    $viewFields = asset_view_form_fields(
        __DIR__ . '/../desktop_pc.php',
        [['item_name' => 'Desktop PC', 'assigned_by' => ['emp_id' => $actorEmpId, 'name' => $actorName]]]
    );
    $viewNames = array_column($viewFields, 'name');
    oat_check(in_array('assigned_by', $viewNames, true), 'asset_view_form_fields did not expose assigned_by.');

    process_return_stock_action($pdo, 'return', $assetId, 'HO', [
        'date' => $today,
        'version' => internal_asset_version($after),
        'state' => 'available',
        'condition' => 'Working',
        'location' => 'IT Store',
        'note' => 'QA return stock test',
    ]);
    $qRet = $pdo->prepare("SELECT actor_emp_id FROM operation_audit_logs WHERE target_id = ? AND module = 'old_stock' AND action = 'return' ORDER BY id DESC LIMIT 1");
    $qRet->execute([$assetId]);
    oat_check($qRet->fetchColumn() === $actorEmpId, 'operation_audit_logs missing return_stock actor.');

    $pdo->rollBack();
    echo "PASS: operation actor tracking verified.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    exit(1);
}
