<?php
// import_batch.php
// Production-grade Dynamic Bulk Excel & Master Ledger Import Engine.
// Features: Strict Dynamic Column Header Mapping, Strict Null/Blank Cell Sanitization,
// Pre-Insert Interception & Smart Allocation Auto-Recovery, Duplicate Skip, and Import Audit Logging.

require_once('config.php');
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}
if (!headers_sent()) {
    header('Content-Type: application/json');
}

if (!isset($_SESSION['emp_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Please log in first.']);
    exit;
}

$data = isset($cli_data) ? $cli_data : json_decode(file_get_contents('php://input'), true);
$category = $data['category'] ?? '';
$company = $data['company'] ?? '';
$rows = $data['rows'] ?? [];
$mode = $data['mode'] ?? 'import';
$assignments = $data['assignments'] ?? [];

if (!is_string($company) || !in_array($mode, ['import', 'assignment_options', 'assignment_preview'], true)
    || ($mode !== 'assignment_options' && (!is_string($category) || !preg_match('/^[a-z0-9_ -]+$/iD', $category)
        || !is_array($rows) || !$rows || !is_array($assignments)))) {
    echo json_encode(['status' => 'error', 'message' => 'Missing category, company, or data rows.']);
    exit;
}

// Enforce company boundary for non-super-admins
$user_factory = get_user_company();
if (!is_super_admin() && !empty($user_factory)) {
    $company = $user_factory;
}
require_once __DIR__ . '/bulk_employee_verification.php';
$company = employee_company_code($company);
$valid_companies = array_keys(get_factory_names());
if (!in_array($company, $valid_companies, true) || !check_company_access($company)) {
    echo json_encode(['status' => 'error', 'message' => 'Select an accessible office.']);
    return;
}
if ($mode === 'assignment_options') {
    $directory = new BulkEmployeeDirectory($pdo, $company);
    echo json_encode(['status' => 'success', 'departments' => $directory->departments(), 'sections' => (object) $directory->departmentSections()]);
    return;
}

// ── 1. Map Category to Database Table Dynamically ───────────────────────────
if (!function_exists('getTableName')) {
    function getTableName($category) {
        $mapping = [
            'desktop-pc' => 'desktop_pc',
            'desktop_pc' => 'desktop_pc',
            'router-and-ap' => 'router_and_ap',
            'router_and_ap' => 'router_and_ap',
            'dvr-nvr' => 'dvr_nvr',
            'dvr_nvr' => 'dvr_nvr',
            'accessories-and-others' => 'accessories_and_others',
            'accessories_and_others' => 'accessories_and_others',
            'attendance-device' => 'attendance_device',
            'attendance_device' => 'attendance_device',
            'cctv-camera' => 'cctv',
            'cctv' => 'cctv',
            'smart-tv' => 'smart_tv',
            'smart_tv' => 'smart_tv',
            'rf-laptop' => 'rf_laptop',
            'rf_laptop' => 'rf_laptop',
            'scrap' => 'scrap',
            'scrab' => 'scrap'
        ];
        $category_clean = strtolower(str_replace([' ', '_'], '-', trim($category)));
        if (isset($mapping[$category_clean])) {
            return $mapping[$category_clean];
        }
        return str_replace('-', '_', $category_clean);
    }
}

