<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../config.php';
$apply=in_array('--apply',$argv,true);$tables=[];
foreach(['branch_stocks','stock_in','stock_out'] as $table){$q=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);if($q->fetchColumn()!=='InnoDB')$tables[]=$table;}
if(!$apply){echo count($tables)." stock table(s) need InnoDB for atomic receiving. Use --apply after backup.\n";exit;}
if(!$tables){echo "Stock tables already support transactions.\n";exit;}
$backup=[];
function receiving_rows(PDO $pdo,string $table): array {$rows=$pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));return $rows;}
foreach($tables as $table)$backup[$table]=['schema'=>$pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1],'rows'=>receiving_rows($pdo,$table)];
$dir=__DIR__.'/../../database/backups';if(!is_dir($dir))mkdir($dir,0700,true);
$path=$dir.'/receiving-transactions-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
if(file_put_contents($path,json_encode($backup,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Backup failed. No tables changed.');
foreach($tables as $table){$pdo->exec("ALTER TABLE `$table` ENGINE=InnoDB");if(receiving_rows($pdo,$table)!==$backup[$table]['rows'])throw new RuntimeException('Table verification differs; inspect backup and concurrent activity.');echo "$table: InnoDB enabled; all rows verified unchanged.\n";}
echo "Private backup saved under database/backups.\n";
