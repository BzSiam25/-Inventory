<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../stock_unit_employee_snapshot.php';
function snapshot_check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$pdo->beginTransaction();try{
 $employees=[];
 foreach(['HO','KTL'] as $office){do{$id=random_int(80000000,89999999);$q=$pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id=?');$q->execute([$id]);}while($q->fetchColumn());$employees[$office]=(string)$id;$pdo->prepare('INSERT INTO employee_info(emp_id,name,designation,department,section,company) VALUES (?,?,?,?,?,?)')->execute([$id,'Directory '.$office,'Officer','Current department','Directory section',$office]);}
 $row=['company_code'=>'HO','purchase_for_user'=>'Receipt name','purchased_for_user_id'=>$employees['HO'],'purchased_user_dept'=>'Receipt department','purchased_user_section'=>''];
 $snapshot=stock_unit_employee_snapshot($pdo,$row);snapshot_check($snapshot['name']==='Receipt name'&&$snapshot['department']==='Receipt department','Saved purchase snapshot was overwritten.');snapshot_check($snapshot['section']==='Directory section'&&$snapshot['designation']==='Officer','Missing employee fields were not filled.');
 $row['purchased_user_section']='Receipt section';snapshot_check(stock_unit_employee_snapshot($pdo,$row)['section']==='Receipt section','Historical section overwritten by current employee section.');
 $foreign=stock_unit_employee_snapshot($pdo,['company_code'=>'HO','purchased_for_user_id'=>$employees['KTL']]);snapshot_check($foreign['name']===''&&$foreign['department']===''&&$foreign['section']==='','Foreign-office employee data exposed.');
 $structured=stock_unit_employee_snapshot($pdo,['company_code'=>'HO'],['purchase_for_user_id'=>'000123','purchase_for_user'=>'Structured buyer','purchase_for_user_department'=>'Structured department','purchase_for_user_section'=>'Structured section']);snapshot_check($structured['emp_id']==='000123'&&$structured['name']==='Structured buyer'&&$structured['department']==='Structured department'&&$structured['section']==='Structured section','Structured values, aliases or leading zeros lost.');
 $pdo->rollBack();echo "PASS: stored purchase snapshot preserved, missing fields enriched, custom aliases and leading zeros retained, foreign employees excluded. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
