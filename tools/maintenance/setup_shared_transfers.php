<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../shared_asset_transfer_helper.php';
ensure_shared_transfer_schema($pdo);echo "Shared transfer metadata ready. Existing transfer rows preserved.\n";
