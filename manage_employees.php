<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once 'config.php';
require_once __DIR__.'/employee_lookup_helper.php';
require_once __DIR__.'/employee_org_helper.php';
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php'; // Optional: used for PhpSpreadsheet when installed
}

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Fallback lightweight .xlsx / .csv row reader when vendor/autoload.php (PhpSpreadsheet) is not installed.
 */
function read_employee_spreadsheet_rows_fallback(string $filePath, string $originalName = ''): array {
    $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $filePath, PATHINFO_EXTENSION));
    if ($ext === 'csv') {
        $rows = [];
        if (($fh = fopen($filePath, 'r')) !== false) {
            while (($data = fgetcsv($fh)) !== false) {
                $rows[] = array_map(fn($v) => trim((string)$v), $data);
            }
            fclose($fh);
        }
        return $rows;
    }
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PhpSpreadsheet (vendor/) or PHP ZipArchive extension is required to read .xlsx files.');
    }
    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) {
        throw new RuntimeException('Unable to open the uploaded .xlsx archive.');
    }
    $sharedStrings = [];
    if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $ss = @simplexml_load_string($ssXml);
        if ($ss && isset($ss->si)) {
            foreach ($ss->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } else {
                    $parts = [];
                    foreach ($si->r as $r) {
                        $parts[] = (string)$r->t;
                    }
                    $sharedStrings[] = implode('', $parts);
                }
            }
        }
    }
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException('Worksheet not found inside .xlsx file.');
    }
    $sheet = @simplexml_load_string($sheetXml);
    if (!$sheet || !isset($sheet->sheetData->row)) {
        return [];
    }
    $colIndex = function (string $ref): int {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $idx = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $idx - 1);
    };
    $rows = [];
    foreach ($sheet->sheetData->row as $r) {
        $rowArr = [];
        $maxCol = -1;
        foreach ($r->c as $c) {
            $ci = $colIndex((string)$c['r']);
            $type = (string)$c['t'];
            $val = '';
            if ($type === 's') {
                $siIdx = (int)$c->v;
                $val = $sharedStrings[$siIdx] ?? '';
            } elseif ($type === 'inlineStr') {
                $val = (string)($c->is->t ?? '');
            } else {
                $val = (string)($c->v ?? '');
            }
            $rowArr[$ci] = trim($val);
            if ($ci > $maxCol) $maxCol = $ci;
        }
        if ($maxCol >= 0) {
            $dense = [];
            for ($k = 0; $k <= $maxCol; $k++) {
                $dense[$k] = $rowArr[$k] ?? '';
            }
            $rows[] = $dense;
        }
    }
    return $rows;
}

