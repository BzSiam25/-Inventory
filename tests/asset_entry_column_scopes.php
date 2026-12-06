<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

function entry_scope_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

ensure_custom_columns_table($pdo);
ensure_asset_entry_column_visibility($pdo);
$token = bin2hex(random_bytes(5));
$fixture = 'scope_qa_' . $token;
$assetTag = 'SCOPE-QA-' . $token;
$keys = [];
$saved = ['qa_scope_' . $token . '_1' => 'Historical value'];
try {
    $pdo->prepare("INSERT INTO categories (name, slug, short_name, status, icon_class)
        VALUES (?, ?, 'SCOPEQA', 'active', 'fas fa-tags')")->execute([$fixture, $fixture]);
    $categoryId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, custom_fields)
        VALUES (?, 'HO', ?, ?)")->execute([$categoryId, $assetTag, json_encode($saved)]);

    $targets = [
        [$fixture, 'HO', $fixture, 'HO'],
        [$fixture, '*', $fixture, 'KTL'],
        ['*', 'HO', 'server', 'HO'],
        ['*', '*', 'server', 'KTL'],
    ];
    foreach ($targets as $index => [$categoryScope, $officeScope, $probeCategory, $probeOffice]) {
        [$categories, $offices] = asset_entry_column_targets($pdo, $categoryScope, $officeScope);
        $number = $index + 1;
        $label = "QA Scope {$token} {$number}";
        $keys[] = $key = custom_column_key($label);
        $expected = count($categories) * count($offices);
        $input = ['cc_label' => $label, 'cc_type' => 'text', 'cc_section' => $number === 4 ? 'system_info' : 'additional'];
        if ($number === 4) {
            $input['cc_required'] = '0';
        }
        $field = $number === 4 ? 'system_info_' . $key : $key;
        entry_scope_check(asset_entry_change_column_scope($pdo, $categories, $offices, 'add_column', $input) === $expected, 'Add scope count mismatch.');
        $registered = array_column(get_custom_columns($pdo, $probeCategory, $probeOffice, true), null, 'column_name')[$key];
        entry_scope_check($registered['is_required'] === ($number !== 4), 'Requirement was not saved for the selected scope.');
        entry_scope_check(isset(asset_entry_scope_fields($pdo, $categories, $offices, false)[$field]), 'New definition missing from Delete options.');
        $fieldInput = ['cc_column' => $field];
        entry_scope_check(asset_entry_change_column_scope($pdo, $categories, $offices, 'drop_column', $fieldInput) === $expected, 'Delete scope count mismatch.');
        entry_scope_check(isset(asset_entry_hidden_columns($pdo, $probeCategory, $probeOffice)[$field]), 'Visibility was not persisted for the selected target.');
        if ($categoryScope !== '*') {
            entry_scope_check(!isset(asset_entry_hidden_columns($pdo, 'server', $probeOffice)[$field]), 'Changes reached another product.');
        }
        if ($officeScope !== '*') {
            entry_scope_check(!isset(asset_entry_hidden_columns($pdo, $probeCategory, 'KTL')[$field]), 'Changes reached another office.');
        }
        entry_scope_check(in_array($key, array_column(get_custom_columns($pdo, $probeCategory, $probeOffice, true), 'column_name'), true), 'Delete removed the historical definition.');
        $data = ['cc_column' => $field];
        entry_scope_check(asset_entry_change_column_scope($pdo, $categories, $offices, 'restore_column', $data) === $expected, 'Restore scope count mismatch.');
        entry_scope_check(!isset(asset_entry_hidden_columns($pdo, $probeCategory, $probeOffice)[$field]), 'Restore did not make the field visible.');
    }

    [$categories, $offices] = asset_entry_column_targets($pdo, $fixture, 'HO');
    $key = $keys[0];
    asset_entry_change_column_scope($pdo, $categories, $offices, 'drop_column', ['cc_column' => $key]);
    $_GET['action'] = 'entry';
    $_POST[$key] = 'Stale form value';
    entry_scope_check(!isset(collect_custom_post($pdo, $fixture, 'HO')[$key]), 'A stale Add form submitted a hidden custom field.');
    $_GET['action'] = 'edit';
    entry_scope_check(collect_custom_post($pdo, $fixture, 'HO')[$key] === 'Stale form value', 'Edit stopped accepting a hidden Add field.');
    try {
        asset_entry_change_column_scope($pdo, $categories, $offices, 'drop_column', ['cc_column' => 'prd_serial_number']);
        throw new RuntimeException('A required field could be removed.');
    } catch (InvalidArgumentException) {
        entry_scope_check(!isset(asset_entry_hidden_columns($pdo, $fixture, 'HO')['prd_serial_number']), 'A required field was hidden.');
    }
    $read = $pdo->prepare('SELECT custom_fields FROM assets WHERE purbani_serial_number = ?');
    $read->execute([$assetTag]);
    entry_scope_check(json_decode($read->fetchColumn(), true) === $saved, 'A column operation altered saved asset data.');
} finally {
    foreach ($keys as $key) {
        $pdo->prepare('DELETE FROM asset_entry_hidden_columns WHERE field_key IN (?, ?)')->execute([$key, 'system_info_' . $key]);
        $pdo->prepare('DELETE FROM custom_columns WHERE column_name = ?')->execute([$key]);
    }
    $pdo->prepare('DELETE FROM assets WHERE purbani_serial_number = ?')->execute([$assetTag]);
    $pdo->prepare('DELETE FROM categories WHERE slug = ?')->execute([$fixture]);
}

echo "PASS: all four product/office combinations, restored fields, System Info, immutable asset data, and required fields.\n";