$table_name = getTableName($category);
$categoryQuery = $pdo->prepare("SELECT id FROM categories WHERE REPLACE(slug, '-', '_') = ?
    OR LOWER(REPLACE(REPLACE(name, ' ', '_'), '-', '_')) = ? LIMIT 1");
$categoryQuery->execute([$table_name, $table_name]);
$knownCategory = (bool) $categoryQuery->fetchColumn();
if (!$knownCategory && $mode === 'import') {
    echo json_encode(['status' => 'error', 'message' => 'Product category is not registered.']);
    return;
}

// ── 2. Table Schema Introspection ───────────────────────────────────────────
try {
    $columns = [];
    if ($knownCategory) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
        $stmt->execute();
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch table schema: ' . $e->getMessage()]);
    exit;
}

$db_col_names = array_column($columns, 'Field');

// ── 3. Cell Sanitization & Placeholder Handling ─────────────────────────────
if (!function_exists('sanitize_cell')) {
    function sanitize_cell($val) {
        if ($val === null) return '';
        // Strip control characters & Unicode whitespace
        $str = preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', (string)$val);
        $str = str_replace(["\xc2\xa0", "&nbsp;"], ' ', $str);
        return trim($str);
    }
}

if (!function_exists('is_placeholder_val')) {
    function is_placeholder_val($v) {
        if ($v === null) return true;
        $trimmed = strtoupper(trim((string)$v));
        $placeholders = [
            '', '-', '--', '---', '----', 'N/A', 'NA', 'N.A.', 'N/A.', 'NULL', 'NONE', 'NIL',
            '0', '00', '000', '0000', '0000-00-00', '000-00-00', '00-00-0000', '0/0/0', '00/00/0000',
            'NOT AVAILABLE', 'NOT ASSIGNED', 'UNASSIGNED', 'UNKNOWN', 'EMPTY', '?'
        ];
        if (in_array($trimmed, $placeholders, true)) {
            return true;
        }
        if (preg_match('/^[0\-\/\.\s]+$/', $trimmed)) {
            return true;
        }
        return false;
    }
}

// ── 4. Dynamic Column Header Mapping Engine ─────────────────────────────────
if (!function_exists('clean_header')) {
    function clean_header($str) {
        $str = strtolower(trim((string)$str));
        $str = str_replace(["\xc2\xa0", "&nbsp;"], '', $str);
        $str = preg_replace('/[^a-z0-9]/', '', $str);

        $aliases = [
            // PRD Serial / Hardware Serial
            'serialnumber' => 'prdserialnumber',
            'prdserial' => 'prdserialnumber',
            'prdserialnumber' => 'prdserialnumber',
            'productserialnumber' => 'prdserialnumber',
            'productserialno' => 'prdserialnumber',
            'productserial' => 'prdserialnumber',
            'deviceserialnumber' => 'prdserialnumber',
            'deviceserial' => 'prdserialnumber',
            'hardwareserialnumber' => 'prdserialnumber',
            'hardwareserial' => 'prdserialnumber',
            'mfgserialnumber' => 'prdserialnumber',
            'manufacturerserialnumber' => 'prdserialnumber',
            'pridserialnumber' => 'prdserialnumber',

            // Purbani Serial / Asset Tag
            'purbaniserialno' => 'purbaniserialnumber',
            'purbaniserialnumber' => 'purbaniserialnumber',
            'purbanitag' => 'purbaniserialnumber',
            'assettag' => 'purbaniserialnumber',
            'tag' => 'purbaniserialnumber',
            'printertag' => 'purbaniserialnumber',
            'laptoptag' => 'purbaniserialnumber',
            'servertag' => 'purbaniserialnumber',

            // System Identification
            'company' => 'companycode',
            'companycode' => 'companycode',
            'uniquecode' => 'uniquecode',
            'serialno' => 'serialno',
            'serial' => 'serialno',
            'sl' => 'serialno',
            'slno' => 'serialno',
            'itemname' => 'itemname',

            // Hardware Specs
            'brandmodel' => 'brandmodel',
            'brand' => 'brandmodel',
            'model' => 'brandmodel',
            'printermodel' => 'brandmodel',
            'devicemodel' => 'brandmodel',
            'specification' => 'specification',
            'specs' => 'specification',
            'specificationdetails' => 'specification',
            'usedfor' => 'usedfor',
            'processor' => 'processor',
            'processorr' => 'processor',
            'cpu' => 'processor',
            'motherboard' => 'motherboard',
            'ramgb' => 'ram',
            'ram' => 'ram',
            'memory' => 'ram',
            'm2nvme' => 'nv',
            'nvme' => 'nv',
            'm2' => 'nv',
            'm2ssd' => 'nv',
            'nv' => 'nv',
            'ssd' => 'ssd',
            'hdd' => 'hdd',
            'harddisk' => 'hdd',
            'harddiskdrive' => 'hdd',
            'displaysizeinch' => 'displaysize',
            'displaysize' => 'displaysize',
            'screensize' => 'displaysize',
            'installedlocation' => 'installedlocation',
            'installationlocation' => 'installedlocation',
            'location' => 'installedlocation',
            'officelocation' => 'installedlocation',

            // Purchase / Warranty
            'purchasedate' => 'purchasedate',
            'purchaseddate' => 'purchasedate',
            'dateofpurchase' => 'purchasedate',
            'purchasefromvendor' => 'purchasefromvendor',
            'purchasedfromvendor' => 'purchasefromvendor',
            'purchasefrom' => 'purchasefromvendor',
            'purchasedfrom' => 'purchasefromvendor',
            'vendor' => 'purchasefromvendor',
            'supplier' => 'purchasefromvendor',
            'replacementwarranty' => 'warrantyperiod',
            'servicewarranty' => 'warrantyperiod',
            'warrantyperiod' => 'warrantyperiod',
            'warranty' => 'warrantyperiod',
            'presentcondition' => 'presentcondition',
            'presentconditon' => 'presentcondition',
            'condition' => 'presentcondition',
            'itemcondition' => 'presentcondition',
            'status' => 'presentcondition',
            'comments' => 'comments',
            'comment' => 'comments',
            'remarks' => 'comments',
            'remark' => 'comments',
            'recycleddamaged' => 'comments',

            // Existing User Details (Allocation)
            'existinguser' => 'existinguser',
            'existingusername' => 'existinguser',
            'existingusersname' => 'existinguser',
            'user' => 'existinguser',
            'username' => 'existinguser',
            'currentuser' => 'existinguser',
            'employeename' => 'existinguser',
            'existinguserid' => 'existinguserid',
            'existingusersid' => 'existinguserid',
            'existinguserids' => 'existinguserid',
            'existingempolyeeid' => 'existinguserid',
            'empid' => 'existinguserid',
            'employeeid' => 'existinguserid',
            'userempid' => 'existinguserid',
            'userid' => 'existinguserid',
            'existinguserdesignation' => 'existinguserdesignation',
            'existingusersdesignation' => 'existinguserdesignation',
            'userdesignation' => 'existinguserdesignation',
            'designation' => 'existinguserdesignation',
            'existinguserdept' => 'existingdept',
            'existingusersdept' => 'existingdept',
            'existinguserdepartment' => 'existingdept',
            'existingdept' => 'existingdept',
            'userdept' => 'existingdept',
            'department' => 'existingdept',
            'dept' => 'existingdept',
            'assigneddepartment' => 'existingdept',
            'assigneddept' => 'existingdept',
            'existingusercompany' => 'existingcompany',
            'existinguserscompany' => 'existingcompany',
            'existingcompany' => 'existingcompany',
            'usercompany' => 'existingcompany',
            'existingsection' => 'existingsection',
            'existingusersection' => 'existingsection',
            'existinguserssection' => 'existingsection',
            'section' => 'existingsection',
            'usersection' => 'existingsection',
            'assignedsection' => 'existingsection',

            // Purchased-for Details
            'purchaseforuser' => 'purchasedforuser',
            'purchasedforuser' => 'purchasedforuser',
            'purchasefor' => 'purchasedforuser',
            'assignedto' => 'purchasedforuser',
            'purchaseforuserid' => 'purchasedforuserid',
            'purchasedforuserid' => 'purchasedforuserid',
            'purchaseforuserdesignation' => 'purchasedforuserdesignation',
            'purchasedforuserdesignation' => 'purchasedforuserdesignation',
            'purchasedforusersdesignation' => 'purchasedforuserdesignation',
            'purchasedforuserdesig' => 'purchasedforuserdesignation',
            'purchasedforusersdesig' => 'purchasedforuserdesignation',
            'purchaseforuserdepartment' => 'purchasedfordept',
            'purchasedforuserdept' => 'purchasedfordept',
            'purchasedfordept' => 'purchasedfordept',
            'purchasedforusersection' => 'purchasedforusersection',
            'purchasedusersection' => 'purchasedforusersection',
            'purchasedusercompany' => 'purchasedforusercompany',
            'purchaseduserscompany' => 'purchasedforusercompany',
            'purchasedforusercompany' => 'purchasedforusercompany',

            // Peripherals / Category Specifics
            'printertype' => 'type',
            'type' => 'type',
            'colorbw' => 'colorbw',
            'colororblackandwhite' => 'colorbw',
            'tonercartiage' => 'tonercartiage',
            'tonercartridge' => 'tonercartiage',
            'toner' => 'tonercartiage',
            'cartridge' => 'tonercartiage',
            'mode' => 'mode',
            'quantity' => 'quantity',
            'qty' => 'quantity',
            'assigndate' => 'assigndate',
            'assigneddate' => 'assigndate',
            'info' => 'comments'
        ];
        return $aliases[$str] ?? $str;
    }
}

// Define Field Classification Groups
$protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];
$system_fields = ['serial_no', 'purbani_serial_number', 'item_name', 'emp_id', 'date_and_time'];

