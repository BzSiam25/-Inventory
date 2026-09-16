<?php
// process_upload.php
// Robust Excel Upload & Ingestion Engine for Dashboard Uploads
// Features: Strict Dynamic Column Header Mapping, Strict Null/Blank Cell Sanitization,
// Pre-Insert Interception & Smart Allocation Auto-Recovery, Duplicate Skip, and Import Audit Logging.

session_start();
require_once 'config.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['alert_type'] = "danger";
    header("Location: dashboard.php");
    exit;
}

$item = $_POST['item'] ?? '';
$tableName = strtolower(str_replace([' ', '-'], '_', trim($item)));

if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['message'] = "No file uploaded or an upload error occurred.";
    $_SESSION['alert_type'] = "danger";
    header("Location: dashboard.php");
    exit;
}

$fileTmpPath = $_FILES['excelFile']['tmp_name'];
$fileExtension = strtolower(pathinfo($_FILES['excelFile']['name'], PATHINFO_EXTENSION));

if (!in_array($fileExtension, ['xls', 'xlsx'])) {
    $_SESSION['message'] = "Invalid file type. Only Excel files (.xlsx, .xls) are allowed.";
    $_SESSION['alert_type'] = "danger";
    header("Location: dashboard.php");
    exit;
}

// ── 1. Helpers for Cleaning, Sanitizing, and Alias Normalization ────────────
if (!function_exists('clean_header_pu')) {
    function clean_header_pu($str) {
        $str = strtolower(trim((string)$str));
        $str = str_replace(["\xc2\xa0", "&nbsp;"], '', $str);
        $str = preg_replace('/[^a-z0-9]/', '', $str);

        $aliases = [
            'serialnumber' => 'prdserialnumber',
            'prdserial' => 'prdserialnumber',
            'prdserialnumber' => 'prdserialnumber',
            'productserialnumber' => 'prdserialnumber',
            'productserial' => 'prdserialnumber',
            'deviceserialnumber' => 'prdserialnumber',
            'purbaniserialno' => 'purbaniserialnumber',
            'purbaniserialnumber' => 'purbaniserialnumber',
            'purbanitag' => 'purbaniserialnumber',
            'assettag' => 'purbaniserialnumber',
            'company' => 'companycode',
            'companycode' => 'companycode',
            'uniquecode' => 'uniquecode',
            'serialno' => 'serialno',
            'serial' => 'serialno',
            'sl' => 'serialno',
            'slno' => 'serialno',
            'itemname' => 'itemname',
            'brandmodel' => 'brandmodel',
            'brand' => 'brandmodel',
            'model' => 'brandmodel',
            'specification' => 'specification',
            'specs' => 'specification',
            'processor' => 'processor',
            'cpu' => 'processor',
            'ram' => 'ram',
            'ramgb' => 'ram',
            'installedlocation' => 'installedlocation',
            'installationlocation' => 'installedlocation',
            'location' => 'installedlocation',
            'purchasedate' => 'purchasedate',
            'purchasefromvendor' => 'purchasefromvendor',
            'vendor' => 'purchasefromvendor',
            'warrantyperiod' => 'warrantyperiod',
            'warranty' => 'warrantyperiod',
            'presentcondition' => 'presentcondition',
            'condition' => 'presentcondition',
            'existinguser' => 'existinguser',
            'username' => 'existinguser',
            'user' => 'existinguser',
            'employeename' => 'existinguser',
            'existinguserid' => 'existinguserid',
            'userid' => 'existinguserid',
            'empid' => 'existinguserid',
            'employeeid' => 'existinguserid',
            'existingempolyeeid' => 'existinguserid',
            'existingusersid' => 'existinguserid',
            'existinguserids' => 'existinguserid',
            'existinguserdesignation' => 'existinguserdesignation',
            'designation' => 'existinguserdesignation',
            'userdesignation' => 'existinguserdesignation',
            'existinguserdept' => 'existingdept',
            'department' => 'existingdept',
            'dept' => 'existingdept',
            'assigneddepartment' => 'existingdept',
            'existingcompany' => 'existingcompany',
            'existingsection' => 'existingsection',
            'section' => 'existingsection',
            'purchasedforuser' => 'purchasedforuser',
            'purchaseforuser' => 'purchasedforuser',
            'purchasefor' => 'purchasedforuser',
            'purchasedforuserid' => 'purchasedforuserid',
            'purchaseforuserid' => 'purchasedforuserid',
            'purchasedforuserdesignation' => 'purchasedforuserdesignation',
            'purchaseforuserdesignation' => 'purchasedforuserdesignation',
            'purchasedforusersdesignation' => 'purchasedforuserdesignation',
            'purchasedforuserdesig' => 'purchasedforuserdesignation',
            'purchasedforusersdesig' => 'purchasedforuserdesignation',
            'purchasedfordept' => 'purchasedfordept',
            'purchaseforuserdept' => 'purchasedfordept',
            'purchaseforuserdepartment' => 'purchasedfordept',
            'purchasedforusersection' => 'purchasedforusersection',
            'purchasedforusercompany' => 'purchasedforusercompany',
            'harddisk' => 'hdd',
            'harddiskdrive' => 'hdd',
            'hdd' => 'hdd',
            'ssd' => 'ssd',
            'nv' => 'nv',
            'm2nvme' => 'nv',
            'm2' => 'nv',
            'nvme' => 'nv',
            'displaysize' => 'displaysize',
            'displaysizeinch' => 'displaysize',
            'info' => 'comments'
        ];
        return $aliases[$str] ?? $str;
    }
}

