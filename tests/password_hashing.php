<?php
// Account passwords: hashed on save, legacy plaintext still signs in once and is upgraded.
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../admin_registration_helper.php';
function pw_check($ok,$m){if(!$ok)throw new RuntimeException($m);}
$h=inventory_password_hash('Correct-Horse-9');
pw_check(inventory_password_is_hashed($h)&&!inventory_password_is_hashed('plain123'),'Hash detection wrong');
pw_check(inventory_password_verify('Correct-Horse-9',$h)&&!inventory_password_verify('wrong',$h),'Hash verify wrong');
pw_check(inventory_password_verify('plain123','plain123')&&!inventory_password_verify('plain12','plain123')&&!inventory_password_verify('','')&&!inventory_password_verify($h,$h),'Legacy verify wrong');
$pdo->beginTransaction();
try{
    $emp='9'.random_int(1000000,9999999);
    $pdo->prepare("INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,'KTL')")->execute([$emp,'pw-test']);
    $pdo->prepare("INSERT INTO users(emp_id,name,password,role,factory_name) VALUES (?,?,?,'moderator','KTL')")->execute([$emp,'pw-test','legacy-Plain-77']);$id=(int)$pdo->lastInsertId();
    pw_check(inventory_password_match($pdo,'users','SELECT * FROM users WHERE emp_id=? AND factory_name=?',[$emp,'HO'],'legacy-Plain-77')===null,'Wrong company signed in');
    pw_check(inventory_password_match($pdo,'users','SELECT * FROM users WHERE emp_id=? AND factory_name=?',[$emp,'KTL'],'nope')===null,'Wrong password signed in');
    $row=inventory_password_match($pdo,'users','SELECT * FROM users WHERE emp_id=? AND factory_name=?',[$emp,'KTL'],'legacy-Plain-77');
    pw_check($row&&(int)$row['id']===$id,'Legacy password rejected');
    $stored=$pdo->query("SELECT password FROM users WHERE id=$id")->fetchColumn();
    pw_check(inventory_password_is_hashed($stored)&&$stored!=='legacy-Plain-77','Legacy password not upgraded');
    pw_check(inventory_password_match($pdo,'users','SELECT * FROM users WHERE emp_id=?',[$emp],'legacy-Plain-77')!==null,'Upgraded hash rejected');
    $aemp='8'.random_int(1000000,9999999);$strong='Strong-Admin-Pass-'.bin2hex(random_bytes(3));
    $pdo->prepare('INSERT INTO admin(emp_id,name,password) VALUES (?,?,?)')->execute([$aemp,'pw-admin',inventory_password_hash($strong)]);
    pw_check(valid_admin_registration_secret($pdo,$strong),'Hashed Super Admin password does not unlock registration');
    pw_check(!valid_admin_registration_secret($pdo,inventory_password_hash($strong)),'Hash string itself unlocks registration');
    $src=file_get_contents(__DIR__.'/../login.php').file_get_contents(__DIR__.'/../super_admin_login.php').file_get_contents(__DIR__.'/../login_auth_helper.php').file_get_contents(__DIR__.'/../process_login.php');
    pw_check(!preg_match('/password\s*=\s*[?:]/i',$src),'Login still compares password in SQL');
    pw_check(!preg_match('/\$_SESSION\s*\+=/',$src),'Login keeps a previous session role');
    echo "PASS: hashing, legacy upgrade, company-bound login, registration secret via hashed password.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
