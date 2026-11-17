<?php
// fetch_model_specs.php - Dynamic & Real-time Specification Lookup API
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$action = trim($_GET['action'] ?? ($_POST['action'] ?? 'lookup'));
$category = trim($_GET['category'] ?? ($_POST['category'] ?? 'laptop'));
$table = function_exists('get_table_for_category') ? get_table_for_category($pdo, $category) : 'laptop';
if (!$table) $table = 'laptop';

// Action: Return list of all distinct models with specs for datalist/autocomplete
if ($action === 'list' || $action === 'models') {
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT brand_model
            FROM `$table`
            WHERE brand_model IS NOT NULL AND TRIM(brand_model) != ''
              AND (
                  (processor IS NOT NULL AND TRIM(processor) != '') OR
                  (ram IS NOT NULL AND TRIM(ram) != '') OR
                  (display_size IS NOT NULL AND TRIM(display_size) != '' AND display_size != '0' AND display_size != '0.00') OR
                  (nv IS NOT NULL AND TRIM(nv) != '') OR
                  (ssd IS NOT NULL AND TRIM(ssd) != '') OR
                  (hdd IS NOT NULL AND TRIM(hdd) != '')
              )
            ORDER BY brand_model ASC
        ");
        $stmt->execute();
        $models = $stmt->fetchAll(PDO::FETCH_COLUMN);

        echo json_encode([
            'status' => 'success',
            'category' => $category,
            'models' => array_values(array_filter($models))
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage(), 'models' => []]);
        exit;
    }
}

// Action: Lookup specifications for a specific brand_model / specification
$raw_bm = trim((string)($_GET['brand_model'] ?? ($_POST['brand_model'] ?? '')));
$raw_spec = trim((string)($_GET['specification'] ?? ($_POST['specification'] ?? '')));

if ($raw_bm === '' && $raw_spec === '') {
    echo json_encode([
        'status' => 'success',
        'found' => false,
        'message' => 'Empty brand_model and specification.',
        'specs' => [
            'processor' => '',
            'ram' => '',
            'display_size' => '',
            'nv' => '',
            'ssd' => '',
            'hdd' => ''
        ]
    ]);
    exit;
}

// Clean candidate search terms
$candidates = [];
$generic_terms = ['laptop', 'rf laptop', 'rf_laptop', 'rf-laptop', 'desktop', 'desktop-pc', 'desktop_pc', 'server'];

if (!empty($raw_bm) && !in_array(strtolower($raw_bm), $generic_terms)) {
    $candidates[] = $raw_bm;
}

if (!empty($raw_spec)) {
    $candidates[] = $raw_spec;
    // Extract brand model patterns from specification string if present (e.g. "HP Elitebook G6")
    if (preg_match('/(?:hp|dell|lenovo|asus|acer|apple|macbook|thinkpad|latitude|probook|elitebook|ideapad|vostro|inspiron|zenbook|expertbook)[a-z0-9\s\-_.]+/i', $raw_spec, $m)) {
        $candidates[] = trim($m[0]);
    }
}

if (empty($candidates) && !empty($raw_bm)) {
    $candidates[] = $raw_bm;
}

$found_specs = null;
$matched_term = '';
$source_model = '';

