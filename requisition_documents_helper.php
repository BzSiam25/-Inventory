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
    if(!in_array($ext,['pdf','jpg','jpeg','png'],true))throw new InvalidArgumentException('Only PDF, JPG, JPEG and PNG documents are accepted.');
    $size=(int)$file['size'];if($size<=0||$size>20*1024*1024)throw new InvalidArgumentException('Each document must be nonempty and no larger than 20 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types=['pdf'=>['application/pdf'],'jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png']];
    if(!in_array($mime,$types[$ext],true))throw new InvalidArgumentException('Document contents do not match its PDF/image extension.');
    return ['original_name'=>pathinfo($name,PATHINFO_FILENAME),'ext'=>$ext,'mime'=>$mime,'size'=>$size,'tmp_name'=>$file['tmp_name']];
}
