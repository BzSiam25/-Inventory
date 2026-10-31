<?php
require __DIR__.'/../requisition_documents_helper.php';
$files=requisition_document_files(['name'=>['one.pdf','two.png'],'tmp_name'=>['a','b'],'error'=>[0,0],'size'=>[10,20]]);
if(count($files)!==2||$files[1]['name']!=='two.png')throw new RuntimeException('Multiple documents not normalized');
if(count(requisition_document_files(['name'=>'old.pdf','tmp_name'=>'x','error'=>0,'size'=>10]))!==1)throw new RuntimeException('Legacy upload broken');
if(requisition_document_files(['name'=>'','error'=>4])!==[])throw new RuntimeException('Empty upload not ignored');
try{requisition_document_files(['name'=>array_fill(0,11,'a.pdf'),'error'=>array_fill(0,11,0)]);throw new RuntimeException('File limit ignored');}catch(InvalidArgumentException $e){}
$temp=tempnam(sys_get_temp_dir(),'receipt-test-');try{
file_put_contents($temp,"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
$file=['name'=>'invoice.pdf','tmp_name'=>$temp,'error'=>0,'size'=>filesize($temp)];
if(requisition_document_validate($file)['mime']!=='application/pdf')throw new RuntimeException('PDF validation failed');
foreach([array_merge($file,['size'=>0]),array_merge($file,['size'=>21*1024*1024]),array_merge($file,['name'=>'invoice.png']),array_merge($file,['error'=>1])] as $bad){try{requisition_document_validate($bad);throw new RuntimeException('Invalid document accepted');}catch(InvalidArgumentException $e){}}
}finally{unlink($temp);}
echo "PASS: multiple/legacy files, ten-file limit, MIME matching, empty/oversized/error rejection.\n";
