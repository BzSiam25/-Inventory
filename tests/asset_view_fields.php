<?php
require __DIR__.'/../asset_view_fields_helper.php';
$row=['item_name'=>'Printer','existing_user_id'=>'123','existing_user'=>'<script>alert(1)</script>','existing_section'=>'IT','existing_company'=>'HO','assigned_department'=>'Accounts','id'=>999,'emp_id'=>'private','delete_flag'=>0];
$fields=asset_view_form_fields(dirname(__DIR__).'/printer.php',[$row]);$names=array_column($fields,'name');
foreach(['existing_user_id','existing_section','existing_company','assigned_department'] as $key)if(!in_array($key,$names,true))throw new Exception('Missing '.$key);
foreach(['id','emp_id','delete_flag'] as $key)if(in_array($key,$names,true))throw new Exception('Internal field exposed');
file_put_contents(__DIR__.'/../test-results/asset-view-fields.json',json_encode($fields));echo "PASS: saved form fields retained; internal metadata excluded.\n";
