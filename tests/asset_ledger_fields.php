<?php

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$laptop = asset_ledger_fields('laptop');
$keys = array_keys($laptop);
$check(count($laptop) === 41 && $laptop['existing_section'] === 'User Section'
    && $laptop['purchased_for_user_section'] === 'User Section'
    && array_search('existing_section', $keys, true) < array_search('purchased_for_user_section', $keys, true)
    && $laptop === asset_ledger_fields('rf-laptop'), 'Laptop Ledger columns were not preserved.');
$check(asset_ledger_order('printer', ['comments', 'company_code', 'extra', 'brand_model'])
    === ['company_code', 'brand_model', 'comments', 'extra'], 'A subset of fields lost the Ledger sequence.');
$check(asset_ledger_fields('qa-custom-category') === [], 'An unlisted category received another category’s schema.');

$_POST = ['graphics_card' => 'QA graphics', 'administrator_root_pass' => 'ignored', 'unregistered' => 'ignored'];
$check(collect_custom_post($pdo, 'desktop_pc', 'HO') === ['graphics_card' => 'QA graphics'],
    'The extra Ledger specification was not accepted or an unrelated field was accepted.');
$network = collect_asset_system_info($pdo, 'router_and_ap', 'HO', [
    'wifi_ssid' => 'QA network', 'ssid_password' => 'qa-password', 'camera_type' => 'ignored',
]);
$check($network === ['wifi_ssid' => 'QA network', 'ssid_password' => 'qa-password'],
    'The Router & AP fields were not captured by System Info.');
$check(!isset(asset_ledger_public_item('projector', ['administrator_root_pass' => 'secret'])['administrator_root_pass']),
    'A legacy credential would reach an ordinary asset view.');

$columns = asset_system_info_columns($pdo, ['category' => 'Laptop', 'companies' => ['HO']], true);
$check(array_search('mac_address_wifi', array_keys($columns), true) < array_search('installed_location', array_keys($columns), true)
    && $columns['mac_address_wifi'] === 'Mac Address (WiFI)'
    && $columns['purchased_for_user_section'] === 'User Section', 'The filtered System Info view lost the Ledger sequence or labels.');

$pdo->beginTransaction();
try {
    $tag = 'QA-LEDGER-' . bin2hex(random_bytes(5));
    $insert = $pdo->prepare("INSERT INTO desktop_pc (company_code, purbani_serial_number, brand_model, graphics_card)
        VALUES (?, ?, ?, ?)");
    $insert->execute(['HO', $tag, 'QA model', collect_custom_post($pdo, 'desktop_pc', 'HO')['graphics_card']]);
    $read = $pdo->prepare('SELECT graphics_card FROM desktop_pc WHERE purbani_serial_number = ?');
    $read->execute([$tag]);
    $check($read->fetchColumn() === 'QA graphics', 'The extra Ledger specification did not survive a save and read.');
} finally {
    $pdo->rollBack();
}

echo "PASS: Ledger layouts, duplicate labels, JSON extras, protected System Info fields and filtered columns.\n";
