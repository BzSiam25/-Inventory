<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../return_stock_helper.php';
ensure_return_stock_schema($pdo);echo "Return Transfer Stock In schema ready.\n";
