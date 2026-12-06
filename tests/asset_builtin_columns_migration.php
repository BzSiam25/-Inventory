<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
$db = inventory_qa_connection();
require __DIR__ . '/../database/migrations/asset_builtin_columns.php';
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

function check_asset_builtin_migration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$schema = inventory_asset_builtin_schema($db);
$hasInsertTrigger = (bool)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'inventory_asset_builtin_insert'")->fetchColumn();
if (!isset($schema['processor'])) {
    $db->exec('ALTER TABLE assets ADD COLUMN processor VARCHAR(255) NULL');
}

$tag = 'QA-ASSET-COLUMNS-' . bin2hex(random_bytes(5));
$customLabel = 'QA Asset Detail ' . substr($tag, -10);
$customKey = custom_column_key($customLabel);
$categoryId = (int)$db->query("SELECT id FROM categories WHERE slug = 'laptop'")->fetchColumn();
check_asset_builtin_migration($categoryId > 0, 'Laptop category missing.');
$legacy = array_fill_keys(INVENTORY_ASSET_BUILTIN_COLUMNS, 'QA historical value');
$legacy = array_replace($legacy, [
    'processor' => 'QA Processor', 'ram' => '8 GB', 'display_size' => 14,
    'h_w_replace_history' => '', 'ssd' => null, 'hdd' => 'null', 'existing_user_id' => '00109',
    'orig_ndex' => '0', 'legacy_extra' => ['untouched' => true],
]);
$json = json_encode($legacy, JSON_THROW_ON_ERROR);
$insert = $db->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, custom_fields, updated_at)
    VALUES (?, 'HO', ?, ?, '2024-09-03 12:00:00')");
$insert->execute([$categoryId, $tag, $json]);
$id = (int)$db->lastInsertId();

try {
    $migration = inventory_migrate_asset_builtin_columns($db);
    if (!$hasInsertTrigger) {
        check_asset_builtin_migration($migration['assets_backfilled'] > 0, 'Existing asset was not backfilled.');
    }
    $schema = inventory_asset_builtin_schema($db);
    check_asset_builtin_migration(strtolower($schema['processor']['Type']) === 'varchar(255)', 'Existing column definition changed.');
    $get = $db->prepare('SELECT * FROM assets WHERE id = ?');
    $get->execute([$id]);
    $row = $get->fetch(PDO::FETCH_ASSOC);
    foreach (INVENTORY_ASSET_BUILTIN_COLUMNS as $column) {
        $expected = $legacy[$column] === null ? null : (string)$legacy[$column];
        check_asset_builtin_migration(array_key_exists($column, $row) && $row[$column] === $expected, "Backfill mismatch for $column.");
    }
    check_asset_builtin_migration($row['custom_fields'] === $json && $row['updated_at'] === '2024-09-03 12:00:00', 'Original JSON or asset history changed.');
    check_asset_builtin_migration(inventory_migrate_asset_builtin_columns($db) === [
        'columns_added' => 0, 'assets_backfilled' => 0,
    ], 'The repeat migration changed data.');

    [$categories, $offices] = asset_entry_column_targets($pdo, 'laptop', 'HO');
    asset_entry_change_column_scope($pdo, $categories, $offices, 'add_column', [
        'cc_label' => $customLabel, 'cc_type' => 'text', 'cc_section' => 'additional', 'cc_required' => '0',
    ]);
    $update = $pdo->prepare("UPDATE laptop SET ram = ?, $customKey = ? WHERE id = ?");
    $update->execute(['16 GB', 'QA custom value', $id]);
    $get->execute([$id]);
    $row = $get->fetch(PDO::FETCH_ASSOC);
    $fields = json_decode($row['custom_fields'], true, 512, JSON_THROW_ON_ERROR);
    check_asset_builtin_migration($row['ram'] === '16 GB' && $fields['ram'] === '16 GB', 'Category Edit did not synchronize RAM.');
    check_asset_builtin_migration($fields[$customKey] === 'QA custom value' && !isset(inventory_asset_builtin_schema($db)[$customKey]),
        'New Add Column value escaped JSON.');

    $db->prepare("UPDATE assets SET existing_user_id = ?, ssd = ? WHERE id = ?")->execute(['00042', 'QA SSD', $id]);
    $read = $pdo->prepare('SELECT existing_user_id, ssd FROM laptop WHERE id = ?');
    $read->execute([$id]);
    check_asset_builtin_migration($read->fetch(PDO::FETCH_ASSOC) === ['existing_user_id' => '00042', 'ssd' => 'QA SSD'],
        'Physical column changes did not reach the existing category view.');
    $db->prepare("UPDATE assets SET custom_fields = JSON_REMOVE(custom_fields, '$.existing_user_id') WHERE id = ?")->execute([$id]);
    $get->execute([$id]);
    $row = $get->fetch(PDO::FETCH_ASSOC);
    check_asset_builtin_migration($row['existing_user_id'] === null, 'Removing a custody value in JSON left a stale physical value.');
} finally {
    $db->prepare('DELETE FROM assets WHERE id = ?')->execute([$id]);
    $db->prepare('DELETE FROM custom_columns WHERE column_name = ?')->execute([$customKey]);
}

echo 'PASS: existing asset columns, legacy JSON backfill, repeat migration, Add Column JSON storage, and synchronized asset edits.' . PHP_EOL;
