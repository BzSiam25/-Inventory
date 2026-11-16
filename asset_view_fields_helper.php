<?php
// Expose only fields offered by this category's form, never internal asset metadata.
function asset_view_form_fields(string $source, array $records): array {
    if (!is_file($source) || dirname(realpath($source)) !== __DIR__) return [];
    $html=file_get_contents($source);
    preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([a-zA-Z][a-zA-Z0-9_]*)"[^>]*>/i',$html,$matches,PREG_SET_ORDER);
    $fields=[];
    foreach($matches as $match){
        $name=$match[1];
        if(in_array($name,['emp_id','action','csrf','csrf_token','search','page','cc_label','cc_type','cc_name','cc_after'],true) || preg_match('/type="(?:hidden|password|file|submit)"/i',$match[0]))continue;
        if(isset($fields[$name]))continue;
        $label=ucwords(str_replace('_',' ',$name));
        if(preg_match('/\bid="([a-zA-Z0-9_]+)"/',$match[0],$id) && preg_match('/<label\b[^>]*for="'.preg_quote($id[1],'/').'"[^>]*>(.*?)<\/label>/is',$html,$labelMatch)){
            $label=trim(preg_replace('/\s+/',' ',html_entity_decode(strip_tags($labelMatch[1]),ENT_QUOTES,'UTF-8')));
            $label=trim(str_replace(['*','(Optional)'],'',$label));
        }
        $values=[];$exists=false;
        foreach($records as $row){$value=$row[$name]??null;if(is_scalar($value)&&trim((string)$value)!=='')$exists=true;$values[]=is_scalar($value)?(string)$value:'';}
        if($exists)$fields[$name]=['name'=>$name,'label'=>$label,'values'=>$values];
    }
    return array_values($fields);
}
