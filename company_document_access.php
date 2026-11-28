<?php
/** Resolve documents through company-scoped records, including a transferred asset's saved invoice. */
function inventory_find_company_document($pdo,string $path): ?array {
    $path=ltrim(str_replace('\\','/',$path),'/');
    if(!preg_match('~^uploads/(?:requisition_docs|stock_in_docs|stock_documents|receipts|it_clearance_docs)/[^/]+$~D',$path))return null;
    if(str_starts_with($path,'uploads/it_clearance_docs/')){
        try{
            $q=$pdo->prepare("SELECT id,file_path,original_file_name,stored_file_name,file_extension,mime_type,company_code FROM it_clearance_documents WHERE file_path=? AND status='active' LIMIT 1");
            $q->execute([$path]);
            if($doc=$q->fetch(PDO::FETCH_ASSOC))return $doc;
        }catch(Throwable $e){}
        return null;
    }
    $q=$pdo->prepare("SELECT d.*,s.company_code FROM stock_in_documents d JOIN stock_in s ON s.id=d.stock_in_id WHERE d.file_path=? AND d.status='active' LIMIT 1");$q->execute([$path]);
    if($doc=$q->fetch(PDO::FETCH_ASSOC))return $doc;
    $match=function($value)use(&$match,$path){
        if(is_string($value)){if($value===$path)return ['payment_slip_path'=>$path];$json=json_decode($value,true);return is_array($json)?$match($json):null;}
        if(!is_array($value))return null;
        if(($value['payment_slip_path']??'')===$path)return $value;
        foreach($value as $entry)if($found=$match($entry))return $found;
        return null;
    };
    $needle='%'.basename($path).'%';
    foreach([
        ['assets','custom_fields','company_code'],['requisition_invoices','documents',null],
        ['service_requisitions','receipts_json','company_code'],['product_requisition','payment_slip_path','company_name'],
        ['requisition_vendor_receipts','document_path','company_code'],['asset_repairs','receipt_file',null],
    ] as [$table,$column,$company]){
        $q=$pdo->prepare("SELECT `$column` document".($company?",`$company` company_code":'')." FROM `$table` WHERE `$column` LIKE ?");$q->execute([$needle]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if($saved=$match($row['document']))return [
            'file_path'=>$path,'original_file_name'=>$saved['payment_slip_original_name']??basename($path),
            'file_extension'=>$saved['payment_slip_ext']??pathinfo($path,PATHINFO_EXTENSION),
            'mime_type'=>$saved['payment_slip_mime']??'','company_code'=>$row['company_code']??get_user_company(),
        ];
    }
    return null;
}
