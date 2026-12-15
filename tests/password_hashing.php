<?php
// Account passwords: hashed on save, legacy plaintext still signs in once and is upgraded.
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../admin_registration_helper.php';
require_once __DIR__.'/../login_auth_helper.php';
require_once __DIR__.'/../super_admin_account_helper.php';
function pw_check($ok,$m){if(!$ok)throw new RuntimeException($m);}
$h=inventory_password_hash('Correct-Horse-9');
pw_check(inventory_password_is_hashed($h)&&!inventory_password_is_hashed('plain123'),'Hash detection wrong');
pw_check(inventory_password_verify('Correct-Horse-9',$h)&&!inventory_password_verify('wrong',$h),'Hash verify wrong');
pw_check(inventory_password_verify('plain123','plain123')&&!inventory_password_verify('plain12','plain123')&&!inventory_password_verify('','')&&!inventory_password_verify($h,$h),'Legacy verify wrong');
$pdo->beginTransaction();
try{
    $emp='9'.random_int(1000000,9999999);
    $pdo->prepare("INSERT INTO employee_info(emp_id,name,company,designation,department) VALUES (?,?,'KTL','QA Officer','QA IT')")->execute([$emp,'pw-test']);
    $pdo->prepare("INSERT INTO admin(emp_id,name,password,role,factory_name) VALUES (?,?,?,'moderator','KTL')")->execute([$emp,'pw-test','legacy-Plain-77']);$id=(int)$pdo->lastInsertId();
    pw_check(inventory_password_match($pdo,'admin','SELECT * FROM admin WHERE emp_id=? AND factory_name=?',[$emp,'HO'],'legacy-Plain-77')===null,'Wrong company signed in');
    pw_check(inventory_password_match($pdo,'admin','SELECT * FROM admin WHERE emp_id=? AND factory_name=?',[$emp,'KTL'],'nope')===null,'Wrong password signed in');
    $row=inventory_password_match($pdo,'admin','SELECT * FROM admin WHERE emp_id=? AND factory_name=?',[$emp,'KTL'],'legacy-Plain-77');
    pw_check($row&&(int)$row['id']===$id,'Legacy password rejected');
    $stored=$pdo->query("SELECT password FROM admin WHERE id=$id")->fetchColumn();
    pw_check(inventory_password_is_hashed($stored)&&$stored!=='legacy-Plain-77','Legacy password not upgraded');
    pw_check(inventory_password_match($pdo,'admin','SELECT * FROM admin WHERE emp_id=?',[$emp],'legacy-Plain-77')!==null,'Upgraded hash rejected');
    $aemp=$emp;$strong='Strong-Admin-Pass-'.bin2hex(random_bytes(3));
    $pdo->prepare('INSERT INTO admin (emp_id,name,password,role) VALUES (?,?,?,\'super_admin\')')->execute([$aemp,'pw-admin',inventory_password_hash($strong)]);
    inventory_backfill_super_admin_details($pdo);
    $profiles = $pdo->prepare('SELECT role, factory_name, designation, department, module_permissions FROM admin WHERE emp_id=? ORDER BY super_identity DESC');
    $profiles->execute([$emp]);
    $details = $profiles->fetchAll(PDO::FETCH_ASSOC);
    pw_check($details[0] === ['role'=>'super_admin','factory_name'=>'HO','designation'=>'QA Officer','department'=>'QA IT','module_permissions'=>'["*"]'],
        'Super Admin details or unrestricted module marker were not populated');
    pw_check($details[1] === ['role'=>'moderator','factory_name'=>'KTL','designation'=>null,'department'=>null,'module_permissions'=>null],
        'The shared Employee ID caused the company account to be changed');
    pw_check(inventory_backfill_super_admin_details($pdo) === 0, 'Super Admin backfill was not repeatable');
    pw_check(valid_admin_registration_secret($pdo,$strong),'Hashed Super Admin password does not unlock registration');
    pw_check(!valid_admin_registration_secret($pdo,inventory_password_hash($strong)),'Hash string itself unlocks registration');
    pw_check(!valid_admin_registration_secret($pdo,'legacy-Plain-77'),'Company password unlocks Super Admin registration');
    $read = static function (string $sql, array $params) use ($pdo): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };
    pw_check(inventory_login_super_admin($pdo,$emp,$strong,$read),'Super Admin could not sign in with a shared Employee ID');
    pw_check(!inventory_login_company_user($pdo,$emp,$strong,'KTL','moderator',$read),'Super Admin password signed into the company account');
    pw_check(!inventory_login_super_admin($pdo,$emp,'legacy-Plain-77',$read),'Company account signed in as Super Admin');
    pw_check(!inventory_login_company_user($pdo,$emp,'legacy-Plain-77','KTL','admin',$read),'Moderator signed in with the Company Admin role');
    pw_check(inventory_login_company_user($pdo,$emp,'legacy-Plain-77','KTL','moderator',$read),'Moderator could not sign in with a shared Employee ID');
    pw_check($_SESSION['auth_source']==='company' && $_SESSION['role']==='moderator' && !is_super_admin(),'Company sign-in inherited Super Admin access');
    $src=file_get_contents(__DIR__.'/../login.php').file_get_contents(__DIR__.'/../super_admin_login.php').file_get_contents(__DIR__.'/../login_auth_helper.php').file_get_contents(__DIR__.'/../process_login.php');
    pw_check(!preg_match('/password\s*=\s*[?:]/i',$src),'Login still compares password in SQL');
    pw_check(!preg_match('/\$_SESSION\s*\+=/',$src),'Login keeps a previous session role');
    echo "PASS: hashing, legacy upgrade, company-bound login, registration secret via hashed password.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
