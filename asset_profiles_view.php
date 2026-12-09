<?php
require_once __DIR__ . '/asset_view_fields_helper.php';
$assetLedgerCategory = $table_name ?? $category ?? '';
$assetLedger = asset_ledger_fields($assetLedgerCategory);
if (($action ?? '') === 'view') {
    echo '<link rel="stylesheet" href="css/product_table_premium.css?v=20261129-2">';
    echo '<script>document.body.classList.add("product-table-premium");</script>';
    $assetViewCaller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? '';
    $assetViewFields = asset_view_form_fields($assetViewCaller, $items ?? []);
    echo '<script type="application/json" id="assetViewSavedFields">'.json_encode($assetViewFields, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
}
if ($assetLedger && in_array($action ?? '', ['view', 'edit'], true)) {
    $secure = asset_ledger_system_fields($assetLedgerCategory);
    $ledgerFields = [];
    foreach ($assetLedger as $key => $label) {
        $ledgerFields[] = [
            'name' => $key, 'label' => $label, 'restricted' => isset($secure[$key]),
            'values' => isset($secure[$key]) ? [] : array_map(
                static fn(array $row): string => asset_ledger_value($row, $key, $label), $items ?? []
            ),
        ];
    }
    echo '<script type="application/json" id="assetLedgerFields">' . json_encode($ledgerFields, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
}
if (($action ?? '') === 'view' || ($assetLedger && ($action ?? '') === 'edit')) {
    $version = filemtime(__DIR__ . '/js/asset_view_fields.js');
    echo '<script src="js/asset_view_fields.js?v=' . $version . '"></script>';
}
if (($action ?? '') === 'view') {
    require_once __DIR__.'/asset_old_stock_helper.php';
    $assetOldStockSources=asset_view_old_stock_sources($pdo,$items??[]);
    echo '<script type="application/json" id="assetViewOldStockSources">'.json_encode($assetOldStockSources,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
    echo '<link rel="stylesheet" href="css/asset_old_stock_history.css?v=20261122-1"><script src="js/asset_old_stock_history.js?v='
        . filemtime(__DIR__ . '/js/asset_old_stock_history.js') . '"></script>';
}
if ($assetLedger && $assetLedgerCategory !== 'scrap' && in_array($action ?? '', ['view', 'edit'], true)) {
    echo '<span id="assetSearchResultCount" hidden data-total="' . (int)($total_items ?? 0) . '"></span>';
    if (($_GET['asset_suggest'] ?? '') === '1') {
        require_once __DIR__ . '/asset_category_search.php';
        $suggestionRows = array_values($items ?? []);
        $suggestionUsers = asset_category_suggestion_users($pdo, (string) ($company_code ?? ''), $suggestionRows);
        $suggestions = array_map(static fn(array $row, string $user): array => [
            'id' => (string) $row['id'],
            'tag' => $row['purbani_serial_number'],
            'serial' => $row['prd_serial_number'],
            'model' => $row['brand_model'],
            'user' => $user,
        ], $suggestionRows, $suggestionUsers);
        echo '<script type="application/json" id="assetSearchSuggestions">'
            . json_encode($suggestions, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
    }
    echo '<link rel="stylesheet" href="css/asset_live_search.css?v=' . filemtime(__DIR__ . '/css/asset_live_search.css') . '">';
    echo '<script src="js/asset_live_search.js?v=' . filemtime(__DIR__ . '/js/asset_live_search.js') . '"></script>';
}
