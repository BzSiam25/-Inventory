<?php
// Shared field keys match the Add Asset forms exactly.
function asset_spec_fields(string $category): array {
    $name = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
    $aliases=['rflaptop'=>'laptop','desktop'=>'desktop_pc','desktoppc'=>'desktop_pc','routerandap'=>'router_and_ap','routerap'=>'router_and_ap','router'=>'router_and_ap','accesspoint'=>'router_and_ap','ap'=>'router_and_ap','cctvcamera'=>'cctv','dvrnvr'=>'dvr_nvr','attendancedevice'=>'attendance_device','accessoriesandothers'=>'accessories_and_others','accessories'=>'accessories_and_others'];
    $file=$aliases[$name]??strtolower(trim($category));
    if(!preg_match('/^[a-z0-9_]+$/',$file)||!is_file(__DIR__.'/'.$file.'.php'))$file='category_template';
    // Read the same form markup that Add Asset renders; never execute a category page.
    $source=file_get_contents(__DIR__.'/'.$file.'.php');
    if(!preg_match('/<div class="entry-form-grid">(.*?)<\/form>/s',$source,$match))return ['brand_model'=>'Brand / Model','specification'=>'Specification'];
    $html=preg_replace('/<\?php.*?\?>|<\?=.*?\?>/s','',$match[1]);
    $document=new DOMDocument();$previous=libxml_use_internal_errors(true);$document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>');libxml_clear_errors();libxml_use_internal_errors($previous);
    $xpath=new DOMXPath($document);$fields=[];
    foreach($xpath->query('//input[@name]|//select[@name]|//textarea[@name]') as $input){
        $key=$input->getAttribute('name');
        if(!preg_match('/^(brand_model|processor|ram|display_size|nv|nvme|ssd|hdd|motherboard|casing|psu|graphics_card|keyboard_mouse|color_bw|toner_cartiage|toner_cartridge|specification|mode|channel|port_count|camera_type|type|resolution|capacity|speed)$/',$key))continue;
        if(isset($fields[$key]))continue;
        $label='';$id=$input->getAttribute('id');
        if(preg_match('/^[a-z0-9_]+$/i',$id))foreach($xpath->query('//label[@for="'.$id.'"]') as $node){$label=trim($node->textContent);break;}
        $fields[$key]=trim($label?:($input->getAttribute('placeholder')?:ucwords(str_replace('_',' ',$key))));
    }
    return $fields?:['brand_model'=>'Brand / Model','specification'=>'Specification'];
}

function validate_unit_specs($units, int $quantity, array $fields): array {
    if (!is_array($units) || count($units)!==$quantity || array_keys($units)!==range(0,$quantity-1)) throw new InvalidArgumentException('Provide specifications for each received unit.');
    $result=[];
    foreach ($units as $unit) {
        if (!is_array($unit) || array_diff(array_keys($unit),array_keys($fields))) throw new InvalidArgumentException('Invalid specification fields for this category.');
        $clean=[];
        foreach ($fields as $key=>$label) {
            $value=$unit[$key]??'';
            if (!is_scalar($value)) throw new InvalidArgumentException('Invalid '.$label.'.');
            $value=trim((string)$value);
            if (mb_strlen($value)>($key==='specification'?4000:255)) throw new InvalidArgumentException($label.' is too long.');
            if ($key==='display_size' && $value!=='' && (!is_numeric($value) || !is_finite((float)$value) || (float)$value<=0)) throw new InvalidArgumentException('Display size must be a positive number.');
            $clean[$key]=$value;
        }
        $result[]=$clean;
    }
    return $result;
}
function asset_spec_summary(array $values, array $fields): string {
    $parts=[];
    foreach ($values as $key=>$value) if ($key!=='brand_model' && $value!=='') $parts[]=($fields[$key]??$key).': '.$value;
    return implode(' | ',$parts);
}

function requisition_spec_category($pdo, array $item): string {
    // A legacy catalog row can have a generic/stale category; use the explicit device name first.
    $detected=resolve_category_for_requisition_item($pdo,$item['item_name'],'','');
    if($detected && !preg_match('/general|others|accessories/i',$detected))return $detected;
    $stmt=$pdo->prepare('SELECT category FROM stock_catalog WHERE LOWER(TRIM(product_name))=LOWER(TRIM(?)) LIMIT 1');
    $stmt->execute([$item['item_name']]);
    return $stmt->fetchColumn() ?: ($detected ?: resolve_category_for_requisition_item($pdo,$item['item_name'],$item['specification']??''));
}