foreach ($candidates as $term) {
    $cleanTerm = trim($term);
    if ($cleanTerm === '') continue;

    $likeTerm = '%' . $cleanTerm . '%';
    $flexTerm = '%' . preg_replace('/[^a-z0-9]+/i', '%', $cleanTerm) . '%';

    // 1. Check target category table (laptop, desktop_pc, etc.)
    try {
        $sql = "
            SELECT processor, ram, display_size, nv, ssd, hdd, brand_model
            FROM `$table`
            WHERE (
                LOWER(TRIM(brand_model)) = LOWER(:term)
                OR brand_model LIKE :like_term
                OR brand_model LIKE :flex_term
                OR :term LIKE CONCAT('%', brand_model, '%')
            )
            AND (
                (processor IS NOT NULL AND TRIM(processor) != '') OR
                (ram IS NOT NULL AND TRIM(ram) != '') OR
                (display_size IS NOT NULL AND TRIM(display_size) != '' AND display_size != '0' AND display_size != '0.00') OR
                (nv IS NOT NULL AND TRIM(nv) != '') OR
                (ssd IS NOT NULL AND TRIM(ssd) != '') OR
                (hdd IS NOT NULL AND TRIM(hdd) != '')
            )
            ORDER BY
                CASE WHEN LOWER(TRIM(brand_model)) = LOWER(:term) THEN 0 
                     WHEN brand_model LIKE :like_term THEN 1 
                     ELSE 2 END,
                (
                    (CASE WHEN processor IS NOT NULL AND TRIM(processor) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN ram IS NOT NULL AND TRIM(ram) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN display_size IS NOT NULL AND TRIM(display_size) != '' AND display_size != '0' AND display_size != '0.00' THEN 1 ELSE 0 END) +
                    (CASE WHEN nv IS NOT NULL AND TRIM(nv) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN ssd IS NOT NULL AND TRIM(ssd) != '' THEN 1 ELSE 0 END) +
                    (CASE WHEN hdd IS NOT NULL AND TRIM(hdd) != '' THEN 1 ELSE 0 END)
                ) DESC,
                id DESC
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':term' => $cleanTerm,
            ':like_term' => $likeTerm,
            ':flex_term' => $flexTerm
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $p = trim((string)($row['processor'] ?? ''));
            $r = trim((string)($row['ram'] ?? ''));
            $d = trim((string)($row['display_size'] ?? ''));
            if ($d === '0' || $d === '0.00') $d = '';
            $nv = trim((string)($row['nv'] ?? ''));
            $ssd = trim((string)($row['ssd'] ?? ''));
            $hdd = trim((string)($row['hdd'] ?? ''));

            if ($p !== '' || $r !== '' || $d !== '' || $nv !== '' || $ssd !== '' || $hdd !== '') {
                $found_specs = [
                    'processor' => $p,
                    'ram' => $r,
                    'display_size' => $d,
                    'nv' => $nv,
                    'ssd' => $ssd,
                    'hdd' => $hdd
                ];
                $matched_term = $cleanTerm;
                $source_model = $row['brand_model'] ?? $cleanTerm;
                break;
            }
        }
    } catch (Exception $e) {}

    // 2. Fallback: Search assets table directly
    if (!$found_specs) {
        try {
            $stmt_assets = $pdo->prepare("
                SELECT brand_model, custom_fields 
                FROM assets 
                WHERE (
                    LOWER(TRIM(brand_model)) = LOWER(:term)
                    OR brand_model LIKE :like_term
                    OR :term LIKE CONCAT('%', brand_model, '%')
                )
                ORDER BY id DESC LIMIT 5
            ");
            $stmt_assets->execute([':term' => $cleanTerm, ':like_term' => $likeTerm]);
            $asset_rows = $stmt_assets->fetchAll(PDO::FETCH_ASSOC);

            foreach ($asset_rows as $ar) {
                if (!empty($ar['custom_fields'])) {
                    $cf = is_array($ar['custom_fields']) ? $ar['custom_fields'] : json_decode($ar['custom_fields'], true);
                    if ($cf && is_array($cf)) {
                        $p = trim((string)($cf['processor'] ?? ''));
                        $r = trim((string)($cf['ram'] ?? ''));
                        $d = trim((string)($cf['display_size'] ?? ''));
                        if ($d === '0' || $d === '0.00') $d = '';
                        $nv = trim((string)($cf['nv'] ?? ''));
                        $ssd = trim((string)($cf['ssd'] ?? ''));
                        $hdd = trim((string)($cf['hdd'] ?? ''));

                        if ($p !== '' || $r !== '' || $d !== '' || $nv !== '' || $ssd !== '' || $hdd !== '') {
                            $found_specs = [
                                'processor' => $p,
                                'ram' => $r,
                                'display_size' => $d,
                                'nv' => $nv,
                                'ssd' => $ssd,
                                'hdd' => $hdd
                            ];
                            $matched_term = $cleanTerm;
                            $source_model = $ar['brand_model'] ?? $cleanTerm;
                            break 2;
                        }
                    }
                }
            }
        } catch (Exception $e) {}
    }
}

