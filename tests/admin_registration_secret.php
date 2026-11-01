<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../admin_registration_helper.php';
if(defined('ADMIN_SECRET_KEY')&&ADMIN_SECRET_KEY!==''&&!valid_admin_registration_secret($pdo,ADMIN_SECRET_KEY))throw new RuntimeException('Dashboard master key rejected');
if(defined('ADMIN_BACKUP_SECRET_KEY')&&ADMIN_BACKUP_SECRET_KEY!==''&&!valid_admin_registration_secret($pdo,ADMIN_BACKUP_SECRET_KEY))throw new RuntimeException('Backup key rejected');
if(valid_admin_registration_secret($pdo,'')||valid_admin_registration_secret($pdo,'invalid-test-'.bin2hex(random_bytes(16))))throw new RuntimeException('Invalid key accepted');
$source=file_get_contents(__DIR__.'/../register.php');if(strpos($source,"val === 'Configured by your administrator'")!==false)throw new RuntimeException('Placeholder key check still present');
echo "PASS: configured dashboard/backup keys validate; blank/wrong keys reject; no client-side placeholder check. No accounts created or modified.\n";