if (!function_exists('sanitize_cell_pu')) {
    function sanitize_cell_pu($val) {
        if ($val === null) return '';
        $str = preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', (string)$val);
        $str = str_replace(["\xc2\xa0", "&nbsp;"], ' ', $str);
        return trim($str);
    }
}

if (!function_exists('is_placeholder_pu')) {
    function is_placeholder_pu($v) {
        if ($v === null) return true;
        $trimmed = strtoupper(trim((string)$v));
        $placeholders = [
            '', '-', '--', '---', '----', 'N/A', 'NA', 'NULL', 'NONE', 'NIL',
            '0', '00', '000', '0000', '0000-00-00', '000-00-00', '00-00-0000', '0/0/0'
        ];
        if (in_array($trimmed, $placeholders, true)) return true;
        if (preg_match('/^[0\-\/\.\s]+$/', $trimmed)) return true;
        return false;
    }
}

try {
    $spreadsheet = IOFactory::load($fileTmpPath);
    $sheet = $spreadsheet->getActiveSheet();
    $excelData = $sheet->toArray(null, true, true, true);

    if (empty($excelData) || count($excelData) < 2) {
        $_SESSION['message'] = "The Excel file is empty or missing data rows.";
        $_SESSION['alert_type'] = "warning";
        header("Location: dashboard.php");
        exit;
    }

    // ── 2. Table Schema Introspection ───────────────────────────────────────
    $q = $pdo->prepare("SHOW COLUMNS FROM `$tableName`");
    $q->execute();
    $dbColumns = $q->fetchAll(PDO::FETCH_ASSOC);

    if (empty($dbColumns)) {
        $_SESSION['message'] = "Invalid category or target database table '$tableName' not found.";
        $_SESSION['alert_type'] = "danger";
        header("Location: dashboard.php");
        exit;
    }

    $db_col_names = array_column($dbColumns, 'Field');
    $protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];

    // ── 3. Dynamic Column Header Mapping ────────────────────────────────────
    $known_header_keywords = ['company', 'unique', 'serial', 'item', 'brand', 'model', 'specification', 'processor', 'ram', 'purchase', 'warranty', 'condition', 'location', 'user', 'dept'];
    $bestHeaderRowIdx = null;
    $bestHeaderScore = -1;

    $rowKeys = array_keys($excelData);
    $scanLimit = min(15, count($rowKeys));
    for ($i = 0; $i < $scanLimit; $i++) {
        $rKey = $rowKeys[$i];
        $rData = $excelData[$rKey] ?? [];
        $score = 0;
        $cnt = 0;
        foreach ($rData as $cellVal) {
            $cv = strtolower(trim((string)$cellVal));
            if ($cv !== '') {
                $cnt++;
                foreach ($known_header_keywords as $kw) {
                    if (strpos($cv, $kw) !== false) {
                        $score++;
                        break;
                    }
                }
            }
        }
        if ($score > $bestHeaderScore && $cnt >= 3) {
            $bestHeaderScore = $score;
            $bestHeaderRowIdx = $rKey;
        }
    }

    if ($bestHeaderRowIdx === null) {
        $bestHeaderRowIdx = $rowKeys[0] ?? 1;
    }

    $headerRow = $excelData[$bestHeaderRowIdx] ?? [];
    $headerMap = []; // Maps Excel Col Letter ('A','B',...) => DB column name

    foreach ($headerRow as $colLetter => $rawHeader) {
        $cleanH = clean_header_pu($rawHeader);
        if (empty($cleanH)) continue;

        $matched = false;
        foreach ($dbColumns as $col) {
            $colName = $col['Field'];
            if (in_array($colName, $protected_fields)) continue;

            if (clean_header_pu($colName) === $cleanH) {
                $headerMap[$colLetter] = $colName;
                $matched = true;
                break;
            }
        }

        if (!$matched) {
            $cleanKey = strtolower(preg_replace('/[^a-z0-9_]/', '_', trim($rawHeader)));
            $cleanKey = trim(preg_replace('/_+/', '_', $cleanKey), '_');
            if (!empty($cleanKey) && $cleanKey !== 'id') {
                $headerMap[$colLetter] = $cleanKey;
            }
        }
    }

    if (empty($headerMap)) {
        $_SESSION['message'] = "No matching column headers found between the Excel file and table '$tableName'.";
        $_SESSION['alert_type'] = "danger";
        header("Location: dashboard.php");
        exit;
    }

    // ── 4. Setup Memoized Employee Directory Lookup ─────────────────────────
    $emp_cache_id = [];
    $emp_cache_name = [];

    $lookup_emp_id = function($id) use ($pdo, &$emp_cache_id) {
        $id = intval($id);
        if ($id <= 0) return null;
        if (isset($emp_cache_id[$id])) return $emp_cache_id[$id];
        try {
            $st = $pdo->prepare("SELECT emp_id, name, designation, department, company, section FROM employee_info WHERE emp_id = ? LIMIT 1");
            $st->execute([$id]);
            $res = $st->fetch(PDO::FETCH_ASSOC);
            $emp_cache_id[$id] = $res ?: null;
            return $emp_cache_id[$id];
        } catch (Exception $e) { return null; }
    };

    $lookup_emp_name = function($name) use ($pdo, &$emp_cache_name) {
        $name = trim((string)$name);
        if (empty($name)) return null;
        $k = strtolower(preg_replace('/[^a-z0-9]/', '', $name));
        if (isset($emp_cache_name[$k])) return $emp_cache_name[$k];
        try {
            $st = $pdo->prepare("SELECT emp_id, name, designation, department, company, section FROM employee_info WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
            $st->execute([$name]);
            $res = $st->fetch(PDO::FETCH_ASSOC);
            $emp_cache_name[$k] = $res ?: null;
            return $emp_cache_name[$k];
        } catch (Exception $e) { return null; }
    };

    // User session
    $session_emp_id = $_SESSION['emp_id'] ?? null;

    // ── 5. Ingestion with Auto-Recovery & Savepoint Isolation ────────────────
    $pdo->beginTransaction();

    $importedCount = 0;
    $skippedDuplicates = 0;
    $autoRecoveredCount = 0;

    $max_st = $pdo->prepare("SELECT MAX(serial_no) FROM `$tableName`");
    $max_st->execute();
    $currentSerial = (int)$max_st->fetchColumn();

    $dataRows = [];
    $startData = false;
    foreach ($excelData as $rK => $rV) {
        if ($rK == $bestHeaderRowIdx) {
            $startData = true;
            continue;
        }
        if ($startData) {
            $dataRows[$rK] = $rV;
        }
    }

    foreach ($dataRows as $rIdx => $rowCells) {
        $rowNum = $rIdx + 2;

        // Skip completely empty rows
        $hasData = false;
        foreach ($headerMap as $colLtr => $colName) {
            $cv = sanitize_cell_pu($rowCells[$colLtr] ?? '');
            if ($cv !== '' && !is_placeholder_pu($cv)) {
                $hasData = true;
                break;
            }
        }
        if (!$hasData) continue;

        // Extract row values
        $insertData = [];
        foreach ($headerMap as $colLtr => $colName) {
            $rawVal = sanitize_cell_pu($rowCells[$colLtr] ?? '');
            $insertData[$colName] = is_placeholder_pu($rawVal) ? null : $rawVal;
        }

        // Duplicate Check on PRD Serial Number
        if (!empty($insertData['prd_serial_number'])) {
            $dup_st = $pdo->prepare("SELECT COUNT(*) FROM `$tableName` WHERE prd_serial_number = ?");
            $dup_st->execute([$insertData['prd_serial_number']]);
            if ($dup_st->fetchColumn() > 0) {
                $skippedDuplicates++;
                error_log("Duplicate Skip - Row #$rowNum: PRD Serial '{$insertData['prd_serial_number']}' already exists in '$tableName'.");
                continue;
            }
        }

        // Generate serials if needed
        $currentSerial++;
        if (in_array('serial_no', $db_col_names) && empty($insertData['serial_no'])) {
            $insertData['serial_no'] = $currentSerial;
        }
        if (in_array('emp_id', $db_col_names) && empty($insertData['emp_id'])) {
            $insertData['emp_id'] = $session_emp_id;
        }
        if (in_array('date_and_time', $db_col_names) && empty($insertData['date_and_time'])) {
            $insertData['date_and_time'] = date('Y-m-d H:i:s');
        }
        if (in_array('delete_flag', $db_col_names)) $insertData['delete_flag'] = 0;
        if (in_array('transfer_flag', $db_col_names)) $insertData['transfer_flag'] = 0;
        if (in_array('scrap_flag', $db_col_names)) $insertData['scrap_flag'] = 0;

        // ── Pre-Insert Interception & Smart Allocation Auto-Recovery ─────────
        $uid = !empty($insertData['existing_user_id']) ? intval($insertData['existing_user_id']) : 0;
        $uname = !empty($insertData['existing_user']) ? trim($insertData['existing_user']) : (!empty($insertData['existing_user_name']) ? trim($insertData['existing_user_name']) : '');
        $rowRecovered = false;

        if ($uid > 0) {
            $profile = $lookup_emp_id($uid);
            if ($profile) {
                if (in_array('existing_user', $db_col_names) && empty($insertData['existing_user']) && !empty($profile['name'])) {
                    $insertData['existing_user'] = $profile['name'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored User Name '{$profile['name']}' from employee_info for Emp ID #$uid.");
                }
                if (in_array('existing_dept', $db_col_names) && empty($insertData['existing_dept']) && !empty($profile['department'])) {
                    $insertData['existing_dept'] = $profile['department'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored Department '{$profile['department']}' from employee_info for Emp ID #$uid.");
                }
                if (in_array('existing_user_designation', $db_col_names) && empty($insertData['existing_user_designation']) && !empty($profile['designation'])) {
                    $insertData['existing_user_designation'] = $profile['designation'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored Designation '{$profile['designation']}' from employee_info for Emp ID #$uid.");
                }
                if (in_array('existing_section', $db_col_names) && empty($insertData['existing_section']) && !empty($profile['section'])) {
                    $insertData['existing_section'] = $profile['section'];
                    $rowRecovered = true;
                }
                if (in_array('existing_company', $db_col_names) && empty($insertData['existing_company']) && !empty($profile['company'])) {
                    $insertData['existing_company'] = $profile['company'];
                    $rowRecovered = true;
                }
            }
        } elseif (!empty($uname)) {
            $profile = $lookup_emp_name($uname);
            if ($profile) {
                if (in_array('existing_user_id', $db_col_names) && empty($insertData['existing_user_id']) && !empty($profile['emp_id'])) {
                    $insertData['existing_user_id'] = $profile['emp_id'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored Employee ID '{$profile['emp_id']}' from employee_info for User '{$uname}'.");
                }
                if (in_array('existing_dept', $db_col_names) && empty($insertData['existing_dept']) && !empty($profile['department'])) {
                    $insertData['existing_dept'] = $profile['department'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored Department '{$profile['department']}' from employee_info for User '{$uname}'.");
                }
                if (in_array('existing_user_designation', $db_col_names) && empty($insertData['existing_user_designation']) && !empty($profile['designation'])) {
                    $insertData['existing_user_designation'] = $profile['designation'];
                    $rowRecovered = true;
                    error_log("Auto-Audit - Row #$rowNum: Restored Designation '{$profile['designation']}' from employee_info for User '{$uname}'.");
                }
            }
        }

        if ($rowRecovered) $autoRecoveredCount++;

        // Auto-sync employee directory in real-time from Excel data
        $final_uid = (!empty($insertData['existing_user_id']) && is_numeric($insertData['existing_user_id'])) ? intval($insertData['existing_user_id']) : 0;
        $final_uname = !empty($insertData['existing_user']) ? trim($insertData['existing_user']) : (!empty($insertData['existing_user_name']) ? trim($insertData['existing_user_name']) : '');
        if ($final_uid > 0 && !empty($final_uname) && !is_placeholder_pu($final_uname)) {
            try {
                $sync_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, company, section)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        name = IF(VALUES(name) != '' AND VALUES(name) IS NOT NULL, VALUES(name), name),
                        designation = IF(VALUES(designation) != '' AND VALUES(designation) IS NOT NULL, VALUES(designation), designation),
                        department = IF(VALUES(department) != '' AND VALUES(department) IS NOT NULL, VALUES(department), department),
                        company = IF(VALUES(company) != '' AND VALUES(company) IS NOT NULL, VALUES(company), company),
                        section = IF(VALUES(section) != '' AND VALUES(section) IS NOT NULL, VALUES(section), section)");
                $sync_emp->execute([
                    $final_uid,
                    $final_uname,
                    trim($insertData['existing_user_designation'] ?? ''),
                    trim($insertData['existing_dept'] ?? ''),
                    trim($insertData['existing_company'] ?? ''),
                    trim($insertData['existing_section'] ?? '')
                ]);
            } catch (Exception $sync_e) {}
        }

        // Execute Row Insertion with Savepoint
        $pdo->exec("SAVEPOINT r_sp");
        try {
            $cols = array_keys($insertData);
            $vals = array_values($insertData);
            $sql = "INSERT INTO `$tableName` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
            $ins = $pdo->prepare($sql);
            $ins->execute($vals);
            $pdo->exec("RELEASE SAVEPOINT r_sp");
            $importedCount++;
        } catch (Exception $rowErr) {
            $pdo->exec("ROLLBACK TO SAVEPOINT r_sp");
            error_log("Row #$rowNum Insert Error: " . $rowErr->getMessage());
        }
    }

    $pdo->commit();

    $_SESSION['message'] = "Import complete for $tableName: $importedCount rows inserted, $skippedDuplicates duplicates skipped, $autoRecoveredCount rows auto-recovered with complete employee allocation.";
    $_SESSION['alert_type'] = "success";
    header("Location: dashboard.php");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['message'] = "Error during Excel import: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger";
    header("Location: dashboard.php");
    exit;
}
