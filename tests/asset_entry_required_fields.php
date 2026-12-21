<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

function required_entry_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$post = static function (string $slug): array {
    $values = array_fill_keys(array_keys(asset_entry_field_labels($slug)), 'Fixture value');
    unset($values['unique_code_input']);
    $values['company_code'] = 'HO';
    $values['unique_code'] = 'QA';
    $values['system_info'] = array_fill_keys(array_keys(asset_system_info_fields()), 'System fixture value');
    return $values;
};

foreach (asset_entry_column_categories($pdo) as $table => $category) {
    $slug = $category['slug'];
    $values = $post($slug);
    $values['servicing_date'] = '';
    if ($table === 'printer') {
        $values['assignment_type'] = 'employee';
    }
    required_entry_check(asset_entry_missing_fields($pdo, $table, $slug, 'HO', $values) === [], "Valid entry rejected for $table.");
    $values['brand_model'] = ' ';
    unset($values['system_info']['os_version']);
    $missing = asset_entry_missing_fields($pdo, $table, $slug, 'HO', $values);
    required_entry_check(isset($missing['brand_model'], $missing['system_info_os_version']), "Blank active fields accepted for $table.");
    $values['system_info_enabled'] = '0';
    $missing = asset_entry_missing_fields($pdo, $table, $slug, 'HO', $values);
    required_entry_check(isset($missing['brand_model']) && !isset($missing['system_info_os_version']),
        "Turning off System Info changed ordinary validation or still required System Info in $table.");
}

$values = $post('printer');
$values['assignment_type'] = 'department';
foreach (asset_entry_assignment_fields('printer') as $key => $type) {
    if ($type === 'employee') {
        unset($values[$key]);
    }
}
required_entry_check(asset_entry_missing_fields($pdo, 'printer', 'printer', 'HO', $values) === [], 'Department assignment required inactive employee fields.');
unset($values['assigned_department']);
required_entry_check(isset(asset_entry_missing_fields($pdo, 'printer', 'printer', 'HO', $values)['assigned_department']), 'Assigned Department was not required.');

ensure_custom_columns_table($pdo);
ensure_asset_entry_column_visibility($pdo);
$token = 'req_' . bin2hex(random_bytes(5));
$pdo->beginTransaction();
try {
    $custom = $pdo->prepare('INSERT INTO custom_columns (category_slug, company_code, column_name, label, entry_section)
        VALUES (?, ?, ?, ?, ?)');
    $custom->execute([$token, 'HO', 'qa_reference', 'QA Reference', 'additional']);
    $custom->execute([$token, 'HO', 'qa_system', 'QA System', 'system_info']);
    $optional = $pdo->prepare('INSERT INTO custom_columns (category_slug, company_code, column_name, label, entry_section, is_required)
        VALUES (?, ?, ?, ?, ?, 0)');
    $optional->execute([$token, 'HO', 'qa_optional', 'QA Optional', 'additional']);
    $optional->execute([$token, 'HO', 'qa_system_optional', 'QA System Optional', 'system_info']);
    $pdo->prepare('INSERT INTO asset_entry_hidden_columns (category_slug, company_code, field_key) VALUES (?, ?, ?)')
        ->execute([$token, 'HO', 'specification']);
    $values = $post('category_template');
    $values['specification'] = '';
    $values['unique_code'] = 'Other';
    $missing = asset_entry_missing_fields($pdo, $token, 'category_template', 'HO', $values);
    required_entry_check(array_keys($missing) === ['unique_code', 'qa_reference', 'system_info_qa_system'],
        'Missing or hidden custom fields were validated incorrectly.');
    $values['qa_reference'] = '0';
    $values['unique_code'] = 'CUSTOM';
    $values['system_info_enabled'] = '0';
    required_entry_check(asset_entry_missing_fields($pdo, $token, 'category_template', 'HO', $values) === [],
        'Turning off System Info did not skip a required custom System Info field.');
    $values['system_info_enabled'] = '1';
    $values['system_info']['qa_system'] = 'Recorded';
    required_entry_check(asset_entry_missing_fields($pdo, $token, 'category_template', 'HO', $values) === [], 'A complete Add Asset form was rejected.');
} finally {
    $pdo->rollBack();
}

echo "PASS: required fields across active categories, System Info and custom fields, Printer assignment, zero values and office visibility.\n";
