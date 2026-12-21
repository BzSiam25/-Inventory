<?php
// Used by both the read-only preview and the write endpoint.
function bulk_valid_date(string $raw): ?string
{
    if (preg_match('/^\d{5}(?:\.\d+)?$/D', $raw)) {
        return gmdate('Y-m-d', ((int)$raw - 25569) * 86400);
    }
    $text = str_replace(['/', '.', ' '], '-', $raw);
    if (preg_match('/^\d{1,2}-\d{1,2}-\d{2}$/D', $text)) {
        $date = DateTimeImmutable::createFromFormat('!m-d-y', $text);
        $issues = DateTimeImmutable::getLastErrors();
        if ($date && empty($issues['warning_count']) && empty($issues['error_count'])) return $date->format('Y-m-d');
        return null;
    }
    foreach (['Y-m-d','d-m-Y','m-d-Y','d-M-Y','d-M-y','Y-M-d'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $text);
        $issues = DateTimeImmutable::getLastErrors();
        if ($date && empty($issues['warning_count']) && empty($issues['error_count']) && $date->format('Y') >= 1000) return $date->format('Y-m-d');
    }
    return null;
}

function bulk_validate_batch(PDO $pdo, array &$rows, array $mapping, string $office, int $categoryId): array
{
    $checks = $seen = [];
    $lookup = $pdo->prepare('SELECT id, category_id, serial_no, delete_flag, scrap_flag, prd_serial_number, purbani_serial_number
        FROM assets WHERE company_code=? AND ((category_id=? AND serial_no=?) OR prd_serial_number=? OR purbani_serial_number=?)' . ($pdo->inTransaction() ? ' FOR UPDATE' : ''));
    foreach ($rows as $i => &$row) {
        $errors = $warnings = $keys = $fields = [];
        foreach ($row as $header => $raw) {
            if (!isset($mapping[$header])) continue;
            $key = $mapping[$header];
            $value = sanitize_cell($raw);
            $fields[$key] = is_placeholder_val($value) ? '' : $value;
            if ($fields[$key] === '' && in_array($key, ['purbani_serial_number','prd_serial_number','serial_no'], true)) $row[$header] = '';
            if ($fields[$key] !== '' && preg_match('/(^date_|_date$)/', $key) && $key !== 'date_and_time') {
                $date = bulk_valid_date($value);
                if (!$date) $errors[] = "$header must be a valid date (YYYY-MM-DD).";
                else $row[$header] = $date;
            }
        }
        if (!empty($fields['company_code']) && employee_company_code($fields['company_code']) !== $office) {
            $errors[] = 'The ledger office does not match the selected office.';
        }
        $prd = $fields['prd_serial_number'] ?? '';
        $tag = $fields['purbani_serial_number'] ?? '';
        $sn = $fields['serial_no'] ?? '';
        if ($tag === '' && $prd === '') $errors[] = 'Enter a Purbani Serial or Product Serial.';
        if ($prd === '' && $tag !== '') $warnings[] = 'Product serial is missing.';
        if (empty($fields['brand_model'])) $warnings[] = 'Brand / Model is missing.';
        if ($sn !== '' && (!ctype_digit($sn) || (int)$sn < 1 || (int)$sn > 2147483647)) {
            $errors[] = 'Serial No. must be a positive integer.';
        }
        foreach (['Product serial'=>$prd, 'Purbani serial'=>$tag, 'Serial No.'=>$sn] as $label=>$value) {
            if ($value === '') continue;
            $key = $label . ':' . ($label === 'Serial No.' ? $categoryId . ':' . (int)$value : strtoupper($value));
            $keys[$label] = $key;
            if (isset($seen[$key])) {
                $duplicate = "Duplicate $label in this upload.";
                $errors[] = $duplicate;
                $checks[$seen[$key]]['errors'][] = $duplicate;
            } else $seen[$key] = $i;
        }
        $updateId = null;
        if (!$errors) {
            $lookup->execute([$office, $categoryId, $sn === '' ? null : (int)$sn, $prd ?: null, $tag ?: null]);
            foreach ($lookup->fetchAll(PDO::FETCH_ASSOC) as $asset) {
                if ($asset['delete_flag'] || $asset['scrap_flag'] || $sn === '' || (int)$asset['category_id'] !== $categoryId || (int)$asset['serial_no'] !== (int)$sn
                    || ($prd !== '' && strcasecmp(trim((string)$asset['prd_serial_number']), $prd))
                    || ($tag !== '' && strcasecmp(trim((string)$asset['purbani_serial_number']), $tag)) || $updateId) {
                    $errors[] = 'Duplicate or conflicting serial in this office. Check the asset tag and Serial No.';
                    break;
                }
                $updateId = (int)$asset['id'];
                $warnings[] = 'This will update an existing asset.';
            }
        }
        $checks[$i] = compact('errors', 'warnings', 'keys', 'updateId');
    }
    return $checks;
}
