<?php
function requisition_is_shared_target($target): bool {
    $target = trim((string)$target);
    if (stripos($target, 'All Beneficiaries') !== false) return false;
    return (bool)preg_match('/\(Shared(?: Asset)?\)|Whole Office|Whole Head Office|Head Office All|In-Charge:/i', $target);
}
function requisition_shared_target_label($target): string {
    return trim(str_replace(['Whole Office (HO)', 'Whole Head Office'], 'Head Office All', preg_replace('/\s*\(Shared(?: Asset)?\)/i', '', (string)$target)));
}
function requisition_shared_destination($target): array {
    $label = requisition_shared_target_label($target);
    $parts = preg_split('/\s+\/\s+|\s+-\s+/', $label);
    $base = array_shift($parts);
    $office = (bool)preg_match('/Head Office All|Whole Office|Whole Head Office|\bOffice All\b/i', $base);
    $department = $office ? '' : trim(preg_replace('/\s*\[[^]]+\]\s*$/', '', $base));
    $legacy_section = '';
    if (!$office && preg_match('/^(.*?)\s+\(([^)]+)\)$/', $department, $match)) {
        $department = trim($match[1]);
        $legacy_section = trim($match[2]);
    }
    return ['scope'=>$office?'office':'department','department'=>$department,
        'section'=>count($parts)>1?array_shift($parts):$legacy_section, 'room'=>implode(' / ', $parts)];
}
