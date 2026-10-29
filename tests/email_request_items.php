<?php
require __DIR__.'/../email_requisition_items_helper.php';
$items=normalize_email_request_items(['suggested_email'=>['test.one','test.two'],'group_access'=>['IT','Finance'],'justification'=>['Work','Team'],'email_item_id'=>[5,0]]);
if(count($items)!==2||$items[0]['id']!==5||$items[1]['suggested_email']!=='test.two')throw new RuntimeException('Multiple email rows lost');
foreach([['suggested_email'=>['a','a@purbanigroup.com'],'justification'=>['x','y']],['suggested_email'=>[''],'justification'=>['x']],['suggested_email'=>['a'],'justification'=>['']]] as $input){$rejected=false;try{normalize_email_request_items($input);}catch(InvalidArgumentException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('Invalid email rows accepted');}
$legacy=normalize_email_request_items(['suggested_email'=>'legacy','group_access'=>'IT','justification'=>'Work']);if(count($legacy)!==1)throw new RuntimeException('Legacy scalar input broken');
echo "PASS: multiple email rows, existing IDs, duplicate/required validation and legacy input.\n";
