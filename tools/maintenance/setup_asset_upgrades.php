<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../asset_upgrade_helper.php';
require_once __DIR__ . '/../../asset_exchange_helper.php';
asset_upgrade_install_schema($pdo);
asset_exchange_install_schema($pdo);
echo "Asset Upgrade, Component Exchange, and Device QR history tables are ready.\n";
