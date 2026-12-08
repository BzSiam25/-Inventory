<?php

function asset_ledger_fields(string $category): array
{
    static $layouts;
    $layouts ??= require __DIR__ . '/asset_ledger_layouts.php';
    $category = str_replace('-', '_', strtolower(trim($category)));
    return $layouts[$category === 'rf_laptop' ? 'laptop' : $category] ?? [];
}

function asset_ledger_system_fields(string $category): array
{
    static $keys = [
        'ip_address', 'mac_address', 'mac_address_wifi', 'pc_name', 'root_admin_password',
        'login_credentials', 'login_user', 'login_password', 'vnc_password', 'os_version',
        'local_printer', 'wifi_ssid', 'ssid_password', 'wifi_ssid_5g', 'ssid_password_5g',
        'device_type', 'device_capacity', 'installed_camera', 'ip_cam', 'ptz_cam', 'analog_cam',
        'running_cam', 'free_capacity', 'qr_code_image', 'camera_type', 'channel_number',
    ];
    return array_intersect_key(asset_ledger_fields($category), array_fill_keys($keys, true));
}

function asset_ledger_all_system_fields(): array
{
    static $system;
    if ($system === null) {
        $system = [];
        foreach (array_keys(require __DIR__ . '/asset_ledger_layouts.php') as $category) {
            $system += asset_ledger_system_fields($category);
        }
    }
    return $system;
}

function asset_ledger_data_fields(string $category): array
{
    return array_diff_key(asset_ledger_fields($category), asset_ledger_system_fields($category));
}

function asset_ledger_generated_fields(): array
{
    return ['serial_no' => 'Auto-generated', 'purbani_serial_number' => 'Auto-generated', 'item_name' => 'From category'];
}

function asset_ledger_order(string $category, array $keys): array
{
    $ordered = array_intersect(array_keys(asset_ledger_fields($category)), $keys);
    return array_values(array_unique(array_merge($ordered, $keys)));
}

function asset_ledger_storage_key(string $label): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
}

function asset_ledger_secure_keys(string $category): array
{
    $system = asset_ledger_system_fields($category);
    $legacy = array_map('asset_ledger_storage_key', array_values($system));
    foreach ($legacy as $key) {
        if ($key !== '' && ctype_digit($key[0])) $legacy[] = 'custom_' . $key;
    }
    return array_unique(array_merge(array_keys($system), $legacy, [
        'login_credentials', 'login_user', 'login_password', 'root_admin_password', 'vnc_password',
        'login_user_pass', 'administrator_root_pass', 'admin_root_pass', 'root_pass', 'vnc_pass',
        'scanner_pc_user_pass', 'scanner_pc_vnc_pass', 'dvr_user_pass', 'camera_user_pass',
        'ssid_password', 'ssid_password_5g', '2_4_ghz_password', '5_ghz_password',
        'custom_2_4_ghz_password', 'custom_5_ghz_password',
    ]));
}

function asset_ledger_public_item(string $category, array $item): array
{
    return array_diff_key($item, array_fill_keys([...asset_ledger_secure_keys($category), 'custom_fields'], true));
}

function asset_ledger_value(array $item, string $key, string $label): string
{
    $aliases = [
        'existing_user' => ['existing_user_name'],
        'existing_user_name' => ['existing_user'],
        'purchase_from_vendor' => ['purchase_from'],
        'purchase_from' => ['purchase_from_vendor'],
        'replacement_warranty' => ['warranty_period'],
        'nv' => ['storage_nvme'],
        'ssd' => ['storage_ssd'],
        'hdd' => ['storage_hdd'],
        'specification' => ['raw_spec'],
    ];
    foreach ([$key, asset_ledger_storage_key($label), ...($aliases[$key] ?? [])] as $candidate) {
        $value = $item[$candidate] ?? null;
        if (is_scalar($value) && $value !== '') return (string)$value;
    }
    return '';
}
