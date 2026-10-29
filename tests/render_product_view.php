<?php
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST']='localhost'; $_SERVER['REQUEST_METHOD']='GET';
$_SERVER['PHP_SELF']=$argv[1];
session_set_save_handler(function(){return true;},function(){return true;},function(){return '';},function(){return true;},function(){return true;},function(){return 0;});
session_start();
$_SESSION=['logged_in'=>true,'is_admin'=>1,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'ui-render-check','factory_name'=>'HO'];
$_GET=['company'=>'HO','action'=>'view','category'=>$argv[2]];
if (isset($argv[3]) && substr($argv[3],0,2)!=='--') $_GET['search']=$argv[3];
if(in_array('--edit',$argv,true))$_GET['action']='edit';
foreach($argv as $argument)if(strpos($argument,'--req-id=')===0)$_GET['req_id']=substr($argument,9);
if (in_array('--live', $argv, true)) $_GET['live_overview']=1;
$diagnostics=[];
set_error_handler(function($level,$message)use(&$diagnostics){if($level & (E_WARNING|E_NOTICE|E_USER_WARNING))$diagnostics[]=$message;return true;});
ob_start();
try { include $argv[1]; $html=ob_get_clean(); if(getenv('INVENTORY_RENDER_OUTPUT'))file_put_contents(getenv('INVENTORY_RENDER_OUTPUT'),$html); echo $argv[2].': '.strlen($html).' bytes; view table: '.(strpos($html,'id="data-table"')!==false?'yes':'no').PHP_EOL; foreach(array_unique($diagnostics) as $message)echo 'Warning: '.$message.PHP_EOL; }
catch(Throwable $e){ob_end_clean();echo $argv[2].': ERROR '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine().PHP_EOL;exit(1);}
