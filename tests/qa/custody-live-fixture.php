<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/database.php';
inventory_qa_connection();
chdir(dirname(__DIR__, 2));
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$_SESSION = ['logged_in' => true, 'is_super_admin' => true, 'role' => 'super_admin', 'factory_name' => 'HO', 'emp_id' => '90900001'];
require 'config.php';
require 'internal_transfer_helper.php';

$tag = $argv[2] ?? '';
if (!preg_match('/^QA-LIVE-CUSTODY-[0-9a-f]{12}$/D', $tag)) {
    throw new InvalidArgumentException('Expected a synthetic custody tag.');
}
$mode = $argv[1] ?? '';
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka'));
$previous = $today->modify('-1 day');
$assetByTag = $pdo->prepare("SELECT * FROM assets WHERE company_code='HO' AND purbani_serial_number=? AND brand_model='QA Live Custody Laptop'");
$assetByTag->execute([$tag]);
$asset = $assetByTag->fetch(PDO::FETCH_ASSOC);

if ($mode === 'seed') {
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO admin (emp_id, name, password,role) VALUES (?,?,?,\'super_admin\')')
            ->execute(['90900001', 'QA Custody Admin ' . $tag, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $employee = $pdo->prepare("INSERT INTO employee_info (emp_id, name, company, section) VALUES (?, ?, 'HO', ?)");
        $employee->execute([90900001, 'QA Original Holder', $tag]);
        $employee->execute([90900002, 'QA Internal Recipient', $tag]);
        $fields = json_encode(['allocation_scope' => 'employee', 'existing_user_id' => '90900001', 'existing_user' => 'QA Original Holder', 'existing_company' => 'HO'], JSON_THROW_ON_ERROR);
        $pdo->prepare("INSERT INTO assets (category_id, company_code, location, purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, custom_fields)
            SELECT id, 'HO', 'HO', ?, ?, 'Laptop', 'QA Live Custody Laptop', 'Running', ? FROM categories WHERE slug='laptop'")->execute([$tag, $tag . '-HW', $fields]);
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    $assetByTag->execute([$tag]);
    $asset = $assetByTag->fetch(PDO::FETCH_ASSOC);
    $id = (int) $asset['id'];
    process_internal_asset_transfer($pdo, $id, 'HO', '90900002', internal_asset_version($asset), $previous->format('Y-m-d'), $tag);
    $result = ['assetId' => $id, 'previous' => $previous->format('Y-m-d'), 'today' => $today->format('Y-m-d')];
} elseif ($mode === 'move' && $asset) {
    process_internal_asset_transfer($pdo, (int) $asset['id'], 'HO', '90900001', internal_asset_version($asset), $today->format('Y-m-d'), $tag);
    $result = ['status' => 'saved'];
} elseif ($mode === 'cleanup') {
    $pdo->beginTransaction();
    try {
        if ($asset) {
            $pdo->prepare("DELETE FROM transfer_history WHERE purbani_serial_number=? AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.note'))=?")->execute([$tag, $tag]);
            $pdo->prepare('DELETE FROM assets WHERE id=? AND purbani_serial_number=?')->execute([(int) $asset['id'], $tag]);
        }
        $pdo->prepare('DELETE FROM admin WHERE emp_id=? AND name=?')->execute(['90900001', 'QA Custody Admin ' . $tag]);
        $pdo->prepare('DELETE FROM employee_info WHERE emp_id IN (90900001, 90900002) AND section=?')->execute([$tag]);
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    $history = $pdo->prepare('SELECT COUNT(*) FROM transfer_history WHERE purbani_serial_number=?');
    $history->execute([$tag]);
    $assetByTag->execute([$tag]);
    if ($assetByTag->fetch() || (int) $history->fetchColumn() !== 0) {
        throw new RuntimeException('Custody test left fixture records behind.');
    }
    $result = ['status' => 'removed'];
} else {
    throw new InvalidArgumentException('Unknown custody fixture operation.');
}
echo json_encode($result, JSON_THROW_ON_ERROR);
