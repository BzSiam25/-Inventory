<?php
// import_batch.php
// Production-grade Dynamic Bulk Excel Import Engine.
// Maps Excel headers to database columns using schema introspection and fuzzy matching.
include('config.php');
session_start();
header('Content-Type: application/json');



$data = isset($cli_data) ? $cli_data : json_decode(file_get_contents('php_input.json'), true);
$category = $data['category'] ?? '';
$company = $data['company'] ?? '';
$rows = $data['rows'] ?? [];

if (empty($category) || empty($company) || empty($rows)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing category, company, or data rows.']);
    exit;
}

// Map category to database table name dynamically
function getTableName($category) {
    $mapping = [
        'desktop-pc' => 'desktop_pc',
        'router-and-ap' => 'router_and_ap',
        'dvr-nvr' => 'dvr_nvr',
        'accessories-and-others' => 'accessories_and_others',
        'attendance-device' => 'attendance_device'
    ];
    $category_clean = strtolower(str_replace([' ', '_'], '-', trim($category)));
    if (isset($mapping[$category_clean])) {
        return $mapping[$category_clean];
    }
    return str_replace('-', '_', $category_clean);
}

$table_name = getTableName($category);

// Fetch table schema dynamically via centralized schema introspection
try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($columns)) {
        $stmt_cat = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ?");
        $stmt_cat->execute([$category, str_replace('_', '-', $category)]);
        if (!$stmt_cat->fetch()) {
            echo json_encode(['status' => 'error', 'message' => "Category/Table '$table_name' is invalid or not found."]);
            exit;
        }
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    exit;
}

// Fetch table schema dynamically
try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch table schema: ' . $e->getMessage()]);
    exit;
}

// Clean utility to normalize header and column names dynamically
function clean($str) {
    $str = strtolower(preg_replace('/[^a-z0-9]/', '', $str));
    // Core dynamic alias normalization to support common abbreviations:
    $aliases = [
        'serialnumber' => 'prdserialnumber',
        'purbaniserialno' => 'purbaniserialnumber',
        'company' => 'companycode',
        'uniquecode' => 'uniquecode',
        'existinguserid' => 'existinguserid',
        'purchasedforuserid' => 'purchasedforuserid'
    ];
    return $aliases[$str] ?? $str;
}

// Define Field Groups
$protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];
$system_fields = ['serial_no', 'purbani_serial_number', 'item_name', 'emp_id', 'date_and_time'];

// Extract first row headers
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

// 1. Validate that every Excel column has a corresponding database column (Strict 1:1 policy)
// A system-managed column or protected column does NOT cause validation failure. Only unknown columns do!
if (!empty($unmapped_headers)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Strict 1:1 Policy violation: Excel file contains unmapped/unknown columns which do not exist in the database table schema: ' . implode(', ', $unmapped_headers)
    ]);
    exit;
}

// 2. Identify missing required database columns
$missing_required = [];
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
        }
    }
}

if (!empty($missing_required)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Required columns are missing from the Excel file: ' . implode(', ', array_map(function($c) {
            return str_replace('_', ' ', ucwords($c));
        }, $missing_required))
    ]);
    exit;
}

// Fetch lists for validation
try {
    $comp_stmt = $pdo->prepare("SELECT short_name FROM categories WHERE short_name IS NOT NULL AND short_name != ''");
    $comp_stmt->execute();
    $valid_companies = $comp_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $valid_companies = ['HO'];
}

try {
    $emp_stmt = $pdo->prepare("SELECT emp_id FROM employee_info");
    $emp_stmt->execute();
    $valid_emp_ids = $emp_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $valid_emp_ids = [];
}

$imported_count = 0;
$failed_count = 0;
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
    
    if (empty($row_company)) $row_company = $company;
    
    // Validate required system keys
    if (empty($row_company)) {
        $row_errors[] = ['column' => 'Company Code', 'reason' => 'Company Code is empty.'];
    } elseif (!in_array($row_company, $valid_companies)) {
        $row_errors[] = ['column' => 'Company Code', 'reason' => "Invalid Company Code '$row_company'."];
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
        $cat_stmt = $pdo->prepare("SELECT short_name FROM categories WHERE LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = LOWER(:category) LIMIT 1");
        $cat_stmt->execute([':category' => $list_category]);
        $row_unique = $cat_stmt->fetchColumn() ?: '';
        
        if (empty($row_unique)) {
            $row_errors[] = ['column' => 'Unique Code', 'reason' => "Unique Code is empty and could not be dynamically resolved for category '$category'."];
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
        if ($is_db_required && ($val_clean === '' || $val_clean === null)) {
            $row_errors[] = ['column' => $header, 'reason' => 'This field is required.'];
        }
        
        // Employee ID format and existence check
        if (in_array($db_col, ['existing_user_id', 'purchased_for_user_id', 'user_id']) && !empty($val_clean) && $val_clean !== '0') {
            if (!is_numeric($val_clean)) {
                $row_errors[] = ['column' => $header, 'reason' => 'Employee ID must be numeric.'];
            } elseif (!in_array((int)$val_clean, $valid_emp_ids)) {
                $row_errors[] = ['column' => $header, 'reason' => "Employee ID '$val_clean' not found in database."];
            }
        }
        
        // Date validation and conversion
        if (strpos($db_col, 'date') !== false && !empty($val_clean) && $val_clean !== '0000-00-00') {
            // Excel serial date number check
            if (is_numeric($val_clean)) {
                $unix_date = ($val_clean - 25569) * 86400;
                $row[$header] = date("Y-m-d", $unix_date);
            } else {
                $d = DateTime::createFromFormat('Y-m-d', $val_clean);
                if (!$d || $d->format('Y-m-d') !== $val_clean) {
                    $row_errors[] = ['column' => $header, 'reason' => "Invalid Date format '$val_clean' (Use YYYY-MM-DD)."];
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
                $row_errors[] = ['column' => 'Serial Number', 'reason' => "Duplicate serial number '$row_serial' already exists."];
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
    
    // Insert row using SAVEPOINT to ensure transaction isolation per row
    try {
        $pdo->exec("SAVEPOINT row_savepoint");
        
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
        
        // 1. company_code (User editable)
        if (in_array('company_code', $db_col_names)) {
            $insert_cols[] = '`company_code`';
            $insert_placeholders[] = '?';
            $header_key = array_search('company_code', $mapped_columns);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $row_company;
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
        
        // 6. emp_id (System generated - import if present, auto-generate if absent)
        if (in_array('emp_id', $db_col_names)) {
            $insert_cols[] = '`emp_id`';
            $insert_placeholders[] = '?';
            $header_key = array_search('emp_id', $mapped_system_generated);
            $insert_params[] = ($header_key !== false && isset($row[$header_key]) && trim($row[$header_key]) !== '') ? trim($row[$header_key]) : $_SESSION['emp_id'];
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
                $insert_placeholders[] = 'NOW()';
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
        
        // Map user editable data fields from Excel row
        foreach ($row as $header => $val) {
            $db_col = $mapped_columns[$header] ?? '';
            if (empty($db_col) || in_array($db_col, ['company_code', 'unique_code'])) {
                continue;
            }
            
            $val_clean = trim($val);
            if ($val_clean === '' || $val_clean === null) {
                // Check if nullable in database
                $is_nullable = true;
                foreach ($columns as $col) {
                    if ($col['Field'] === $db_col && $col['Null'] === 'NO') {
                        $is_nullable = false;
                        break;
                    }
                }
                $val_clean = $is_nullable ? null : '';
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
    'failed' => $failed_count,
    'errors' => $errors_list
]);
?>

