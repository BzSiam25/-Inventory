<?php
// Normalize old single-file and new multiple-file receipt uploads.
function requisition_document_files(array $upload): array {
    if (!isset($upload['name'])) return [];
    if (!is_array($upload['name'])) return (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) ? [] : [$upload];
    $files=[];
    foreach ($upload['name'] as $index=>$name) {
        $file=['name'=>$name,'tmp_name'=>$upload['tmp_name'][$index]??'','error'=>$upload['error'][$index]??UPLOAD_ERR_NO_FILE,'size'=>$upload['size'][$index]??0];
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) $files[]=$file;
    }
    if(count($files)>10)throw new InvalidArgumentException('Select at most 10 documents per receipt.');
    return $files;
}
function requisition_document_validate(array $file): array {
    if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Document upload failed. Please check file size and try again.');
    $name=basename($file['name']);$ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    if(!in_array($ext,['pdf','jpg','jpeg','png','webp'],true))throw new InvalidArgumentException('Only PDF, JPG, JPEG and PNG documents are accepted.');
    $size=(int)$file['size'];if($size<=0||$size>20*1024*1024)throw new InvalidArgumentException('Each document must be nonempty and no larger than 20 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types=['pdf'=>['application/pdf'],'jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'webp'=>['image/webp']];
    if(!in_array($mime,$types[$ext],true))throw new InvalidArgumentException('Document contents do not match its PDF/image extension.');
    return ['original_name'=>pathinfo($name,PATHINFO_FILENAME),'ext'=>$ext,'mime'=>$mime,'size'=>$size,'tmp_name'=>$file['tmp_name']];
}

function store_requisition_receipt_documents(array $shipment_upload,array $vendor_files,array $vendor_lines,array $recv_qtys):array {
    $documents=[];
    try {
        $validated=[];
        foreach(requisition_document_files($shipment_upload) as $file) $validated[]=requisition_document_validate($file);
        $vendor_upload=$vendor_files;
        foreach(($vendor_upload['name']??[]) as $item_id=>$lines){
            foreach($lines as $line_index=>$names){
                if((!isset($vendor_lines[$item_id][$line_index])&&!($line_index==='single'&&empty($vendor_lines[$item_id])))||(int)($recv_qtys[$item_id]??0)<1)throw new InvalidArgumentException('Invoice upload has no active vendor receipt.');
                $upload=[];foreach(['name','tmp_name','error','size'] as $key)$upload[$key]=$vendor_upload[$key][$item_id][$line_index]??[];
                foreach(requisition_document_files($upload) as $file){$checked=requisition_document_validate($file);$checked['vendor_key']=$item_id.':'.$line_index;$validated[]=$checked;}
            }
        }
        $dir=__DIR__.'/uploads/requisition_docs/';
        if($validated&&!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Cannot create document directory.');
        if($validated&&!file_exists($dir.'index.html'))file_put_contents($dir.'index.html','');
        if($validated&&!file_exists($dir.'.htaccess'))file_put_contents($dir.'.htaccess',"Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|exe|sh|pl|cgi)$\">\nRequire all denied\n</FilesMatch>");
        foreach($validated as $file){
            $stored='payslip_'.bin2hex(random_bytes(16)).'.'.$file['ext'];
            if(!move_uploaded_file($file['tmp_name'],$dir.$stored))throw new RuntimeException('Failed to save an uploaded document.');
            $documents[]=['payment_slip_path'=>'uploads/requisition_docs/'.$stored,'payment_slip_original_name'=>$file['original_name'],'payment_slip_mime'=>$file['mime'],'payment_slip_size'=>$file['size'],'payment_slip_ext'=>$file['ext'],'vendor_key'=>$file['vendor_key']??null];
        }

        return $documents;
    }catch(Throwable $e){foreach($documents as $document)@unlink(__DIR__.'/'.$document['payment_slip_path']);throw $e;}
}
function cleanup_unlinked_receipt_documents(PDO $pdo,array $documents):void {
    // Exact decoded comparisons also work on deployments with differing JSON_CONTAINS semantics.
    $invoicePaths=[];
    try{foreach($pdo->query('SELECT documents FROM requisition_invoices')->fetchAll(PDO::FETCH_COLUMN) as $json)foreach(json_decode($json,true,512,JSON_THROW_ON_ERROR)?:[] as $doc)if(!empty($doc['payment_slip_path']))$invoicePaths[$doc['payment_slip_path']]=true;}
    catch(PDOException $error){if(($error->errorInfo[1]??0)!==1146)throw $error;}
    foreach($documents as $document){
        $path=$document['payment_slip_path'];if(isset($invoicePaths[$path]))continue;
        $query=$pdo->prepare('SELECT COUNT(*) FROM stock_in_documents WHERE file_path=?');$query->execute([$path]);if($query->fetchColumn())continue;
        @unlink(__DIR__.'/'.$path);
    }
}
