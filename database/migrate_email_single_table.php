<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/config.php';
try{
 $tables=[];foreach(['email_requisition','email_requisition_items','email_requisition_beneficiaries'] as $name){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$name]);if($q->fetchColumn())$tables[]=$name;}
 if(!in_array('email_requisition',$tables,true))throw new RuntimeException('Email parent table missing.');
 $backup="-- Email requisition single-table migration backup\nSET FOREIGN_KEY_CHECKS=0;\n";
 foreach($tables as $name){$ddl=$pdo->query('SHOW CREATE TABLE '.$name)->fetch(PDO::FETCH_NUM)[1];$backup.="DROP TABLE IF EXISTS `$name`;\n$ddl;\n";foreach($pdo->query('SELECT * FROM '.$name)->fetchAll(PDO::FETCH_ASSOC) as $row)$backup.='INSERT INTO `'.$name.'` (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_map(static fn($v)=>$v===null?'NULL':$pdo->quote((string)$v),array_values($row))).");\n";}
 $backup.="SET FOREIGN_KEY_CHECKS=1;\n";$path=__DIR__.'/backups/email-single-table-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql';if(file_put_contents($path,$backup,LOCK_EX)!==strlen($backup))throw new RuntimeException('Backup failed.');
 require_once dirname(__DIR__).'/email_requisition_storage.php';ensure_email_requisition_storage($pdo);
 if($pdo->query('SELECT COUNT(*) FROM (SELECT requisition_id FROM email_requisition GROUP BY requisition_id HAVING COUNT(*)>1) d')->fetchColumn())throw new RuntimeException('Duplicate request numbers found. Old tables retained.');
 $pdo->beginTransaction();$requests=$pdo->query('SELECT * FROM email_requisition ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);$totalItems=0;$totalPeople=0;$totalEvents=0;
 foreach($requests as $parent){$req=$parent['requisition_id'];$items=null;$people=null;$events=null;
  if(in_array('email_requisition_items',$tables,true)){$q=$pdo->prepare('SELECT * FROM email_requisition_items WHERE requisition_id=? ORDER BY id');$q->execute([$req]);$items=$q->fetchAll(PDO::FETCH_ASSOC);}
  if(in_array('email_requisition_beneficiaries',$tables,true)){$q=$pdo->prepare('SELECT * FROM email_requisition_beneficiaries WHERE requisition_id=? ORDER BY id');$q->execute([$req]);$people=$q->fetchAll(PDO::FETCH_ASSOC);}
  if($parent['items_json']===null){$items=$items?:email_storage_items($pdo,$req);foreach($items as &$item)$item['fulfillment_details']??=null;unset($item);}elseif($items!==null&&$items&&json_decode($parent['items_json'],true)!=$items)throw new RuntimeException('Email item storage differs. Old tables retained.');else $items=json_decode($parent['items_json'],true);
  if($parent['beneficiaries_json']===null)$people=$people?:email_storage_people($pdo,$req);elseif($people!==null&&$people&&json_decode($parent['beneficiaries_json'],true)!=$people)throw new RuntimeException('Beneficiary storage differs. Old tables retained.');else $people=json_decode($parent['beneficiaries_json'],true);
  if($parent['progress_history_json']===null){$q=$pdo->prepare("SELECT id,emp_id,user_name,created_at,description FROM user_logs WHERE action_type='Email Progress' AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(description),description,'{}'),'$.requisition_id'))=? ORDER BY id");$q->execute([$req]);$events=$q->fetchAll(PDO::FETCH_ASSOC);}else $events=json_decode($parent['progress_history_json'],true);
  $json=array_map(static fn($v)=>json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),[$items,$people,$events]);
  $pdo->prepare('UPDATE email_requisition SET items_json=?,beneficiaries_json=?,progress_history_json=? WHERE id=?')->execute([...$json,$parent['id']]);
  $q=$pdo->prepare('SELECT items_json,beneficiaries_json,progress_history_json FROM email_requisition WHERE id=?');$q->execute([$parent['id']]);$saved=$q->fetch(PDO::FETCH_NUM);foreach($saved as $i=>$value)if(json_decode($value,true)!==json_decode($json[$i],true))throw new RuntimeException('Migration verification failed. Old tables retained.');
  $totalItems+=count($items);$totalPeople+=count($people);$totalEvents+=count($events);
 }
 foreach(['email_requisition_items','email_requisition_beneficiaries'] as $name)if(in_array($name,$tables,true)&&$pdo->query("SELECT COUNT(*) FROM $name c LEFT JOIN email_requisition r ON BINARY r.requisition_id=BINARY c.requisition_id WHERE r.id IS NULL")->fetchColumn())throw new RuntimeException('Orphan records found. Old tables retained.');
 $pdo->commit();
 foreach(['email_requisition_items','email_requisition_beneficiaries'] as $name)if(in_array($name,$tables,true))$pdo->exec('DROP TABLE '.$name);
 // Retire only unused empty legacy fields; non-empty data stays intact.
 $columns=$pdo->query('SHOW COLUMNS FROM email_requisition')->fetchAll(PDO::FETCH_COLUMN);$removed=[];
 foreach(['serial_no','user_name','user_id','email_id'] as $column)if(in_array($column,$columns,true)&&!(int)$pdo->query("SELECT COUNT(*) FROM email_requisition WHERE `$column` IS NOT NULL AND TRIM(CAST(`$column` AS CHAR))<>''")->fetchColumn()){$pdo->exec('ALTER TABLE email_requisition DROP COLUMN `'.$column.'`');$removed[]=$column;}
 echo 'Migrated '.count($requests)." requests, $totalItems email items, $totalPeople beneficiaries, $totalEvents progress events. One email requisition table remains. Empty legacy columns removed: ".implode(', ',$removed).'. Backup: '.basename($path)."\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,($e instanceof PDOException?'Database migration failed; old data backup preserved.':$e->getMessage())."\n");exit(1);}
