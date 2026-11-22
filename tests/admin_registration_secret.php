<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../admin_registration_helper.php';
foreach(['ADMIN_SECRET_KEY','ADMIN_BACKUP_SECRET_KEY'] as $key){$k=defined($key)?(string)constant($key):'';if($k==='')continue;
    $ok=valid_admin_registration_secret($pdo,$k);
    if(admin_registration_secret_is_strong($k)&&!$ok)throw new RuntimeException($key.' rejected');
    if(!admin_registration_secret_is_strong($k)&&$ok)throw new RuntimeException($key.' is weak but still unlocks Super Admin registration');}
foreach(['admin123','pgadmin','123','123456','2026'] as $weak)if(valid_admin_registration_secret($pdo,$weak))throw new RuntimeException('Weak key accepted: '.$weak);
if(valid_admin_registration_secret($pdo,'')||valid_admin_registration_secret($pdo,'invalid-test-'.bin2hex(random_bytes(16))))throw new RuntimeException('Invalid key accepted');
$source=file_get_contents(__DIR__.'/../register.php');if(strpos($source,"val === 'Configured by your administrator'")!==false)throw new RuntimeException('Placeholder key check still present');
echo "PASS: strong configured keys validate; weak/default keys reject; blank/wrong keys reject; no client-side placeholder check. No accounts created or modified.\n";
