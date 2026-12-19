<?php
if (PHP_SAPI !== 'cli') exit;
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';

function system_info_check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

ensure_custom_columns_table($pdo);
$token = 'SYSIT-' . bin2hex(random_bytes(5));
$category = 'printer';
$categoryId = (int)$pdo->query("SELECT id FROM categories WHERE slug = 'printer'")->fetchColumn();
system_info_check($categoryId > 0, 'Printer fixture category missing.');
system_info_check(asset_system_info_entry_defaults($pdo, 'desktop_pc', 'HO')['root_admin_password'] === ('pg' . 'ho' . 'pc' . 'admin'),
    'Desktop PC did not use the PC device code.');
system_info_check(asset_system_info_entry_defaults($pdo, 'laptop', 'KTL')['root_admin_password'] === ('pg' . 'ktl' . 'lp' . 'admin'),
    'Laptop did not use the selected office and the LP device code.');
$save = function (string $company, string $tag, array $details, string $stockTag = '', ?string $enabled = null) use ($pdo, $category): int {
    $_POST = ['system_info' => $details, 'stock_in_ref_serial' => $stockTag];
    if ($enabled !== null) $_POST['system_info_enabled'] = $enabled;
    $statement = $pdo->prepare("INSERT INTO printer (company_code, purbani_serial_number, item_name, brand_model, present_condition)
        VALUES (?, ?, ?, ?, ?)");
    system_info_check(save_asset_entry($pdo, $statement, $category, $company, [$company, $tag, 'Printer', 'Fixture Model', 'Running']),
        'The shared Add Asset save failed.');
    return $statement->savedAssetId();
};
$filters = ['search' => $token];
$list = fn(bool $includeSystemInfo) => asset_system_info_directory($pdo, $filters, 1, 50, $includeSystemInfo);

$pdo->beginTransaction();
try {
    $label = 'Fixture Rack ' . $token;
    $customKey = custom_column_key($label);
    [$ok, $message] = add_custom_column($pdo, $category, $label, 'number', 'HO', 'system_info_pc_name', 'system_info');
    system_info_check($ok, $message);
    $ordinaryLabel = 'Fixture Asset Note ' . $token;
    $ordinaryKey = custom_column_key($ordinaryLabel);
    [$ok, $message] = add_custom_column($pdo, $category, $ordinaryLabel, 'text', 'HO', '', 'additional');
    system_info_check($ok, $message);
    $legacyRegistryKey = custom_column_key('Legacy Only ' . $token);
    $pdo->prepare("INSERT INTO custom_columns (category_slug, company_code, column_name, label) VALUES ('system_info', 'HO', ?, 'Legacy Only')")
        ->execute([$legacyRegistryKey]);
    $columns = array_column(asset_system_info_custom_columns($pdo, $category, 'HO'), null, 'column_name');
    system_info_check($columns[$customKey]['position_after'] === 'system_info_pc_name', 'System Info column lost its position.');
    system_info_check(!in_array($customKey, array_column(get_custom_columns($pdo, $category, 'HO'), 'column_name'), true),
        'System Info leaked into ordinary asset fields.');
    system_info_check(!in_array($customKey, array_column(asset_system_info_custom_columns($pdo, $category, 'KTL'), 'column_name'), true),
        'System Info column definition crossed company boundaries.');

    ob_start();
    render_asset_system_info_fields($pdo, $category, 'HO');
    $fields = ob_get_clean();
    system_info_check(substr_count($fields, 'name="system_info[') >= 7 && str_contains($fields, 'data-cc-after="system_info_pc_name"'),
        'System Info inputs or custom positioning metadata were missing.');

    $rootFixture = 'root/fixture';
    $ho = $save('HO', 'HO-' . $token . '-A', ['ip_address' => '192.0.2.10', 'login_credentials' => 'fixture/fixture',
        'vnc_password' => 'fixture', 'root_admin_password' => $rootFixture, $customKey => '0']);
    $pdo->prepare('UPDATE assets SET prd_serial_number = ?, purchase_date = ?, custom_fields = ? WHERE id = ?')
        ->execute(['FIXTURE-SERIAL-01', '2026-01-15', json_encode([
            'type' => 'Laser',
            'specification' => 'Fixture printer specification',
            'user_designation' => 'Fixture Buyer',
            $ordinaryKey => 'Ordinary custom value',
        ]), $ho]);
    $customOnly = $save('HO', 'HO-' . $token . '-B', [$customKey => '0']);
    $blank = $save('HO', 'HO-' . $token . '-C', ['pc_name' => ' ', 'forged_field' => 'ignore']);
    $secondCompany = $save('KTL', 'KTL-' . $token . '-D', ['os_version' => 'Fixture OS']);

    $stockTag = 'HO-' . $token . '-E';
    $stock = $save('HO', $stockTag, ['pc_name' => 'Fixture PC', 'root_admin_password' => $rootFixture]);
    InventoryCompanyScope::$active = true;
    InventoryCompanyScope::$aliases = ['HO', 'Head Office'];
    $updated = $save('HO', 'HO-' . $token . '-F', ['mac_address' => '00:00:5E:00:53:01',
        'root_admin_password' => asset_system_info_entry_defaults($pdo, $category, 'HO')['root_admin_password']], $stockTag);
    InventoryCompanyScope::$active = false;
    system_info_check($stock === $updated, 'Stock assignment created a duplicate or attached System Info to the wrong asset.');

    $legacyTag = 'HO-' . $token . '-G';
    $legacyAsset = $save('HO', $legacyTag, []);
    $pdo->prepare('UPDATE assets SET system_info_details = ? WHERE id = ?')
        ->execute([json_encode(['legacy' => ['Host_name' => 'Legacy fixture PC']]), $legacyAsset]);

    $with = $list(true);
    $without = $list(false);
    $withIds = array_column($with['rows'], 'asset_id');
    foreach ([$ho, $customOnly, $stock, $legacyAsset, $secondCompany, $blank] as $id) {
        system_info_check(in_array($id, $withIds), 'An asset was missing from the With view.');
    }
    system_info_check($withIds === array_column($without['rows'], 'asset_id') && $with['total'] === 6
        && $without['total'] === $with['total'] && $without['details'] === [],
        'With and Without must show the same records, and Without must skip System Info data.');
    $columns = asset_system_info_columns($pdo, $filters, true);
    $summaryColumns = asset_system_info_columns($pdo, $filters, false);
    $expectedOrdinaryColumns = array_filter($columns, fn($key) => !asset_system_info_is_system_column($key), ARRAY_FILTER_USE_KEY);
    system_info_check(isset($columns['ip_address'], $columns['custom:' . $customKey])
        && $summaryColumns === $expectedOrdinaryColumns
        && !isset($summaryColumns['asset_custom:' . $legacyRegistryKey])
        && isset($summaryColumns['specification'], $summaryColumns['purchase_date'], $summaryColumns['processor'], $summaryColumns['asset_custom:' . $ordinaryKey]),
        'The display columns do not match the selected mode.');
    $hoPrinterColumns = asset_system_info_columns($pdo, ['companies' => ['HO'], 'category' => 'Printer'], true);
    $ktlPrinterColumns = asset_system_info_columns($pdo, ['companies' => ['KTL'], 'category' => 'Printer'], true);
    system_info_check(isset($hoPrinterColumns['custom:' . $customKey]) && !isset($ktlPrinterColumns['custom:' . $customKey]),
        'Custom columns did not follow the company and category filters.');
    system_info_check(isset($hoPrinterColumns['type']) && !isset($hoPrinterColumns['processor'])
        && isset(asset_system_info_columns($pdo, ['category' => 'RF Laptop'], false)['processor']),
        'The category views did not follow their Add Asset forms.');
    $singlePage = asset_system_info_directory($pdo, $filters, 2, 2, true);
    $allPages = asset_system_info_directory($pdo, $filters, 2, null, true);
    system_info_check(count($singlePage['rows']) === 2 && count($allPages['rows']) === 6, 'An export only included the current page.');
    $renderDirectory = static function (array $directory, array $columns): string {
        $h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        $exportLink = static fn(string $format): string => '?' . http_build_query(['export' => $format]);
        $firstRecord = 1;
        $lastRecord = count($directory['rows']);
        ob_start();
        require __DIR__ . '/../partials/system_info_results.php';
        return ob_get_clean();
    };
    $withHtml = $renderDirectory($with, $columns);
    $withoutHtml = $renderDirectory($without, $summaryColumns);
    $systemCount = count($columns) - count($summaryColumns);
    system_info_check(substr_count($withHtml, 'class="directory-system-cell') === $systemCount * (count($with['rows']) + 1)
        && str_contains($withHtml, 'class="directory-system-cell">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8'))
        && !str_contains($withoutHtml, 'directory-system-cell'),
        'System Info highlighting must cover only System Info headers and cells, including custom columns.');
    $cells = asset_system_info_export_rows($allPages, $columns);
    $summary = asset_system_info_export_rows($without, $summaryColumns);
    $tagPosition = array_search('asset_tag', array_keys($columns), true);
    $byTag = array_column($cells, null, $tagPosition);
    $tag = 'HO-' . $token . '-A';
    $loginPosition = array_search('login_credentials', array_keys($columns), true);
    $rootPosition = array_search('root_admin_password', array_keys($columns), true);
    $customPosition = array_search('custom:' . $customKey, array_keys($columns), true);
    $ordinaryValues = array_combine(array_keys($summaryColumns), array_column($summary, null, $tagPosition)[$tag]);
    system_info_check($byTag[$tag][$loginPosition] === 'Masked' && $byTag[$tag][$customPosition] === '0'
        && !str_contains(json_encode($cells), 'fixture/fixture') && count($summary[0]) === count($summaryColumns)
        && $ordinaryValues['type'] === 'Laser'
        && $ordinaryValues['purchase_date'] === '2026-01-15'
        && $ordinaryValues['prd_serial_number'] === 'FIXTURE-SERIAL-01'
        && $ordinaryValues['existing_user_designation'] === 'Fixture Buyer'
        && $ordinaryValues['asset_custom:' . $ordinaryKey] === 'Ordinary custom value',
        'Export values, masking or mode-specific columns were incorrect.');
    system_info_check($with['details'][$ho]['root_admin_password'] === $rootFixture
        && $rootPosition !== false && $byTag[$tag][$rootPosition] === 'Masked'
        && str_contains($withHtml, '<summary aria-label="Show Root/Administrator">Show</summary>')
        && !str_contains($withoutHtml, $rootFixture) && !isset($summaryColumns['root_admin_password']),
        'Root/Administrator was not saved or masked correctly.');
    system_info_check($with['details'][$customOnly]['custom'][$customKey]['value'] === '0', 'Custom-only zero value was lost.');
    system_info_check($with['details'][$stock]['pc_name'] === 'Fixture PC' && isset($with['details'][$stock]['mac_address'])
        && $with['details'][$stock]['root_admin_password'] === $rootFixture,
        'Updating one field erased existing details.');
    $query = $pdo->prepare('SELECT custom_fields FROM assets WHERE id = ?');
    $query->execute([$ho]);
    $json = (string)$query->fetchColumn();
    $query = $pdo->prepare('SELECT * FROM assets WHERE id = ?');
    $query->execute([$ho]);
    system_info_check(!array_key_exists('system_info_details', $query->fetch(PDO::FETCH_ASSOC))
        && !array_key_exists('system_info_details', $without['assetFields'][$ho]), 'Private fields leaked into a wildcard or Without view.');
    $legacyRow = array_column($with['rows'], null, 'asset_id')[$legacyAsset];
    system_info_check(asset_system_info_row_values($legacyRow, $with, $columns)['pc_name'] === 'Legacy fixture PC',
        'The migrated legacy host name was not displayed.');
    system_info_check(!str_contains($json, 'fixture/fixture') && !str_contains($json, $customKey), 'System Info was saved into public asset JSON.');

    InventoryCompanyScope::$active = true;
    InventoryCompanyScope::$aliases = ['HO', 'Head Office'];
    $scoped = $list(true);
    system_info_check($scoped['total'] === 5 && !isset($scoped['details'][$secondCompany]), 'Another company was visible in the directory.');
    $scopedCompany = asset_system_info_directory($pdo, $filters + ['companies' => ['KTL']], 1, null, true);
    system_info_check($scopedCompany['total'] === 0, 'An export could select another company.');
    InventoryCompanyScope::$active = false;

    $off = $save('HO', 'HO-' . $token . '-OFF', ['pc_name' => 'Do not save'], enabled: '0');
    $offDirectory = asset_system_info_directory($pdo, ['search' => $token . '-OFF'], 1);
    system_info_check($offDirectory['details'][$off] === ['applicable' => false], 'Disabled System Info values were saved.');
    $before = $with['details'][$stock]['pc_name'];
    InventoryCompanyScope::$active = true;
    InventoryCompanyScope::$aliases = ['HO', 'Head Office'];
    $stillStock = $save('HO', 'HO-' . $token . '-STOCK-OFF', ['pc_name' => 'Do not replace'], $stockTag, '0');
    system_info_check($stillStock === $stock, 'Turning System Info off duplicated the stock asset.');
    $disabled = $list(true);
    $disabledRow = array_column($disabled['rows'], null, 'asset_id')[$stock];
    system_info_check($disabled['details'][$stock]['pc_name'] === $before && $disabled['details'][$stock]['applicable'] === false
        && !isset(asset_system_info_row_values($disabledRow, $disabled, $columns)['pc_name']),
        'Turning System Info off erased stored data or revealed inactive values.');
    $save('HO', 'HO-' . $token . '-STOCK-ON', ['pc_name' => 'New active PC name'], $stockTag, '1');
    $enabledDirectory = $list(true);
    system_info_check($enabledDirectory['details'][$stock]['applicable'] === true
        && $enabledDirectory['details'][$stock]['pc_name'] === 'New active PC name', 'Re-enabling System Info did not save the values.');
    InventoryCompanyScope::$active = false;
    $pdo->rollBack();
    echo "PASS: Add Asset system fields, column modes, all-page exports, credential masking, legacy records and company scope. Fixtures rolled back.\n";
} finally {
    InventoryCompanyScope::$active = false;
    if ($pdo->inTransaction()) $pdo->rollBack();
}
