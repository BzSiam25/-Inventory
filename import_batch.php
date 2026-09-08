<?php
// import_batch.php
// Production-grade Dynamic Bulk Excel Import Engine.
// Maps Excel headers to database columns using schema introspection and fuzzy matching.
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

if (empty($category) || empty($company) || empty($rows)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing category, company, or data rows.']);
    exit;
}

// Map category to database table name dynamically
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

// Fetch table schema dynamically via centralized schema introspection
try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($columns)) {
        // Double check against valid categories or fallback to assets
        $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ?");
        $stmt_cat->execute([$category, str_replace('_', '-', $category)]);
        if (!$stmt_cat->fetch()) {
            echo json_encode(['status' => 'error', 'message' => "Category/Table '$table_name' is invalid or not found."]);
            exit;
        }
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch table schema: ' . $e->getMessage()]);
    exit;
}

// Clean utility to normalize header and column names dynamically
if (!function_exists('clean')) {
    function clean($str) {
        $str = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string)$str)));
        // Core dynamic alias normalization to support common abbreviations:
        $aliases = [
            'serialnumber' => 'prdserialnumber',
            'prdserial' => 'prdserialnumber',
            'prdserialnumber' => 'prdserialnumber',
            'productserialnumber' => 'prdserialnumber',
            'productserialno' => 'prdserialnumber',
            'productserial' => 'prdserialnumber',
            'deviceserialnumber' => 'prdserialnumber',
            'hardwareserialnumber' => 'prdserialnumber',
            'mfgserialnumber' => 'prdserialnumber',
            'manufacturerserialnumber' => 'prdserialnumber',
            'pridserialnumber' => 'prdserialnumber',
            'purbaniserialno' => 'purbaniserialnumber',
            'purbaniserialnumber' => 'purbaniserialnumber',
            'purbanitag' => 'purbaniserialnumber',
            'printertag' => 'purbaniserialnumber',
            'laptoptag' => 'purbaniserialnumber',
            'servertag' => 'purbaniserialnumber',
            'company' => 'companycode',
            'companycode' => 'companycode',
            'uniquecode' => 'uniquecode',
            'serialno' => 'serialno',
            'sl' => 'serialno',
            'slno' => 'serialno',
            'itemname' => 'itemname',
            'brandmodel' => 'brandmodel',
            'brand' => 'brandmodel',
            'model' => 'brandmodel',
            'printermodel' => 'brandmodel',
            'devicemodel' => 'brandmodel',
            'specification' => 'specification',
            'specs' => 'specification',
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
            'displaysizeinch' => 'displaysize',
            'displaysize' => 'displaysize',
            'screensize' => 'displaysize',
            'installedlocation' => 'installedlocation',
            'installationlocation' => 'installedlocation',
            'location' => 'installedlocation',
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
            'existinguser' => 'existinguser',
            'existingusername' => 'existinguser',
            'existingusersname' => 'existinguser',
            'user' => 'existinguser',
            'username' => 'existinguser',
            'currentuser' => 'existinguser',
            'existinguserid' => 'existinguserid',
            'existingusersid' => 'existinguserid',
            'existinguserids' => 'existinguserid',
            'existingempolyeeid' => 'existinguserid',
            'empid' => 'existinguserid',
            'employeeid' => 'existinguserid',
            'userempid' => 'existinguserid',
            'existinguserdesignation' => 'existinguserdesignation',
            'existingusersdesignation' => 'existinguserdesignation',
            'userdesignation' => 'existinguserdesignation',
            'designation' => 'existinguserdesignation',
            'existinguserdept' => 'existingdept',
            'existingusersdept' => 'existingdept',
            'existinguserdepartment' => 'existingdept',
            'existingdept' => 'existingdept',
            'department' => 'existingdept',
            'dept' => 'existingdept',
            'assigneddepartment' => 'existingdept',
            'existingusercompany' => 'existingcompany',
            'existinguserscompany' => 'existingcompany',
            'existingcompany' => 'existingcompany',
            'usercompany' => 'existingcompany',
            'existingsection' => 'existingsection',
            'existingusersection' => 'existingsection',
            'existinguserssection' => 'existingsection',
            'section' => 'existingsection',
            'usersection' => 'existingsection',
            'purchaseforuser' => 'purchasedforuser',
            'purchasedforuser' => 'purchasedforuser',
            'purchasefor' => 'purchasedforuser',
            'assignedto' => 'purchasedforuser',
            'purchaseforuserid' => 'purchasedforuserid',
            'purchasedforuserid' => 'purchasedforuserid',
            'purchaseforuserdesignation' => 'purchasedforuserdesignation',
            'purchasedforuserdesignation' => 'purchasedforuserdesignation',
            'purchasedforusersdesignation' => 'purchasedforuserdesignation',
            'purchaseforuserdepartment' => 'purchasedfordept',
            'purchasedforuserdept' => 'purchasedfordept',
            'purchasedfordept' => 'purchasedfordept',
            'purchasedforusersection' => 'purchasedforusersection',
            'purchasedusersection' => 'purchasedforusersection',
            'purchasedusercompany' => 'purchasedforusercompany',
            'purchaseduserscompany' => 'purchasedforusercompany',
            'purchasedforusercompany' => 'purchasedforusercompany',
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
            'assigneddate' => 'assigndate'
        ];
        return $aliases[$str] ?? $str;
    }
}


