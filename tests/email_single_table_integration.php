<?php
if(PHP_SAPI!=='cli')exit;
chdir(dirname(__DIR__));
$session=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'email-fixture','name'=>'Fixture Admin','factory_name'=>'HO'];
ini_set('session.serialize_handler','php_serialize');session_set_save_handler(fn()=>true,fn()=>true,fn()=>serialize($session),fn()=>true,fn()=>true,fn()=>0);
$_SESSION=$session;
require 'config.php';require 'email_requisition_items_helper.php';ensure_email_requisition_storage($pdo);
$tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('email_requisition','email_requisition_items','email_requisition_beneficiaries')")->fetchAll(PDO::FETCH_COLUMN);
if($tables!==['email_requisition'])throw new RuntimeException('Email storage is not a single table.');
if(($argv[1]??'')==='--cleanup'){
 $q=$pdo->query("SELECT requisition_id FROM email_requisition WHERE requested_by='Fixture Admin' AND emp_id='fixture-requester'");$count=0;
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $req)if(preg_match('/^EMAIL-SINGLE-[a-f0-9]{10}$/D',$req)){$pdo->prepare('DELETE FROM email_requisition WHERE requisition_id=?')->execute([$req]);++$count;}
 echo "Removed $count owned rendering fixtures.\n";exit;
}
require_once 'requisition_receiving_helper.php';require_once 'requisition_invoice_helper.php';require_once 'email_progress_helper.php';
ensure_service_requisition_schema($pdo);ensure_requisition_receiving_schema($pdo);ensure_requisition_invoice_schema($pdo);ensure_email_progress_schema($pdo);
$pdo->beginTransaction();
try{
 $fixtureNumber='EMAIL-SINGLE-'.bin2hex(random_bytes(5));
 $pdo->prepare("INSERT INTO email_requisition(requisition_id,company_name,req_date,requested_by,emp_id,beneficiary_name,beneficiary_emp_id) VALUES (?,'HO',CURRENT_DATE(),'Fixture Admin','fixture-requester','Person One','fixture-one')")->execute([$fixtureNumber]);
 email_storage_save_people($pdo,$fixtureNumber,[['emp_id'=>'fixture-one','name'=>'Person One','designation'=>'Officer','dept'=>'IT','section'=>'Support','status'=>'New','join_date'=>'2023-01-01'],['emp_id'=>'fixture-two','name'=>'Person Two','designation'=>'Manager','dept'=>'Finance','section'=>'Accounts','status'=>'Old','join_date'=>'2020-01-01']]);
 save_email_request_items($pdo,$fixtureNumber,normalize_email_request_items(['suggested_email'=>['fixture.one@example.invalid','fixture.two@example.invalid'],'group_access'=>['IT','Finance'],'justification'=>['Office Work','Accounting']]));
 $_GET=['req_id'=>$fixtureNumber];$_SERVER['REQUEST_METHOD']='GET';$_SERVER['PHP_SELF']=$argv[1]??'print_email_req.php';$_SERVER['HTTP_HOST']='localhost';
 $page=$argv[1]??'print_email_req.php';if(!in_array($page,['print_email_req.php','edit_email_req.php','email_requisition.php','requisition_history.php','email_requisition_progress.php'],true))throw new RuntimeException('Invalid fixture page');
 if($page==='requisition_history.php')$_GET=['search_id'=>'fixture-two'];
 $fixturePage=$page;ob_start();include $page;$html=ob_get_clean();
 if(!$pdo->inTransaction())throw new RuntimeException('Page committed fixture transaction.');
 if(preg_match('/(?:Warning|Fatal error|Deprecated):/',$html))throw new RuntimeException('Page emitted PHP diagnostics.');
 if($fixturePage!=='email_requisition.php'&&(strpos($html,'fixture.one@example.invalid')===false||strpos($html,'Person Two')===false))throw new RuntimeException('Saved email/beneficiary data missing from '.$fixturePage);
 $pdo->rollBack();echo 'PASS: single-table '.$fixturePage.' render, both email/beneficiary rows and transaction rollback.'.PHP_EOL;
}catch(Throwable $e){if(ob_get_level())ob_end_clean();if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
