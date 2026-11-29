<?php
/** All words must match; each word can occur in any displayed purchase field. */
function purchase_history_search_filter(string $search): array {
    $columns=['product_name','brand_model','category_name','company_code','asset_tag','serial_no','requisition_id','purchase_from','challan_no','custom_data','search_metadata','comments','raw_id','purchase_date','warranty_period','present_condition','quantity','unit_price','total_cost'];
    $terms=preg_split('/\s+/u',trim($search),-1,PREG_SPLIT_NO_EMPTY)?:[];
    $clauses=[];$params=[];
    foreach($terms as $index=>$term){
        $alternatives=[];
        $pattern='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        foreach($columns as $fieldIndex=>$column){
            // Native PDO prepares require a separate placeholder for every occurrence.
            $key=':purchase_search_'.$index.'_'.$fieldIndex;
            $alternatives[]="LOWER(COALESCE(CAST(u.$column AS CHAR),'')) LIKE LOWER($key) ESCAPE '!'";
            $params[$key]=$pattern;
        }
        $clauses[]='('.implode(' OR ',$alternatives).')';
    }
    return ['sql'=>implode(' AND ',$clauses),'params'=>$params];
}
