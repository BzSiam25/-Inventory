<?php
// Shared styling only; original tables, fields and handlers stay in place.
if (($action ?? '') === 'view') {
    echo '<link rel="stylesheet" href="css/product_table_premium.css?v=20261028-3">';
    echo '<script>document.body.classList.add("product-table-premium");</script>';
}
