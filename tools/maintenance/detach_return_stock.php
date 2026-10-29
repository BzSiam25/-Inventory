<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../return_stock_legacy_migration.php';
echo json_encode(detach_legacy_return_stock($pdo)).PHP_EOL;
