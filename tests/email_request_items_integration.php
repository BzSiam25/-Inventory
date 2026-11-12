<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../email_requisition_items_helper.php';
ensure_email_requisition_storage($pdo);
$pdo->beginTransaction();try{
 $req='EMAIL-TEST-'.bin2hex(random_bytes(5));
 $pdo->prepare("INSERT INTO email_requisition(requisition_id,company_name) VALUES (?,'HO')")->execute([$req]);
 save_email_request_items($pdo,$req,normalize_email_request_items(['suggested_email'=>['first','second'],'group_access'=>['A','B'],'justification'=>['Work','Work']]));
 $rows=email_storage_items($pdo,$req);if(count($rows)!==2)throw new RuntimeException('New rows missing');
 $items=normalize_email_request_items(['email_item_id'=>[$rows[0]['id'],$rows[1]['id'],0],'suggested_email'=>['updated','second','third'],'group_access'=>['A','B','C'],'justification'=>['Work','Work','Work']]);save_email_request_items($pdo,$req,$items);
 $updated=email_storage_items($pdo,$req);if(count($updated)!==3||$updated[0]['id']!==$rows[0]['id']||$updated[0]['suggested_email']!=='updated')throw new RuntimeException('Existing identity not retained');
 $rejected=false;try{save_email_request_items($pdo,$req.'-OTHER',[$items[0]]);}catch(RuntimeException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('Cross-requisition ID accepted');
 $pdo->rollBack();echo "PASS: add/edit persistent email items, stable IDs and requisition isolation. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
