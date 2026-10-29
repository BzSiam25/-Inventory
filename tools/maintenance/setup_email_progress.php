<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../email_progress_helper.php';
ensure_email_progress_schema($pdo);
$pdo->beginTransaction();try{
 $pdo->exec("INSERT INTO email_requisition_items(requisition_id,suggested_email,group_access,justification) SELECT e.requisition_id,e.suggested_email,e.group_access,e.justification FROM email_requisition e WHERE TRIM(COALESCE(e.suggested_email,''))<>'' AND NOT EXISTS(SELECT 1 FROM email_requisition_items i WHERE i.requisition_id COLLATE utf8mb4_unicode_ci=e.requisition_id COLLATE utf8mb4_unicode_ci)");
 $pdo->commit();echo "Email progress storage ready. Legacy requests preserved as Pending; no accounts marked completed.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