// Extract and dynamically build column header mapping dictionary
if (empty($rows) || !is_array($rows[0])) {
    echo json_encode(['status' => 'error', 'message' => 'No valid data rows received for import.']);
    exit;
}

$excel_headers = array_keys($rows[0]);
$mapped_columns = [];          // User editable mapped columns
$mapped_system_generated = []; // System generated mapped columns
$mapped_protected = [];        // Protected mapped columns
$unmapped_headers = [];        // Unrecognized columns

foreach ($excel_headers as $header) {
    if ($header === '_origIndex') continue;
    $clean_h = clean_header($header);
    $matched = false;

    foreach ($columns as $col) {
        $col_name = $col['Field'];
        if (clean_header($col_name) === $clean_h) {
            $matched = true;
            if (in_array($col_name, $protected_fields)) {
                $mapped_protected[$header] = $col_name;
            } elseif (in_array($col_name, $system_fields)) {
                $mapped_system_generated[$header] = $col_name;
            } else {
                $mapped_columns[$header] = $col_name;
            }
            break;
        }
    }

    if (!$matched) {
        $unmapped_headers[] = $header;
        // Lossless Twin Copy: Treat extra / unmapped Excel columns as dynamic custom fields
        $custom_key = strtolower(preg_replace('/[^a-z0-9_]/', '_', trim($header)));
        $custom_key = trim(preg_replace('/_+/', '_', $custom_key), '_');
        if (!empty($custom_key) && $custom_key !== '_origindex' && $custom_key !== 'id') {
            $mapped_columns[$header] = $custom_key;
        }
    }
}

$employee_directory = new BulkEmployeeDirectory($pdo, $company);
$assignmentColumns = ['company_code', 'present_condition'];
foreach (bulk_employee_blocks() as $block) {
    foreach (array_intersect_key($block, array_flip(['id', 'name', 'designation', 'department', 'section'])) as $keys) {
        $assignmentColumns = array_merge($assignmentColumns, $keys);
    }
}
$assignmentAliases = [];
foreach (array_reverse($assignmentColumns) as $column) {
    $assignmentAliases[clean_header($column)] = $column;
}
$assignmentValues = static function (array $row, bool $explicit) use ($mapped_columns, $assignmentAliases): array {
    $values = [];
    foreach ($row as $header => $value) {
        $column = $mapped_columns[$header] ?? '';
        if ($column !== '') $values[$column] = sanitize_cell($value);
        if ($explicit && isset($assignmentAliases[clean_header($header)]) && !bulk_employee_is_blank($value)) {
            $canonical = $assignmentAliases[clean_header($header)];
            if (bulk_employee_is_blank($values[$canonical] ?? null)) $values[$canonical] = sanitize_cell($value);
        }
    }
    return $values;
};
if ($mode === 'assignment_preview') {
    $results = [];
    foreach ($rows as $index => $row) {
        $values = $assignmentValues($row, true);
        [$errors, $fills] = bulk_verify_assignment_row($employee_directory, $values, $db_col_names, $company, $assignments[$index] ?? null);
        $results[] = ['errors' => $errors, 'destination' => asset_condition_destination($values['present_condition'] ?? null),
            'department' => $fills['allocation_department'] ?? '', 'section' => $fills['allocation_section'] ?? ''];
    }
    echo json_encode(['status' => 'success', 'results' => $results], JSON_INVALID_UTF8_SUBSTITUTE);
    return;
}

