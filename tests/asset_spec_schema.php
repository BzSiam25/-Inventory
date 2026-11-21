<?php
require __DIR__.'/../asset_spec_schema.php';
$expected=['Laptop'=>['brand_model','processor','ram','display_size','nv','ssd','hdd'],'RF Laptop'=>['brand_model','processor','ram','display_size','nv','ssd','hdd'],'Desktop-PC'=>['brand_model','motherboard','processor','ram','ssd','hdd'],'Printer'=>['brand_model','specification','type','color_bw','toner_cartiage'],'Router and AP'=>['mode','brand_model','specification']];
foreach($expected as $category=>$keys){if(array_keys(asset_spec_fields($category))!==$keys)throw new Exception($category.' Add Asset fields mismatch');}
foreach(['Scanner','Server','Switch','CCTV Camera','DVR-NVR','Photocopier','Projector','PABX','Attendance Device','Accessories and Others','Unknown Category'] as $category)if(array_keys(asset_spec_fields($category))!==['brand_model','specification'])throw new Exception($category.' fields mismatch');
if(PHP_SAPI==='cli' && in_array('--json',$argv??[]))echo json_encode(array_combine(['Laptop','Printer','Scanner','Mouse','Switch'],array_map('asset_spec_fields',['Laptop','Printer','Scanner','Mouse','Switch'])));
else echo "PASS: category fields match Add Asset forms, including RF Laptop and fallback categories.\n";