// Define Field Groups
$protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];
$system_fields = ['serial_no', 'purbani_serial_number', 'item_name', 'emp_id', 'date_and_time'];

// Extract first row headers
if (empty($rows) || empty($rows[0])) {
    echo json_encode(['status' => 'error', 'message' => 'No data rows received for import.']);
    exit;
}
$excel_headers = array_keys($rows[0]);

$mapped_columns = [];          // User editable mapped columns
$mapped_system_generated = []; // System generated mapped columns
$mapped_protected = [];        // Protected mapped columns
$unmapped_headers = [];        // Truly unknown columns

foreach ($excel_headers as $header) {
    $clean_header = clean($header);
    
    $matched = false;
    foreach ($columns as $col) {
        $col_name = $col['Field'];
        if (clean($col_name) === $clean_header) {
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
    }
}

// 1. Unknown columns are ignored (no strict 1:1 policy)
if (!empty($unmapped_headers)) {
    // Log but don't reject — unknown columns are simply ignored during import
}

// 2. Identify missing required database columns
$missing_required = [];
$auto_fill_required = []; // Required columns absent from Excel -> auto-generated at insert time
foreach ($columns as $col) {
    $col_name = $col['Field'];
    // We only require user-editable fields (excluding protected, system generated, and company_code fallback)
    if (in_array($col_name, $protected_fields) || in_array($col_name, $system_fields) || $col_name === 'company_code') {
        continue;
    }
    // Required if NOT NULL, has no default value, and is not auto-increment
    if ($col['Null'] === 'NO' && $col['Default'] === null && strpos($col['Extra'], 'auto_increment') === false) {
        if (!in_array($col_name, $mapped_columns)) {
            $missing_required[] = $col_name;
            $auto_fill_required[] = $col_name;
        }
    }
}

// Required columns absent from the Excel are auto-filled (e.g. prd_serial_number)
// instead of rejecting the whole file.

// Fetch valid companies from factory names (same source as rest of the app)
$valid_companies = array_keys(get_factory_names());

try {
    $emp_stmt = $pdo->prepare("SELECT emp_id FROM employee_info");
    $emp_stmt->execute();
    $valid_emp_ids = $emp_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $valid_emp_ids = [];
}

// Validate the session emp_id against employee_info
$default_emp_id = null;
if (!empty($_SESSION['emp_id']) && in_array((int)$_SESSION['emp_id'], $valid_emp_ids)) {
    $default_emp_id = (int)$_SESSION['emp_id'];
} elseif (!empty($valid_emp_ids)) {
    // Fallback to first valid employee
    $default_emp_id = (int)$valid_emp_ids[0];
}

$imported_count = 0;
$failed_count = 0;
$updated_count = 0;
$errors_list = [];
$pdo->beginTransaction();

foreach ($rows as $index => $row) {
    $row_num = $index + 2; // Row 1 is header
    $row_errors = [];
    
    // Extract row values using mapped columns
    $row_company = '';
    $row_unique = '';
    $row_serial = '';
    
    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? '';
        if ($db_col === 'company_code') $row_company = trim($val);
        if ($db_col === 'unique_code') $row_unique = trim($val);
        if ($db_col === 'prd_serial_number') $row_serial = trim($val);
    }
    
    // Treat placeholder values as empty (e.g. '-', 'N/A', 'NA', '--', zero-dates like '000-000-00', '00-00-0000')
    $is_placeholder = function($v) {
        $trimmed = strtoupper(trim((string)$v));
        if (in_array($trimmed, ['', '-', '--', '---', 'N/A', 'NA', 'NULL', 'NONE', '0', '00', '000', '0000', '0000-00-00', '000-00-00', '00-00-0000', '0/0/0', '00/00/0000'])) {
            return true;
        }
        if (preg_match('/^[0\-\/\.\s]+$/', $trimmed)) {
            return true;
        }
        return false;
    };

    // Detect and skip entirely blank/empty rows (e.g. trailing formatted Excel rows)
    $has_meaningful_data = false;
    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? '';
        if (in_array($db_col, ['company_code', 'unique_code'])) continue;
        $v_clean = trim((string)$val);
        if ($v_clean !== '' && !$is_placeholder($v_clean)) {
            $has_meaningful_data = true;
            break;
        }
    }
    if (!$has_meaningful_data) {
        $skipped_count++;
        continue;
    }
    
    if (empty($row_company) || $is_placeholder($row_company)) $row_company = $company;
    
    // Validate required system keys
    if (empty($row_company)) {
        $row_errors[] = ['column' => 'Company Code', 'reason' => 'Company Code is empty.'];
    } elseif (!in_array($row_company, $valid_companies)) {
        // Invalid value from Excel — fall back to the wizard-selected company instead of rejecting the row.
        $row_company = $company;
        if (empty($row_company)) {
            $row_errors[] = ['column' => 'Company Code', 'reason' => 'Invalid Company Code and no fallback company selected.'];
        }
    }
    
    if (empty($row_unique) || $is_placeholder($row_unique)) {
        $row_unique = '';
    }
    
    if (empty($row_unique)) {
        // Fallback: Use category short name if missing
        $list_category = str_replace([' ', '-'], '_', ucwords(str_replace(['-', '_'], ' ', $category)));
        if (strtolower($category) === 'desktop-pc' || strtolower($category) === 'desktop_pc') {
            $list_category = 'Desktop_PC';
        } elseif (strtolower($category) === 'router-and-ap' || strtolower($category) === 'router_and_ap') {
            $list_category = 'Router_and_AP';
        } elseif (strtolower($category) === 'dvr-nvr' || strtolower($category) === 'dvr_nvr') {
            // Check list table output: DVR or NVR? Let's just try to match if possible, but list has DVR and NVR separate. 
            // In the DB `labels_tables` array, DVR-NVR maps to dvr_nvr.
            // Let's just do a generic check.
        }
        $cat_stmt = $pdo->prepare("SELECT short_name FROM list WHERE item_name = :category OR item_name = :raw_cat LIMIT 1");
        $cat_stmt->execute([':category' => $list_category, ':raw_cat' => $category]);
        $row_unique = $cat_stmt->fetchColumn() ?: '';
        
        if (empty($row_unique)) {
            // Dynamic fallback: generate 3-4 character prefix from category name
            $clean_cat = preg_replace('/[^a-zA-Z]/', '', $category);
            $row_unique = strtoupper(substr($clean_cat, 0, 4) ?: 'ITEM');
        }
    }
    
    // Process and validate cells
    foreach ($row as $header => $val) {
        $db_col = $mapped_columns[$header] ?? '';
        if (empty($db_col)) continue;
        
        $val_clean = trim($val);
        
        // Required value checks
        // Check if DB column is required
        $is_db_required = false;
        foreach ($columns as $col) {
            if ($col['Field'] === $db_col) {
                if ($col['Null'] === 'NO' && $col['Default'] === null && strpos($col['Extra'], 'auto_increment') === false) {
                    $is_db_required = true;
                }
                break;
            }
        }
        // Skip required-check for auto-resolved columns: company_code falls back to
        // the wizard-selected company, unique_code falls back to the category short name.
        if (in_array($db_col, ['company_code', 'unique_code'])) {
            $is_db_required = false;
        }
        if ($is_db_required && ($val_clean === '' || $val_clean === null || $is_placeholder($val_clean))) {
            // Auto-fill required fields instead of rejecting the row:
            // prd_serial_number falls back to the generated Purbani serial, dates to zero-date.
            if ($db_col === 'prd_serial_number') {
                $row[$header] = ''; // will be filled at insert time with $purbani_serial_number
            } elseif (strpos($db_col, 'date') !== false) {
                $row[$header] = '0000-00-00';
            } else {
                $row[$header] = '';
            }
        }
        
        // Employee ID format and existence check — silently nullify invalid values
        if (in_array($db_col, ['existing_user_id', 'purchased_for_user_id', 'user_id'])) {
            if ($val_clean === '' || $val_clean === null || !is_numeric($val_clean) || (int)$val_clean === 0 || !in_array((int)$val_clean, $valid_emp_ids)) {
                $row[$header] = '';
            }
        }
        
        // Date validation and conversion — supports YYYY-MM-DD, DD-MM-YYYY, DD/MM/YYYY, etc.
        // Placeholder values (N/A, -, NULL, 000-000-00, etc.) are treated as empty dates.
        if (strpos($db_col, 'date') !== false && !empty($val_clean)) {
            if ($is_placeholder($val_clean)) {
                // For NOT NULL date columns, use zero date; otherwise NULL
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
                $normalized = str_replace(['/', '.', ' '], '-', trim($val_clean));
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
                    $row_errors[] = ['column' => $header, 'reason' => "Invalid Date format '$val_clean' (Use YYYY-MM-DD or DD-MM-YYYY)."];
                }
            }
        }
    }
    
    // Check duplicate serial number (without delete_flag filter to avoid PK/UNI collisions)
    if (!empty($row_serial)) {
        try {
            $dup_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE prd_serial_number = ?");
            $dup_stmt->execute([$row_serial]);
            if ($dup_stmt->fetchColumn() > 0) {
                $row_errors[] = ['column' => 'PRD Serial Number', 'reason' => "Duplicate PRD serial number '$row_serial' already exists."];
            }
        } catch (Exception $e) {
            // Ignore
        }
    }
    
    // Check duplicate purbani_serial_number if mapped from Excel
    $row_psn = '';
    $psn_header = array_search('purbani_serial_number', $mapped_system_generated);
    if ($psn_header !== false && isset($row[$psn_header])) {
        $row_psn = trim($row[$psn_header]);
    }
    if (!empty($row_psn)) {
        try {
            $psn_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE purbani_serial_number = ?");
            $psn_stmt->execute([$row_psn]);
            if ($psn_stmt->fetchColumn() > 0) {
                $row_errors[] = ['column' => 'Purbani Serial Number', 'reason' => "Duplicate primary key '$row_psn' already exists."];
            }
        } catch (Exception $e) {
            // Ignore
        }
    }
    
    if (!empty($row_errors)) {
        $failed_count++;
        foreach ($row_errors as $err) {
            $errors_list[] = [
                'row' => $row_num,
                'column' => $err['column'],
                'reason' => $err['reason']
            ];
        }
        continue;
    }
    
    // UPSERT support: if the Excel provides serial_no and a matching row exists,
    // UPDATE that row (fill in prd_serial_number etc.) instead of inserting a duplicate.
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
    
    // Insert or update row using SAVEPOINT to ensure transaction isolation per row
    try {
        $pdo->exec("SAVEPOINT row_savepoint");
        
        // If an existing row matched by (company_code, serial_no), update it in place.
        if (!empty($existing_row_id)) {
            $set_parts = [];
            $set_params = [];
            foreach ($row as $header => $val) {
                $db_col = $mapped_columns[$header] ?? '';
                if (empty($db_col) || in_array($db_col, ['company_code', 'unique_code'])) {
                    continue;
                }
                $val_clean = trim($val);
                if ($val_clean === '' || $val_clean === null || $is_placeholder($val_clean)) {
                    continue; // don't wipe existing values with empty cells
                }
                $set_parts[] = "`$db_col` = ?";
                $set_params[] = $val_clean;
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
        
        // Get next serial number (globally across the table to preserve manual entry logic)
        $max_stmt = $pdo->prepare("SELECT MAX(serial_no) FROM `$table_name`");
        $max_stmt->execute();
        $max_serial = (int)$max_stmt->fetchColumn();
        $serialNo = $max_serial ? $max_serial + 1 : 1;
        
        // Generate purbani_serial_number
        $purbani_serial_number = $row_company . '-' . $row_unique . '-' . $serialNo;
        
        // Get all database column fields and all mapped column names
        $db_col_names = array_column($columns, 'Field');
        $all_mapped_cols = array_merge(
            array_values($mapped_columns),
            array_values($mapped_system_generated),
            array_values($mapped_protected)
        );
        
        $insert_cols = [];
        $insert_placeholders = [];
        $insert_params = [];
        
        // 1. company_code — FORCE to the wizard-selected company (ignore Excel value for consistency)
        if (in_array('company_code', $db_col_names)) {
            $insert_cols[] = '`company_code`';
            $insert_placeholders[] = '?';
            $insert_params[] = $company;
        }
        
        // 2. unique_code (User editable)
        if (in_array('unique_code', $db_col_names)) {
            $insert_cols[] = '`unique_code`';
            $insert_placeholders[] = '?';
            $header_key = array_search('unique_code', $mapped_columns);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $row_unique;
        }
        
        // 3. serial_no (System generated - import if present, auto-generate if absent)
        if (in_array('serial_no', $db_col_names)) {
            $insert_cols[] = '`serial_no`';
            $insert_placeholders[] = '?';
            $header_key = array_search('serial_no', $mapped_system_generated);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? intval(trim($row[$header_key])) : $serialNo;
        }
        
        // 4. purbani_serial_number (System generated - import if present, auto-generate if absent)
        if (in_array('purbani_serial_number', $db_col_names)) {
            $insert_cols[] = '`purbani_serial_number`';
            $insert_placeholders[] = '?';
            $header_key = array_search('purbani_serial_number', $mapped_system_generated);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $purbani_serial_number;
        }
        
        // 5. item_name (System generated - import if present, auto-generate if absent)
        if (in_array('item_name', $db_col_names)) {
            $insert_cols[] = '`item_name`';
            $insert_placeholders[] = '?';
            $header_key = array_search('item_name', $mapped_system_generated);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : ucfirst(strtolower($category));
        }
        
        // 6. emp_id (System generated - import if present, auto-generate from session if absent)
        if (in_array('emp_id', $db_col_names)) {
            $insert_cols[] = '`emp_id`';
            $insert_placeholders[] = '?';
            $header_key = array_search('emp_id', $mapped_system_generated);
            if ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') {
                $insert_params[] = trim($row[$header_key]);
            } elseif ($default_emp_id !== null) {
                $insert_params[] = $default_emp_id;
            } else {
                $insert_params[] = null;
            }
        }
        
        // 7. date_and_time (System generated - import if present, auto-generate if absent)
        if (in_array('date_and_time', $db_col_names)) {
            $insert_cols[] = '`date_and_time`';
            $header_key = array_search('date_and_time', $mapped_system_generated);
            if ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') {
                $insert_placeholders[] = '?';
                $val_clean = trim($row[$header_key]);
                if (is_numeric($val_clean)) {
                    $unix_date = ($val_clean - 25569) * 86400;
                    $insert_params[] = date("Y-m-d H:i:s", $unix_date);
                } else {
                    $insert_params[] = $val_clean;
                }
            } else {
                $insert_placeholders[] = '?';
                $insert_params[] = date('Y-m-d H:i:s');
            }
        }

        // 8. Protected fields (always internally generated, never imported from Excel)
        if (in_array('delete_flag', $db_col_names)) {
            $insert_cols[] = '`delete_flag`';
            $insert_placeholders[] = '?';
            $insert_params[] = 0;
        }
        if (in_array('transfer_flag', $db_col_names)) {
            $insert_cols[] = '`transfer_flag`';
            $insert_placeholders[] = '?';
            $insert_params[] = 0;
        }
        if (in_array('scrap_flag', $db_col_names)) {
            $insert_cols[] = '`scrap_flag`';
            $insert_placeholders[] = '?';
            $insert_params[] = 0;
        }
        if (in_array('h_w_replace_history', $db_col_names)) {
            $insert_cols[] = '`h_w_replace_history`';
            $insert_placeholders[] = '?';
            $insert_params[] = '';
        }
        
        // 9. Foreign key fields fallback to NULL instead of DB default 0
        $fk_fields = ['existing_user_id', 'purchased_for_user_id', 'user_id'];
        foreach ($fk_fields as $fk) {
            if (!in_array($fk, $all_mapped_cols) && in_array($fk, $db_col_names)) {
                $insert_cols[] = "`$fk`";
                $insert_placeholders[] = '?';
                $insert_params[] = null;
            }
        }
        
        // 10. Auto-fill required columns that were missing from the Excel file.
        foreach ($auto_fill_required as $af_col) {
            if (!in_array($af_col, $db_col_names) || in_array($af_col, $insert_cols)) {
                continue;
            }
            if (in_array($af_col, $all_mapped_cols)) {
                continue;
            }
            // Determine if the column is NOT NULL in the database
            $af_not_null = false;
            foreach ($columns as $col) {
                if ($col['Field'] === $af_col && $col['Null'] === 'NO') {
                    $af_not_null = true;
                    break;
                }
            }
            $af_value = null;
            if ($af_col === 'unique_code') {
                $af_value = $row_unique;
            } elseif (strpos($af_col, 'date') !== false) {
                $af_value = null;
            } elseif ($af_not_null) {
                // NOT NULL non-date column: use a placeholder so the insert never fails.
                $af_value = 'N/A';
            }
            // Never insert NULL into a NOT NULL column
            if ($af_not_null && ($af_value === null || $af_value === '')) {
                $af_value = 'N/A';
            }
            $insert_cols[] = "`$af_col`";
            $insert_placeholders[] = '?';
            $insert_params[] = $af_value;
        }
        
        // Map user editable data fields from Excel row
        foreach ($row as $header => $val) {
            $db_col = $mapped_columns[$header] ?? '';
            if (empty($db_col) || in_array($db_col, ['company_code', 'unique_code'])) {
                continue;
            }
            
            $val_clean = trim($val);
            if ($val_clean === '' || $val_clean === null || $is_placeholder($val_clean)) {
                // Check if nullable in database
                $is_nullable = true;
                foreach ($columns as $col) {
                    if ($col['Field'] === $db_col && $col['Null'] === 'NO') {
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
            
            $insert_cols[] = "`$db_col`";
            $insert_placeholders[] = '?';
            $insert_params[] = $val_clean;
        }
        
        $sql = "INSERT INTO `$table_name` (" . implode(', ', $insert_cols) . ") VALUES (" . implode(', ', $insert_placeholders) . ")";
        $ins_stmt = $pdo->prepare($sql);
        $ins_stmt->execute($insert_params);
        
        $pdo->exec("RELEASE SAVEPOINT row_savepoint");
        $imported_count++;
    } catch (Exception $e) {
        $pdo->exec("ROLLBACK TO SAVEPOINT row_savepoint");
        $failed_count++;
        $errors_list[] = [
            'row' => $row_num,
            'column' => 'Database Insert',
            'reason' => 'SQL Error: ' . $e->getMessage()
        ];
    }
}

$pdo->commit();

echo json_encode([
    'status' => 'success',
    'imported' => $imported_count,
    'updated' => $updated_count,
    'failed' => $failed_count,
    'errors' => $errors_list
]);
?>
