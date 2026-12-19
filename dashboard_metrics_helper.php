<?php
function dashboard_office_metrics($pdo,array $companies,bool $includeEmployees=true):array{
 $result=[];$lookup=[];foreach($companies as $code=>$name){$result[$code]=['assets'=>0,'returned'=>0,'employees'=>0];$lookup[strtolower(trim($code))]=$code;$lookup[strtolower(trim($name))]=$code;}
 $q=$pdo->query('SELECT company_code,location,present_condition,transfer_flag,custom_fields FROM assets WHERE delete_flag=0 AND scrap_flag=0');
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $asset){$location=trim($asset['location']??'');$owner=isset($result[$location])?$location:($lookup[strtolower(trim($asset['company_code']??''))]??null);if(!$owner)continue;if((int)$asset['transfer_flag']!==0&&!isset($result[$location]))continue;
  $f=json_decode($asset['custom_fields']??'{}',true)?:[];
  if(in_array($f['return_stock']['state']??'',['available','repair'],true))$result[$owner]['returned']++;
  elseif(($f['allocation_scope']??'')!=='stock'&&(strcasecmp(trim($asset['present_condition']??''),'In Stock')!==0||trim($f['existing_user']??$f['existing_user_name']??'')!==''))$result[$owner]['assets']++;
 }
 if(!$includeEmployees)return $result;
 foreach($pdo->query('SELECT company,COUNT(*) n FROM employee_info GROUP BY company')->fetchAll(PDO::FETCH_ASSOC) as $row){$owner=$lookup[strtolower(trim($row['company']??''))]??null;if($owner)$result[$owner]['employees']+=(int)$row['n'];}
 return $result;
}
