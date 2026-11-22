<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../employee_lookup_helper.php';
function scope_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$baseline=count(list_company_employees($pdo,'HO'));$fullNameBaseline=count(list_company_employees($pdo,'Head Office'));scope_check($baseline===$fullNameBaseline,'Full-name login scope differs from code login scope');
$pdo->beginTransaction();try{
 $ids=[];$companies=['HO','Head Office',' Head Office ','STML','Life Style'];
 foreach($companies as $index=>$company){do{$id=random_int(80000000,89999999);$q=$pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id=?');$q->execute([$id]);}while($q->fetchColumn());$ids[]=(string)$id;$pdo->prepare('INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,?)')->execute([$id,'Employee scope rollback test '.$index,$company]);}
 $rows=list_company_employees($pdo,'HO');$visible=array_map('strval',array_column($rows,'emp_id'));foreach(array_slice($ids,0,3) as $id)scope_check(in_array($id,$visible,true),'Code/full-name employee missing from HO');scope_check(!in_array($ids[3],$visible,true)&&!in_array($ids[4],$visible,true),'Another company leaked into HO list');
 foreach($rows as $row)scope_check(employee_company_code($row['company'])==='HO','Company filter key is inconsistent');
 scope_check(employee_company_code('Head Office')==='HO'&&employee_company_code(' ho ')==='HO','Company identity normalization failed');
 $plsl=array_map('strval',array_column(list_company_employees($pdo,'PLSL'),'emp_id'));scope_check(in_array($ids[4],$plsl,true)&&!in_array($ids[0],$plsl,true),'Legacy Life Style scope failed');
 scope_check((string)find_company_employee($pdo,'HO',$ids[2])['emp_id']===$ids[2],'Lookup and employee list disagree on whitespace');
 $pdo->rollBack();scope_check(count(list_company_employees($pdo,'HO'))===$baseline,'Employee fixtures were not rolled back');
 echo 'PASS: HO code/full-name/whitespace employees visible together; company filters normalize; other companies stay scoped; Life Style/PLSL and ID lookup agree. Existing HO employees visible: '.$baseline.'. All fixtures rolled back.'.PHP_EOL;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