// ── 5. Identify Required Fields & Employee Master Lookup ────────────────────
$auto_fill_required = [];
foreach ($columns as $col) {
    $col_name = $col['Field'];
    if (in_array($col_name, $protected_fields) || in_array($col_name, $system_fields) || $col_name === 'company_code') {
        continue;
    }
    if ($col['Null'] === 'NO' && $col['Default'] === null && strpos($col['Extra'], 'auto_increment') === false) {
        if (!in_array($col_name, $mapped_columns)) {
            $auto_fill_required[] = $col_name;
        }
    }
}

// Factory companies whitelist

// Employee ID whitelist
try {
    $emp_stmt = $pdo->prepare("SELECT emp_id FROM employee_info");
    $emp_stmt->execute();
    $valid_emp_ids = $emp_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $valid_emp_ids = [];
}

$default_emp_id = null;
if (!empty($_SESSION['emp_id']) && in_array((int)$_SESSION['emp_id'], $valid_emp_ids)) {
    $default_emp_id = (int)$_SESSION['emp_id'];
} elseif (!empty($valid_emp_ids)) {
    $default_emp_id = (int)$valid_emp_ids[0];
}

// Manage Employees is the source of truth for every employee field in the upload.

// Centralized Memoized Employee Directory Lookup (Fast & Non-Blocking)
$employee_cache_by_id = [];
$employee_cache_by_name = [];

