<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../../config.php';
require __DIR__ . '/../../requisition_vendor_helper.php';
ensure_requisition_vendor_schema($pdo);
echo "Vendor receipt table and stock-in linkage are ready. Existing records preserved.\n";
