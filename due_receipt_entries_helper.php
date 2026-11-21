<?php
require_once __DIR__.'/requisition_vendor_helper.php';
require_once __DIR__.'/asset_spec_schema.php';
require_once __DIR__.'/requisition_documents_helper.php';
function build_due_receipt_entries(array $entries,int $item_id,int $due,array $uploads,array $companies,callable $allowed,array $saved_invoices=[],array $specFields=[]):array {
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
        if(array_key_exists('unit_serials',$entry)){
            if(!is_array($entry['unit_serials'])||count($entry['unit_serials'])!==$qty)throw new InvalidArgumentException('Enter one hardware serial for every unit of the selected product.');
            $serials=[];foreach($entry['unit_serials'] as $unitSerial){if(!is_scalar($unitSerial)||trim((string)$unitSerial)===''||preg_match('/[,;\r\n\x{FF0C}\x{060C}]/u',(string)$unitSerial))throw new InvalidArgumentException('Enter a single hardware serial in each unit box.');$serials[]=trim((string)$unitSerial);}
            $entry['serial']=implode(', ',$serials);
        }
        $serial=trim((string)($entry['serial']??''));if($serial==='')throw new InvalidArgumentException('Product Serial Number is required for every entry.');
        foreach(requisition_unit_serials($serial,$qty) as $sn){$key=strtolower($sn);if(isset($seen[$key]))throw new InvalidArgumentException('A product serial number cannot appear in multiple receiving entries.');$seen[$key]=true;}
        $upload=[];foreach(array_keys($files) as $field)$upload[$field]=$uploads[$field][$index]??[];
        if(!$saved&&!requisition_document_files($upload))throw new InvalidArgumentException('Upload a challan/invoice document for every entry.');
        foreach(array_keys($files) as $field)$files[$field][$item_id][$index]=$upload[$field];
        if(isset($entry['specification'])&&!is_scalar($entry['specification']))throw new InvalidArgumentException('Enter a valid product specification.');
        $spec=trim((string)($entry['specification']??''));
        if(mb_strlen($spec)>4000)throw new InvalidArgumentException('Product specification must be within 4000 characters.');
        $rep_war=trim((string)($entry['replacement_warranty']??''));
        $ser_war=trim((string)($entry['service_warranty']??''));
        if(mb_strlen($rep_war)>100)throw new InvalidArgumentException('Replacement warranty must be within 100 characters.');
        if(mb_strlen($ser_war)>100)throw new InvalidArgumentException('Service warranty must be within 100 characters.');
        $unitSpecs=array_key_exists('unit_specs',$entry)?validate_unit_specs($entry['unit_specs'],$qty,$specFields):null;
        $lines[$index]=['quantity'=>$qty,'vendor'=>$vendor,'invoice'=>$invoice,'unit_price'=>(float)$price,'specification'=>$spec,'serial'=>$serial,'receiving_date'=>$date,'company_code'=>$company,'invoice_id'=>$invoice_id,'invoice_coverage'=>$entry['invoice_coverage']??$qty,'replacement_warranty'=>$rep_war,'service_warranty'=>$ser_war];
        if($unitSpecs!==null)$lines[$index]['unit_specs']=$unitSpecs;
    }
    $first=reset($lines);
    return ['receiving_now'=>[$item_id=>$sum],'vendor_files'=>$files,'metadata'=>['vendor_lines'=>[$item_id=>$lines],'challan_no'=>$first['invoice'],'purchase_from'=>$first['vendor'],'company_code'=>$first['company_code'],'sr_date'=>$first['receiving_date'],'comments'=>'','entry_fields_validated'=>true,'payment_documents'=>[]]];
}

// Build a batch of explicitly selected requisition products; each retains its own serials and invoice.
function build_due_product_receipts(array $entries,array $items,int $fallbackItem,array $uploads,array $companies,callable $allowed,array $invoices):array {
    if(!$entries||count($entries)>50)throw new InvalidArgumentException('Add between 1 and 50 product deliveries.');
    $byId=[];foreach($items as $item)$byId[(int)$item['id']]=$item;
    $groups=[];foreach($entries as $index=>$entry){
        if(!is_array($entry))throw new InvalidArgumentException('Invalid product delivery.');
        $id=filter_var($entry['item_id']??$fallbackItem,FILTER_VALIDATE_INT);
        if(!$id||!isset($byId[$id]))throw new InvalidArgumentException('Select a product from this requisition for each delivery.');
        $groups[$id][$index]=$entry;
    }
    $result=null;$seen=[];
    foreach($groups as $id=>$group){
        $item=$byId[$id];$due=max(0,(int)($item['requested_qty']?:$item['quantity'])-(int)$item['received_qty']);
        $built=build_due_receipt_entries($group,$id,$due,$uploads,$companies,$allowed,$invoices,asset_spec_fields($item['resolved_category']??$item['item_name']??''));
        foreach($built['metadata']['vendor_lines'][$id] as $line)foreach(requisition_unit_serials($line['serial'],$line['quantity']) as $serial){$key=mb_strtolower($serial);if(isset($seen[$key]))throw new InvalidArgumentException('The same hardware serial cannot be used for different products.');$seen[$key]=true;}
        if($result===null)$result=$built;
        else{
            $result['receiving_now']+=$built['receiving_now'];$result['metadata']['vendor_lines']+=$built['metadata']['vendor_lines'];
            foreach(['name','tmp_name','error','size'] as $field)$result['vendor_files'][$field]+=$built['vendor_files'][$field];
        }
    }
    return $result;
}
