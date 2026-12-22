<?php
require_once __DIR__ . '/asset_ledger_fields.php';
// Expose only fields offered by this category's form, never internal asset metadata.
function asset_view_form_fields(string $source, array $records): array {
    if (!is_file($source) || dirname(realpath($source)) !== __DIR__) return [];
    $fields=[];
    foreach (asset_form_field_labels(file_get_contents($source)) as $name => $label) {
        $values=[];$exists=false;
        foreach($records as $row){$value=$row[$name]??null;if(is_scalar($value)&&trim((string)$value)!=='')$exists=true;$values[]=is_scalar($value)?(string)$value:'';}
        if($exists)$fields[]=['name'=>$name,'label'=>$label,'values'=>$values];
    }
    foreach (['assigned_by' => 'Assigned By', 'last_updated_by' => 'Last Updated By'] as $auditKey => $auditLabel) {
        $values = [];
        $exists = false;
        foreach ($records as $row) {
            $raw = $row[$auditKey] ?? null;
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) $raw = $decoded;
            }
            $formatted = '';
            if (is_array($raw)) {
                $nm = trim((string)($raw['name'] ?? ''));
                $eid = trim((string)($raw['emp_id'] ?? ''));
                $formatted = $nm !== '' && $eid !== '' ? "$nm ($eid)" : ($nm !== '' ? $nm : $eid);
            } elseif (is_scalar($raw)) {
                $formatted = trim((string)$raw);
            }
            if ($formatted !== '') $exists = true;
            $values[] = $formatted;
        }
        if ($exists) {
            $fields[] = ['name' => $auditKey, 'label' => $auditLabel, 'values' => $values];
        }
    }
    return $fields;
}

function asset_form_field_labels(string $html): array {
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
        $fields[$name] = $label;
    }
    return $fields;
}

function asset_entry_form_source(string $slug): string {
    static $forms = [];
    $route = strtolower(trim($slug));
    if ($route === 'rf_laptop' || $route === 'rf-laptop') {
        $route = 'laptop';
    }
    if (!preg_match('/^[a-z0-9_-]+$/D', $route) || !is_file(__DIR__ . '/' . $route . '.php')) {
        $route = 'category_template';
    }
    if (!isset($forms[$route])) {
        $source = file_get_contents(__DIR__ . '/' . $route . '.php');
        $form = explode('<div class="item-entry-form-container">', $source, 2)[1] ?? '';
        $forms[$route] = $form !== '' ? explode('</form>', $form, 2)[0]
            : ($route === 'category_template' ? '' : asset_entry_form_source('category_template'));
    }
    return $forms[$route];
}

function asset_entry_field_labels(string $slug): array {
    $fields = asset_form_field_labels(asset_entry_form_source($slug));
    return array_replace($fields, array_intersect_key(asset_ledger_data_fields($slug), $fields));
}
