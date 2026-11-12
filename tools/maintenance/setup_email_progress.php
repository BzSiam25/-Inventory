<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../email_progress_helper.php';
ensure_email_progress_schema($pdo);
echo "Email progress uses email_requisition aggregate storage. Run database/migrate_email_single_table.php for an older installation.\n";
