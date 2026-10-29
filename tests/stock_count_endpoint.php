<?php
if(PHP_SAPI!=='cli')exit;
chdir(dirname(__DIR__));session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();$_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'test','factory_name'=>'HO'];$_SERVER['REQUEST_METHOD']='GET';$_GET=['action'=>$argv[1],'category'=>$argv[2]??''];include 'stock_in.php';
