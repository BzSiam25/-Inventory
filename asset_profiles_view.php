<?php
// Shared styling only; original tables, fields and handlers stay in place.
if (($action ?? '') === 'view') {
    echo '<link rel="stylesheet" href="css/product_table_premium.css?v=20261129-2">';
    echo '<script>document.body.classList.add("product-table-premium");</script>';
    require_once __DIR__.'/asset_view_fields_helper.php';
    $assetViewCaller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? '';
    $assetViewFields = asset_view_form_fields($assetViewCaller, $items ?? []);
    echo '<script type="application/json" id="assetViewSavedFields">'.json_encode($assetViewFields, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
    echo '<script src="js/asset_view_fields.js?v=20261116-1"></script>';
    require_once __DIR__.'/asset_old_stock_helper.php';
    $assetOldStockSources=asset_view_old_stock_sources($pdo,$items??[]);
    echo '<script type="application/json" id="assetViewOldStockSources">'.json_encode($assetOldStockSources,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
    echo '<link rel="stylesheet" href="css/asset_old_stock_history.css?v=20261122-1"><script src="js/asset_old_stock_history.js?v=20261122-1"></script>';
}