// Check if user is logged in
if (!isset($_SESSION['emp_id'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

$emp_id_logged_in = $_SESSION['emp_id'];

// Check user roles
$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$factory_name_user = employee_company_code((string)(get_user_company() ?? ''));
try{$employee_company_scope=employee_company_aliases($factory_name_user);}catch(InvalidArgumentException $e){$employee_company_scope=[$factory_name_user];}
$employee_company_placeholders=implode(',',array_fill(0,count($employee_company_scope),'?'));
$companyAdminEmployeeExclusion = " AND emp_id NOT IN (SELECT emp_id FROM admin WHERE role='admin' AND emp_id IS NOT NULL)";

$all_companies = function_exists('get_factory_names') ? get_factory_names() : [];

if (empty($_SESSION['manage_employees_csrf'])) {
    $_SESSION['manage_employees_csrf'] = bin2hex(random_bytes(32));
}
employee_org_ensure_schema($pdo);

if (isset($_REQUEST['org_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $orgAction = trim((string)$_REQUEST['org_action']);
        if ($orgAction === 'list') {
            echo json_encode(['status' => 'success', 'options' => employee_org_list($pdo)]);
            exit;
        }
        if (!$is_admin) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Admin access required.']);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
            exit;
        }
        $csrf = (string)($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!hash_equals($_SESSION['manage_employees_csrf'], $csrf)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Session expired. Refresh and try again.']);
            exit;
        }
        if ($orgAction === 'add') {
            $options = employee_org_add($pdo, (string)($_POST['option_type'] ?? ''), (string)($_POST['option_name'] ?? ''), (string)$emp_id_logged_in);
            echo json_encode(['status' => 'success', 'options' => $options]);
            exit;
        }
        if ($orgAction === 'rename') {
            $options = employee_org_rename($pdo, (int)($_POST['id'] ?? 0), (string)($_POST['option_name'] ?? ''), true);
            echo json_encode(['status' => 'success', 'options' => $options]);
            exit;
        }
        if ($orgAction === 'delete') {
            $options = employee_org_delete($pdo, (int)($_POST['id'] ?? 0));
            echo json_encode(['status' => 'success', 'options' => $options]);
            exit;
        }
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if (isset($_GET['download_failed_employees']) && $_GET['download_failed_employees'] === '1' && $is_admin) {
    $failedPayload = $_SESSION['manage_employees_failed_rows'] ?? null;
    if (is_array($failedPayload) && !empty($failedPayload['rows'])) {
        require_once __DIR__ . '/vendor/autoload.php';
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Failed Employees');
        $headers = array_merge($failedPayload['headers'] ?? [], ['Validation Reason']);
        $sheet->fromArray($headers, null, 'A1');
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:' . $lastCol . '1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '991B1B'],
            ],
        ]);
        $rNum = 2;
        foreach ($failedPayload['rows'] as $fRow) {
            $sheet->fromArray($fRow, null, 'A' . $rNum);
            $rNum++;
        }
        foreach (range(1, count($headers)) as $cIdx) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $filename = 'Failed_Employee_Rows_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}

$message = '';
$upload_banner = '';
if (!empty($_SESSION['manage_employees_flash'])) {
    $upload_banner = (string)$_SESSION['manage_employees_flash'];
    unset($_SESSION['manage_employees_flash']);
}

// Handle Delete Action (Restricted to Admins)
if (isset($_GET['delete_id']) && $is_admin) {
    $delete_id = trim($_GET['delete_id']);
    
    // Prevent self-deletion
    if ((string)$delete_id === (string)$emp_id_logged_in) {
        $message = "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation me-2'></i>You cannot delete your own logged-in account.</div>";
    } else {
        try {
            // Verify employee belongs to company if not super admin
            if (!$is_super_admin) {
                $account = $pdo->prepare("SELECT 1 FROM admin WHERE emp_id=? AND role='admin'");
                $account->execute([$delete_id]);
                if ($account->fetchColumn() || $pdo->isSuperAdminEmployee($delete_id)) {
                    throw new RuntimeException('Only Super Admin can delete an administrator’s employee record.');
                }
                $chk_c = $pdo->prepare("SELECT company FROM employee_info WHERE emp_id = ?");
                $chk_c->execute([$delete_id]);
                $emp_c = $chk_c->fetchColumn();
                if ($emp_c && employee_company_code((string)$emp_c) !== $factory_name_user) {
                    throw new Exception("Unauthorized: You can only delete employees belonging to your company ({$factory_name_user}).");
                }
            }
            $pdo->beginTransaction();
            // 1. Delete from employee_info
            $pdo->prepare("DELETE FROM employee_info WHERE emp_id = ?" . ($is_super_admin ? '' : $companyAdminEmployeeExclusion))->execute([$delete_id]);
            // 2. Cascade delete from admin (Super Admin only)
            if ($is_super_admin) {
                $pdo->prepare("DELETE FROM admin WHERE super_identity=1 AND emp_id = ?")->execute([$delete_id]);
            }
            // 3. Remove the company account (Admin or Moderator)
            $pdo->prepare("DELETE FROM admin WHERE super_identity=0 AND emp_id = ?" . ($is_super_admin ? '' : " AND role='moderator'"))->execute([$delete_id]);
            $pdo->commit();

            header("Location: manage_employees.php?msg=deleted");
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = "<div class='alert alert-danger'>Error deleting record: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Check for redirect messages
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "<div class='alert alert-info'><i class='fa-solid fa-circle-check me-2'></i>Employee and associated system roles (if any) deleted successfully.</div>";
}

// Handle Manual Entry & Edit (Allowed for all logged-in users across all companies)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_manual', 'edit_manual'])) {
    $emp_id = trim($_POST['emp_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $company = trim($_POST['company'] ?? '');
    if (!$is_super_admin || empty($company)) {
        $company = !empty($factory_name_user) ? $factory_name_user : 'STML';
    }
    $date_of_joining = !empty($_POST['date_of_joining']) ? $_POST['date_of_joining'] : null;

    if (!empty($emp_id) && !empty($name)) {
        try {
            if(!$is_super_admin){
                $owner=$pdo->prepare('SELECT company FROM employee_info WHERE emp_id=?');$owner->execute([$emp_id]);$existing_company=$owner->fetchColumn();
                if($existing_company!==false&&employee_company_code((string)$existing_company)!==$factory_name_user)throw new RuntimeException('You can only manage employees in your own company.');
            }
            $stmt = $pdo->prepare("
                INSERT INTO employee_info (emp_id, name, email, designation, section, department, company, date_of_joining) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                name = IF(VALUES(name) IS NOT NULL AND VALUES(name) != '', VALUES(name), name),
                email = IF(VALUES(email) IS NOT NULL AND VALUES(email) != '', VALUES(email), email),
                designation = IF(VALUES(designation) IS NOT NULL AND VALUES(designation) != '', VALUES(designation), designation),
                section = IF(VALUES(section) IS NOT NULL AND VALUES(section) != '', VALUES(section), section),
                department = IF(VALUES(department) IS NOT NULL AND VALUES(department) != '', VALUES(department), department),
                company = IF(VALUES(company) IS NOT NULL AND VALUES(company) != '', VALUES(company), company),
                date_of_joining = IF(VALUES(date_of_joining) IS NOT NULL, VALUES(date_of_joining), date_of_joining)
            ");
            $stmt->execute([$emp_id, $name, $email, $designation, $section, $department, $company, $date_of_joining]);
            
            // If this employee is also a user or admin, keep name/designation/department/company in sync
            try {
                $pdo->prepare("UPDATE admin SET name = IF(? != '', ?, name), designation = IF(? != '', ?, designation), department = IF(? != '', ?, department), factory_name = ? WHERE super_identity=0 AND emp_id = ?")->execute([$name, $name, $designation, $designation, $department, $department, $company, $emp_id]);
                if ($is_super_admin) {
                    $pdo->prepare("UPDATE admin SET name = COALESCE(NULLIF(?, ''), name),
                        designation = COALESCE(NULLIF(?, ''), designation), department = COALESCE(NULLIF(?, ''), department)
                        WHERE super_identity=1 AND emp_id = ?")->execute([$name, $designation, $department, $emp_id]);
                }
            } catch (Exception $e) {}

            require_once 'notification_helper.php';
            create_notification(
                $pdo,
                'Employee',
                'Employee Saved',
                "Saved employee {$name} (ID: {$emp_id}) in {$company} - {$department}",
                $emp_id,
                'Employee',
                null,
                $name,
                'manage_employees.php'
            );

            $message = "<div class='alert alert-success'><i class='fa-solid fa-circle-check me-2'></i>Employee record saved successfully.</div>";
        } catch (Throwable $e) {
            $message = "<div class='alert alert-danger'>Database Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    } else {
        $message = "<div class='alert alert-warning'>Employee ID and Name are required.</div>";
    }
}

// Handle Bulk Excel Upload (Non-destructive, dynamic header mapping)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_excel') {
    $default_company_input = trim($_POST['default_company'] ?? '');
    if (empty($default_company_input)) {
        $default_company_input = !empty($factory_name_user) ? $factory_name_user : 'HO';
    }

    if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
        $message = "<div class='alert alert-warning'>XLSX file upload failed or no file selected.</div>";
    } else {
        $file = $_FILES['xlsx_file']['tmp_name'];

        try {
            $extracted_rows = [];
            if (class_exists(IOFactory::class)) {
                $spreadsheet = IOFactory::load($file);
                $worksheet = $spreadsheet->getActiveSheet();
                foreach ($worksheet->getRowIterator() as $row) {
                    $cellIterator = $row->getCellIterator();
                    $cellIterator->setIterateOnlyExistingCells(false);
                    $cells = [];
                    foreach ($cellIterator as $cell) {
                        $val = '';
                        if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                            try {
                                $raw = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();
                                if (!empty($raw) && is_numeric($raw)) {
                                    $val = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw)->format('Y-m-d');
                                } else {
                                    $val = (string) $raw;
                                }
                            } catch (\Exception $e) {
                                $val = (string) ($cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue());
                            }
                        } elseif ($cell->isFormula()) {
                            try {
                                $calc = $cell->getCalculatedValue();
                                if ($calc !== null && !str_starts_with((string)$calc, '#') && !str_starts_with((string)$calc, '=')) {
                                    $val = (string)$calc;
                                } else {
                                    $old = $cell->getOldCalculatedValue();
                                    $val = ($old !== null && !str_starts_with((string)$old, '#')) ? (string)$old : '';
                                }
                            } catch (\Exception $e) {
                                $old = $cell->getOldCalculatedValue();
                                $val = ($old !== null && !str_starts_with((string)$old, '#')) ? (string)$old : '';
                            }
                        } else {
                            $val = (string) $cell->getValue();
                        }
                        $cells[] = trim($val);
                    }
                    $extracted_rows[] = $cells;
                }
            } else {
                $extracted_rows = read_employee_spreadsheet_rows_fallback($file, $_FILES['xlsx_file']['name'] ?? '');
            }

            $insert_stmt = $pdo->prepare("
                INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining, section)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                name = IF(VALUES(name) IS NOT NULL AND VALUES(name) != '', VALUES(name), name),
                email = IF(VALUES(email) IS NOT NULL AND VALUES(email) != '', VALUES(email), email),
                designation = IF(VALUES(designation) IS NOT NULL AND VALUES(designation) != '', VALUES(designation), designation),
                department = IF(VALUES(department) IS NOT NULL AND VALUES(department) != '', VALUES(department), department),
                company = IF(VALUES(company) IS NOT NULL AND VALUES(company) != '', VALUES(company), company),
                date_of_joining = IF(VALUES(date_of_joining) IS NOT NULL, VALUES(date_of_joining), date_of_joining),
                section = IF(VALUES(section) IS NOT NULL AND VALUES(section) != '', VALUES(section), section)
            ");

            $listedOrg = employee_org_list($pdo);
            $orgMasterSets = [
                'designation' => array_flip(array_column($listedOrg['designation'], 'name')),
                'department' => array_flip(array_column($listedOrg['department'], 'name')),
                'section' => array_flip(array_column($listedOrg['section'], 'name')),
            ];

            $inserted = 0;
            $failedCount = 0;
            $header_cells = [];
            $failed_rows = [];
            $header_map = [];
            $rowIndex = 1;
            foreach ($extracted_rows as $cells) {

                // Read header row dynamically to build column map
                if ($rowIndex === 1) {
                    $header_cells = $cells;
                    foreach ($cells as $idx => $header) {
                        $norm = strtolower(trim(preg_replace('/\s+/', ' ', $header)));
                        // Skip serial numbers
                        if (in_array($norm, ['sr. number', 'sr number', 'sr no', 'sr. no', 'sl', 'sl no', 'sl. no', 'serial no', 'serial number'])) {
                            continue;
                        }

                        if (in_array($norm, ['sap emp no', 'sap emp id', 'emp id', 'employee id', 'emp_id', 'emp no', 'id', 'sap_emp_no', 'employee_id'])) {
                            $header_map['emp_id'] = $idx;
                        } elseif (in_array($norm, ['name', 'employee name', 'emp name', 'full name', 'employee_name'])) {
                            $header_map['name'] = $idx;
                        } elseif (in_array($norm, ['designation', 'desig', 'job title', 'title', 'position'])) {
                            $header_map['designation'] = $idx;
                        } elseif (in_array($norm, ['section', 'sec', 'sub department', 'sub-dept', 'sub_dept'])) {
                            $header_map['section'] = $idx;
                        } elseif (in_array($norm, ['department', 'dept', 'dept.', 'department_name'])) {
                            $header_map['department'] = $idx;
                        } elseif (in_array($norm, ['date of joining', 'joining date', 'doj', 'date_of_joining', 'date of join', 'joining_date'])) {
                            $header_map['date_of_joining'] = $idx;
                        } elseif (in_array($norm, ['email', 'e-mail', 'email address', 'email_address'])) {
                            $header_map['email'] = $idx;
                        } elseif (in_array($norm, ['company', 'factory', 'unit', 'location', 'factory_name', 'branch'])) {
                            $header_map['company'] = $idx;
                        }
                    }
                    $rowIndex++;
                    continue; // Skip processing header row
                }
                $rowIndex++;

                // Extract cell values dynamically using header map
                $emp_id_val = isset($header_map['emp_id']) ? ($cells[$header_map['emp_id']] ?? null) : null;
                if (empty($emp_id_val) || !is_numeric($emp_id_val)) continue; // Skip empty / invalid rows

                $name_val        = isset($header_map['name'])            ? ($cells[$header_map['name']] ?? null)            : null;
                $email_val       = isset($header_map['email'])           ? ($cells[$header_map['email']] ?? null)           : null;
                if ($email_val === 'N/A' || $email_val === '#N/A' || $email_val === '#REF!' || str_starts_with((string)$email_val, '=')) {
                    $email_val = null;
                }

                $designation_val = isset($header_map['designation'])     ? ($cells[$header_map['designation']] ?? null)     : null;
                $dept_val        = isset($header_map['department'])      ? ($cells[$header_map['department']] ?? null)      : null;
                $section_val     = isset($header_map['section'])         ? ($cells[$header_map['section']] ?? null)         : null;
                $company_val     = isset($header_map['company']) && !empty($cells[$header_map['company']]) ? $cells[$header_map['company']] : $default_company_input;
                if (!$is_super_admin && !empty($factory_name_user)) {
                    $company_val = $factory_name_user;
                }

                $doj_raw         = isset($header_map['date_of_joining']) ? ($cells[$header_map['date_of_joining']] ?? null) : null;
                $doj_val         = null;
                if (!empty($doj_raw)) {
                    if (is_numeric($doj_raw)) {
                        try {
                            if (class_exists(\PhpOffice\PhpSpreadsheet\Shared\Date::class)) {
                                $doj_val = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$doj_raw)->format('Y-m-d');
                            } else {
                                $unix_ts = (int)round(((float)$doj_raw - 25569) * 86400);
                                $doj_val = $unix_ts > 0 ? gmdate('Y-m-d', $unix_ts) : null;
                            }
                        } catch (\Exception $e) {
                            $doj_val = null;
                        }
                    } else {
                        $parsed_time = strtotime($doj_raw);
                        if ($parsed_time !== false && date('Y-m-d', $parsed_time) !== '1970-01-01') {
                            $doj_val = date('Y-m-d', $parsed_time);
                        } else {
                            $doj_val = $doj_raw;
                        }
                    }
                }

                $orgErrors = employee_org_validate_row($pdo, [
                    'designation' => $designation_val,
                    'department' => $dept_val,
                    'section' => $section_val,
                ], $orgMasterSets);
                if ($orgErrors) {
                    $failedCount++;
                    $padded = array_pad(array_slice($cells, 0, count($header_cells)), count($header_cells), '');
                    $padded[] = implode(' ', $orgErrors);
                    $failed_rows[] = $padded;
                    continue;
                }

                try {
                    if(!$is_super_admin){$owner=$pdo->prepare('SELECT company FROM employee_info WHERE emp_id=?');$owner->execute([$emp_id_val]);$existing_company=$owner->fetchColumn();if($existing_company!==false&&employee_company_code((string)$existing_company)!==$factory_name_user)continue;}
                    $insert_stmt->execute([$emp_id_val, $name_val, $email_val, $designation_val, $dept_val, $company_val, $doj_val, $section_val]);
                    $inserted++;
                } catch (PDOException $e) {
                    $failedCount++;
                    $padded = array_pad(array_slice($cells, 0, count($header_cells)), count($header_cells), '');
                    $padded[] = 'Database error: ' . $e->getMessage();
                    $failed_rows[] = $padded;
                    continue;
                }
            }
            if ($failedCount > 0) {
                $_SESSION['manage_employees_failed_rows'] = [
                    'headers' => $header_cells,
                    'rows' => $failed_rows,
                ];
            } else {
                unset($_SESSION['manage_employees_failed_rows']);
            }
            require_once 'notification_helper.php';
            create_notification(
                $pdo,
                'Employee',
                'Bulk Employee Import',
                "Processed and imported {$inserted} employee record(s) via Excel" . ($failedCount > 0 ? " ({$failedCount} failed validation)" : ''),
                $emp_id_logged_in,
                'Employee',
                null,
                'Bulk Import',
                'manage_employees.php'
            );
            if ($failedCount > 0) {
                $_SESSION['manage_employees_flash'] = "<div class='me-upload-banner mb-2 px-3 py-2 rounded-2 bg-white border d-flex align-items-center justify-content-between gap-2' style='border-left: 3px solid #d97706 !important; font-size: 0.8rem;' role='status'>"
                    . "<div><i class='fa-solid fa-triangle-exclamation text-warning me-2'></i><strong>Upload completed:</strong> {$inserted} imported, <strong class='text-danger'>{$failedCount} failed</strong> (Designation, Department, or Section did not match the master list).</div>"
                    . "<button type='button' class='btn-close' style='font-size: 0.65rem;' onclick='this.closest(\".me-upload-banner\").remove()' aria-label='Close'></button>"
                    . "</div>";
            } else {
                $_SESSION['manage_employees_flash'] = "<div class='alert alert-success'><i class='fa-solid fa-circle-check me-2'></i>Excel uploaded successfully. $inserted employee record(s) processed and updated.</div>";
            }
            header('Location: manage_employees.php');
            exit;
        } catch (Exception $e) {
            $message = "<div class='alert alert-danger'>Error reading XLSX file: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Handle Bulk Delete actions (Delete Selected & Delete All)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $is_admin) {
    if ($_POST['action'] === 'delete_selected') {
        if (isset($_POST['emp_ids']) && is_array($_POST['emp_ids']) && !empty($_POST['emp_ids'])) {
            // Exclude current logged in user from batch delete
            $emp_ids = array_values(array_filter($_POST['emp_ids'], function($id) use ($emp_id_logged_in) {
                return (string)$id !== (string)$emp_id_logged_in;
            }));
            
            if (!empty($emp_ids)) {
                try {
                    $pdo->beginTransaction();
                    $placeholders = implode(',', array_fill(0, count($emp_ids), '?'));
                    if ($is_super_admin) {
                        $pdo->prepare("DELETE FROM employee_info WHERE emp_id IN ($placeholders)")->execute($emp_ids);
                        $pdo->prepare("DELETE FROM admin WHERE super_identity=1 AND emp_id IN ($placeholders)")->execute($emp_ids);
                        $pdo->prepare("DELETE FROM admin WHERE super_identity=0 AND emp_id IN ($placeholders)")->execute($emp_ids);
                    } else {
                        $pdo->prepare("DELETE FROM employee_info WHERE emp_id IN ($placeholders) AND TRIM(company) IN ($employee_company_placeholders)" . $companyAdminEmployeeExclusion)->execute(array_merge($emp_ids, $employee_company_scope));
                        $pdo->prepare("DELETE FROM admin WHERE super_identity=0 AND role='moderator' AND emp_id IN ($placeholders) AND TRIM(factory_name) IN ($employee_company_placeholders)")->execute(array_merge($emp_ids, $employee_company_scope));
                    }
                    $pdo->commit();
                    $message = "<div class='alert alert-success'><i class='fa-solid fa-circle-check me-2'></i>Selected employee record(s) and any associated system roles deleted successfully.</div>";
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $message = "<div class='alert alert-danger'>Error deleting selected records: " . htmlspecialchars($e->getMessage()) . "</div>";
                }
            } else {
                $message = "<div class='alert alert-warning'><i class='fa-solid fa-triangle-exclamation me-2'></i>You cannot delete your own logged-in account.</div>";
            }
        } else {
            $message = "<div class='alert alert-warning'>No employee records selected for deletion.</div>";
        }
    } elseif ($_POST['action'] === 'delete_all') {
        try {
            $pdo->beginTransaction();
            if ($is_super_admin) {
                // Delete all except currently logged-in account
                $pdo->prepare("DELETE FROM employee_info WHERE emp_id != ?")->execute([$emp_id_logged_in]);
                $pdo->prepare("DELETE FROM admin WHERE super_identity=1 AND emp_id != ?")->execute([$emp_id_logged_in]);
                $pdo->prepare("DELETE FROM admin WHERE super_identity=0 AND emp_id != ?")->execute([$emp_id_logged_in]);
            } else {
                // Only delete employees for their company!
                $pdo->prepare("DELETE FROM employee_info WHERE emp_id != ? AND TRIM(company) IN ($employee_company_placeholders)" . $companyAdminEmployeeExclusion)->execute(array_merge([$emp_id_logged_in],$employee_company_scope));
                $pdo->prepare("DELETE FROM admin WHERE super_identity=0 AND role='moderator' AND emp_id != ? AND TRIM(factory_name) IN ($employee_company_placeholders)")->execute(array_merge([$emp_id_logged_in],$employee_company_scope));
            }
            $pdo->commit();
            $message = "<div class='alert alert-success'><i class='fa-solid fa-circle-check me-2'></i>All employee records (excluding your logged-in account) have been deleted successfully.</div>";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = "<div class='alert alert-danger'>Error deleting employee records: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Dynamic auto-sync: Ensure all Admin and User logins are dynamically registered as Employees in employee_info
try {
    // 1. Sync from admin table
    $stmt_adm_all = $pdo->query("SELECT emp_id, name FROM admin WHERE super_identity=1 AND emp_id IS NOT NULL AND emp_id != ''");
    $sync_adm_stmt = $pdo->prepare("
        INSERT INTO employee_info (emp_id, name, designation, department, company)
        VALUES (?, ?, 'Super Admin', 'IT', 'HO')
        ON DUPLICATE KEY UPDATE
        name = IF(name IS NULL OR name = '' OR name = 'Migrated User', VALUES(name), name),
        department = IF(department IS NULL OR department = '', VALUES(department), department),
        company = IF(company IS NULL OR company = '', VALUES(company), company)
    ");
    while ($adm_row = $stmt_adm_all->fetch(PDO::FETCH_ASSOC)) {
        if (is_numeric($adm_row['emp_id'])) {
            $sync_adm_stmt->execute([$adm_row['emp_id'], $adm_row['name']]);
        }
    }

    // 2. Sync from account table
    $stmt_usr_all = $pdo->query("SELECT emp_id, name, designation, department, factory_name FROM admin WHERE super_identity=0 AND emp_id IS NOT NULL AND emp_id != ''");
    $sync_usr_stmt = $pdo->prepare("
        INSERT INTO employee_info (emp_id, name, designation, department, company)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        name = IF(name IS NULL OR name = '' OR name = 'Migrated User', VALUES(name), name),
        designation = IF(designation IS NULL OR designation = '', VALUES(designation), designation),
        department = IF(department IS NULL OR department = '', VALUES(department), department),
        company = IF(company IS NULL OR company = '', VALUES(company), company)
    ");
    while ($usr_row = $stmt_usr_all->fetch(PDO::FETCH_ASSOC)) {
        if (is_numeric($usr_row['emp_id'])) {
            $sync_usr_stmt->execute([
                $usr_row['emp_id'], 
                $usr_row['name'], 
                !empty($usr_row['designation']) ? $usr_row['designation'] : 'Officer', 
                !empty($usr_row['department']) ? $usr_row['department'] : 'IT', 
                !empty($usr_row['factory_name']) ? $usr_row['factory_name'] : 'HO'
            ]);
        }
    }
} catch (Exception $e) {}

// Dynamic Multi-Role Aggregation (Employee + User + Admin)
$system_roles = [];
try {
    // 1. Admins
    $stmt_a = $pdo->query("SELECT emp_id, name FROM admin WHERE super_identity=1 AND emp_id IS NOT NULL AND emp_id != ''");
    while ($a_row = $stmt_a->fetch(PDO::FETCH_ASSOC)) {
        $aid_trim = trim((string)$a_row['emp_id']);
        if (!isset($system_roles[$aid_trim])) {
            $system_roles[$aid_trim] = [];
        }
        $system_roles[$aid_trim]['admin'] = [
            'label' => 'Super Admin',
            'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'icon' => 'fa-shield-halved'
        ];
    }

    // 2. Users (Moderators)
    $stmt_u = $pdo->query("SELECT emp_id, name, role, factory_name FROM admin WHERE super_identity=0 AND emp_id IS NOT NULL AND emp_id != ''");
    while ($u_row = $stmt_u->fetch(PDO::FETCH_ASSOC)) {
        $uid_trim = trim((string)$u_row['emp_id']);
        if (!isset($system_roles[$uid_trim])) {
            $system_roles[$uid_trim] = [];
        }
        $f_name = !empty($u_row['factory_name']) ? $u_row['factory_name'] : 'User';
        $system_roles[$uid_trim]['user'] = [
            'label' => ($u_row['role'] === 'admin' ? 'Company Admin' : 'Moderator') . ' (' . $f_name . ')',
            'role' => $u_row['role'],
            'badge_class' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'icon' => 'fa-user-gear'
        ];
    }
} catch (Exception $e) {}

// Company Admins and Moderators see only their office; Super Admins see all offices.
try {
    $employees=$is_super_admin
        ? $pdo->query('SELECT * FROM employee_info ORDER BY emp_id ASC')->fetchAll(PDO::FETCH_ASSOC)
        : list_company_employees($pdo,$factory_name_user);
} catch(Throwable $e){
    $employees=[];
    $message="<div class='alert alert-danger'>Database error: ".htmlspecialchars($e->getMessage())."</div>";
}

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/vendor/autoload.php';
    $qEmpId = strtolower(trim((string)($_GET['emp_id'] ?? '')));
    $qName = strtolower(trim((string)($_GET['name'] ?? '')));
    $qEmail = strtolower(trim((string)($_GET['email'] ?? '')));
    $qDesig = strtolower(trim((string)($_GET['designation'] ?? '')));
    $qSec = strtolower(trim((string)($_GET['section'] ?? '')));
    $qDept = strtolower(trim((string)($_GET['department'] ?? '')));
    $qComp = strtolower(trim((string)($_GET['company'] ?? '')));
    $qDojFrom = trim((string)($_GET['doj_from'] ?? ''));
    $qDojTo = trim((string)($_GET['doj_to'] ?? ''));

    $exportRows = array_values(array_filter($employees, static function (array $row) use (
        $qEmpId, $qName, $qEmail, $qDesig, $qSec, $qDept, $qComp, $qDojFrom, $qDojTo
    ): bool {
        $eid = strtolower(trim((string)($row['emp_id'] ?? '')));
        $nm = strtolower(trim((string)($row['name'] ?? '')));
        $em = strtolower(trim((string)($row['email'] ?? '')));
        $dg = strtolower(trim((string)($row['designation'] ?? '')));
        $sc = strtolower(trim((string)($row['section'] ?? '')));
        $dp = strtolower(trim((string)($row['department'] ?? '')));
        $cp = strtolower(employee_company_code((string)($row['company'] ?? '')));
        $dj = trim((string)($row['date_of_joining'] ?? ''));

        if ($qEmpId !== '' && !str_contains($eid, $qEmpId)) return false;
        if ($qName !== '' && !str_contains($nm, $qName)) return false;
        if ($qEmail !== '' && !str_contains($em, $qEmail)) return false;
        if ($qDesig !== '' && $dg !== $qDesig) return false;
        if ($qSec !== '' && $sc !== $qSec) return false;
        if ($qDept !== '' && $dp !== $qDept) return false;
        if ($qComp !== '' && $cp !== $qComp) return false;
        if ($qDojFrom !== '' && ($dj === '' || $dj < $qDojFrom)) return false;
        if ($qDojTo !== '' && ($dj === '' || $dj > $qDojTo)) return false;
        return true;
    }));

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Employees');
    $headers = ['SL', 'Employee ID', 'Name', 'Email', 'Designation', 'Section', 'Department', 'Company', 'Date of Joining'];
    $sheet->fromArray($headers, null, 'A1');
    $sheet->getStyle('A1:I1')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['rgb' => '193454'],
        ],
    ]);

    $rNum = 2;
    foreach ($exportRows as $idx => $er) {
        $sheet->setCellValue('A' . $rNum, $idx + 1);
        $sheet->setCellValueExplicit('B' . $rNum, (string)($er['emp_id'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rNum, (string)($er['name'] ?? ''));
        $sheet->setCellValue('D' . $rNum, (string)($er['email'] ?? ''));
        $sheet->setCellValue('E' . $rNum, (string)($er['designation'] ?? ''));
        $sheet->setCellValue('F' . $rNum, (string)($er['section'] ?? ''));
        $sheet->setCellValue('G' . $rNum, (string)($er['department'] ?? ''));
        $sheet->setCellValue('H' . $rNum, employee_company_code((string)($er['company'] ?? '')));
        $sheet->setCellValue('I' . $rNum, (string)($er['date_of_joining'] ?? ''));
        $rNum++;
    }
    foreach (range('A', 'I') as $colLetter) {
        $sheet->getColumnDimension($colLetter)->setAutoSize(true);
    }

    $filename = 'Employee_Directory_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// Extract unique values for dynamic dropdown filters (merged with Org Master)
$org_options = employee_org_list($pdo);
$distinct_designations = array_values(array_unique(array_filter(array_merge(
    array_column($org_options['designation'], 'name'),
    array_column($employees, 'designation')
))));
sort($distinct_designations, SORT_NATURAL | SORT_FLAG_CASE);

$distinct_sections = array_values(array_unique(array_filter(array_merge(
    array_column($org_options['section'], 'name'),
    array_column($employees, 'section')
))));
sort($distinct_sections, SORT_NATURAL | SORT_FLAG_CASE);

$distinct_departments = array_values(array_unique(array_filter(array_merge(
    array_column($org_options['department'], 'name'),
    array_column($employees, 'department')
))));
sort($distinct_departments, SORT_NATURAL | SORT_FLAG_CASE);

$distinct_companies = array_values(array_filter(array_unique(array_map(fn($c) => employee_company_code((string)($c ?? '')), array_column($employees, 'company')))));
sort($distinct_companies);

// Ensure all distinct companies from database are available in $all_companies
foreach ($distinct_companies as $dc) {
    if (!empty($dc) && !isset($all_companies[$dc])) {
        $all_companies[$dc] = $dc;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Employee Information - Purbani IT</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" />
    <link href="css/universal_report.css?v=<?= filemtime(__DIR__ . '/css/universal_report.css') ?>" rel="stylesheet" />
    <style>
        @page { size: A4 landscape; margin: 0 !important; }
        @media print {
            .sidebar-column, .sidebar-backdrop, .inventory-sidebar-resizer, #superAdminSystemPausedBar, .modal, .modal-backdrop {
                display: none !important;
            }
            html, body {
                height: auto !important;
                overflow: visible !important;
                background: #fff !important;
            }
            body > .container-fluid > .row { display: block !important; }
            body > .container-fluid > .row > :not(.me-print-sheet) { display: none !important; }
            .me-print-sheet {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                padding: 10mm !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }
        }
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        
        html, body {
            height: 100vh;
            overflow: hidden;
            background: #F8FAFC;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            color: #334155;
            margin: 0;
            padding: 0;
        }

        .main-content-emp {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-emp::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-emp::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-emp::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 4px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #E2E8F0;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            box-shadow: 0 3px 8px rgba(37,99,235,0.22);
        }

        .dashboard-title {
            font-size: 1.15rem;
            font-weight: 700;
            color: #0F172A;
            margin: 0;
            letter-spacing: -0.01em;
        }

        .dashboard-subtitle {
            font-size: 0.78rem;
            color: #64748B;
            margin: 0;
        }

        .btn-header-action {
            font-size: 0.8rem;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
            transition: all 0.2s;
        }
        .btn-add-emp {
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #FFFFFF !important;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
        }
        .btn-add-emp:hover {
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            transform: translateY(-1px);
        }
        .btn-upload-excel {
            background: linear-gradient(135deg, #10B981, #059669);
            color: #FFFFFF !important;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
        }
        .btn-upload-excel:hover {
            background: linear-gradient(135deg, #059669, #047857);
            transform: translateY(-1px);
        }

        /* Filter Toolbar */
        .filter-card {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            margin-bottom: 0.85rem;
        }
        .filter-card .form-label {
            font-size: 0.7rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 2px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .filter-card .form-control, .filter-card .form-select {
            height: 32px !important;
            border-radius: 5px !important;
            padding: 0.25rem 0.5rem !important;
            font-size: 0.78rem !important;
            border: 1px solid #CBD5E1 !important;
        }
        .filter-card .form-control:focus, .filter-card .form-select:focus {
            border-color: #3B82F6 !important;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
        }

        /* Statistics Pills */
        .stat-pill {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            padding: 0.3rem 0.65rem;
            font-size: 0.76rem;
            font-weight: 500;
            color: #475569;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.02);
        }
        .stat-pill strong {
            color: #0F172A;
            font-weight: 700;
        }

        /* Table */
        .table-container {
            background: #FFFFFF;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            overflow: hidden;
            margin-bottom: 1rem;
        }
        .table-responsive {
            max-height: 58vh;
            overflow-y: auto;
            overflow-x: auto;
        }
        .table {
            margin-bottom: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.8rem;
        }
        .table thead th {
            position: sticky;
            top: 0;
            background: #0F172A;
            color: #FFFFFF;
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 7px 10px;
            border-bottom: none;
            white-space: nowrap;
            z-index: 10;
        }
        .table tbody td {
            padding: 5px 10px;
            vertical-align: middle;
            border-bottom: 1px solid #F1F5F9;
            color: #334155;
            white-space: nowrap;
        }
        .table tbody tr:hover {
            background-color: #F8FAFC !important;
        }
        
        .sn-chip {
            font-family: 'Consolas', monospace;
            font-size: 0.76rem;
            font-weight: 600;
            color: #2563EB;
            background: #EFF6FF;
            border: 1px solid #DBEAFE;
            padding: 1px 5px;
            border-radius: 4px;
            display: inline-block;
        }
        .badge-company {
            background: #F1F5F9;
            color: #475569;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.72rem;
            border: 1px solid #E2E8F0;
        }
        .btn-delete-sm {
            background: #FEF2F2;
            border: 1px solid #FEE2E2;
            border-radius: 5px;
            color: #DC2626;
            width: 26px;
            height: 26px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            font-size: 0.75rem;
            text-decoration: none;
        }
        .btn-delete-sm:hover {
            background: #DC2626;
            color: #FFFFFF;
        }

        /* Custom Searchable Org Dropdown (.org-combo) */
        .org-combo {
            position: relative;
            width: 100%;
        }
        .org-combo-trigger {
            width: 100%;
            height: 32px;
            padding: 0 28px 0 10px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 11px;
            color: #1e293b;
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            cursor: pointer;
            position: relative;
            display: flex;
            align-items: center;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .modal .org-combo-trigger {
            height: 34px;
            font-size: 11px;
        }
        .org-combo-trigger:hover {
            border-color: #94a3b8;
        }
        .org-combo.open .org-combo-trigger,
        .org-combo-trigger:focus {
            outline: none;
            border-color: #2459ba;
            box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12);
        }
        .org-combo-caret {
            position: absolute;
            right: 9px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 10px;
            color: #64748b;
            pointer-events: none;
            transition: transform 0.15s ease;
        }
        .org-combo.open .org-combo-caret {
            transform: translateY(-50%) rotate(180deg);
            color: #2459ba;
        }
        .org-combo-menu {
            position: fixed;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
            z-index: 2060;
            display: none;
            flex-direction: column;
            max-height: 300px;
            overflow: hidden;
        }
        .org-combo.open .org-combo-menu {
            display: flex;
        }
        .org-combo-search-wrap {
            padding: 5px 6px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            flex-shrink: 0;
        }
        .org-combo-search {
            width: 100%;
            height: 26px;
            padding: 0 8px;
            font: 400 11px/16px Inter, system-ui, sans-serif;
            border: 1px solid #2459ba;
            border-radius: 6px;
            outline: none;
            background: #ffffff;
        }
        .org-combo-search:focus {
            border-color: #2459ba;
        }
        .org-combo-list {
            flex: 1 1 auto;
            min-height: 0;
            max-height: 248px;
            overflow-y: auto;
            padding: 4px;
            scrollbar-width: thin;
        }
        .org-combo-item {
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
            padding: 4px 8px;
            border-radius: 6px;
            font: 400 11px/16px Inter, system-ui, sans-serif;
            color: #334155;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }
        .org-combo-item:hover {
            background: #eef4ff;
            color: #193454;
        }
        .org-combo-item.active {
            background: #193454;
            color: #ffffff;
            font-weight: 600;
        }
        .org-combo-empty {
            padding: 10px;
            text-align: center;
            font-size: 0.75rem;
            color: #94a3b8;
        }
        .org-combo-footer {
            padding: 6px;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .org-combo-other {
            width: 100%;
            border: 1px dashed #93c5fd;
            background: #eef4ff;
            color: #2459ba;
            font-size: 0.76rem;
            font-weight: 600;
            padding: 6px 9px;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .org-combo-other:hover {
            background: #2459ba;
            border-color: #2459ba;
            color: #ffffff;
        }
        .modal-draggable .modal-header {
            cursor: move;
            user-select: none;
        }
        .modal-draggable .modal-content {
            overflow: visible;
        }
        .modal-draggable .modal-lg {
            max-width: 740px;
        }
    </style>
    <link rel="stylesheet" href="css/admin_workspace_premium.css?v=20261028-3">
</head>
<body class="premium-admin-page">
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 main-content-emp">
    <div style="max-width: 1250px; margin: 0 auto;">
        
        <!-- HEADER -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-users-cog"></i>
                </div>
                <div>
                    <h1 class="dashboard-title">Manage Employee Directory</h1>
                    <p class="dashboard-subtitle">Add, filter, update or bulk import company employees and personnel</p>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn-header-action btn-upload-excel" id="btnExportEmployeesExcel">
                    <i class="fa-solid fa-file-excel text-success"></i> Export Excel
                </button>
                <button type="button" class="btn-header-action btn-upload-excel" id="btnExportEmployeesPdf">
                    <i class="fa-solid fa-file-pdf text-danger"></i> Download PDF
                </button>
                <button type="button" class="btn-header-action btn-upload-excel" data-bs-toggle="modal" data-bs-target="#uploadExcelModal">
                    <i class="fa-solid fa-file-excel"></i> Bulk Import (.xlsx)
                </button>
                <button type="button" class="btn-header-action btn-add-emp" data-bs-toggle="modal" data-bs-target="#addEmployeeModal">
                    <i class="fa-solid fa-user-plus"></i> + Add Employee
                </button>
            </div>
        </div>

        <?= $message ?>
        <?= $upload_banner ?>

        <!-- FILTER / SEARCH TOOLBAR -->
        <div class="filter-card">
            <div class="row g-2">
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Employee ID</label>
                    <input type="text" id="filter_emp_id" class="form-control filter-input" placeholder="Search ID...">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Employee Name</label>
                    <input type="text" id="filter_name" class="form-control filter-input" placeholder="Search Name...">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Email</label>
                    <input type="text" id="filter_email" class="form-control filter-input" placeholder="Search Email...">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Designation</label>
                    <select id="filter_designation" class="form-select filter-input">
                        <option value="">All Designations</option>
                        <?php foreach ($distinct_designations as $desig): ?>
                            <option value="<?= htmlspecialchars($desig) ?>"><?= htmlspecialchars($desig) ?></option>
                        <?php endforeach; ?>
                        <?php if ($is_admin): ?>
                        <option value="__other__">Other (Add New...)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Section</label>
                    <select id="filter_section" class="form-select filter-input">
                        <option value="">All Sections</option>
                        <?php foreach ($distinct_sections as $sec): ?>
                            <option value="<?= htmlspecialchars($sec) ?>"><?= htmlspecialchars($sec) ?></option>
                        <?php endforeach; ?>
                        <?php if ($is_admin): ?>
                        <option value="__other__">Other (Add New...)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Department</label>
                    <select id="filter_department" class="form-select filter-input">
                        <option value="">All Departments</option>
                        <?php foreach ($distinct_departments as $dept): ?>
                            <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                        <?php endforeach; ?>
                        <?php if ($is_admin): ?>
                        <option value="__other__">Other (Add New...)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Company</label>
                    <select id="filter_company" class="form-select filter-input">
                        <option value="">All Companies</option>
                        <?php foreach ($all_companies as $code => $c_name): if(!$is_super_admin&&$code!==$factory_name_user)continue; ?>
                            <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> - <?= htmlspecialchars($c_name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">DOJ From</label>
                    <input type="date" id="filter_doj_from" class="form-control filter-input">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">DOJ To</label>
                    <input type="date" id="filter_doj_to" class="form-control filter-input">
                </div>
                <div class="col-12 col-md-6 col-lg-6 d-flex align-items-end gap-1.5 mt-2 mt-lg-0">
                    <button type="button" id="btn_search" class="btn btn-primary btn-sm px-3 flex-fill" style="height: 32px; font-weight: 600; font-size: 0.78rem;">
                        <i class="fa-solid fa-magnifying-glass me-1"></i> Search
                    </button>
                    <button type="button" id="btn_reset" class="btn btn-outline-secondary btn-sm px-3 flex-fill" style="height: 32px; font-weight: 600; font-size: 0.78rem;">
                        <i class="fa-solid fa-rotate-right me-1"></i> Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- DATA TABLE & STATISTICS -->
        <?php if ($is_admin): ?>
        <form method="POST" action="manage_employees.php" id="deleteForm">
        <?php endif; ?>

            <!-- STATISTICS BAR -->
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 px-1 gap-2">
                <div class="d-flex flex-wrap gap-1.5 align-items-center">
                    <div class="stat-pill"><i class="fa-solid fa-users text-primary"></i> Total: <strong id="stat_total"><?= count($employees) ?></strong></div>
                    <div class="stat-pill"><i class="fa-solid fa-eye text-success"></i> Showing: <strong id="stat_showing"><?= count($employees) ?></strong></div>
                    <div class="stat-pill"><i class="fa-solid fa-filter text-info"></i> Filtered: <strong id="stat_filtered"><?= count($employees) ?></strong></div>
                    <div class="stat-pill"><i class="fa-solid fa-square-check text-warning"></i> Selected: <strong id="stat_selected">0</strong></div>
                </div>
                <?php if ($is_admin): ?>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <?php $pendingFailedCount = !empty($_SESSION['manage_employees_failed_rows']['rows']) ? count($_SESSION['manage_employees_failed_rows']['rows']) : 0; ?>
                    <?php if ($pendingFailedCount > 0): ?>
                    <a href="manage_employees.php?download_failed_employees=1" class="btn btn-outline-danger btn-sm py-1 px-2.5 rounded-2" style="font-size: 0.76rem; font-weight: 600;" title="Download failed upload rows with validation reasons">
                        <i class="fa-solid fa-file-excel me-1"></i> Failed Rows (<?= $pendingFailedCount ?>)
                    </a>
                    <?php endif; ?>
                    <button type="submit" name="action" value="delete_selected" class="btn btn-danger btn-sm py-1 px-2.5 rounded-2" style="font-size: 0.76rem; font-weight: 600;">
                        <i class="fa-solid fa-trash me-1"></i> Delete Selected
                    </button>
                    <button type="submit" name="action" value="delete_all" class="btn btn-dark btn-sm py-1 px-2.5 rounded-2" style="font-size: 0.76rem; font-weight: 600;" onclick="return confirm('Are you sure you want to delete ALL employee records?');">
                        <i class="fa-solid fa-trash-can me-1"></i> Delete All
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <div class="table-container">
                <div class="table-responsive">
                    <table class="table" id="employeeTable">
                        <thead>
                            <tr>
                                <?php if ($is_admin): ?>
                                <th style="width: 36px; text-align: center;"><input type="checkbox" id="selectAll" class="form-check-input mt-0"></th>
                                <?php endif; ?>
                                <th style="width: 90px;">Emp ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Designation</th>
                                <th>Section</th>
                                <th>Department</th>
                                <th>Company</th>
                                <th style="width: 105px;">Date of Joining</th>
                                <th style="width: 60px;" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($employees) > 0): ?>
                                <?php foreach ($employees as $emp): $can_manage_employee=$is_super_admin||employee_company_code($emp['company']??'')===$factory_name_user; ?>
                                    <tr class="emp-row"
                                        data-emp-id="<?= htmlspecialchars(strtolower($emp['emp_id'] ?? '')) ?>"
                                        data-name="<?= htmlspecialchars(strtolower($emp['name'] ?? '')) ?>"
                                        data-email="<?= htmlspecialchars(strtolower($emp['email'] ?? '')) ?>"
                                        data-designation="<?= htmlspecialchars(strtolower($emp['designation'] ?? '')) ?>"
                                        data-section="<?= htmlspecialchars(strtolower($emp['section'] ?? '')) ?>"
                                        data-department="<?= htmlspecialchars(strtolower($emp['department'] ?? '')) ?>"
                                        data-company="<?= htmlspecialchars(strtolower(employee_company_code($emp['company'] ?? ''))) ?>"
                                        data-doj="<?= htmlspecialchars(!empty($emp['date_of_joining']) ? date('Y-m-d', strtotime($emp['date_of_joining'])) : '') ?>">
                                        <?php if ($is_admin): ?>
                                        <td style="text-align: center;">
                                            <?php if ($can_manage_employee&&(string)$emp['emp_id'] !== (string)$emp_id_logged_in): ?>
                                                <input type="checkbox" name="emp_ids[]" value="<?= htmlspecialchars($emp['emp_id']) ?>" class="emp-checkbox form-check-input mt-0">
                                            <?php else: ?>
                                                <input type="checkbox" class="form-check-input mt-0" disabled title="Only other employees in your own company can be selected">
                                            <?php endif; ?>
                                        </td>
                                        <?php endif; ?>
                                        <td>
                                            <span class="sn-chip"><?= htmlspecialchars($emp['emp_id'] ?? '') ?></span>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($emp['name'] ?? '') ?></td>
                                        <td class="text-muted" style="font-size: 0.78rem;"><?= htmlspecialchars($emp['email'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($emp['designation'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($emp['section'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($emp['department'] ?? '—') ?></td>
                                        <td><span class="badge-company"><?= htmlspecialchars($emp['company'] ?? '—') ?></span></td>
                                        <td style="font-size: 0.78rem;"><?= !empty($emp['date_of_joining']) ? htmlspecialchars($emp['date_of_joining']) : '—' ?></td>
                                        <td class="text-end text-nowrap">
                                            <?php if($can_manage_employee): ?>
                                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-1.5 rounded-1 me-1" style="font-size: 0.72rem; height: 26px;"
                                                    data-emp-id="<?= htmlspecialchars($emp['emp_id'] ?? '') ?>"
                                                    data-name="<?= htmlspecialchars($emp['name'] ?? '') ?>"
                                                    data-email="<?= htmlspecialchars($emp['email'] ?? '') ?>"
                                                    data-designation="<?= htmlspecialchars($emp['designation'] ?? '') ?>"
                                                    data-section="<?= htmlspecialchars($emp['section'] ?? '') ?>"
                                                    data-department="<?= htmlspecialchars($emp['department'] ?? '') ?>"
                                                    data-company="<?= htmlspecialchars(employee_company_code($emp['company'] ?? '')) ?>"
                                                    data-doj="<?= htmlspecialchars($emp['date_of_joining'] ?? '') ?>"
                                                    onclick="openEditEmpModal(this)" title="Edit Employee">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if(!$can_manage_employee): ?><span class="text-muted" style="font-size:11px;">View only</span><?php endif; ?>
                                            <?php if ($is_admin&&$can_manage_employee): ?>
                                                <?php if ((string)$emp['emp_id'] === (string)$emp_id_logged_in || (!$is_super_admin && ($system_roles[$emp['emp_id']]['user']['role'] ?? '') === 'admin')): ?>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1.5 rounded-1 opacity-50" style="font-size: 0.72rem; height: 26px;" disabled title="Administrator record is protected">
                                                        <i class="fa-solid fa-lock"></i>
                                                    </button>
                                                <?php else: 
                                                    $has_sys_roles = !empty($system_roles[$emp['emp_id']]);
                                                    $role_names = [];
                                                    if ($has_sys_roles) {
                                                        foreach ($system_roles[$emp['emp_id']] as $r) {
                                                            $role_names[] = $r['label'];
                                                        }
                                                    }
                                                    $confirm_msg = $has_sys_roles 
                                                        ? 'WARNING: This employee has administrative privileges (' . implode(', ', $role_names) . '). Deleting them will permanently remove their system login account and access. Proceed?'
                                                        : 'Are you sure you want to delete this employee?';
                                                ?>
                                                    <a href="manage_employees.php?delete_id=<?= urlencode($emp['emp_id']) ?>" class="btn-delete-sm" onclick="return confirm(<?= htmlspecialchars(json_encode($confirm_msg), ENT_QUOTES) ?>);" title="<?= $has_sys_roles ? 'Delete Employee & System Access' : 'Delete' ?>">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="no-records-row" style="display: none;">
                                    <td colspan="<?= $is_admin ? '10' : '9' ?>" class="text-center py-4 text-muted">
                                        <i class="fa-solid fa-filter-circle-xmark mb-1" style="font-size:1.5rem; opacity:0.4;"></i><br>
                                        No matching employee records found for the applied filter.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= $is_admin ? '10' : '9' ?>" class="text-center py-4 text-muted">
                                        <i class="fa-solid fa-folder-open mb-1" style="font-size:1.5rem; opacity:0.4;"></i><br>
                                        No records found in the database.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php if ($is_admin): ?>
        </form>
        <?php endif; ?>

</div>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.emp-checkbox');
    const selectedCount = document.getElementById('stat_selected');
    const deleteForm = document.getElementById('deleteForm');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.emp-row').forEach(row => {
                if (row.style.display !== 'none') {
                    const cb = row.querySelector('.emp-checkbox');
                    if (cb) cb.checked = this.checked;
                }
            });
            updateCount();
        });
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', updateCount);
    });

    function updateCount() {
        if (selectedCount) {
            const checkedCount = document.querySelectorAll('.emp-checkbox:checked').length;
            selectedCount.textContent = checkedCount;
        }
    }

    // Client-side Filter Implementation
    function filterEmployees() {
        const empId = document.getElementById('filter_emp_id').value.trim().toLowerCase();
        const name = document.getElementById('filter_name').value.trim().toLowerCase();
        const email = document.getElementById('filter_email').value.trim().toLowerCase();
        const designation = document.getElementById('filter_designation').value.trim().toLowerCase();
        const section = document.getElementById('filter_section').value.trim().toLowerCase();
        const department = document.getElementById('filter_department').value.trim().toLowerCase();
        const company = document.getElementById('filter_company').value.trim().toLowerCase();
        const dojFrom = document.getElementById('filter_doj_from').value;
        const dojTo = document.getElementById('filter_doj_to').value;

        const rows = document.querySelectorAll('.emp-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const rowEmpId = row.dataset.empId || '';
            const rowName = row.dataset.name || '';
            const rowEmail = row.dataset.email || '';
            const rowDesig = row.dataset.designation || '';
            const rowSec = row.dataset.section || '';
            const rowDept = row.dataset.department || '';
            const rowComp = row.dataset.company || '';
            const rowDoj = row.dataset.doj || '';

            let match = true;

            if (empId && !rowEmpId.includes(empId)) match = false;
            if (name && !rowName.includes(name)) match = false;
            if (email && !rowEmail.includes(email)) match = false;
            if (designation && rowDesig !== designation) match = false;
            if (section && rowSec !== section) match = false;
            if (department && rowDept !== department) match = false;
            if (company && rowComp !== company) match = false;

            if (dojFrom && (!rowDoj || rowDoj < dojFrom)) match = false;
            if (dojTo && (!rowDoj || rowDoj > dojTo)) match = false;

            if (match) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
                const cb = row.querySelector('.emp-checkbox');
                if (cb && cb.checked) {
                    cb.checked = false;
                }
            }
        });

        const noRecordsRow = document.getElementById('no-records-row');
        if (noRecordsRow) {
            noRecordsRow.style.display = (visibleCount === 0 && rows.length > 0) ? '' : 'none';
        }

        document.getElementById('stat_showing').textContent = visibleCount;
        document.getElementById('stat_filtered').textContent = visibleCount;
        updateCount();
    }

    function resetFilters() {
        document.querySelectorAll('.filter-input').forEach(input => {
            input.value = '';
            if (input.dataset.comboInit) input.dispatchEvent(new Event('change'));
        });
        filterEmployees();
    }

    // Trigger filtering ONLY on Search button click or Enter keypress
    document.getElementById('btn_search').addEventListener('click', filterEmployees);
    document.getElementById('btn_reset').addEventListener('click', resetFilters);

    document.querySelectorAll('.filter-input').forEach(input => {
        input.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                filterEmployees();
            }
        });
    });

    window.openEditEmpModal = function(btn) {
        document.getElementById('edit_emp_id').value = btn.dataset.empId || '';
        document.getElementById('edit_name').value = btn.dataset.name || '';
        document.getElementById('edit_email').value = btn.dataset.email || '';
        const setDynamicSelect = (selectId, val) => {
            const sel = document.getElementById(selectId);
            if (!sel) return;
            const target = (val || '').trim();
            if (target !== '' && !Array.from(sel.options).some(o => o.value === target)) {
                const opt = document.createElement('option');
                opt.value = target;
                opt.textContent = target;
                sel.appendChild(opt);
            }
            sel.value = target;
        };
        setDynamicSelect('edit_designation', btn.dataset.designation || '');
        setDynamicSelect('edit_section', btn.dataset.section || '');
        setDynamicSelect('edit_department', btn.dataset.department || '');
        if (typeof refreshOrgCombos === 'function') refreshOrgCombos();
        const compVal = btn.dataset.company || 'HO';
        const compSelect = document.getElementById('edit_company');
        if (compSelect) {
            compSelect.value = compVal;
            if (!compSelect.value) {
                for (let opt of compSelect.options) {
                    if (opt.value.toUpperCase() === compVal.toUpperCase()) {
                        compSelect.value = opt.value;
                        break;
                    }
                }
            }
        }
        document.getElementById('edit_date_of_joining').value = btn.dataset.doj || '';
        
        const modal = new bootstrap.Modal(document.getElementById('editEmployeeModal'));
        modal.show();
    };

    if (deleteForm) {
        deleteForm.addEventListener('submit', function (e) {
            const submitter = e.submitter;
            if (submitter && submitter.value === 'delete_selected') {
                const checkedCount = document.querySelectorAll('.emp-checkbox:checked').length;
                if (checkedCount === 0) {
                    alert('Please select at least one employee to delete.');
                    e.preventDefault();
                } else if (!confirm('Are you sure you want to delete the selected employee(s)?')) {
                    e.preventDefault();
                }
            } else if (submitter && submitter.value === 'delete_all') {
                if (!confirm('WARNING: Are you sure you want to delete ALL employee records? This action cannot be undone.')) {
                    e.preventDefault();
                }
            }
        });
    }
});
</script>

<!-- EDIT EMPLOYEE MODAL -->
<div class="modal fade modal-draggable" id="editEmployeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-pen-to-square text-primary me-1.5"></i> Edit Employee Profile
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="manage_employees.php" method="POST">
                <input type="hidden" name="action" value="edit_manual">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label mb-1">Employee ID <span class="text-danger">*</span></label>
                            <input type="text" name="emp_id" id="edit_emp_id" class="form-control bg-light" required readonly style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control" required placeholder="Employee full name" style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Email Address</label>
                            <input type="email" name="email" id="edit_email" class="form-control" placeholder="employee@purbanigroup.com" style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Designation</label>
                            <select name="designation" id="edit_designation" class="form-select org-select-designation" data-org-type="designation" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Designation --</option>
                                <?php foreach ($distinct_designations as $desig): ?>
                                    <option value="<?= htmlspecialchars($desig) ?>"><?= htmlspecialchars($desig) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Section</label>
                            <select name="section" id="edit_section" class="form-select org-select-section" data-org-type="section" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Section --</option>
                                <?php foreach ($distinct_sections as $sec): ?>
                                    <option value="<?= htmlspecialchars($sec) ?>"><?= htmlspecialchars($sec) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Department</label>
                            <select name="department" id="edit_department" class="form-select org-select-department" data-org-type="department" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Department --</option>
                                <?php foreach ($distinct_departments as $dept): ?>
                                    <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Company / Unit <span class="text-danger">*</span></label>
                            <select name="company" id="edit_company" class="form-select" style="height: 34px; font-size: 0.82rem;" required>
                                <option value="">-- Select Company / Unit --</option>
                                <?php foreach ($all_companies as $c_code => $c_name): ?>
                                    <?php if ($is_super_admin || $c_code === $factory_name_user): ?>
                                    <option value="<?= htmlspecialchars($c_code) ?>"><?= htmlspecialchars($c_code) ?> - <?= htmlspecialchars($c_name) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Date of Joining</label>
                            <input type="date" name="date_of_joining" id="edit_date_of_joining" class="form-control" style="height: 34px; font-size: 0.82rem;">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fa-solid fa-save me-1"></i> Update Employee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ADD EMPLOYEE MODAL -->
<div class="modal fade modal-draggable" id="addEmployeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-user-plus text-primary me-1.5"></i> Add New Employee
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="manage_employees.php" method="POST">
                <input type="hidden" name="action" value="add_manual">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label mb-1">Employee ID <span class="text-danger">*</span></label>
                            <input type="text" name="emp_id" id="add_emp_id" class="form-control" required placeholder="e.g., 11000250" style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="add_name" class="form-control" required placeholder="Employee full name" style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="employee@purbanigroup.com" style="height: 34px; font-size: 0.82rem;">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Designation</label>
                            <select name="designation" id="add_designation" class="form-select org-select-designation" data-org-type="designation" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Designation --</option>
                                <?php foreach ($distinct_designations as $desig): ?>
                                    <option value="<?= htmlspecialchars($desig) ?>"><?= htmlspecialchars($desig) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Section</label>
                            <select name="section" id="add_section" class="form-select org-select-section" data-org-type="section" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Section --</option>
                                <?php foreach ($distinct_sections as $sec): ?>
                                    <option value="<?= htmlspecialchars($sec) ?>"><?= htmlspecialchars($sec) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Department</label>
                            <select name="department" id="add_department" class="form-select org-select-department" data-org-type="department" style="height: 34px; font-size: 0.82rem;">
                                <option value="">-- Select Department --</option>
                                <?php foreach ($distinct_departments as $dept): ?>
                                    <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                                <?php endforeach; ?>
                                <?php if ($is_admin): ?>
                                <option value="__other__">Other (Add New...)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Company / Unit <span class="text-danger">*</span></label>
                            <select name="company" id="add_company" class="form-select" style="height: 34px; font-size: 0.82rem;" required>
                                <option value="">-- Select Company / Unit --</option>
                                <?php foreach ($all_companies as $c_code => $c_name): ?>
                                    <?php if ($is_super_admin || $c_code === $factory_name_user): ?>
                                    <option value="<?= htmlspecialchars($c_code) ?>" <?= (!empty($factory_name_user) && $factory_name_user === $c_code) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c_code) ?> - <?= htmlspecialchars($c_name) ?>
                                    </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Date of Joining</label>
                            <input type="date" name="date_of_joining" class="form-control" style="height: 34px; font-size: 0.82rem;">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fa-solid fa-check me-1"></i> Save Employee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- UPLOAD EXCEL MODAL -->
<div class="modal fade" id="uploadExcelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-file-excel text-success me-1.5"></i> Bulk Import Employees (.xlsx)
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="manage_employees.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_excel">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <div class="mb-3">
                        <label class="form-label mb-1 fw-semibold">Default Company / Unit <span class="text-muted fw-normal">(Used if column is missing in Excel)</span></label>
                        <select name="default_company" id="upload_default_company" class="form-select" style="font-size: 0.82rem;">
                            <?php foreach ($all_companies as $c_code => $c_name): ?>
                                <option value="<?= htmlspecialchars($c_code) ?>" <?= (!empty($factory_name_user) && $factory_name_user === $c_code) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c_code) ?> - <?= htmlspecialchars($c_name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label mb-1 fw-semibold">Select Excel Spreadsheet (.xlsx)</label>
                        <input type="file" name="xlsx_file" class="form-control" accept=".xlsx" required style="font-size: 0.82rem;">
                        <div class="form-text mt-1 text-muted" style="font-size: 0.74rem;">
                            Headers supported: <em>SAP EMP NO, Name, Designation, Section, Department, Date of Joining, Email, Company</em>.
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-upload me-1"></i> Upload & Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Printable A4 Employee Directory Sheet (Universal Report Format) -->
<article class="ur-sheet me-print-sheet d-none d-print-block" id="employeePrintSheet" aria-label="Printable Employee Directory Report">
    <header class="ur-sheet-header">
        <div class="ur-brand">
            <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
            <div>
                <p class="ur-org">PURBANI GROUP · HUMAN RESOURCES &amp; IT</p>
                <h2>Employee Directory Report</h2>
            </div>
        </div>
        <dl class="ur-sheet-meta">
            <div><dt>Office Scope</dt><dd id="mePrintScope"><?= htmlspecialchars($is_super_admin ? 'All Companies' : $factory_name_user) ?></dd></div>
            <div><dt>Total Employees</dt><dd id="mePrintCount">0</dd></div>
            <div><dt>Generated By</dt><dd><?= htmlspecialchars(trim((string)($_SESSION['name'] ?? $_SESSION['emp_id'] ?? 'System'))) ?></dd></div>
            <div><dt>Generated At</dt><dd id="mePrintAt"><?= htmlspecialchars(date('d M Y, h:i A')) ?></dd></div>
        </dl>
    </header>
    <section class="ur-section">
        <h3>Employee Records</h3>
        <div class="ur-table-wrap">
            <table class="ur-table ur-table-compact">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Emp ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Designation</th>
                        <th>Section</th>
                        <th>Department</th>
                        <th>Company</th>
                        <th>Date of Joining</th>
                    </tr>
                </thead>
                <tbody id="mePrintBody"></tbody>
            </table>
        </div>
    </section>
    <footer class="ur-signatures">
        <div class="ur-sig-col"><span>Prepared By</span><small>HR / IT Operations</small></div>
        <div class="ur-sig-col"><span>Reviewed By</span><small>HR / IT Manager</small></div>
        <div class="ur-sig-col"><span>Approved By</span><small>Management</small></div>
    </footer>
</article>

<!-- QUICK ADD NEW ORG OPTION MODAL (triggered by "Other (Add New...)" in dropdowns) -->
<?php if ($is_admin): ?>
<div class="modal fade" id="quickAddOrgModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.12);">
            <div class="modal-header py-2 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" id="quickAddOrgTitle" style="font-size: 0.88rem;">Add New</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickAddOrgForm">
                <div class="modal-body p-3" style="font-size: 0.82rem;">
                    <label class="form-label mb-1 fw-semibold" id="quickAddOrgLabel">Name</label>
                    <input type="text" id="quickAddOrgInput" class="form-control form-control-sm" maxlength="150" required placeholder="Enter name...">
                    <div id="quickAddOrgError" class="text-danger small mt-1 d-none"></div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- DYNAMIC ORG FIELDS MODAL (Departments, Designations, Sections) -->
<?php if ($is_admin): ?>
<div class="modal fade" id="orgOptionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-sitemap text-primary me-1.5"></i> Manage Departments, Designations &amp; Sections
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" style="font-size: 0.82rem;">
                <ul class="nav nav-tabs mb-3" id="orgTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#orgPaneDepartment" data-org-type="department" type="button" role="tab">Departments</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#orgPaneDesignation" data-org-type="designation" type="button" role="tab">Designations</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#orgPaneSection" data-org-type="section" type="button" role="tab">Sections</button>
                    </li>
                </ul>

                <div id="orgModalAlert" class="alert py-2 px-3 small d-none" role="alert"></div>

                <div class="tab-content">
                    <?php foreach (['department' => ['Department', 'orgPaneDepartment', true], 'designation' => ['Designation', 'orgPaneDesignation', false], 'section' => ['Section', 'orgPaneSection', false]] as $oType => [$oLabel, $paneId, $isActive]): ?>
                    <div class="tab-pane fade <?= $isActive ? 'show active' : '' ?>" id="<?= $paneId ?>" role="tabpanel">
                        <form class="d-flex gap-2 mb-3 org-add-form" data-type="<?= $oType ?>">
                            <input type="text" class="form-control form-control-sm org-new-input" placeholder="Add new <?= htmlspecialchars($oLabel) ?>..." maxlength="150" required>
                            <button type="submit" class="btn btn-primary btn-sm px-3 text-nowrap fw-semibold">
                                <i class="fa-solid fa-plus me-1"></i> Add <?= htmlspecialchars($oLabel) ?>
                            </button>
                        </form>
                        <div class="border rounded" style="max-height: 300px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light" style="position: sticky; top: 0;">
                                    <tr>
                                        <th><?= htmlspecialchars($oLabel) ?> Name</th>
                                        <th class="text-end" style="width: 140px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="orgListBody_<?= $oType ?>"></tbody>
                            </table>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const orgCsrf = <?= json_encode($_SESSION['manage_employees_csrf'] ?? '') ?>;
    let orgState = <?= json_encode($org_options, JSON_UNESCAPED_UNICODE) ?>;

    function syncAllOrgDropdowns(optionsMap) {
        orgState = optionsMap || orgState;
        const types = [
            { key: 'designation', filterId: 'filter_designation', filterAll: 'All Designations', selectClass: 'org-select-designation', emptyOpt: '-- Select Designation --' },
            { key: 'section', filterId: 'filter_section', filterAll: 'All Sections', selectClass: 'org-select-section', emptyOpt: '-- Select Section --' },
            { key: 'department', filterId: 'filter_department', filterAll: 'All Departments', selectClass: 'org-select-department', emptyOpt: '-- Select Department --' }
        ];
        types.forEach(cfg => {
            const names = (orgState[cfg.key] || []).map(item => item.name);
            const filterEl = document.getElementById(cfg.filterId);
            if (filterEl) {
                const cur = filterEl.value;
                filterEl.innerHTML = '';
                const allOpt = document.createElement('option');
                allOpt.value = '';
                allOpt.textContent = cfg.filterAll;
                filterEl.appendChild(allOpt);
                names.forEach(n => {
                    const o = document.createElement('option');
                    o.value = n;
                    o.textContent = n;
                    filterEl.appendChild(o);
                });
                if (orgCsrf) {
                    const otherOpt = document.createElement('option');
                    otherOpt.value = '__other__';
                    otherOpt.textContent = 'Other (Add New...)';
                    filterEl.appendChild(otherOpt);
                }
                filterEl.value = names.includes(cur) ? cur : '';
            }
            document.querySelectorAll('.' + cfg.selectClass).forEach(sel => {
                const cur = sel.value;
                sel.innerHTML = '';
                const blank = document.createElement('option');
                blank.value = '';
                blank.textContent = cfg.emptyOpt;
                sel.appendChild(blank);
                names.forEach(n => {
                    const o = document.createElement('option');
                    o.value = n;
                    o.textContent = n;
                    sel.appendChild(o);
                });
                if (cur && cur !== '__other__' && !names.includes(cur)) {
                    const extra = document.createElement('option');
                    extra.value = cur;
                    extra.textContent = cur;
                    sel.appendChild(extra);
                }
                if (orgCsrf) {
                    const otherOpt = document.createElement('option');
                    otherOpt.value = '__other__';
                    otherOpt.textContent = 'Other (Add New...)';
                    sel.appendChild(otherOpt);
                }
                sel.value = (cur && cur !== '__other__') ? cur : '';
            });
        });
        renderOrgLists();
        if (typeof refreshOrgCombos === 'function') refreshOrgCombos();
    }

    function showOrgAlert(msg, type = 'success') {
        const box = document.getElementById('orgModalAlert');
        if (!box) return;
        box.className = 'alert py-2 px-3 small alert-' + (type === 'error' ? 'danger' : 'success');
        box.textContent = msg;
        box.classList.remove('d-none');
    }

    async function callOrgApi(params) {
        const body = new URLSearchParams({ ...params, csrf: orgCsrf });
        const res = await fetch('manage_employees.php?org_action=' + encodeURIComponent(params.org_action), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
        const data = await res.json();
        if (!res.ok || data.status !== 'success') {
            throw new Error(data.message || 'Operation failed.');
        }
        return data.options;
    }

    function renderOrgLists() {
        ['department', 'designation', 'section'].forEach(type => {
            const tbody = document.getElementById('orgListBody_' + type);
            if (!tbody) return;
            const list = orgState[type] || [];
            tbody.innerHTML = '';
            if (list.length === 0) {
                const tr = document.createElement('tr');
                tr.innerHTML = '<td colspan="2" class="text-center text-muted py-3">No items added yet.</td>';
                tbody.appendChild(tr);
                return;
            }
            list.forEach(item => {
                const tr = document.createElement('tr');
                const tdName = document.createElement('td');
                tdName.className = 'fw-medium text-dark';
                tdName.textContent = item.name;
                const tdAct = document.createElement('td');
                tdAct.className = 'text-end text-nowrap';

                const btnEdit = document.createElement('button');
                btnEdit.type = 'button';
                btnEdit.className = 'btn btn-outline-primary btn-sm py-0 px-2 me-1';
                btnEdit.style.fontSize = '0.72rem';
                btnEdit.textContent = 'Rename';
                btnEdit.addEventListener('click', async () => {
                    const nextName = prompt('Rename "' + item.name + '" to:', item.name);
                    if (!nextName || nextName.trim() === '' || nextName.trim() === item.name) return;
                    try {
                        const updated = await callOrgApi({ org_action: 'rename', id: String(item.id), option_name: nextName.trim() });
                        syncAllOrgDropdowns(updated);
                        showOrgAlert('Renamed successfully. Existing employee records synced.');
                    } catch (err) {
                        showOrgAlert(err.message, 'error');
                    }
                });

                const btnDel = document.createElement('button');
                btnDel.type = 'button';
                btnDel.className = 'btn btn-outline-danger btn-sm py-0 px-2';
                btnDel.style.fontSize = '0.72rem';
                btnDel.textContent = 'Delete';
                btnDel.addEventListener('click', async () => {
                    if (!confirm('Remove "' + item.name + '" from the master list?')) return;
                    try {
                        const updated = await callOrgApi({ org_action: 'delete', id: String(item.id) });
                        syncAllOrgDropdowns(updated);
                        showOrgAlert('Removed from master list.');
                    } catch (err) {
                        showOrgAlert(err.message, 'error');
                    }
                });

                tdAct.appendChild(btnEdit);
                tdAct.appendChild(btnDel);
                tr.appendChild(tdName);
                tr.appendChild(tdAct);
                tbody.appendChild(tr);
            });
        });
    }

    renderOrgLists();

    // Custom Searchable Dropdown UI (.org-combo) wrapping native selects
    const orgCombos = [];
    function refreshOrgCombos() {
        orgCombos.forEach(c => c.rebuild());
    }

    function initOrgCombo(selectEl) {
        if (!selectEl || selectEl.dataset.comboInit === '1') return;
        selectEl.dataset.comboInit = '1';
        selectEl.style.display = 'none';

        const wrap = document.createElement('div');
        wrap.className = 'org-combo';
        selectEl.parentNode.insertBefore(wrap, selectEl);
        wrap.appendChild(selectEl);

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'org-combo-trigger';
        const triggerText = document.createElement('span');
        triggerText.className = 'text-truncate';
        const caret = document.createElement('i');
        caret.className = 'fa-solid fa-chevron-down org-combo-caret';
        trigger.appendChild(triggerText);
        trigger.appendChild(caret);

        const menu = document.createElement('div');
        menu.className = 'org-combo-menu';
        const searchWrap = document.createElement('div');
        searchWrap.className = 'org-combo-search-wrap';
        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'org-combo-search';
        searchInput.placeholder = 'Search...';
        searchWrap.appendChild(searchInput);

        const list = document.createElement('div');
        list.className = 'org-combo-list';

        const footer = document.createElement('div');
        footer.className = 'org-combo-footer';
        footer.style.flexShrink = '0';
        const otherBtn = document.createElement('button');
        otherBtn.type = 'button';
        otherBtn.className = 'org-combo-other';
        otherBtn.innerHTML = '<i class="fa-solid fa-plus"></i><span>Other (Add New...)</span>';
        footer.appendChild(otherBtn);

        menu.appendChild(searchWrap);
        menu.appendChild(list);
        menu.appendChild(footer);
        wrap.appendChild(trigger);
        document.body.appendChild(menu);

        function positionMenu() {
            const rect = trigger.getBoundingClientRect();
            const menuWidth = Math.max(rect.width, 220);
            const left = Math.min(rect.left, window.innerWidth - menuWidth - 12);
            const spaceBelow = window.innerHeight - rect.bottom - 12;
            const spaceAbove = rect.top - 12;
            menu.style.width = menuWidth + 'px';
            menu.style.left = Math.max(8, left) + 'px';
            if (spaceBelow >= 210 || spaceBelow >= spaceAbove) {
                menu.style.top = (rect.bottom + 4) + 'px';
                menu.style.bottom = 'auto';
                menu.style.maxHeight = Math.min(270, Math.max(150, spaceBelow)) + 'px';
            } else {
                menu.style.top = 'auto';
                menu.style.bottom = (window.innerHeight - rect.top + 4) + 'px';
                menu.style.maxHeight = Math.min(270, Math.max(150, spaceAbove)) + 'px';
            }
        }

        function updateTriggerLabel() {
            const selected = selectEl.options[selectEl.selectedIndex];
            triggerText.textContent = selected ? selected.textContent : '';
        }

        function renderItems(q = '') {
            const query = q.trim().toLowerCase();
            list.innerHTML = '';
            let hasOther = false;
            let count = 0;
            Array.from(selectEl.options).forEach(opt => {
                if (opt.value === '__other__') {
                    hasOther = true;
                    return;
                }
                const label = opt.textContent || '';
                if (query && !label.toLowerCase().includes(query)) return;
                count++;
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'org-combo-item' + (selectEl.value === opt.value ? ' active' : '');
                item.textContent = label;
                item.addEventListener('click', () => {
                    selectEl.value = opt.value;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    updateTriggerLabel();
                    menu.style.display = 'none';
                    wrap.classList.remove('open');
                });
                list.appendChild(item);
            });
            if (count === 0) {
                const empty = document.createElement('div');
                empty.className = 'org-combo-empty';
                empty.textContent = 'No match found';
                list.appendChild(empty);
            }
            footer.style.display = hasOther ? '' : 'none';
        }

        otherBtn.addEventListener('click', () => {
            menu.style.display = 'none';
            wrap.classList.remove('open');
            selectEl.value = '__other__';
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            updateTriggerLabel();
        });

        trigger.addEventListener('click', e => {
            e.stopPropagation();
            const willOpen = !wrap.classList.contains('open');
            document.querySelectorAll('.org-combo.open').forEach(el => {
                el.classList.remove('open');
                if (el._menuEl) el._menuEl.style.display = 'none';
            });
            if (willOpen) {
                searchInput.value = '';
                renderItems('');
                positionMenu();
                menu.style.display = 'flex';
                wrap.classList.add('open');
                setTimeout(() => searchInput.focus(), 20);
            }
        });
        wrap._menuEl = menu;

        searchInput.addEventListener('input', () => renderItems(searchInput.value));
        searchInput.addEventListener('click', e => e.stopPropagation());
        menu.addEventListener('click', e => e.stopPropagation());
        selectEl.addEventListener('change', updateTriggerLabel);

        const controller = {
            rebuild: () => {
                updateTriggerLabel();
                renderItems(searchInput.value);
            }
        };
        orgCombos.push(controller);
        controller.rebuild();
    }

    document.addEventListener('click', () => {
        document.querySelectorAll('.org-combo.open').forEach(el => {
            el.classList.remove('open');
            if (el._menuEl) el._menuEl.style.display = 'none';
        });
    });

    ['filter_designation', 'filter_section', 'filter_department', 'filter_company'].forEach(id => initOrgCombo(document.getElementById(id)));
    document.querySelectorAll('.org-select-designation, .org-select-section, .org-select-department').forEach(initOrgCombo);

    document.querySelectorAll('.org-add-form').forEach(form => {
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const type = form.dataset.type;
            const input = form.querySelector('.org-new-input');
            const val = input ? input.value.trim() : '';
            if (!val) return;
            try {
                const updated = await callOrgApi({ org_action: 'add', option_type: type, option_name: val });
                syncAllOrgDropdowns(updated);
                if (input) input.value = '';
                showOrgAlert('Added "' + val + '" successfully.');
            } catch (err) {
                showOrgAlert(err.message, 'error');
            }
        });
    });

    const quickModalEl = document.getElementById('quickAddOrgModal');
    const quickForm = document.getElementById('quickAddOrgForm');
    const quickInput = document.getElementById('quickAddOrgInput');
    const quickTitle = document.getElementById('quickAddOrgTitle');
    const quickLabel = document.getElementById('quickAddOrgLabel');
    const quickErr = document.getElementById('quickAddOrgError');
    let pendingOrgSelect = null;
    let pendingOrgType = '';
    let pendingPrevValue = '';

    function bindOtherOptionHandler(selectEl, type, isFilter) {
        if (!selectEl) return;
        selectEl.dataset.prevVal = selectEl.value === '__other__' ? '' : selectEl.value;
        selectEl.addEventListener('focus', () => {
            if (selectEl.value !== '__other__') {
                selectEl.dataset.prevVal = selectEl.value;
            }
        });
        selectEl.addEventListener('change', () => {
            if (selectEl.value !== '__other__') {
                selectEl.dataset.prevVal = selectEl.value;
                return;
            }
            if (!quickModalEl) {
                selectEl.value = selectEl.dataset.prevVal || '';
                return;
            }
            pendingOrgSelect = selectEl;
            pendingOrgType = type;
            pendingPrevValue = selectEl.dataset.prevVal || '';
            const labelMap = { department: 'Department', designation: 'Designation', section: 'Section' };
            const pretty = labelMap[type] || type;
            quickTitle.textContent = 'Add New ' + pretty;
            quickLabel.textContent = pretty + ' Name';
            quickInput.value = '';
            quickErr.classList.add('d-none');
            selectEl.value = pendingPrevValue;
            const m = bootstrap.Modal.getOrCreateInstance(quickModalEl);
            m.show();
            setTimeout(() => quickInput.focus(), 180);
        });
    }

    bindOtherOptionHandler(document.getElementById('filter_designation'), 'designation', true);
    bindOtherOptionHandler(document.getElementById('filter_section'), 'section', true);
    bindOtherOptionHandler(document.getElementById('filter_department'), 'department', true);
    document.querySelectorAll('.org-select-designation').forEach(s => bindOtherOptionHandler(s, 'designation', false));
    document.querySelectorAll('.org-select-section').forEach(s => bindOtherOptionHandler(s, 'section', false));
    document.querySelectorAll('.org-select-department').forEach(s => bindOtherOptionHandler(s, 'department', false));

    if (document.getElementById('btn_reset')) {
        document.getElementById('btn_reset').addEventListener('click', () => {
            setTimeout(() => {
                if (typeof refreshOrgCombos === 'function') refreshOrgCombos();
            }, 0);
        });
    }
    if (quickForm) {
        quickForm.addEventListener('submit', async e => {
            e.preventDefault();
            const val = quickInput.value.trim();
            if (!val || !pendingOrgType) return;
            quickErr.classList.add('d-none');
            try {
                const updated = await callOrgApi({ org_action: 'add', option_type: pendingOrgType, option_name: val });
                syncAllOrgDropdowns(updated);
                if (pendingOrgSelect) {
                    pendingOrgSelect.value = val;
                    pendingOrgSelect.dataset.prevVal = val;
                    if (pendingOrgSelect.id.startsWith('filter_') && typeof filterEmployees === 'function') {
                        filterEmployees();
                    }
                }
                bootstrap.Modal.getInstance(quickModalEl)?.hide();
            } catch (err) {
                quickErr.textContent = err.message;
                quickErr.classList.remove('d-none');
            }
        });
    }

    document.querySelectorAll('.modal-draggable').forEach(modalEl => {
        const dialog = modalEl.querySelector('.modal-dialog');
        const header = modalEl.querySelector('.modal-header');
        if (!dialog || !header) return;
        let dragging = false, startX = 0, startY = 0, curX = 0, curY = 0;

        header.addEventListener('mousedown', e => {
            if (e.target.closest('button, a, input, select')) return;
            dragging = true;
            startX = e.clientX - curX;
            startY = e.clientY - curY;
        });
        document.addEventListener('mousemove', e => {
            if (!dragging) return;
            curX = e.clientX - startX;
            curY = e.clientY - startY;
            dialog.style.transform = `translate(${curX}px, ${curY}px)`;
        });
        document.addEventListener('mouseup', () => {
            dragging = false;
        });
        modalEl.addEventListener('hidden.bs.modal', () => {
            curX = 0;
            curY = 0;
            dialog.style.transform = '';
        });
    });

    function currentFilterParams() {
        const params = new URLSearchParams();
        const map = {
            emp_id: 'filter_emp_id',
            name: 'filter_name',
            email: 'filter_email',
            designation: 'filter_designation',
            section: 'filter_section',
            department: 'filter_department',
            company: 'filter_company',
            doj_from: 'filter_doj_from',
            doj_to: 'filter_doj_to'
        };
        Object.entries(map).forEach(([paramKey, elId]) => {
            const input = document.getElementById(elId);
            if (input && input.value.trim() !== '') {
                params.set(paramKey, input.value.trim());
            }
        });
        return params;
    }

    const excelBtn = document.getElementById('btnExportEmployeesExcel');
    if (excelBtn) {
        excelBtn.addEventListener('click', function() {
            const params = currentFilterParams();
            params.set('export', 'xlsx');
            window.location.href = 'manage_employees.php?' + params.toString();
        });
    }

    const pdfBtn = document.getElementById('btnExportEmployeesPdf');
    if (pdfBtn) {
        pdfBtn.addEventListener('click', function() {
            const body = document.getElementById('mePrintBody');
            const rows = Array.from(document.querySelectorAll('.emp-row')).filter(r => r.style.display !== 'none');
            body.innerHTML = '';
            rows.forEach((row, idx) => {
                const cells = row.querySelectorAll('td');
                const offset = cells.length >= 9 ? 1 : 0; // admin checkbox column
                const tr = document.createElement('tr');
                const vals = [
                    String(idx + 1),
                    cells[offset]?.textContent.trim() || '',
                    cells[offset + 1]?.textContent.trim() || '',
                    cells[offset + 2]?.textContent.trim() || '',
                    cells[offset + 3]?.textContent.trim() || '',
                    cells[offset + 4]?.textContent.trim() || '',
                    cells[offset + 5]?.textContent.trim() || '',
                    cells[offset + 6]?.textContent.trim() || '',
                    cells[offset + 7]?.textContent.trim() || ''
                ];
                vals.forEach((val, cIdx) => {
                    const td = document.createElement('td');
                    if (cIdx === 0 || cIdx === 1 || cIdx === 8) td.className = 'ur-mono';
                    if (cIdx === 2) {
                        const strong = document.createElement('strong');
                        strong.textContent = val;
                        td.appendChild(strong);
                    } else if (cIdx === 7) {
                        const span = document.createElement('span');
                        span.className = 'ur-code';
                        span.textContent = val;
                        td.appendChild(span);
                    } else {
                        td.textContent = val;
                    }
                    tr.appendChild(td);
                });
                body.appendChild(tr);
            });
            document.getElementById('mePrintCount').textContent = String(rows.length);
            const compSelect = document.getElementById('filter_company');
            if (compSelect && compSelect.value) {
                document.getElementById('mePrintScope').textContent = compSelect.options[compSelect.selectedIndex].text;
            }
            window.print();
        });
    }
});
</script>
</body>
</html>
