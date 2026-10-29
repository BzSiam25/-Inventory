<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../internal_transfer_helper.php';
ensure_internal_transfer_schema($pdo);echo "Internal employee transfer metadata ready. Existing records preserved.\n";
