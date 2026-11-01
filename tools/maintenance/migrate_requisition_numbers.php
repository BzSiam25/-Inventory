<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
chdir(dirname(__DIR__,2));require 'config.php';ensure_requisition_number_schema($pdo);
$apply=in_array('--apply',$argv,true);$quote=fn($name)=>'`'.str_replace('`','``',$name).'`';
$pdo->beginTransaction();try{
 $map=[];foreach(['product_requisition'=>'Requisition','email_requisition'=>'Email'] as $table=>$type){$rows=$pdo->query("SELECT id,requisition_id,company_name,req_date,created_at FROM $table ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);if(count($rows)!==count(array_unique(array_column($rows,'requisition_id'))))throw new RuntimeException('Duplicate parent requisition IDs require investigation before renumbering.');$map+=plan_requisition_numbers($rows,$type);}
 $changes=[];$counts=[];$schemas=[];
 foreach($pdo->query('SHOW TABLE STATUS')->fetchAll(PDO::FETCH_ASSOC) as $table){
   $name=$table['Name'];if(!$table['Engine']||in_array($name,['requisition_number_aliases','requisition_number_sequences'],true))continue;
   $columns=$pdo->query('SHOW COLUMNS FROM '.$quote($name))->fetchAll(PDO::FETCH_ASSOC);$pk=[];$text=[];foreach($columns as $c){if($c['Key']==='PRI')$pk[]=$c['Field'];if(preg_match('/char|text/i',$c['Type'])&&!preg_match('/file|path|stored|original/i',$c['Field']))$text[]=$c['Field'];}if(!$pk||!$text||!$map)continue;
   $fields=array_values(array_unique(array_merge($pk,$text)));$rows=$pdo->query('SELECT '.implode(',',array_map($quote,$fields)).' FROM '.$quote($name).($table['Engine']==='InnoDB'?' FOR UPDATE':''))->fetchAll(PDO::FETCH_ASSOC);
   foreach($rows as $row){$before=[];$after=[];foreach($text as $field){if(!is_string($row[$field]))continue;$new=replace_requisition_references($row[$field],$map);if($new!==$row[$field]){$before[$field]=$row[$field];$after[$field]=$new;}}
    if(!$after)continue;if($table['Engine']!=='InnoDB')throw new RuntimeException('Referenced rows in '.$name.' use '.$table['Engine'].'. Convert that table to InnoDB before applying this transactional migration.');
    $key=array_intersect_key($row,array_flip($pk));$changes[]=['table'=>$name,'key'=>$key,'before'=>$before,'after'=>$after];$counts[$name]=($counts[$name]??0)+1;
   }
   if(isset($counts[$name]))$schemas[$name]=$pdo->query('SHOW CREATE TABLE '.$quote($name))->fetch(PDO::FETCH_NUM)[1];
 }
 echo json_encode(['renumber_count'=>count($map),'mapping'=>$map,'affected_rows'=>$counts],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
 if(!$apply){$pdo->rollBack();echo "Dry run only. Use --apply to archive originals and migrate.\n";exit;}
 $folder='database/backups';if(!is_dir($folder))mkdir($folder,0700,true);$backup=$folder.'/requisition-numbering-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
 $archive=['database'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'created_at'=>date(DATE_ATOM),'mapping'=>$map,'schemas'=>$schemas,'changes'=>$changes];if(file_put_contents($backup,json_encode($archive,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Backup failed; no records changed.');
 foreach($changes as $change){$set=[];$where=[];$params=[];foreach($change['after'] as $field=>$value){$set[]=$quote($field).'=?';$params[]=$value;}foreach($change['key'] as $field=>$value){$where[]=$quote($field).'=?';$params[]=$value;}$pdo->prepare('UPDATE '.$quote($change['table']).' SET '.implode(',',$set).' WHERE '.implode(' AND ',$where))->execute($params);}
 foreach($map as $old=>$new){$q=$pdo->prepare('SELECT new_id FROM requisition_number_aliases WHERE old_id=?');$q->execute([$old]);$existing=$q->fetchColumn();if($existing&&$existing!==$new)throw new RuntimeException('Alias conflict; migration rolled back.');$pdo->prepare('INSERT IGNORE INTO requisition_number_aliases(old_id,new_id) VALUES(?,?)')->execute([$old,$new]);}
 // Seed counters from every existing canonical number, including prior migrations.
 foreach(['product_requisition'=>'Requisition','email_requisition'=>'Email'] as $table=>$type){foreach($pdo->query("SELECT requisition_id FROM $table")->fetchAll(PDO::FETCH_COLUMN) as $id){if(!preg_match('/^([A-Z0-9_]+)-'.preg_quote($type,'/').'-([0-9]{4})-([0-9]+)$/D',$id,$m))throw new RuntimeException('A parent number still uses the old format.');$pdo->prepare('INSERT INTO requisition_number_sequences(company_code,request_type,request_year,last_number) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number))')->execute([$m[1],$type,(int)$m[2],(int)$m[3]]);}}
 $pdo->commit();echo 'Migration committed. Original values archived at '.$backup.PHP_EOL;
 // Add unique guards only after the data transaction is committed.
 foreach(['product_requisition','email_requisition'] as $table){$indexes=$pdo->query('SHOW INDEX FROM '.$quote($table))->fetchAll(PDO::FETCH_ASSOC);$unique=false;foreach($indexes as $index)if(!$index['Non_unique']&&$index['Column_name']==='requisition_id')$unique=true;if(!$unique)$pdo->exec('ALTER TABLE '.$quote($table).' ADD UNIQUE INDEX uq_yearly_requisition_id(requisition_id)');}
 echo "Unique-number guards verified. Document file paths and files were preserved.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
