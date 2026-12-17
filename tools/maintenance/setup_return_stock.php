<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../return_stock_helper.php';
require __DIR__.'/../../database/migrations/old_stock_ledger_backfill.php';
ensure_return_stock_schema($pdo);
echo 'Old Stock In migration: '.json_encode(migrate_old_stock_ledger($pdo), JSON_THROW_ON_ERROR)."\n";