// 3. Fallback: Parse specification text if available
if (!$found_specs && !empty($raw_spec)) {
    $parsed = ['processor'=>'','ram'=>'','display_size'=>'','nv'=>'','ssd'=>'','hdd'=>''];
    
    // Key-value or colon-separated pairs
    $rawParts = preg_split('/[|\n;]/', $raw_spec);
    foreach ($rawParts as $part) {
        $kv = preg_split('/[:=]/', $part, 2);
        if (count($kv) === 2) {
            $k = strtolower(trim($kv[0]));
            $v = trim($kv[1]);
            if ($v === '') continue;

            if (preg_match('/processor|cpu/i', $k)) $parsed['processor'] = $v;
            elseif (preg_match('/ram|memory/i', $k)) $parsed['ram'] = $v;
            elseif (preg_match('/display|screen|monitor/i', $k)) {
                if (preg_match('/(\d+(?:\.\d+)?)/', $v, $m)) $parsed['display_size'] = $m[1];
                else $parsed['display_size'] = $v;
            }
            elseif (preg_match('/nvme|nv\b/i', $k)) $parsed['nv'] = $v;
            elseif (preg_match('/ssd/i', $k)) $parsed['ssd'] = $v;
            elseif (preg_match('/hdd|hard_disk/i', $k)) $parsed['hdd'] = $v;
        } else {
            $s = trim($part);
            if ($s === '') continue;
            if (preg_match('/(?:core\s*i[3579]|ryzen|celeron|pentium|intel|amd)[^\n|;]*/i', $s, $m) && !preg_match('/nvme|ssd|hdd/i', $s)) {
                if (empty($parsed['processor'])) $parsed['processor'] = trim($m[0]);
            }
            if (preg_match('/\b(\d+)\s*(?:GB|gb)\b.*(?:ram|memory|ddr)/i', $s, $m) || preg_match('/\b(\d+)\s*GB\b/i', $s, $m)) {
                if (empty($parsed['ram'])) $parsed['ram'] = $m[1] . ' GB';
            }
            if (preg_match('/(\d+(?:\.\d+)?)\s*(?:inch|"|fhd)/i', $s, $m)) {
                if (empty($parsed['display_size'])) $parsed['display_size'] = $m[1];
            }
            if (preg_match('/(?:nvme|m\.2)[^\n,|;]*/i', $s, $m)) {
                if (empty($parsed['nv'])) $parsed['nv'] = trim($m[0]);
            }
            if (preg_match('/(\d+\s*[GT]B)?\s*ssd/i', $s, $m) && !preg_match('/nvme/i', $s)) {
                if (empty($parsed['ssd'])) $parsed['ssd'] = trim($m[0]);
            }
            if (preg_match('/(\d+\s*[GT]B)?\s*hdd/i', $s, $m) && !preg_match('/ssd|nvme/i', $s)) {
                if (empty($parsed['hdd'])) $parsed['hdd'] = trim($m[0]);
            }
        }
    }

    if (array_filter($parsed)) {
        $found_specs = $parsed;
        $matched_term = $raw_spec;
        $source_model = 'Parsed from specification';
    }
}

if ($found_specs) {
    echo json_encode([
        'status' => 'success',
        'found' => true,
        'category' => $category,
        'brand_model' => $raw_bm,
        'matched_term' => $matched_term,
        'source_model' => $source_model,
        'specs' => $found_specs
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} else {
    echo json_encode([
        'status' => 'success',
        'found' => false,
        'category' => $category,
        'brand_model' => $raw_bm,
        'matched_term' => $matched_term,
        'source_model' => '',
        'specs' => [
            'processor' => '',
            'ram' => '',
            'display_size' => '',
            'nv' => '',
            'ssd' => '',
            'hdd' => ''
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
exit;