$lookup_employee_by_id = function($emp_id) use ($pdo, &$employee_cache_by_id) {
    $emp_id = intval($emp_id);
    if ($emp_id <= 0) return null;
    if (isset($employee_cache_by_id[$emp_id])) {
        return $employee_cache_by_id[$emp_id];
    }
    try {
        $stmt = $pdo->prepare("SELECT emp_id, name, designation, department, company, section FROM employee_info WHERE emp_id = ? LIMIT 1");
        $stmt->execute([$emp_id]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        $employee_cache_by_id[$emp_id] = $emp ?: null;
        return $employee_cache_by_id[$emp_id];
    } catch (Exception $e) {
        return null;
    }
};

$lookup_employee_by_name = function($name) use ($pdo, &$employee_cache_by_name) {
    $name_clean = trim($name);
    if (empty($name_clean)) return null;
    $norm = strtolower(preg_replace('/[^a-z0-9]/', '', $name_clean));
    if (isset($employee_cache_by_name[$norm])) {
        return $employee_cache_by_name[$norm];
    }
    try {
        $stmt = $pdo->prepare("SELECT emp_id, name, designation, department, company, section FROM employee_info WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
        $stmt->execute([$name_clean]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        $employee_cache_by_name[$norm] = $emp ?: null;
        return $employee_cache_by_name[$norm];
    } catch (Exception $e) {
        return null;
    }
};

$lookup_historical_user_details = function($tbl, $user_name) use ($pdo) {
    $name_clean = trim($user_name);
    if (empty($name_clean)) return null;
    try {
        $stmt = $pdo->prepare("SELECT existing_dept, existing_user_designation, existing_section, existing_company, existing_user_id 
                               FROM `$tbl` 
                               WHERE (existing_user = ? OR existing_user_name = ?) 
                                 AND (existing_dept IS NOT NULL AND existing_dept != '') 
                               ORDER BY id DESC LIMIT 1");
        $stmt->execute([$name_clean, $name_clean]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Exception $e) {
        return null;
    }
};

// ── 6. Ingestion & Pre-Insert Interception Execution Loop ────────────────────
$imported_count = 0;
$failed_count = 0;
$updated_count = 0;
$skipped_duplicates_count = 0;
$skipped_empty_count = 0;
$auto_recovered_count = 0;

$errors_list = [];
$auto_recovered_details = [];
$audit_stats = [
    'total_audit_notices' => 0,
    'departments_restored' => 0,
    'designations_restored' => 0,
    'sections_restored' => 0,
    'companies_restored' => 0,
    'user_ids_restored' => 0,
    'user_names_restored' => 0
];

$pdo->beginTransaction();

foreach ($rows as $index => $row) {
    $row_num = $index + 2; // Row 1 is header
    $row_errors = [];

    // Extract core system values using dynamic dictionary
    $row_company = '';
    $row_unique = '';
    $row_serial = '';

    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? ($mapped_system_generated[$header] ?? '');
        $val_clean = sanitize_cell($val);
        if ($db_col === 'company_code') $row_company = $val_clean;
        if ($db_col === 'unique_code') $row_unique = $val_clean;
        if ($db_col === 'prd_serial_number') $row_serial = $val_clean;
    }

    // Detect and skip entirely blank/empty rows
    $has_meaningful_data = false;
    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? ($mapped_system_generated[$header] ?? '');
        if (in_array($db_col, ['company_code', 'unique_code'])) continue;
        $v_clean = sanitize_cell($val);
        if ($v_clean !== '' && !is_placeholder_val($v_clean)) {
            $has_meaningful_data = true;
            break;
        }
    }
    if (!$has_meaningful_data) {
        $skipped_empty_count++;
        continue;
    }

    // Company fallback
    if (empty($row_company) || is_placeholder_val($row_company)) {
        $row_company = $company;
    }
    if (empty($row_company) || !in_array($row_company, $valid_companies) || !check_company_access($row_company)) {
        $row_company = $company;
    }

    // Unique Code (Prefix) fallback
    if (empty($row_unique) || is_placeholder_val($row_unique)) {
        $cat_stmt = $pdo->prepare("SELECT short_name FROM categories
            WHERE slug = :slug OR REPLACE(slug, '-', '_') = :table
                OR LOWER(REPLACE(REPLACE(name, ' ', '_'), '-', '_')) = :name
            ORDER BY (slug = :preferred_slug) DESC LIMIT 1");
        $cat_stmt->execute([':slug' => $category, ':table' => $table_name, ':name' => $table_name, ':preferred_slug' => $category]);
        $row_unique = $cat_stmt->fetchColumn() ?: '';
        if (empty($row_unique)) {
            $clean_cat = preg_replace('/[^a-zA-Z]/', '', $category);
            $row_unique = strtoupper(substr($clean_cat, 0, 4) ?: 'ITEM');
        }
    }

    // Cell-level Sanitization and Date Processing
    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? '';
        if (empty($db_col)) continue;

        $val_clean = sanitize_cell($val);

        // Required check
        $is_db_required = false;
        foreach ($columns as $col) {
            if ($col['Field'] === $db_col && ($col['Null'] ?? 'YES') === 'NO' && ($col['Default'] ?? null) === null && strpos($col['Extra'] ?? '', 'auto_increment') === false) {
                $is_db_required = true;
                break;
            }
        }
        if (in_array($db_col, ['company_code', 'unique_code'])) {
            $is_db_required = false;
        }

        if ($is_db_required && ($val_clean === '' || is_placeholder_val($val_clean))) {
            if ($db_col === 'prd_serial_number') {
                $row[$header] = '';
            } elseif (strpos($db_col, 'date') !== false) {
                $row[$header] = '0000-00-00';
            } else {
                $row[$header] = 'N/A';
            }
        }

        // Employee ID preservation: preserve exact value from Excel without dropping
        if (in_array($db_col, ['existing_user_id', 'purchased_for_user_id', 'user_id'])) {
            $row[$header] = is_placeholder_val($val_clean) ? '' : $val_clean;
        }

        // Date normalization
        if (strpos($db_col, 'date') !== false && !empty($val_clean)) {
            if (is_placeholder_val($val_clean)) {
                $col_nullable = true;
                foreach ($columns as $col) {
                    if ($col['Field'] === $db_col && ($col['Null'] ?? 'YES') === 'NO') {
                        $col_nullable = false;
                        break;
                    }
                }
                $row[$header] = $col_nullable ? null : '0000-00-00';
            } elseif (is_numeric($val_clean)) {
                $unix_date = ($val_clean - 25569) * 86400;
                $row[$header] = date("Y-m-d", $unix_date);
            } else {
                $normalized = str_replace(['/', '.', ' '], '-', $val_clean);
                $parsed = false;
                $formats = ['Y-m-d', 'd-m-Y', 'm-d-Y', 'Y/m/d', 'd/m/Y', 'm/d/Y', 'Y.m.d', 'd.m.Y', 'm.d.Y', 'd-M-Y', 'd-M-y', 'Y-M-d'];
                foreach ($formats as $fmt) {
                    $d = DateTime::createFromFormat($fmt, $normalized);
                    if ($d && $d->format($fmt) === $normalized) {
                        $row[$header] = $d->format('Y-m-d');
                        $parsed = true;
                        break;
                    }
                }
                if (!$parsed) {
                    $ts = strtotime($val_clean);
                    if ($ts !== false && $ts > 0) {
                        $row[$header] = date('Y-m-d', $ts);
                        $parsed = true;
                    }
                }
                if (!$parsed) {
                    $row[$header] = '0000-00-00';
                }
            }
        }
    }

    // ── Check Duplicate Serial Number ──
    $is_duplicate = false;
    if (!empty($row_serial)) {
        try {
            $dup_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE prd_serial_number = ?");
            $dup_stmt->execute([$row_serial]);
            if ($dup_stmt->fetchColumn() > 0) {
                $is_duplicate = true;
            }
        } catch (Exception $e) {}
    }

    // Check duplicate purbani_serial_number if mapped from Excel
    $row_psn = '';
    $psn_header = array_search('purbani_serial_number', $mapped_system_generated);
    if ($psn_header !== false && isset($row[$psn_header])) {
        $row_psn = sanitize_cell($row[$psn_header]);
    }
    if (!empty($row_psn)) {
        try {
            $psn_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE purbani_serial_number = ?");
            $psn_stmt->execute([$row_psn]);
            if ($psn_stmt->fetchColumn() > 0) {
                $is_duplicate = true;
            }
        } catch (Exception $e) {}
    }

    // UPSERT support: if the Excel provides serial_no and a matching row exists,
    // UPDATE that row instead of inserting a duplicate.
    $excel_serial = null;
    $sn_header = array_search('serial_no', $mapped_system_generated);
    if ($sn_header !== false && isset($row[$sn_header]) && trim($row[$sn_header]) !== '') {
        $excel_serial = intval(trim($row[$sn_header]));
    }
    $existing_row_id = null;
    if ($excel_serial !== null) {
        try {
            $find_stmt = $pdo->prepare("SELECT id FROM `$table_name` WHERE company_code = ? AND serial_no = ? LIMIT 1");
            $find_stmt->execute([$row_company, $excel_serial]);
            $existing_row_id = $find_stmt->fetchColumn();
        } catch (Exception $e) {
            $existing_row_id = null;
        }
    }

    // If duplicate detected and not an intentional upsert, count as duplicate skip and proceed cleanly
    if ($is_duplicate && empty($existing_row_id)) {
        $skipped_duplicates_count++;
        error_log("Duplicate Skip - Row #$row_num: Serial '$row_serial' / PSN '$row_psn' already exists in '$table_name'. Row safely skipped.");
        continue;
    }

    // ── Employee verification against Manage Employees ──
    $assignment = $assignments[$index] ?? null;
    $employee_values = $assignmentValues($row, $assignment !== null);
    [$employee_errors, $employee_fills] = bulk_verify_assignment_row($employee_directory, $employee_values, $db_col_names, $company, $assignment);
    if ($employee_errors) {
        $failed_count++;
        $errors_list[] = [
            'row' => $row_num,
            'index' => $row['_origIndex'] ?? $index,
            'column' => $assignment === null ? 'Employee verification' : 'Assignment verification',
            'reason' => implode(' ', $employee_errors)
        ];
        continue;
    }

    // ── Begin Row Transaction via Savepoint ──
    try {
        $pdo->exec("SAVEPOINT row_savepoint");

        // 1. If existing row matched by serial, update it in place
        if (!empty($existing_row_id)) {
            $set_parts = [];
            $set_params = [];
            foreach ($row as $header => $val) {
                $db_col = $mapped_columns[$header] ?? '';
                if (empty($db_col) || in_array($db_col, ['company_code', 'unique_code'])) {
                    continue;
                }
                $val_clean = sanitize_cell($val);
                if ($val_clean === '' || is_placeholder_val($val_clean)) {
                    continue;
                }
                $set_parts[] = "`$db_col` = ?";
                $set_params[] = $val_clean;
            }
            foreach ($employee_fills as $fill_col => $fill_val) {
                $fill_at = array_search("`$fill_col` = ?", $set_parts, true);
                if ($fill_at !== false) {
                    $set_params[$fill_at] = $fill_val;
                } else {
                    $set_parts[] = "`$fill_col` = ?";
                    $set_params[] = $fill_val;
                }
            }
            $set_parts[] = "`emp_id` = ?";
            $set_params[] = $default_emp_id;
            $set_parts[] = "`delete_flag` = ?";
            $set_params[] = 0;
            $set_params[] = $existing_row_id;
            $upd_sql = "UPDATE `$table_name` SET " . implode(', ', $set_parts) . " WHERE id = ?";
            $upd_stmt = $pdo->prepare($upd_sql);
            $upd_stmt->execute($set_params);
            $pdo->exec("RELEASE SAVEPOINT row_savepoint");
            $updated_count++;
            continue;
        }

        // 2. Generate Serial Numbers
        $max_stmt = $pdo->prepare("SELECT MAX(serial_no) FROM `$table_name`");
        $max_stmt->execute();
        $max_serial = (int)$max_stmt->fetchColumn();
        $serialNo = $max_serial ? $max_serial + 1 : 1;
        $purbani_serial_number = $row_company . '-' . $row_unique . '-' . $serialNo;

        // ── 3. Build Associative Row Data for Insertion ─────────────────────
        $insert_data = [];

        // System Fields
        if (in_array('company_code', $db_col_names)) {
            $insert_data['company_code'] = $company;
        }
        if (in_array('unique_code', $db_col_names)) {
            $header_key = array_search('unique_code', $mapped_columns);
            $insert_data['unique_code'] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $row_unique;
        }
        if (in_array('serial_no', $db_col_names)) {
            $header_key = array_search('serial_no', $mapped_system_generated);
            $insert_data['serial_no'] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? intval(trim($row[$header_key])) : $serialNo;
        }
        if (in_array('purbani_serial_number', $db_col_names)) {
            $header_key = array_search('purbani_serial_number', $mapped_system_generated);
            $insert_data['purbani_serial_number'] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $purbani_serial_number;
        }
        if (in_array('item_name', $db_col_names)) {
            $header_key = array_search('item_name', $mapped_system_generated);
            $insert_data['item_name'] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : ucfirst(strtolower($category));
        }
        if (in_array('emp_id', $db_col_names)) {
            $header_key = array_search('emp_id', $mapped_system_generated);
            $insert_data['emp_id'] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $default_emp_id;
        }
        if (in_array('date_and_time', $db_col_names)) {
            $header_key = array_search('date_and_time', $mapped_system_generated);
            if ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') {
                $val_clean = trim($row[$header_key]);
                if (is_numeric($val_clean)) {
                    $unix_date = ($val_clean - 25569) * 86400;
                    $insert_data['date_and_time'] = date("Y-m-d H:i:s", $unix_date);
                } else {
                    $insert_data['date_and_time'] = $val_clean;
                }
            } else {
                $insert_data['date_and_time'] = date('Y-m-d H:i:s');
            }
        }

        // Protected Fields
        if (in_array('delete_flag', $db_col_names)) $insert_data['delete_flag'] = 0;
        if (in_array('transfer_flag', $db_col_names)) $insert_data['transfer_flag'] = 0;
        if (in_array('scrap_flag', $db_col_names)) $insert_data['scrap_flag'] = 0;
        if (in_array('h_w_replace_history', $db_col_names)) $insert_data['h_w_replace_history'] = '';

        // User Editable and Custom Fields from Excel
        foreach ($row as $header => $val) {
            $db_col = $mapped_columns[$header] ?? '';
            if (empty($db_col) || in_array($db_col, ['company_code', 'unique_code'])) {
                continue;
            }
            $val_clean = sanitize_cell($val);
            if ($val_clean === '' || is_placeholder_val($val_clean)) {
                $is_nullable = true;
                foreach ($columns as $col) {
                    if ($col['Field'] === $db_col && ($col['Null'] ?? 'YES') === 'NO') {
                        $is_nullable = false;
                        break;
                    }
                }
                if ($is_nullable) {
                    $val_clean = null;
                } elseif (strpos($db_col, 'date') !== false) {
                    $val_clean = '0000-00-00';
                } else {
                    $val_clean = '';
                }
            }
            $insert_data[$db_col] = $val_clean;
        }

        // Auto-fill required columns absent from Excel
        foreach ($auto_fill_required as $af_col) {
            if (!in_array($af_col, $db_col_names) || isset($insert_data[$af_col])) {
                continue;
            }
            $af_not_null = false;
            foreach ($columns as $col) {
                if ($col['Field'] === $af_col && ($col['Null'] ?? 'YES') === 'NO') {
                    $af_not_null = true;
                    break;
                }
            }
            $af_val = $af_not_null ? 'N/A' : null;
            if (strpos($af_col, 'date') !== false) {
                $af_val = $af_not_null ? '0000-00-00' : null;
            }
            $insert_data[$af_col] = $af_val;
        }

        // Employee fields always use the exact Manage Employees values.
        foreach ($employee_fills as $fill_col => $fill_val) {
            $insert_data[$fill_col] = $fill_val;
        }

        // ── 4. PRE-INSERT INTERCEPTION & SMART ALLOCATION AUTO-RECOVERY ─────
        // Identify assigned user keys across heterogeneous schemas
        $target_uid_col = in_array('existing_user_id', $db_col_names) ? 'existing_user_id' : (in_array('user_id', $db_col_names) ? 'user_id' : null);
        $target_uname_col = in_array('existing_user', $db_col_names) ? 'existing_user' : (in_array('existing_user_name', $db_col_names) ? 'existing_user_name' : (in_array('purchased_for_user', $db_col_names) ? 'purchased_for_user' : null));
        $target_dept_col = in_array('existing_dept', $db_col_names) ? 'existing_dept' : (in_array('assigned_department', $db_col_names) ? 'assigned_department' : (in_array('user_dept', $db_col_names) ? 'user_dept' : null));
        $target_desig_col = in_array('existing_user_designation', $db_col_names) ? 'existing_user_designation' : (in_array('user_designation', $db_col_names) ? 'user_designation' : null);
        $target_sec_col = in_array('existing_section', $db_col_names) ? 'existing_section' : null;
        $target_comp_col = in_array('existing_company', $db_col_names) ? 'existing_company' : null;

        $cur_uid = ($target_uid_col && !empty($insert_data[$target_uid_col])) ? intval($insert_data[$target_uid_col]) : 0;
        $cur_uname = ($target_uname_col && !empty($insert_data[$target_uname_col])) ? trim($insert_data[$target_uname_col]) : '';
        $cur_dept = ($target_dept_col && !empty($insert_data[$target_dept_col])) ? trim($insert_data[$target_dept_col]) : '';
        $cur_desig = ($target_desig_col && !empty($insert_data[$target_desig_col])) ? trim($insert_data[$target_desig_col]) : '';
        $cur_sec = ($target_sec_col && !empty($insert_data[$target_sec_col])) ? trim($insert_data[$target_sec_col]) : '';
        $cur_comp = ($target_comp_col && !empty($insert_data[$target_comp_col])) ? trim($insert_data[$target_comp_col]) : '';

        $restored_fields_this_row = [];

        // Route A: Known Employee ID -> Restore missing allocation details from employee_info
        if ($assignment === null && $cur_uid > 0) {
            $emp_profile = $lookup_employee_by_id($cur_uid);
            if ($emp_profile) {
                // Restore Employee Name
                if ($target_uname_col && (empty($cur_uname) || is_placeholder_val($cur_uname)) && !empty($emp_profile['name'])) {
                    $insert_data[$target_uname_col] = $emp_profile['name'];
                    $restored_fields_this_row[] = "User Name [{$emp_profile['name']}]";
                    $audit_stats['user_names_restored']++;
                    error_log("Auto-Audit - Row #$row_num: User Name was missing/dropped. Restored '{$emp_profile['name']}' from employee_info for Emp ID #$cur_uid.");
                }
                // Restore Department
                if ($target_dept_col && (empty($cur_dept) || is_placeholder_val($cur_dept)) && !empty($emp_profile['department'])) {
                    $insert_data[$target_dept_col] = $emp_profile['department'];
                    $restored_fields_this_row[] = "Department [{$emp_profile['department']}]";
                    $audit_stats['departments_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Department was missing/dropped. Restored '{$emp_profile['department']}' from employee_info for Emp ID #$cur_uid.");
                }
                // Restore Designation
                if ($target_desig_col && (empty($cur_desig) || is_placeholder_val($cur_desig)) && !empty($emp_profile['designation'])) {
                    $insert_data[$target_desig_col] = $emp_profile['designation'];
                    $restored_fields_this_row[] = "Designation [{$emp_profile['designation']}]";
                    $audit_stats['designations_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Designation was missing/dropped. Restored '{$emp_profile['designation']}' from employee_info for Emp ID #$cur_uid.");
                }
                // Restore Section
                if ($target_sec_col && (empty($cur_sec) || is_placeholder_val($cur_sec)) && !empty($emp_profile['section'])) {
                    $insert_data[$target_sec_col] = $emp_profile['section'];
                    $restored_fields_this_row[] = "Section [{$emp_profile['section']}]";
                    $audit_stats['sections_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Section was missing/dropped. Restored '{$emp_profile['section']}' from employee_info for Emp ID #$cur_uid.");
                }
                // Restore Company
                if ($target_comp_col && (empty($cur_comp) || is_placeholder_val($cur_comp)) && !empty($emp_profile['company'])) {
                    $insert_data[$target_comp_col] = $emp_profile['company'];
                    $restored_fields_this_row[] = "Company [{$emp_profile['company']}]";
                    $audit_stats['companies_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Company was missing/dropped. Restored '{$emp_profile['company']}' from employee_info for Emp ID #$cur_uid.");
                }
            }
        }
        // Route B: Missing Employee ID, but Known Name -> Match against directory & historical records
        elseif ($assignment === null && !empty($cur_uname) && !is_placeholder_val($cur_uname)) {
            $emp_profile = $lookup_employee_by_name($cur_uname);
            if ($emp_profile) {
                if ($target_uid_col && empty($cur_uid) && !empty($emp_profile['emp_id'])) {
                    $insert_data[$target_uid_col] = $emp_profile['emp_id'];
                    $restored_fields_this_row[] = "Employee ID [{$emp_profile['emp_id']}]";
                    $audit_stats['user_ids_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Employee ID was missing/dropped. Restored '{$emp_profile['emp_id']}' from employee_info for User '{$cur_uname}'.");
                }
                if ($target_dept_col && (empty($cur_dept) || is_placeholder_val($cur_dept)) && !empty($emp_profile['department'])) {
                    $insert_data[$target_dept_col] = $emp_profile['department'];
                    $restored_fields_this_row[] = "Department [{$emp_profile['department']}]";
                    $audit_stats['departments_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Department was missing/dropped. Restored '{$emp_profile['department']}' from employee_info for User '{$cur_uname}'.");
                }
                if ($target_desig_col && (empty($cur_desig) || is_placeholder_val($cur_desig)) && !empty($emp_profile['designation'])) {
                    $insert_data[$target_desig_col] = $emp_profile['designation'];
                    $restored_fields_this_row[] = "Designation [{$emp_profile['designation']}]";
                    $audit_stats['designations_restored']++;
                    error_log("Auto-Audit - Row #$row_num: Designation was missing/dropped. Restored '{$emp_profile['designation']}' from employee_info for User '{$cur_uname}'.");
                }
                if ($target_sec_col && (empty($cur_sec) || is_placeholder_val($cur_sec)) && !empty($emp_profile['section'])) {
                    $insert_data[$target_sec_col] = $emp_profile['section'];
                    $restored_fields_this_row[] = "Section [{$emp_profile['section']}]";
                    $audit_stats['sections_restored']++;
                }
                if ($target_comp_col && (empty($cur_comp) || is_placeholder_val($cur_comp)) && !empty($emp_profile['company'])) {
                    $insert_data[$target_comp_col] = $emp_profile['company'];
                    $restored_fields_this_row[] = "Company [{$emp_profile['company']}]";
                    $audit_stats['companies_restored']++;
                }
            } else {
                // Route C: Historical Asset Database Fallback Lookup
                $hist = $lookup_historical_user_details($table_name, $cur_uname);
                if ($hist) {
                    if ($target_dept_col && (empty($cur_dept) || is_placeholder_val($cur_dept)) && !empty($hist['existing_dept'])) {
                        $insert_data[$target_dept_col] = $hist['existing_dept'];
                        $restored_fields_this_row[] = "Department [{$hist['existing_dept']} (hist)]";
                        $audit_stats['departments_restored']++;
                        error_log("Auto-Audit - Row #$row_num: Department was missing/dropped. Restored '{$hist['existing_dept']}' from historical records for User '{$cur_uname}'.");
                    }
                    if ($target_desig_col && (empty($cur_desig) || is_placeholder_val($cur_desig)) && !empty($hist['existing_user_designation'])) {
                        $insert_data[$target_desig_col] = $hist['existing_user_designation'];
                        $restored_fields_this_row[] = "Designation [{$hist['existing_user_designation']} (hist)]";
                        $audit_stats['designations_restored']++;
                        error_log("Auto-Audit - Row #$row_num: Designation was missing/dropped. Restored '{$hist['existing_user_designation']}' from historical records for User '{$cur_uname}'.");
                    }
                }
            }
        }

        if (!empty($restored_fields_this_row)) {
            $auto_recovered_count++;
            $audit_stats['total_audit_notices'] += count($restored_fields_this_row);
            $auto_recovered_details[] = [
                'row' => $row_num,
                'user' => $cur_uname ?: "ID: $cur_uid",
                'restored' => implode(', ', $restored_fields_this_row)
            ];
        }

        // Uploads never change Manage Employees; it is the source of truth.

        // ── 5. Prepare and Execute Single Unified Insert ────────────────────
        $cols = array_keys($insert_data);
        $vals = array_values($insert_data);

        $sql = "INSERT INTO `$table_name` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
        $ins_stmt = $pdo->prepare($sql);
        $ins_stmt->execute($vals);

        $pdo->exec("RELEASE SAVEPOINT row_savepoint");
        $imported_count++;

    } catch (Exception $e) {
        $pdo->exec("ROLLBACK TO SAVEPOINT row_savepoint");
        $failed_count++;
        error_log("Database Insert Error - Row #$row_num: " . $e->getMessage());
        $errors_list[] = [
            'row' => $row_num,
            'index' => $row['_origIndex'] ?? $index,
            'column' => 'Database Insert',
            'reason' => 'SQL Error: ' . $e->getMessage()
        ];
    }
}

$pdo->commit();

// ── 7. Output Comprehensive Post-Upload Summary Report ───────────────────────
echo json_encode([
    'status' => 'success',
    'total_rows' => count($rows),
    'imported' => $imported_count,
    'updated' => $updated_count,
    'skipped_duplicates' => $skipped_duplicates_count,
    'skipped_empty' => $skipped_empty_count,
    'failed' => $failed_count,
    'auto_recovered_count' => $auto_recovered_count,
    'auto_recovered_details' => array_slice($auto_recovered_details, 0, 50),
    'audit_stats' => $audit_stats,
    'errors' => $errors_list
]);
?>
