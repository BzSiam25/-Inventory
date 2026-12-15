<?php
// Password Reset module and password policy, per role. Fixtures rolled back.
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../password_reset_helper.php';require_once __DIR__.'/../employee_lookup_helper.php';
function pr_check($ok,$m){if(!$ok)throw new RuntimeException($m);}
function pr_reject(callable $f,string $m){try{$f();}catch(RuntimeException|InvalidArgumentException $e){return $e->getMessage();}throw new RuntimeException($m);}
pr_check(inventory_password_policy_errors('Good#Pass1')===[],'Valid password rejected');
foreach(['Sh1!a','alllower1!','ALLUPPER1!','NoNumber!!','NoSpecial12',' Spaced#1a ','123456','admin123'] as $weak)pr_check(inventory_password_policy_errors($weak)!==[],'Weak password accepted: '.$weak);
$pdo->beginTransaction();
try{
    $ids=[];$pw='Start#Pass1';
    foreach(['caHO'=>['admin','HO'],'modHO'=>['moderator','HO'],'caKTL'=>['admin','KTL'],'modKTL'=>['moderator','KTL']] as $k=>[$role,$co]){
        $emp=(string)random_int(60000000,69999999);$pdo->prepare('INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,?)')->execute([$emp,'PR '.$k,$co]);
        $pdo->prepare('INSERT INTO admin(emp_id,name,password,role,factory_name) VALUES (?,?,?,?,?)')->execute([$emp,'PR '.$k,inventory_password_hash($pw),$role,$co]);$ids[$k]=['id'=>(int)$pdo->lastInsertId(),'emp'=>$emp,'co'=>$co,'role'=>$role];
    }
    $saEmp='59'.random_int(100000,999999);$pdo->prepare('INSERT INTO admin (emp_id,name,password,role) VALUES (?,?,?,\'super_admin\')')->execute([$saEmp,'PR Super',inventory_password_hash($pw)]);$saId=(int)$pdo->lastInsertId();
    $as=function(string $k)use($ids,$saEmp){
        if($k==='super'){InventoryCompanyScope::$active=false;InventoryCompanyScope::$initialized=false;$_SESSION=['logged_in'=>1,'emp_id'=>$saEmp,'is_super_admin'=>1,'is_admin'=>1,'role'=>'super_admin','factory_name'=>'HO','auth_source'=>'admin'];return;}
        $u=$ids[$k];InventoryCompanyScope::$initialized=false;InventoryCompanyScope::$active=true;InventoryCompanyScope::$aliases=employee_company_aliases($u['co']);
        $_SESSION=['logged_in'=>1,'emp_id'=>$u['emp'],'is_super_admin'=>0,'is_admin'=>$u['role']==='admin'?1:0,'role'=>$u['role'],'factory_name'=>$u['co'],'auth_source'=>'company'];
    };
    $stored=fn($table,$id)=>$pdo->query("SELECT password FROM `$table` WHERE id=".(int)$id)->fetchColumn();

    // Moderator: only self.
    $as('modHO');$acc=password_reset_accounts($pdo);
    pr_check(array_keys($acc)===['admin:'.$ids['modHO']['id']],'Moderator sees accounts other than self');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['caHO']['id'],'New#Pass12','New#Pass12',$pw),'Moderator reset Company Admin');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'New#Pass12','New#Pass12','wrong'),'Wrong current password accepted');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'weakpass','weakpass',$pw),'Weak password accepted');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'New#Pass12','Other#Pass12',$pw),'Mismatch accepted');
    password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'Mod#Pass123','Mod#Pass123',$pw);
    pr_check(inventory_password_verify('Mod#Pass123',$stored('admin',$ids['modHO']['id']))&&inventory_password_is_hashed($stored('admin',$ids['modHO']['id'])),'Moderator self change not saved as hash');

    // Company Admin: self + own-company moderators.
    $as('caHO');$acc=array_keys(password_reset_accounts($pdo));sort($acc);$want=['admin:'.$ids['caHO']['id'],'admin:'.$ids['modHO']['id']];sort($want);
    pr_check($acc===$want,'Company Admin account list wrong: '.implode(',',$acc));
    foreach(['caKTL','modKTL'] as $k)pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids[$k]['id'],'New#Pass12','New#Pass12',$pw),'Company Admin reset another company');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$saId,'New#Pass12','New#Pass12',$pw),'Company Admin reset Super Admin');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'Reset#Mod1','Reset#Mod1','Mod#Pass123'),'Company Admin authorised with the target\'s password');
    password_reset_apply($pdo,'admin:'.$ids['modHO']['id'],'Reset#Mod1','Reset#Mod1',$pw);
    pr_check(inventory_password_verify('Reset#Mod1',$stored('admin',$ids['modHO']['id'])),'Company Admin reset of moderator not saved');

    // Super Admin: everyone.
    $as('super');$acc=password_reset_accounts($pdo);
    foreach(['caHO','modHO','caKTL','modKTL'] as $k)pr_check(isset($acc['admin:'.$ids[$k]['id']]),'Super Admin cannot see '.$k);
    pr_check(isset($acc['admin:'.$saId]),'Super Admin cannot see Super Admins');
    password_reset_apply($pdo,'admin:'.$ids['caKTL']['id'],'Ca#KTLpass1','Ca#KTLpass1',$pw);
    pr_check(inventory_password_verify('Ca#KTLpass1',$stored('admin',$ids['caKTL']['id'])),'Super Admin reset not saved');
    pr_reject(fn()=>password_reset_apply($pdo,'admin:'.$ids['caKTL']['id'],'Ca#KTLpass1','Ca#KTLpass1',$pw),'Same password accepted');
    $log=$pdo->prepare("SELECT COUNT(*) FROM user_logs WHERE action_type='Password Reset' AND emp_id IN (?,?,?)");$log->execute([$saEmp,$ids['caHO']['emp'],$ids['modHO']['emp']]);
    $n=(int)$log->fetchColumn();pr_check($n===3,'Resets not audited: '.$n);
    echo "PASS: policy rules, Moderator self only, Company Admin self + own-company Moderators, Super Admin everyone, own-password authorisation, hashed + audited. Fixtures rolled back.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
