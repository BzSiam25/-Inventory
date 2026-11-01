<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';ensure_requisition_number_schema($pdo);$pdo->beginTransaction();try{
 $company='NUMBER_TEST_'.strtoupper(bin2hex(random_bytes(4)));
 $first=next_requisition_number($pdo,$company,'Requisition','2026-12-31');$second=next_requisition_number($pdo,$company,'Requisition','2026-12-31');$year=next_requisition_number($pdo,$company,'Requisition','2027-01-01');$email=next_requisition_number($pdo,$company,'Email','2026-12-31');
 if($first!==$company.'-Requisition-2026-01'||$second!==$company.'-Requisition-2026-02'||$year!==$company.'-Requisition-2027-01'||$email!==$company.'-Email-2026-01')throw new RuntimeException('Sequence scope/year/type isolation failed');
 $pdo->prepare('INSERT INTO requisition_number_aliases(old_id,new_id) VALUES(?,?)')->execute([$company.'-Requisition-1',$first]);if(resolve_requisition_number($pdo,$company.'-Requisition-1')!==$first)throw new RuntimeException('Legacy URL resolution failed');
 $pdo->rollBack();$q=$pdo->prepare('SELECT COUNT(*) FROM requisition_number_sequences WHERE company_code=?');$q->execute([$company]);if($q->fetchColumn())throw new RuntimeException('Sequence allocation did not roll back');
 echo "PASS: zero-padded numbers, sequential reservations, year reset, company/type isolation, alias links and rollback. No requisitions created.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
