<?php
require_once __DIR__.'/requisition_vendor_helper.php';
require_once __DIR__.'/requisition_documents_helper.php';
function build_due_receipt_entries(array $entries,int $item_id,int $due,array $uploads,array $companies,callable $allowed,array $saved_invoices=[]):array {
    if(!$entries||count($entries)>50)throw new InvalidArgumentException('Add between 1 and 50 receiving entries.');
    $lines=[];$files=['name'=>[],'tmp_name'=>[],'error'=>[],'size'=>[]];$sum=0;$seen=[];
    foreach($entries as $index=>$entry){
        if(!is_array($entry)||!ctype_digit((string)$index))throw new InvalidArgumentException('Invalid receiving entry.');
        $date=trim((string)($entry['date']??''));$parsed=DateTime::createFromFormat('!Y-m-d',$date);
        if(!$parsed||$parsed->format('Y-m-d')!==$date||$date>date('Y-m-d'))throw new InvalidArgumentException('Every entry needs a valid receiving date, not in the future.');
        $invoice=trim((string)($entry['invoice']??''));$vendor=trim((string)($entry['vendor']??''));$company=trim((string)($entry['company']??''));
        $invoice_id=(int)($entry['invoice_id']??0);$saved=null;
        if($invoice_id){foreach($saved_invoices as $candidate)if((int)$candidate['id']===$invoice_id)$saved=$candidate;
            if(!$saved||empty($saved['items'][$item_id]))throw new InvalidArgumentException('Choose a saved invoice covering this product.');
            $vendor=$saved['vendor_name'];$invoice=$saved['invoice_no'];
        }

        if($invoice===''||$vendor===''||strlen($invoice)>255||strlen($vendor)>255)throw new InvalidArgumentException('Every entry needs a challan/invoice number and supplier/vendor.');
        if(!isset($companies[$company])||!$allowed($company))throw new InvalidArgumentException('Select an authorized target branch for every entry.');
        $qty=filter_var($entry['quantity']??null,FILTER_VALIDATE_INT);
        if($qty===false||$qty<1)throw new InvalidArgumentException('Each entry needs a positive whole quantity.');$sum+=$qty;
        if($sum>$due)throw new InvalidArgumentException('Total receiving quantity exceeds the remaining due balance.');
        if($saved&&$qty>(int)$saved['items'][$item_id]['remaining'])throw new InvalidArgumentException('Saved invoice has insufficient remaining quantity. Reuse its remaining-quantity action or choose another invoice.');
        $price=$entry['unit_price']??'';
        if($price===''&&$saved)$price=$saved['items'][$item_id]['last_receipt']['unit_price']??'';
        if($price===''||!is_numeric($price)||!is_finite((float)$price)||(float)$price<0||(float)$price>99999999.99)throw new InvalidArgumentException('Unit price is required and must be a valid non-negative amount.');
        $serial=trim((string)($entry['serial']??''));if($serial==='')throw new InvalidArgumentException('Product Serial Number is required for every entry.');
        foreach(requisition_unit_serials($serial,$qty) as $sn){$key=strtolower($sn);if(isset($seen[$key]))throw new InvalidArgumentException('A product serial number cannot appear in multiple receiving entries.');$seen[$key]=true;}
        $upload=[];foreach(array_keys($files) as $field)$upload[$field]=$uploads[$field][$index]??[];
        if(!$saved&&!requisition_document_files($upload))throw new InvalidArgumentException('Upload a challan/invoice document for every entry.');
        foreach(array_keys($files) as $field)$files[$field][$item_id][$index]=$upload[$field];
        $lines[$index]=['quantity'=>$qty,'vendor'=>$vendor,'invoice'=>$invoice,'unit_price'=>(float)$price,'serial'=>$serial,'receiving_date'=>$date,'company_code'=>$company,'invoice_id'=>$invoice_id,'invoice_coverage'=>$entry['invoice_coverage']??$qty];
    }
    $first=reset($lines);
    return ['receiving_now'=>[$item_id=>$sum],'vendor_files'=>$files,'metadata'=>['vendor_lines'=>[$item_id=>$lines],'challan_no'=>$first['invoice'],'purchase_from'=>$first['vendor'],'company_code'=>$first['company_code'],'sr_date'=>$first['receiving_date'],'comments'=>'','entry_fields_validated'=>true,'payment_documents'=>[]]];
}
