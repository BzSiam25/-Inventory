<?php
/**
 * System Information & Infrastructure Management
 * Stripe-Inspired Minimalist Architecture & Design
 * Dynamic Per-Product Excel Column Layout & Table Schema Engine
 * Fully synchronized with `categories` (Manage Categories module).
 * Dedicated system_info table — isolated from the assets master table.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';
require_once 'custom_columns_helper.php';
if (file_exists('notification_helper.php')) {
    require_once 'notification_helper.php';
}

// ── 1. Authentication Enforcement ──────────────────────────────────────────────
// ── 1. Authentication Enforcement ──────────────────────────────────────────────
if (!isset($_SESSION['logged_in']) || empty($_SESSION['logged_in'])) {
    header("Location: login.php");
    exit();
}

$emp_id       = isset($_SESSION['emp_id']) ? intval($_SESSION['emp_id']) : 0;
$user_factory = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : '';

// ── 1.1 Strict Role Resolution & Gatekeeping ────────────────────────────────────
$is_super_admin = !empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$is_admin       = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || $is_super_admin;

if (!empty($emp_id) && isset($pdo)) {
    if (!$is_super_admin) {
        try {
            $chk_sa = $pdo->prepare("SELECT id FROM admin WHERE emp_id = ?");
            $chk_sa->execute([$emp_id]);
            if ($chk_sa->fetch()) {
                $is_super_admin            = true;
                $is_admin                  = true;
                $_SESSION['is_super_admin'] = 1;
                $_SESSION['is_admin']      = 1;
                $_SESSION['role']          = 'super_admin';
                if (empty($user_factory)) {
                    $user_factory             = 'HO';
                    $_SESSION['factory_name'] = 'HO';
                }
            }
        } catch (Exception $e) {}
    }
    if (!$is_super_admin && isset($pdo)) {
        try {
            $chk_u = $pdo->prepare("SELECT role, factory_name FROM users WHERE emp_id = ?");
            $chk_u->execute([$emp_id]);
            $u_row = $chk_u->fetch(PDO::FETCH_ASSOC);
            if ($u_row) {
                if (!empty($u_row['factory_name'])) {
                    $user_factory             = $u_row['factory_name'];
                    $_SESSION['factory_name'] = $user_factory;
                }
                if (($u_row['role'] ?? '') === 'admin') {
                    $is_admin             = true;
                    $_SESSION['is_admin'] = 1;
                    $_SESSION['role']     = 'admin';
                } else {
                    $is_admin             = false;
                    $_SESSION['is_admin'] = 0;
                    $_SESSION['role']     = 'moderator';
                }
            }
        } catch (Exception $e) {}
    }
}

// Strictly Super Admin and Admin only. Moderators are completely blocked from System Info.
if (!$is_super_admin && !$is_admin && !inventory_can_module($pdo,'system')) {
    $_SESSION['error'] = "Access Denied: System Information module is restricted to Administrators only.";
    header("Location: dashboard.php");
    exit();
}

// ── 2. Sensitive Step-Up Password Verification ─────────────────────────────────
check_sensitive_page_auth($pdo, 'system_info', 'System Information');

$factory_names = function_exists('get_factory_names') ? get_factory_names() : [];

// ── 3. Dynamic Category Loading (Synced with Manage Categories) ────────────────
$categories_list = [];
try {
    $cat_stmt = $pdo->query("SELECT * FROM categories WHERE status = 'active' OR status IS NULL OR status = '' ORDER BY name ASC");
    $categories_list = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $categories_list = [];
}

// Ensure any distinct category from system_info is also present
$existing_cat_names = array_map('strtolower', array_column($categories_list, 'name'));
try {
    $dt_stmt = $pdo->query("SELECT DISTINCT device_type FROM system_info WHERE device_type IS NOT NULL AND device_type != ''");
    while ($dt = $dt_stmt->fetchColumn()) {
        if (!in_array(strtolower($dt), $existing_cat_names)) {
            $categories_list[] = [
                'id'         => 0,
                'name'       => $dt,
                'slug'       => strtolower(str_replace(' ', '-', $dt)),
                'icon_class' => 'fas fa-cube'
            ];
            $existing_cat_names[] = strtolower($dt);
        }
    }
} catch (Exception $e) {}

// ── 3.1 Dynamic Category to Unique Code(s) Mapping ──────────────────────────────
$category_unique_codes_map = [];
try {
    $list_stmt = $pdo->query("SELECT name, short_name FROM categories WHERE short_name IS NOT NULL AND short_name != ''");
    $raw_list_rows = $list_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $raw_list_rows = [];
}

$standard_code_defaults = [
    'server'                 => ['SVR'],
    'laptop'                 => ['LP'],
    'desktop-pc'             => ['DC'],
    'desktop_pc'             => ['DC'],
    'desktop pc'             => ['DC'],
    'printer'                => ['PNTR', 'PRNT'],
    'scanner'                => ['SCN'],
    'router and ap'          => ['RT'],
    'router & ap'            => ['RT'],
    'router_and_ap'          => ['RT'],
    'router-ap'              => ['RT'],
    'router'                 => ['RT'],
    'switch'                 => ['SW'],
    'photocopier'            => ['PHTR'],
    'photocopy machine'      => ['PHTR'],
    'dvr-nvr'                => ['DVR', 'NVR'],
    'dvr_nvr'                => ['DVR', 'NVR'],
    'dvr / nvr'              => ['DVR', 'NVR'],
    'dvr'                    => ['DVR'],
    'nvr'                    => ['NVR'],
    'cctv'                   => ['CCTV'],
    'cctv camera'            => ['CCTV'],
    'projector'              => ['PRJ'],
    'pabx'                   => ['PBX'],
    'ip phone'               => ['PBX'],
    'attendance device'      => ['ATT'],
    'attendance_device'      => ['ATT'],
    'accessories and others' => ['OTH'],
    'accessories_and_others' => ['OTH'],
    'smart tv'               => ['TV'],
    'smart-tv'               => ['TV'],
    'starlink device'        => ['STRD'],
    'starlink-device'        => ['STRD'],
    'firewall'               => ['FW'],
    'sensor'                 => ['Sr'],
    'rf laptop'              => ['RFLP', 'LP'],
    'rf_laptop'              => ['RFLP', 'LP'],
];

$fn_norm = function($str) {
    return strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$str));
};

foreach ($standard_code_defaults as $k => $codes) {
    $nk = $fn_norm($k);
    if (!isset($category_unique_codes_map[$nk])) {
        $category_unique_codes_map[$nk] = [];
    }
    foreach ($codes as $c) {
        if (!in_array($c, $category_unique_codes_map[$nk])) {
            $category_unique_codes_map[$nk][] = $c;
        }
    }
}

foreach ($raw_list_rows as $lr) {
    $item = trim($lr['name']);
    $short = trim($lr['short_name']);
    if (empty($short)) continue;
    $nk = $fn_norm($item);
    if (!isset($category_unique_codes_map[$nk])) {
        $category_unique_codes_map[$nk] = [];
    }
    if (!in_array($short, $category_unique_codes_map[$nk])) {
        $category_unique_codes_map[$nk][] = $short;
    }
}

if (!function_exists('get_category_unique_codes')) {
    function get_category_unique_codes($category_name, $map) {
        $clean = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$category_name));
        if (isset($map[$clean]) && !empty($map[$clean])) {
            return $map[$clean];
        }
        foreach ($map as $k => $codes) {
            if ($k !== '' && (strpos($clean, $k) !== false || strpos($k, $clean) !== false)) {
                return $codes;
            }
        }
        return [strtoupper(substr($clean, 0, 3))];
    }
}

// ── 4. Dynamic Custom Columns for system_info ──────────────────────────────────
$custom_cols = get_custom_columns($pdo, 'system_info');
$custom_cols_by_sec = [];
foreach ($custom_cols as $cc) {
    $sec = !empty($cc['position_after']) ? strtolower(trim($cc['position_after'])) : 'additional';
    $sec = str_replace(['modal_card_', 'card_', 'sec_'], '', $sec);
    if (!in_array($sec, ['identity', 'hardware', 'user_alloc', 'network', 'auth', 'wireless', 'imaging', 'environment', 'maintenance', 'database', 'additional'], true)) {
        $sec = 'additional';
    }
    $custom_cols_by_sec[$sec][] = $cc;
}

// ── 5. Flash Message Handler ───────────────────────────────────────────────────
$message = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

// ── 6. Custom Column Management (ADD / DROP) ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cc_action'])) {
    if ($_POST['cc_action'] === 'add_column') {
        $section = trim($_POST['cc_section'] ?? 'additional');
        $res = add_custom_column($pdo, 'system_info', $_POST['cc_label'] ?? '', $_POST['cc_type'] ?? 'text', null, $section);
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            $base = strtolower(trim($_POST['cc_label'] ?? ''));
            $base = preg_replace('/[^a-z0-9_]+/', '_', $base);
            $base = trim($base, '_');
            if ($base === '' || preg_match('/^[0-9]/', $base)) {
                $base = 'custom_' . $base;
            }
            echo json_encode([
                'success'     => $res[0],
                'status'      => $res[0] ? 'success' : 'error',
                'message'     => $res[1],
                'column_name' => $base,
                'label'       => trim($_POST['cc_label'] ?? ''),
                'data_type'   => $_POST['cc_type'] ?? 'text',
                'section'     => $section
            ]);
            exit();
        }
        $_SESSION['message'] = $res[1];
        header("Location: system_info.php");
        exit();
    }
    if ($_POST['cc_action'] === 'drop_column') {
        $res = drop_custom_column($pdo, 'system_info', $_POST['cc_column'] ?? '');
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => $res[0], 'message' => $res[1]]);
            exit();
        }
        $_SESSION['message'] = $res[1];
        header("Location: system_info.php");
        exit();
    }
}

// ── 7.1 Delete All Operation (Super Admin only) ──────────────────────────────────
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_all_system_info') {
	    if ($is_super_admin) {
	        try {
	            $pdo->exec("DELETE FROM system_info");
	            $_SESSION['message'] = "All Infrastructure Ledger records have been cleared successfully.";
	        } catch (PDOException $e) {
	            $_SESSION['message'] = "Error clearing records: " . $e->getMessage();
	        }
	    } else {
	        $_SESSION['message'] = "Unauthorized: Only Super Admins can clear the entire ledger.";
	    }
	    header("Location: system_info.php");
	    exit();
	}

	// ── 7. DELETE Operation ────────────────────────────────────────────────────────
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    try {
        $pdo->beginTransaction();
        if ($is_super_admin) {
            $del_stmt = $pdo->prepare("DELETE FROM system_info WHERE id = ?");
            $del_stmt->execute([$delete_id]);
        } elseif ($user_factory) {
            $del_stmt = $pdo->prepare("DELETE FROM system_info WHERE id = ? AND company = ?");
            $del_stmt->execute([$delete_id, $user_factory]);
        }
        $pdo->commit();
        if (isset($del_stmt) && $del_stmt->rowCount() > 0) {
            $_SESSION['message'] = "Infrastructure node #{$delete_id} deleted successfully.";
        } else {
            $_SESSION['message'] = "Failed to delete record or unauthorized.";
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['message'] = "Database error: " . $e->getMessage();
    }
    header("Location: system_info.php");
    exit();
}

// ── 8. CSV Export ──────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    try {
        $export_category = trim($_GET['cat'] ?? '');
        $where_exp = [];
        $params_exp = [];

        if (!$is_super_admin && !empty($user_factory)) {
            $where_exp[] = "company = :fac";
            $params_exp[':fac'] = $user_factory;
        } elseif ($is_super_admin && !empty($_GET['company_filter'])) {
            $where_exp[] = "company = :fac";
            $params_exp[':fac'] = trim($_GET['company_filter']);
        }
        if (!empty($export_category)) {
            $where_exp[] = "device_type = :dt";
            $params_exp[':dt'] = $export_category;
        }
        $where_exp_sql = !empty($where_exp) ? "WHERE " . implode(" AND ", $where_exp) : "";
        $stmt_exp = $pdo->prepare("SELECT * FROM system_info $where_exp_sql ORDER BY id ASC");
        $stmt_exp->execute($params_exp);
        $rows = $stmt_exp->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=utf-8');
        $fn = 'system_info_' . ($export_category ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $export_category) : 'all') . '_' . date('Ymd_His') . '.csv';
        header('Content-Disposition: attachment; filename=' . $fn);
        $output = fopen('php://output', 'w');
        if (!empty($rows)) {
            fputcsv($output, array_keys($rows[0]));
            foreach ($rows as $r) {
                fputcsv($output, $r);
            }
        }
        fclose($output);
        exit();
    } catch (Exception $e) {
        die("Export error: " . $e->getMessage());
    }
}

// ── 9. INSERT / UPDATE Operations ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['cc_action'])) {
    $edit_id                   = !empty($_POST['id']) ? intval($_POST['id']) : 0;
    $company                   = trim($_POST['company'] ?? '');
    $unique_code               = trim($_POST['unique_code'] ?? '');
    $device_type               = trim($_POST['device_type'] ?? '');

    // Auto-assign unique code specific to category if empty
    if (empty($unique_code) && !empty($device_type)) {
        $matched_codes = get_category_unique_codes($device_type, $category_unique_codes_map);
        if (!empty($matched_codes)) {
            $unique_code = $matched_codes[0];
        }
    }

    $brand_model               = trim($_POST['brand_model'] ?? '');
    $specification             = trim($_POST['specification'] ?? '');
    $installed_services        = trim($_POST['installed_services'] ?? '');
    $Host_name                 = trim($_POST['Host_name'] ?? '');
    $os_version                = trim($_POST['os_version'] ?? '');
    $ip_address                = trim($_POST['ip_address'] ?? '');
    $mac_address               = trim($_POST['mac_address'] ?? '');
    $gateway                   = trim($_POST['gateway'] ?? '');
    $login_url                 = trim($_POST['login_url'] ?? '');
    $login_port                = !empty($_POST['login_port']) ? intval($_POST['login_port']) : null;
    $ssh_port                  = !empty($_POST['ssh_port']) ? intval($_POST['ssh_port']) : null;
    $other_device_port         = !empty($_POST['other_device_port']) ? intval($_POST['other_device_port']) : null;
    $login_user                = trim($_POST['login_user'] ?? '');
    $login_password            = trim($_POST['login_password'] ?? '');
    $vnc_password              = trim($_POST['vnc_password'] ?? '');
    $db_user                   = trim($_POST['db_user'] ?? '');
    $db_password               = trim($_POST['db_password'] ?? '');
    $db_version                = trim($_POST['db_version'] ?? '');
    $wifi_ssid                 = trim($_POST['wifi_ssid'] ?? '');
    $ssid_password             = trim($_POST['ssid_password'] ?? '');
    $wifi_ssid_5g              = trim($_POST['wifi_ssid_5g'] ?? '');
    $ssid_password_5g          = trim($_POST['ssid_password_5g'] ?? '');
    $wifi_mode                 = trim($_POST['wifi_mode'] ?? '');
    $installed_location        = trim($_POST['installed_location'] ?? '');
    $present_condition        = trim($_POST['present_condition'] ?? '');
    $p2p                       = trim($_POST['p2p'] ?? '');
    $sn                        = trim($_POST['sn'] ?? '');
    $purbani_serial_number     = trim($_POST['purbani_serial_number'] ?? '');
    $rack_number               = trim($_POST['rack_number'] ?? '');
    $motherboard               = trim($_POST['motherboard'] ?? '');
    $processor                 = trim($_POST['processor'] ?? '');
    $ram                       = trim($_POST['ram'] ?? '');
    $ssd                       = trim($_POST['ssd'] ?? '');
    $hdd                       = trim($_POST['hdd'] ?? '');
    $nv                        = trim($_POST['nv'] ?? '');
    $display_size              = trim($_POST['display_size'] ?? '');
    $existing_user             = trim($_POST['existing_user'] ?? '');
    $existing_user_id          = trim($_POST['existing_user_id'] ?? '');
    $existing_dept             = trim($_POST['existing_dept'] ?? '');
    $existing_section          = trim($_POST['existing_section'] ?? '');
    $existing_company          = trim($_POST['existing_company'] ?? '');
    $existing_user_designation = trim($_POST['existing_user_designation'] ?? '');
    $assign_date               = !empty($_POST['assign_date']) ? trim($_POST['assign_date']) : null;
    $installation_date         = !empty($_POST['installation_date']) ? trim($_POST['installation_date']) : null;
    $antivirus                 = trim($_POST['antivirus'] ?? '');
    $urbackup_status           = trim($_POST['urbackup_status'] ?? '');
    $local_printer             = trim($_POST['local_printer'] ?? '');
    $ups                       = trim($_POST['ups'] ?? '');
    $pabx_no                   = trim($_POST['pabx_no'] ?? '');
    $printer_type              = trim($_POST['printer_type'] ?? '');
    $color_bw                  = trim($_POST['color_bw'] ?? '');
    $toner_cartiage            = trim($_POST['toner_cartiage'] ?? '');
    $last_repairing_date       = !empty($_POST['last_repairing_date']) ? trim($_POST['last_repairing_date']) : null;
    $last_repairing_parts      = trim($_POST['last_repairing_parts'] ?? '');
    $new_purchase_parts        = trim($_POST['new_purchase_parts'] ?? '');
    $last_repairing_cost       = !empty($_POST['last_repairing_cost']) ? floatval($_POST['last_repairing_cost']) : null;
    $total_repairing_cost      = !empty($_POST['total_repairing_cost']) ? floatval($_POST['total_repairing_cost']) : null;
    $replacement_cost          = !empty($_POST['replacement_cost']) ? floatval($_POST['replacement_cost']) : null;
    $h_w_replace_history       = trim($_POST['h_w_replace_history'] ?? '');
    $repair_count              = !empty($_POST['repair_count']) ? intval($_POST['repair_count']) : null;
    $servicing_date            = !empty($_POST['servicing_date']) ? trim($_POST['servicing_date']) : null;
    $others_info               = trim($_POST['others_info'] ?? '');
    $remarks                   = trim($_POST['remarks'] ?? '');

    if (!$is_super_admin && !empty($user_factory)) {
        $company = $user_factory;
    }

    if (empty($company)) {
        $_SESSION['message'] = "Company selection is mandatory.";
    } elseif (empty($device_type)) {
        $_SESSION['message'] = "Product Category is mandatory.";
    } else {
        try {
            $pdo->beginTransaction();

            $custom_values = [];
            foreach ($custom_cols as $cc) {
                $c_name                 = $cc['column_name'];
                $custom_values[$c_name] = isset($_POST[$c_name]) ? trim($_POST[$c_name]) : null;
            }

            $all_columns = [
                'unique_code'               => $unique_code,
                'device_type'               => $device_type,
                'brand_model'               => $brand_model,
                'specification'             => $specification,
                'installed_services'        => $installed_services,
                'Host_name'                 => $Host_name,
                'os_version'                => $os_version,
                'ip_address'                => $ip_address,
                'mac_address'               => $mac_address,
                'gateway'                   => $gateway,
                'login_url'                 => $login_url,
                'login_port'                => $login_port,
                'ssh_port'                  => $ssh_port,
                'other_device_port'         => $other_device_port,
                'login_user'                => $login_user,
                'login_password'            => $login_password,
                'vnc_password'              => $vnc_password,
                'db_user'                   => $db_user,
                'db_password'               => $db_password,
                'db_version'                => $db_version,
                'wifi_ssid'                 => $wifi_ssid,
                'ssid_password'             => $ssid_password,
                'wifi_ssid_5g'              => $wifi_ssid_5g,
                'ssid_password_5g'          => $ssid_password_5g,
                'wifi_mode'                 => $wifi_mode,
                'installed_location'        => $installed_location,
                'present_condition'         => $present_condition,
                'p2p'                       => $p2p,
                'sn'                        => $sn,
                'purbani_serial_number'     => $purbani_serial_number,
                'rack_number'               => $rack_number,
                'motherboard'               => $motherboard,
                'processor'                 => $processor,
                'ram'                       => $ram,
                'ssd'                       => $ssd,
                'hdd'                       => $hdd,
                'nv'                        => $nv,
                'display_size'              => $display_size,
                'existing_user'             => $existing_user,
                'existing_user_id'          => $existing_user_id,
                'existing_dept'             => $existing_dept,
                'existing_section'          => $existing_section,
                'existing_company'          => $existing_company,
                'existing_user_designation' => $existing_user_designation,
                'assign_date'               => $assign_date,
                'installation_date'         => $installation_date,
                'antivirus'                 => $antivirus,
                'urbackup_status'           => $urbackup_status,
                'local_printer'             => $local_printer,
                'ups'                       => $ups,
                'pabx_no'                   => $pabx_no,
                'printer_type'              => $printer_type,
                'color_bw'                  => $color_bw,
                'toner_cartiage'            => $toner_cartiage,
                'last_repairing_date'       => $last_repairing_date,
                'last_repairing_parts'      => $last_repairing_parts,
                'new_purchase_parts'        => $new_purchase_parts,
                'last_repairing_cost'       => $last_repairing_cost,
                'total_repairing_cost'      => $total_repairing_cost,
                'replacement_cost'          => $replacement_cost,
                'h_w_replace_history'       => $h_w_replace_history,
                'repair_count'              => $repair_count,
                'servicing_date'            => $servicing_date,
                'others_info'               => $others_info,
                'remarks'                   => $remarks,
            ];

            if ($edit_id > 0) {
                // UPDATE
                $set_clauses = [];
                $params      = [];

                if ($is_super_admin) {
                    $set_clauses[]      = "company = :company";
                    $params[':company'] = $company;
                }

                foreach ($all_columns as $col => $val) {
                    $set_clauses[]      = "`$col` = :$col";
                    $params[":$col"]    = $val;
                }
                foreach ($custom_cols as $cc) {
                    $c_name             = $cc['column_name'];
                    $set_clauses[]      = "`$c_name` = :$c_name";
                    $params[":$c_name"] = $custom_values[$c_name];
                }

                $params[':id'] = $edit_id;
                $where_upd     = $is_super_admin ? "WHERE id = :id" : "WHERE id = :id AND company = :scoped_company";
                if (!$is_super_admin) {
                    $params[':scoped_company'] = $user_factory;
                }

                $set_sql  = implode(", ", $set_clauses);
                $upd_stmt = $pdo->prepare("UPDATE system_info SET $set_sql $where_upd");
                $upd_stmt->execute($params);

                $pdo->commit();
                $_SESSION['message'] = "{$device_type} node #{$edit_id} updated successfully.";

            } else {
                // INSERT
                $fields       = ['company'];
                $placeholders = [':company'];
                $params       = [':company' => $company];

                foreach ($all_columns as $col => $val) {
                    $fields[]          = "`$col`";
                    $placeholders[]    = ":$col";
                    $params[":$col"]   = $val;
                }
                foreach ($custom_cols as $cc) {
                    $c_name            = $cc['column_name'];
                    $fields[]          = "`$c_name`";
                    $placeholders[]    = ":$c_name";
                    $params[":$c_name"]= $custom_values[$c_name];
                }

                $ins_sql  = "INSERT INTO system_info (" . implode(", ", $fields) . ") VALUES (" . implode(", ", $placeholders) . ")";
                $ins_stmt = $pdo->prepare($ins_sql);
                $ins_stmt->execute($params);

                $new_id = (int)$pdo->lastInsertId();
                $pdo->commit();
                $_SESSION['message'] = "New {$device_type} asset created successfully (ID #{$new_id}).";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = "Database Error: " . $e->getMessage();
        }
        header("Location: system_info.php");
        exit();
    }
}

// ── 10. Fetch Data & KPI Calculation ──────────────────────────────────────────
$where  = [];
$params = [];

if (!$is_super_admin && !empty($user_factory)) {
    $where[]             = "company = :user_fac";
    $params[':user_fac'] = $user_factory;
}

$filter_company  = trim($_GET['company_filter'] ?? '');
$filter_category = trim($_GET['cat'] ?? ($_GET['type_filter'] ?? ''));

if ($is_super_admin && !empty($filter_company)) {
    $where[]                   = "company = :filter_company";
    $params[':filter_company'] = $filter_company;
}
if (!empty($filter_category)) {
    $where[]                   = "device_type = :filter_category";
    $params[':filter_category']= $filter_category;
}

$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$records_stmt = $pdo->prepare("SELECT * FROM system_info $where_sql ORDER BY id DESC");
$records_stmt->execute($params);
$records = $records_stmt->fetchAll(PDO::FETCH_ASSOC);

// KPI Stats
$stats_stmt = $pdo->prepare("SELECT device_type, company FROM system_info " . (!$is_super_admin && !empty($user_factory) ? "WHERE company = ?" : ""));
$stats_stmt->execute(!$is_super_admin && !empty($user_factory) ? [$user_factory] : []);
$all_devices = $stats_stmt->fetchAll(PDO::FETCH_ASSOC);

$total_nodes        = count($all_devices);
$total_servers      = count(array_filter($all_devices, fn($d) => stripos($d['device_type'] ?? '', 'server') !== false));
$total_network      = count(array_filter($all_devices, fn($d) =>
    stripos($d['device_type'] ?? '', 'router') !== false ||
    stripos($d['device_type'] ?? '', 'switch') !== false ||
    stripos($d['device_type'] ?? '', 'firewall') !== false
));
$total_workstations = count(array_filter($all_devices, fn($d) =>
    stripos($d['device_type'] ?? '', 'desktop') !== false ||
    stripos($d['device_type'] ?? '', 'laptop') !== false
));
$total_printers     = count(array_filter($all_devices, fn($d) =>
    stripos($d['device_type'] ?? '', 'printer') !== false ||
    stripos($d['device_type'] ?? '', 'copier') !== false ||
    stripos($d['device_type'] ?? '', 'photocop') !== false
));
$total_branches     = count(array_unique(array_filter(array_column($all_devices, 'company'))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>System Information & Infrastructure Management | Purbani Group</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

  <style>
    :root {
        --stripe-bg:            #f8f9fa;
        --stripe-card:          #ffffff;
        --stripe-border:        #e3e8ee;
        --stripe-border-focus:  #6366f1;
        --stripe-text-main:     #0f172a;
        --stripe-text-muted:    #64748b;
        --stripe-primary:       #6366f1;
        --stripe-primary-hover: #4f46e5;
        --stripe-radius:        10px;
        --stripe-radius-sm:     6px;
        --stripe-shadow-sm:     0 1px 3px rgba(0,0,0,.05), 0 1px 2px rgba(0,0,0,.03);
        --stripe-shadow:        0 4px 6px -1px rgba(0,0,0,.05), 0 2px 4px -2px rgba(0,0,0,.03);
        --stripe-shadow-lg:     0 12px 24px -4px rgba(15,23,42,.08);
    }

    body {
        background-color: var(--stripe-bg);
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        color: var(--stripe-text-main);
        -webkit-font-smoothing: antialiased;
        font-size: 13.5px;
    }
    .main-wrapper { padding: 24px 32px; min-height: 100vh; }

    .top-action-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        flex-wrap: wrap;
        gap: 16px;
    }
    .page-heading h1 {
        font-size: 20px;
        font-weight: 700;
        letter-spacing: -0.02em;
        margin: 0 0 4px 0;
        color: var(--stripe-text-main);
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .page-heading p { font-size: 13px; color: var(--stripe-text-muted); margin: 0; }

    .btn-stripe-primary {
        background: var(--stripe-primary);
        color: #fff;
        border: 1px solid var(--stripe-primary);
        border-radius: var(--stripe-radius-sm);
        padding: 7px 14px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all .15s ease;
        text-decoration: none;
        cursor: pointer;
    }
    .btn-stripe-primary:hover { background: var(--stripe-primary-hover); border-color: var(--stripe-primary-hover); color: #fff; }

    .btn-stripe-secondary {
        background: #fff;
        color: var(--stripe-text-main);
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius-sm);
        padding: 7px 14px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all .15s ease;
        text-decoration: none;
        box-shadow: var(--stripe-shadow-sm);
        cursor: pointer;
    }
    .btn-stripe-secondary:hover { background: #f8fafc; border-color: #cbd5e1; color: var(--stripe-text-main); }

    .flash-notify {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-left: 4px solid #22c55e;
        border-radius: var(--stripe-radius-sm);
        padding: 12px 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 20px;
        font-size: 13.5px;
        color: #14532d;
    }
    .flash-notify .flash-icon { color: #22c55e; font-size: 15px; }
    .flash-close { background: none; border: none; color: #64748b; cursor: pointer; font-size: 14px; padding: 0; }

    .kpi-card {
        background: var(--stripe-card);
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius);
        padding: 16px 20px;
        box-shadow: var(--stripe-shadow-sm);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .kpi-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--stripe-text-muted);
        margin-bottom: 4px;
    }
    .kpi-value { font-size: 22px; font-weight: 800; color: var(--stripe-text-main); margin: 0; }
    .kpi-icon-wrapper {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }

    .category-pills-bar {
        display: flex;
        gap: 6px;
        overflow-x: auto;
        padding-bottom: 8px;
        margin-bottom: 20px;
        scrollbar-width: thin;
    }
    .cat-pill {
        border: 1px solid var(--stripe-border);
        background: #fff;
        color: var(--stripe-text-muted);
        border-radius: 20px;
        padding: 6px 14px;
        font-size: 12.5px;
        font-weight: 500;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
        transition: all .15s ease;
    }
    .cat-pill:hover { background: #f1f5f9; color: var(--stripe-text-main); }
    .cat-pill.active { background: #0f172a; color: #fff; border-color: #0f172a; }

    .stripe-card {
        background: var(--stripe-card);
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius);
        box-shadow: var(--stripe-shadow-sm);
        padding: 24px;
        margin-bottom: 24px;
    }
    .stripe-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 18px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }
    .stripe-card-title {
        font-size: 14.5px;
        font-weight: 700;
        color: var(--stripe-text-main);
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
    }

    .form-label { font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 4px; }
    .form-control, .form-select {
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius-sm);
        font-size: 12.5px;
        padding: 6px 10px;
        color: var(--stripe-text-main);
        background-color: #fff;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .form-control:focus, .form-select:focus {
        border-color: var(--stripe-border-focus);
        box-shadow: 0 0 0 3px rgba(99,102,241,.15);
        outline: none;
    }
    .form-control.mono { font-family: 'JetBrains Mono', monospace; font-size: 12px; }

    .stripe-table-container {
        background: var(--stripe-card);
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius);
        box-shadow: var(--stripe-shadow-sm);
        overflow: hidden;
    }
    .table-toolbar {
        padding: 14px 20px;
        border-bottom: 1px solid var(--stripe-border);
        background: #fafbfc;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .stripe-table { width: 100%; border-collapse: collapse; font-size: 12.5px; margin: 0; }
    .stripe-table th {
        background: #f8fafc;
        color: #475569;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .045em;
        padding: 9px 12px;
        border-bottom: 1px solid var(--stripe-border);
        white-space: nowrap;
    }
    .stripe-table td {
        padding: 10px 12px;
        border-bottom: 1px solid #f1f5f9;
        color: var(--stripe-text-main);
        vertical-align: middle;
        white-space: nowrap;
    }
    .stripe-table tbody tr:hover { background-color: #f8fafc; }

    .badge-stripe {
        font-size: 11px;
        font-weight: 600;
        padding: 3px 8px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .badge-stripe-blue   { background: #eff6ff; color: #1d4ed8; border: 1px solid #dbeafe; }
    .badge-stripe-green  { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .badge-stripe-gray   { background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; }
    .badge-stripe-purple { background: #faf5ff; color: #7e22ce; border: 1px solid #f3e8ff; }
    .badge-stripe-amber  { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }

    .btn-table-action {
        width: 28px;
        height: 28px;
        border-radius: 6px;
        border: 1px solid var(--stripe-border);
        background: #fff;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        cursor: pointer;
        transition: all .15s ease;
        text-decoration: none;
    }
    .btn-table-action:hover { background: #f1f5f9; color: var(--stripe-primary); border-color: #cbd5e1; }
    .btn-table-action.delete:hover { background: #fef2f2; color: #ef4444; border-color: #fecaca; }

    .masked-secret {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 11.5px;
        background: #fef9f0;
        border: 1px solid #fed7aa;
        padding: 2px 7px;
        border-radius: 5px;
        color: #92400e;
    }
    .btn-secret-toggle {
        background: none;
        border: none;
        padding: 0;
        cursor: pointer;
        color: #6b7280;
        font-size: 11px;
        line-height: 1;
    }
    .btn-secret-toggle:hover { color: var(--stripe-primary); }
    .secret-dots { letter-spacing: 2px; }

    .stripe-modal-overlay {
        position: fixed;
        top: 0; left: 0; width: 100vw; height: 100vh;
        background: rgba(15,23,42,.45);
        backdrop-filter: blur(4px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 2000;
        padding: 20px;
    }
    .stripe-modal-overlay.active { display: flex; }
    .stripe-modal {
        background: #fff;
        border-radius: var(--stripe-radius);
        width: 100%;
        max-width: 960px;
        max-height: 92vh;
        overflow-y: auto;
        box-shadow: var(--stripe-shadow-lg);
        animation: modalFadeIn .2s ease;
    }
    @keyframes modalFadeIn {
        from { opacity: 0; transform: scale(.97); }
        to   { opacity: 1; transform: scale(1); }
    }
    .stripe-modal-header {
        padding: 16px 24px;
        border-bottom: 1px solid var(--stripe-border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: #fafbfc;
        border-radius: var(--stripe-radius) var(--stripe-radius) 0 0;
    }
    .stripe-modal-header h5 { margin: 0; font-size: 15px; font-weight: 700; color: var(--stripe-text-main); }
    .stripe-modal-body { padding: 24px; }
    .stripe-modal-footer {
        padding: 14px 24px;
        border-top: 1px solid var(--stripe-border);
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        background: #fafbfc;
        border-radius: 0 0 var(--stripe-radius) var(--stripe-radius);
    }

    /* ==========================================================================
       MOVEABLE & RESIZABLE ASSET MODAL
       ========================================================================== */
    #editModalOverlay {
        align-items: flex-start;
        justify-content: flex-start;
        overflow: hidden;
    }
    #editModalContainer {
        position: absolute;
        display: flex;
        flex-direction: column;
        background: #ffffff;
        border-radius: var(--stripe-radius);
        box-shadow: 0 25px 60px -15px rgba(15, 23, 42, 0.45), 0 0 0 1px rgba(15, 23, 42, 0.08);
        min-width: 480px;
        min-height: 380px;
        max-width: 99vw;
        max-height: 99vh;
        overflow: hidden;
        resize: both; /* Native resize support */
        animation: none;
    }
    #editModalContainer.maximized {
        top: 8px !important;
        left: 8px !important;
        width: calc(100vw - 16px) !important;
        height: calc(100vh - 16px) !important;
        max-width: calc(100vw - 16px) !important;
        max-height: calc(100vh - 16px) !important;
        resize: none !important;
    }
    #editModalHeader {
        flex-shrink: 0;
        cursor: move;
        user-select: none;
        background: #f8fafc;
        border-bottom: 1px solid var(--stripe-border);
    }
    #editModalHeader:active {
        cursor: grabbing;
    }
    #editModalBody {
        flex: 1 1 auto;
        display: flex;
        flex-direction: row;
        padding: 0;
        overflow: hidden;
        min-height: 0;
    }
    .modal-nav-sidebar {
        width: 240px;
        flex-shrink: 0;
        background: #f8fafc;
        border-right: 1px solid var(--stripe-border);
        overflow-y: auto;
        padding: 12px 8px;
        display: flex;
        flex-direction: column;
        gap: 3px;
        user-select: none;
    }
    .nav-sidebar-title {
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: #94a3b8;
        padding: 6px 10px 4px 10px;
        margin: 0;
    }
    .nav-sidebar-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 8px 10px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        cursor: pointer;
        transition: all .15s ease;
        text-decoration: none;
        border-left: 3px solid transparent;
    }
    .nav-sidebar-item:hover {
        background: #f1f5f9;
        color: var(--stripe-text-main);
    }
    .nav-sidebar-item.active {
        background: #eff6ff;
        color: #1d4ed8;
        border-left: 3px solid #2563eb;
        font-weight: 700;
    }
    .nav-sidebar-item-label {
        display: flex;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .nav-sidebar-item-label i {
        width: 16px;
        text-align: center;
        font-size: 11.5px;
    }
    .nav-sidebar-badge {
        font-size: 9.5px;
        font-weight: 700;
        padding: 1px 5px;
        border-radius: 4px;
        display: inline-flex;
        align-items: center;
        gap: 2px;
    }
    .modal-content-pane {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 20px 24px;
        min-width: 0;
        display: flex;
        flex-direction: column;
    }
    .modal-content-pane #editModalForm {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
    }
    .section-pane {
        display: none !important;
    }
    .section-pane.active-section-pane {
        display: block !important;
        animation: paneFadeIn .18s ease;
    }
    @keyframes paneFadeIn {
        from { opacity: 0; transform: translateY(4px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .modal-section-nav-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
        padding-top: 14px;
        border-top: 1px solid var(--stripe-border);
    }
    #editModalFooter {
        flex-shrink: 0;
        position: relative;
        background: #fafbfc;
        border-top: 1px solid var(--stripe-border);
    }
    .modal-resize-handle {
        position: absolute;
        bottom: 3px;
        right: 3px;
        width: 18px;
        height: 18px;
        cursor: nwse-resize;
        display: flex;
        align-items: center;
        justify-content: center;
        user-select: none;
        z-index: 10;
        transition: transform 0.15s ease;
    }
    .modal-resize-handle:hover svg path {
        stroke: #2563eb;
    }

    /* ==========================================================================
       DISTINCT FILLED FIELD STATE IN ASSET MODAL
       ========================================================================== */
    #editModalOverlay .form-control.is-filled,
    #editModalOverlay .form-select.is-filled,
    #editModalOverlay textarea.is-filled {
        background-color: #f0fdf4 !important;
        border-color: #22c55e !important;
        border-left: 5px solid #16a34a !important;
        color: #064e3b !important;
        font-weight: 600 !important;
        box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.25) !important;
    }
    #editModalOverlay .form-control:focus,
    #editModalOverlay .form-select:focus,
    #editModalOverlay textarea:focus {
        background-color: #ffffff !important;
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18) !important;
    }
    #editModalOverlay .has-filled-field > .form-label,
    #editModalOverlay .has-filled-field > label.form-label {
        color: #15803d !important;
        font-weight: 700 !important;
    }
    #editModalOverlay .has-filled-field > .form-label::after,
    #editModalOverlay .has-filled-field > label.form-label::after {
        content: " \2713 FILLED";
        display: inline-block;
        font-size: 10px;
        font-weight: 800;
        color: #15803d;
        background: #dcfce7;
        border: 1px solid #86efac;
        padding: 1px 6px;
        border-radius: 4px;
        margin-left: 6px;
        vertical-align: middle;
        letter-spacing: 0.3px;
        line-height: 1.3;
    }
    #editModalOverlay .input-group:has(.form-control.is-filled) .input-group-text {
        border-color: #22c55e !important;
        background-color: #f0fdf4 !important;
        color: #16a34a !important;
    }

    .category-notice-bar {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-radius: var(--stripe-radius-sm);
        padding: 8px 14px;
        font-size: 12.5px;
        color: #1e40af;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .font-mono { font-family: 'JetBrains Mono', monospace !important; }
    .text-trunc-cell { max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Dynamic Form Cards */
    .field-card {
        background: #fbfcfe;
        border: 1px solid var(--stripe-border);
        border-radius: var(--stripe-radius-sm);
        padding: 16px 18px;
        margin-bottom: 16px;
    }
    .field-card-title {
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .055em;
        color: var(--stripe-primary);
        margin: 0 0 12px 0;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    /* Detail View Styling */
    .detail-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
    .detail-item { background: #f8fafc; border: 1px solid var(--stripe-border); border-radius: 6px; padding: 8px 12px; }
    .detail-label { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 2px; }
    .detail-value { font-size: 13px; font-weight: 600; color: #0f172a; word-break: break-all; }
  </style>
  <link rel="stylesheet" href="css/info_directory_pages.css?v=20261027">
</head>
<body class="info-directory-page system-directory-page">

<div class="container-fluid p-0">
  <div class="row g-0">

    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <div class="col-md-9 col-lg-10 main-wrapper">

      <!-- Top Action Bar -->
      <div class="top-action-bar">
        <div class="page-heading">
          <h1><i class="fas fa-cubes text-primary"></i> System Information &amp; Infrastructure</h1>
          <p>Product-adaptive infrastructure ledger matching exact columns from your master Excel sheets.</p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
          <button type="button" class="btn-stripe-primary" onclick="openAddModal()">
            <i class="fas fa-plus-circle"></i> Add New Asset
          </button>
          <a href="manage_categories.php" class="btn-stripe-secondary" title="Add / Manage Categories">
            <i class="fas fa-tags text-primary"></i> Manage Categories
          </a>
          <button type="button" class="btn-stripe-secondary" onclick="openColumnManagerModal()" title="Dynamic Custom Column Manager">
            <i class="fas fa-columns text-success"></i> Custom Columns
            <?php if (!empty($custom_cols)): ?>
              <span class="badge bg-primary text-white rounded-pill" style="font-size:10px;"><?= count($custom_cols) ?></span>
            <?php endif; ?>
          </button>
          <a href="?export=csv<?= !empty($filter_category) ? '&cat=' . urlencode($filter_category) : '' ?>" class="btn-stripe-secondary" title="Export CSV Ledger">
            <i class="fas fa-file-csv text-success"></i> Export CSV
          </a>
          <a href="?relock=1" class="btn-stripe-secondary" title="Lock Sensitive Session">
            <i class="fas fa-lock text-danger"></i> Lock
          </a>
          <button onclick="window.location.reload();" class="btn-stripe-primary">
            <i class="fas fa-sync-alt"></i> Refresh
          </button>
        </div>
      </div>

      <!-- Flash Message -->
      <?php if (!empty($message)): ?>
        <div id="flashMsg" class="flash-notify">
          <div class="d-flex align-items-center gap-2">
            <i class="fas fa-check-circle flash-icon"></i>
            <span><?= htmlspecialchars($message) ?></span>
          </div>
          <button type="button" class="flash-close" onclick="document.getElementById('flashMsg').remove();"><i class="fas fa-times"></i></button>
        </div>
      <?php endif; ?>

      <!-- KPI Summary Cards (6 cards) -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Total Assets</div><div class="kpi-value"><?= $total_nodes ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#eff6ff;color:#2563eb;"><i class="fas fa-layer-group"></i></div>
          </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Servers</div><div class="kpi-value"><?= $total_servers ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#faf5ff;color:#7e22ce;"><i class="fas fa-database"></i></div>
          </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Network Nodes</div><div class="kpi-value"><?= $total_network ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#f0fdf4;color:#16a34a;"><i class="fas fa-network-wired"></i></div>
          </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Workstations</div><div class="kpi-value"><?= $total_workstations ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#fffbeb;color:#d97706;"><i class="fas fa-laptop"></i></div>
          </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Printers / Imaging</div><div class="kpi-value"><?= $total_printers ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#ecfeff;color:#0891b2;"><i class="fas fa-print"></i></div>
          </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
          <div class="kpi-card">
            <div><div class="kpi-title">Active Branches</div><div class="kpi-value"><?= $total_branches ?></div></div>
            <div class="kpi-icon-wrapper" style="background:#fdf2f8;color:#be185d;"><i class="fas fa-building"></i></div>
          </div>
        </div>
      </div>

      <!-- Category Quick Filter Pills Bar (All categories from Manage Categories) -->
      <div class="category-pills-bar">
        <button type="button" class="cat-pill <?= empty($filter_category) ? 'active' : '' ?>" onclick="switchCategoryView('', this)">
          <i class="fas fa-th-large"></i> All Categories
        </button>
        <?php foreach ($categories_list as $cat_item): 
          $cat_codes = get_category_unique_codes($cat_item['name'], $category_unique_codes_map);
          $cat_code_display = !empty($cat_codes) ? implode('/', $cat_codes) : '';
        ?>
          <button type="button" class="cat-pill <?= ($filter_category === $cat_item['name']) ? 'active' : '' ?>" onclick="switchCategoryView('<?= htmlspecialchars($cat_item['name']) ?>', this)" title="Category Code: <?= htmlspecialchars($cat_code_display) ?>">
            <?=category_icon_html($cat_item,20)?>
            <?= htmlspecialchars($cat_item['name']) ?>
            <?php if (!empty($cat_code_display)): ?>
              <span class="badge bg-light text-primary border ms-1 font-mono" style="font-size:10px; font-weight:700;"><?= htmlspecialchars($cat_code_display) ?></span>
            <?php endif; ?>
          </button>
        <?php endforeach; ?>
      </div>



      <!-- ── Dynamic Product Ledger Table ───────────────────────────────────────── -->
      <div class="stripe-table-container">

        <!-- Table Toolbar -->
        <div class="table-toolbar">
          <div class="d-flex align-items-center gap-2">
            <h4 class="m-0 fw-bold fs-6"><i class="fas fa-table text-primary me-1"></i>
              <span id="tableTitleCategory"><?= htmlspecialchars($filter_category ? $filter_category . ' Master Ledger' : 'Infrastructure Ledger (All Categories)') ?></span>
              <span id="tableTitleCodeBadge" class="ms-1"></span>
            </h4>
            <span class="badge badge-stripe badge-stripe-gray" id="tableRecordCount"><?= count($records) ?> Assets</span>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($is_super_admin): ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you absolutely sure? This will permanently delete ALL records from the Infrastructure Ledger. This action cannot be undone.');">
              <input type="hidden" name="action" value="delete_all_system_info">
              <button type="submit" class="btn btn-danger btn-sm" style="font-weight: 600; font-size: 13px; padding: 4px 10px; border-radius: 6px;">
                <i class="fas fa-trash-alt"></i> Delete All
              </button>
            </form>
            <?php endif; ?>
            <input type="text" id="tableQuickSearch" class="form-control form-control-sm" style="width:185px;" placeholder="Search in table..." onkeyup="filterLedgerTable()" />

            <select id="tableCompanyFilter" class="form-select form-select-sm" style="width:145px;" onchange="filterLedgerTable()">
              <?php if ($is_super_admin): ?>
                <option value="">All Companies</option>
                <?php
                  $unique_comps = array_unique(array_filter(array_column($all_devices, 'company')));
                  sort($unique_comps);
                  foreach ($unique_comps as $uc): ?>
                    <option value="<?= htmlspecialchars($uc) ?>"><?= htmlspecialchars($uc) ?></option>
                <?php endforeach; ?>
              <?php else: ?>
                <option value="<?= htmlspecialchars($user_factory) ?>" selected><?= htmlspecialchars($user_factory) ?></option>
              <?php endif; ?>
            </select>

            <select id="tableTypeFilter" class="form-select form-select-sm" style="width:160px;" onchange="switchCategoryDropdown(this.value)">
              <option value="">All Categories</option>
              <?php foreach ($categories_list as $cat_item): ?>
                <option value="<?= htmlspecialchars($cat_item['name']) ?>" <?= ($filter_category === $cat_item['name']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($cat_item['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>

            <button type="button" class="btn-stripe-secondary btn-sm" onclick="resetLedgerFilters()" title="Reset Filters">
              <i class="fas fa-undo"></i>
            </button>
          </div>
        </div>

        <!-- Table Responsive Container -->
        <div class="table-responsive" style="max-height: 700px; overflow-y: auto;">
          <table class="stripe-table" id="ledgerTable">
            <thead id="ledgerThead">
              <!-- Dynamically rendered via JavaScript based on selected product category -->
            </thead>
            <tbody id="ledgerTbody">
              <!-- Dynamically rendered via JavaScript based on selected product category -->
            </tbody>
          </table>
        </div>

      </div><!-- /stripe-table-container -->

    </div><!-- /main-wrapper -->
  </div>
</div>

<!-- ==========================================================================
     QUICK VIEW MODAL (ALL PROPERTIES)
     ========================================================================== -->
<div class="stripe-modal-overlay" id="viewModalOverlay">
  <div class="stripe-modal">
    <div class="stripe-modal-header">
      <h5><i class="fas fa-info-circle text-primary me-2"></i> Asset Technical Profile
        <span class="badge badge-stripe badge-stripe-blue ms-2" id="viewBadge">ID #--</span>
      </h5>
      <button type="button" class="btn-close" onclick="closeViewModal()"></button>
    </div>
    <div class="stripe-modal-body" id="viewModalBody"></div>
    <div class="stripe-modal-footer">
      <button type="button" class="btn-stripe-secondary" onclick="closeViewModal()">Close</button>
    </div>
  </div>
</div>

<!-- ==========================================================================
     EDIT MODAL (PRODUCT ADAPTIVE)
     ========================================================================== -->
<div class="stripe-modal-overlay" id="editModalOverlay">
  <div class="stripe-modal" id="editModalContainer">
    <div class="stripe-modal-header" id="editModalHeader">
      <div class="d-flex align-items-center gap-2 flex-wrap" style="pointer-events:none;">
        <i class="fas fa-grip-vertical text-muted me-1" title="Drag to move modal" style="cursor:grab; pointer-events:auto;"></i>
        <h5 class="m-0"><i class="fas fa-pen text-primary me-2"></i> Edit Asset Record</h5>
        <span class="badge badge-stripe badge-stripe-blue" id="modalBadge">ID #--</span>
        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" id="modalFilledCount" style="display:none; pointer-events:auto;">
          <i class="fas fa-check-circle text-success me-1"></i><span id="filledCountNum">0</span> Filled
        </span>
      </div>
      <div class="d-flex align-items-center gap-2" style="pointer-events:auto;">
        <button type="button" class="btn btn-sm btn-outline-primary" id="btnToggleAddCol" onclick="toggleModalColumnModule()" title="Add dynamic custom column to this form">
          <i class="fas fa-columns me-1"></i> + Add Custom Column
        </button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnMaximizeEditModal" onclick="toggleMaximizeEditModal()" title="Maximize / Restore Size">
          <i class="fas fa-expand" id="maximizeIcon"></i>
        </button>
        <button type="button" class="btn-close" onclick="closeEditModal()" title="Close"></button>
      </div>
    </div>
    <div class="stripe-modal-body" id="editModalBody">
      <!-- Left Navigation Sidebar -->
      <div class="modal-nav-sidebar" id="modalNavSidebar">
        <div class="nav-sidebar-title">Form Sections</div>
        <div id="modalNavList">
          <div class="nav-sidebar-item active" data-sec="identity" onclick="switchModalSection('identity')">
            <span class="nav-sidebar-item-label"><i class="fas fa-id-card text-primary"></i> 1. Identification</span>
            <span class="nav-sidebar-badge" id="navBadge_identity"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="hardware" onclick="switchModalSection('hardware')">
            <span class="nav-sidebar-item-label"><i class="fas fa-microchip" style="color:#6366f1;"></i> 2. Hardware Specs</span>
            <span class="nav-sidebar-badge" id="navBadge_hardware"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="user_alloc" onclick="switchModalSection('user_alloc')">
            <span class="nav-sidebar-item-label"><i class="fas fa-user-check text-success"></i> 3. User Allocation</span>
            <span class="nav-sidebar-badge" id="navBadge_user_alloc"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="network" onclick="switchModalSection('network')">
            <span class="nav-sidebar-item-label"><i class="fas fa-network-wired text-info"></i> 4. Network &amp; IP</span>
            <span class="nav-sidebar-badge" id="navBadge_network"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="auth" onclick="switchModalSection('auth')">
            <span class="nav-sidebar-item-label"><i class="fas fa-key text-warning"></i> 5. Credentials</span>
            <span class="nav-sidebar-badge" id="navBadge_auth"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="wireless" onclick="switchModalSection('wireless')">
            <span class="nav-sidebar-item-label"><i class="fas fa-wifi text-secondary"></i> 6. Wireless</span>
            <span class="nav-sidebar-badge" id="navBadge_wireless"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="imaging" onclick="switchModalSection('imaging')">
            <span class="nav-sidebar-item-label"><i class="fas fa-print text-danger"></i> 7. Imaging &amp; Toner</span>
            <span class="nav-sidebar-badge" id="navBadge_imaging"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="environment" onclick="switchModalSection('environment')">
            <span class="nav-sidebar-item-label"><i class="fas fa-desktop text-primary"></i> 8. Environment</span>
            <span class="nav-sidebar-badge" id="navBadge_environment"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="maintenance" onclick="switchModalSection('maintenance')">
            <span class="nav-sidebar-item-label"><i class="fas fa-tools" style="color:#ea580c;"></i> 9. Maintenance</span>
            <span class="nav-sidebar-badge" id="navBadge_maintenance"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="database" onclick="switchModalSection('database')">
            <span class="nav-sidebar-item-label"><i class="fas fa-database text-dark"></i> 10. Database Engine</span>
            <span class="nav-sidebar-badge" id="navBadge_database"><i class="far fa-circle text-muted"></i></span>
          </div>
          <div class="nav-sidebar-item" data-sec="additional" onclick="switchModalSection('additional')">
            <span class="nav-sidebar-item-label"><i class="fas fa-plus-circle text-primary"></i> 11. Custom Attributes</span>
            <span class="nav-sidebar-badge" id="navBadge_additional"><i class="far fa-circle text-muted"></i></span>
          </div>
        </div>
      </div>

      <!-- Right Content Pane -->
      <div class="modal-content-pane" id="modalContentPane">

        <!-- Dynamic Column Manager Drawer inside Popup -->
        <div id="modalAddColumnCard" class="card border-primary border-opacity-25 bg-primary bg-opacity-10 mb-3 shadow-sm rounded-3" style="display:none;">
        <div class="card-body p-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold m-0 text-primary fs-7">
              <i class="fas fa-plus-circle me-1"></i> Add Custom Column to Form
            </h6>
            <button type="button" class="btn-close btn-sm" onclick="toggleModalColumnModule()"></button>
          </div>
          <div class="row g-2 align-items-end">
            <div class="col-md-4 col-sm-6">
              <label class="form-label small mb-1 fw-semibold text-dark">Column Label <span class="text-danger">*</span></label>
              <input type="text" id="modal_new_cc_label" class="form-control form-control-sm" placeholder="e.g. Rack Slot / Project Code" />
            </div>
            <div class="col-md-3 col-sm-6">
              <label class="form-label small mb-1 fw-semibold text-dark">Data Type</label>
              <select id="modal_new_cc_type" class="form-select form-select-sm">
                <option value="text">Text (String)</option>
                <option value="number">Number</option>
                <option value="date">Date</option>
              </select>
            </div>
            <div class="col-md-3 col-sm-6">
              <label class="form-label small mb-1 fw-semibold text-dark">Place / Section <span class="text-danger">*</span></label>
              <select id="modal_new_cc_section" class="form-select form-select-sm">
                <option value="identity">1. Asset Identification</option>
                <option value="hardware">2. Hardware Specifications</option>
                <option value="user_alloc">3. User Allocation</option>
                <option value="network">4. Network Configuration</option>
                <option value="auth">5. Credentials</option>
                <option value="wireless">6. Wireless</option>
                <option value="imaging">7. Imaging &amp; Consumables</option>
                <option value="environment">8. System Environment</option>
                <option value="maintenance">9. Maintenance &amp; Repair</option>
                <option value="database">10. Database Engine</option>
                <option value="additional" selected>11. Comments &amp; Custom Attributes</option>
              </select>
            </div>
            <div class="col-md-2 col-sm-6">
              <button type="button" class="btn btn-primary btn-sm w-100" id="btnConfirmAddColumn" onclick="submitModalNewColumn()">
                <i class="fas fa-plus me-1"></i> Add
              </button>
            </div>
          </div>
          <div id="modal_new_cc_msg" class="mt-2 small" style="display:none;"></div>
        </div>
      </div>

      <form method="POST" id="editModalForm" autocomplete="off">
        <input type="hidden" name="id" id="modal_id" />

        <div class="row g-3 mb-3 p-3 bg-light rounded-3 border">
          <div class="col-sm-6">
            <label class="form-label">Company <span class="text-danger">*</span></label>
            <select name="company" id="modal_company" class="form-select" required <?= !$is_super_admin ? 'style="pointer-events:none;background-color:#e9ecef;"' : '' ?>>
              <?php if ($is_super_admin): ?>
                <option value="" disabled selected>Select Company</option>
                <?php foreach ($factory_names as $code => $name): ?>
                  <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> — <?= htmlspecialchars($name) ?></option>
                <?php endforeach; ?>
              <?php else: ?>
                <option value="<?= htmlspecialchars($user_factory) ?>" selected><?= htmlspecialchars($user_factory) ?></option>
              <?php endif; ?>
            </select>
            <?php if (!$is_super_admin): ?>
              <small class="text-muted" style="font-size:11px;"><i class="fas fa-lock me-1"></i>Locked to your company: <?= htmlspecialchars($user_factory) ?></small>
            <?php endif; ?>
          </div>
          <div class="col-sm-6">
            <label class="form-label">Product Category <span class="text-danger">*</span></label>
            <select name="device_type" id="modal_device_type" class="form-select" required onchange="adaptProductFields(this.value, 'modal')">
              <option value="" disabled selected>Select Product Category</option>
              <?php foreach ($categories_list as $cat_item): ?>
                <option value="<?= htmlspecialchars($cat_item['name']) ?>"><?= htmlspecialchars($cat_item['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- Reusable Modal Fields -->
        <div class="field-card section-pane active-section-pane" id="modal_card_identity" data-sec="identity">
          <div class="field-card-title"><i class="fas fa-id-card"></i> 1. Asset Identification</div>
          <div class="row g-3">
            <div class="col-sm-3" id="modal_f_unique_code">
              <label class="form-label">Unique Code</label>
              <input type="text" name="unique_code" id="modal_unique_code" class="form-control mono" placeholder="Auto-assigned" />
              <div id="modal_unique_code_hints" class="mt-1" style="font-size:11px; display:none;"></div>
            </div>
            <div class="col-sm-3" id="modal_f_Host_name"><label class="form-label" id="modal_lbl_Host_name">Host / PC Name</label><input type="text" name="Host_name" id="modal_Host_name" class="form-control mono" /></div>
            <div class="col-sm-3" id="modal_f_brand_model"><label class="form-label">Brand / Model</label><input type="text" name="brand_model" id="modal_brand_model" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_purbani_serial_number"><label class="form-label">Purbani Serial Number</label><input type="text" name="purbani_serial_number" id="modal_purbani_serial_number" class="form-control mono" /></div>
            <div class="col-sm-3" id="modal_f_sn"><label class="form-label">Serial Number (SN)</label><input type="text" name="sn" id="modal_sn" class="form-control mono" /></div>
            <div class="col-sm-3" id="modal_f_installed_location"><label class="form-label">Installed Location</label><input type="text" name="installed_location" id="modal_installed_location" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_present_condition">
              <label class="form-label">Present Condition</label>
              <select name="present_condition" id="modal_present_condition" class="form-select">
                <option value="Running">Running / Active</option>
                <option value="Standby">Standby / Spare</option>
                <option value="Under Repair">Under Repair</option>
                <option value="Out of Order">Out of Order</option>
                <option value="Scrapped">Scrapped</option>
              </select>
            </div>
            <div class="col-sm-3" id="modal_f_installed_services"><label class="form-label">Installed Services / Role</label><input type="text" name="installed_services" id="modal_installed_services" class="form-control" /></div>
            <div class="col-12" id="modal_f_specification"><label class="form-label">Specification</label><input type="text" name="specification" id="modal_specification" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['identity'] ?? [] as $cc): ?>
              <div class="col-sm-3" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_hardware" data-sec="hardware">
          <div class="field-card-title"><i class="fas fa-microchip"></i> 2. Hardware Specifications</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_processor"><label class="form-label">Processor</label><input type="text" name="processor" id="modal_processor" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_ram"><label class="form-label">RAM (GB)</label><input type="text" name="ram" id="modal_ram" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_motherboard"><label class="form-label">Motherboard</label><input type="text" name="motherboard" id="modal_motherboard" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_ssd"><label class="form-label">SSD</label><input type="text" name="ssd" id="modal_ssd" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_nv"><label class="form-label">M.2 NVMe</label><input type="text" name="nv" id="modal_nv" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_hdd"><label class="form-label">HDD</label><input type="text" name="hdd" id="modal_hdd" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_display_size"><label class="form-label">Display Size inch.</label><input type="text" name="display_size" id="modal_display_size" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['hardware'] ?? [] as $cc): ?>
              <div class="col-sm-3" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_user_alloc" data-sec="user_alloc">
          <div class="field-card-title"><i class="fas fa-user-check"></i> 3. User Allocation</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_existing_user"><label class="form-label">Existing User Name</label><input type="text" name="existing_user" id="modal_existing_user" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_existing_user_id">
              <label class="form-label">Existing Employee ID</label>
              <div class="input-group input-group-sm">
                <input type="text" name="existing_user_id" id="modal_existing_user_id" class="form-control mono" placeholder="Enter Employee ID" />
                <button type="button" class="btn btn-outline-primary" id="btnFetchEmpManual" title="Fetch Employee Info"><i class="fas fa-search"></i></button>
              </div>
              <div id="modal_emp_feedback" class="mt-1" style="font-size:11px; display:none;"></div>
            </div>
            <div class="col-sm-4" id="modal_f_existing_user_designation"><label class="form-label">User Designation</label><input type="text" name="existing_user_designation" id="modal_existing_user_designation" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_existing_dept"><label class="form-label">Department</label><input type="text" name="existing_dept" id="modal_existing_dept" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_existing_section"><label class="form-label">Section</label><input type="text" name="existing_section" id="modal_existing_section" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_existing_company"><label class="form-label">User Company</label><input type="text" name="existing_company" id="modal_existing_company" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_assign_date"><label class="form-label">Assign Date</label><input type="date" name="assign_date" id="modal_assign_date" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_installation_date"><label class="form-label">Installation Date</label><input type="date" name="installation_date" id="modal_installation_date" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_pabx_no"><label class="form-label">PABX No.</label><input type="text" name="pabx_no" id="modal_pabx_no" class="form-control mono" /></div>
            <?php foreach ($custom_cols_by_sec['user_alloc'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_network" data-sec="network">
          <div class="field-card-title"><i class="fas fa-network-wired"></i> 4. Network Configuration</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_ip_address"><label class="form-label">IP Address</label><input type="text" name="ip_address" id="modal_ip_address" class="form-control mono" /></div>
            <div class="col-sm-4" id="modal_f_mac_address"><label class="form-label">Mac Address</label><input type="text" name="mac_address" id="modal_mac_address" class="form-control mono" /></div>
            <div class="col-sm-4" id="modal_f_gateway"><label class="form-label">Gateway</label><input type="text" name="gateway" id="modal_gateway" class="form-control mono" /></div>
            <div class="col-sm-4" id="modal_f_login_url"><label class="form-label">Login URL</label><input type="text" name="login_url" id="modal_login_url" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_ports">
              <div class="row g-2">
                <div class="col-4"><label class="form-label">HTTP</label><input type="number" name="login_port" id="modal_login_port" class="form-control mono" /></div>
                <div class="col-4"><label class="form-label">SSH</label><input type="number" name="ssh_port" id="modal_ssh_port" class="form-control mono" /></div>
                <div class="col-4"><label class="form-label">Other</label><input type="number" name="other_device_port" id="modal_other_device_port" class="form-control mono" /></div>
              </div>
            </div>
            <div class="col-sm-4" id="modal_f_rack_number"><label class="form-label">Rack Number</label><input type="text" name="rack_number" id="modal_rack_number" class="form-control mono" /></div>
            <?php foreach ($custom_cols_by_sec['network'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_auth" data-sec="auth">
          <div class="field-card-title"><i class="fas fa-key"></i> 5. Credentials</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_login_user"><label class="form-label">Login User</label><input type="text" name="login_user" id="modal_login_user" class="form-control mono" /></div>
            <div class="col-sm-4" id="modal_f_login_password">
              <label class="form-label">Login Password</label>
              <div class="input-group">
                <input type="password" name="login_password" id="modal_login_password" class="form-control mono border-end-0" />
                <span class="input-group-text bg-white border-start-0" style="cursor:pointer;" onclick="togglePassword('modal_login_password', this)"><i class="fas fa-eye text-muted"></i></span>
              </div>
            </div>
            <div class="col-sm-4" id="modal_f_vnc_password">
              <label class="form-label">VNC Pass</label>
              <div class="input-group">
                <input type="password" name="vnc_password" id="modal_vnc_password" class="form-control mono border-end-0" />
                <span class="input-group-text bg-white border-start-0" style="cursor:pointer;" onclick="togglePassword('modal_vnc_password', this)"><i class="fas fa-eye text-muted"></i></span>
              </div>
            </div>
            <?php foreach ($custom_cols_by_sec['auth'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_wireless" data-sec="wireless">
          <div class="field-card-title"><i class="fas fa-wifi"></i> 6. Wireless</div>
          <div class="row g-3">
            <div class="col-sm-3" id="modal_f_wifi_mode"><label class="form-label">Mode</label><input type="text" name="wifi_mode" id="modal_wifi_mode" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_wifi_ssid"><label class="form-label">SSID 2.4 Ghz</label><input type="text" name="wifi_ssid" id="modal_wifi_ssid" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_ssid_password">
              <label class="form-label">2.4 Ghz Password</label>
              <div class="input-group">
                <input type="password" name="ssid_password" id="modal_ssid_password" class="form-control mono border-end-0" />
                <span class="input-group-text bg-white border-start-0" style="cursor:pointer;" onclick="togglePassword('modal_ssid_password', this)"><i class="fas fa-eye text-muted"></i></span>
              </div>
            </div>
            <div class="col-sm-3" id="modal_f_wifi_ssid_5g"><label class="form-label">SSID 5 Ghz</label><input type="text" name="wifi_ssid_5g" id="modal_wifi_ssid_5g" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_ssid_password_5g">
              <label class="form-label">5 Ghz Password</label>
              <div class="input-group">
                <input type="password" name="ssid_password_5g" id="modal_ssid_password_5g" class="form-control mono border-end-0" />
                <span class="input-group-text bg-white border-start-0" style="cursor:pointer;" onclick="togglePassword('modal_ssid_password_5g', this)"><i class="fas fa-eye text-muted"></i></span>
              </div>
            </div>
            <?php foreach ($custom_cols_by_sec['wireless'] ?? [] as $cc): ?>
              <div class="col-sm-3" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_imaging" data-sec="imaging">
          <div class="field-card-title"><i class="fas fa-print"></i> 7. Imaging &amp; Consumables</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_printer_type"><label class="form-label">Printer Type</label><input type="text" name="printer_type" id="modal_printer_type" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_color_bw">
              <label class="form-label">Color/ B&amp;W</label>
              <select name="color_bw" id="modal_color_bw" class="form-select">
                <option value="">Select Option</option>
                <option value="Color">Color</option>
                <option value="B&W">B&amp;W</option>
              </select>
            </div>
            <div class="col-sm-4" id="modal_f_toner_cartiage"><label class="form-label">Toner / Cartiage</label><input type="text" name="toner_cartiage" id="modal_toner_cartiage" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['imaging'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_environment" data-sec="environment">
          <div class="field-card-title"><i class="fas fa-desktop"></i> 8. System Environment</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_os_version"><label class="form-label">OS Version</label><input type="text" name="os_version" id="modal_os_version" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_antivirus"><label class="form-label">Antivirus (Yes/No)</label><input type="text" name="antivirus" id="modal_antivirus" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_urbackup_status"><label class="form-label">UrBackup(Status)</label><input type="text" name="urbackup_status" id="modal_urbackup_status" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_local_printer"><label class="form-label">Local Printer (Yes/No)</label><input type="text" name="local_printer" id="modal_local_printer" class="form-control" /></div>
            <div class="col-sm-4" id="modal_f_ups"><label class="form-label">UPS (Yes/No)</label><input type="text" name="ups" id="modal_ups" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['environment'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_maintenance" data-sec="maintenance">
          <div class="field-card-title"><i class="fas fa-tools"></i> 9. Maintenance &amp; Repair</div>
          <div class="row g-3">
            <div class="col-sm-3" id="modal_f_last_repairing_date"><label class="form-label">Last Repairing Date</label><input type="date" name="last_repairing_date" id="modal_last_repairing_date" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_last_repairing_parts"><label class="form-label">Last Repairing Parts</label><input type="text" name="last_repairing_parts" id="modal_last_repairing_parts" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_new_purchase_parts"><label class="form-label">New Purchase Parts</label><input type="text" name="new_purchase_parts" id="modal_new_purchase_parts" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_last_repairing_cost"><label class="form-label">Last Repairing Cost</label><input type="number" step="0.01" name="last_repairing_cost" id="modal_last_repairing_cost" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_total_repairing_cost"><label class="form-label">Total Repairing Cost So far</label><input type="number" step="0.01" name="total_repairing_cost" id="modal_total_repairing_cost" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_repair_count"><label class="form-label">How many Times Repaired</label><input type="number" name="repair_count" id="modal_repair_count" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_replacement_cost"><label class="form-label">Replacement Cost</label><input type="number" step="0.01" name="replacement_cost" id="modal_replacement_cost" class="form-control" /></div>
            <div class="col-sm-3" id="modal_f_servicing_date"><label class="form-label">Servicing Date</label><input type="date" name="servicing_date" id="modal_servicing_date" class="form-control" /></div>
            <div class="col-12" id="modal_f_h_w_replace_history"><label class="form-label">Replacement History</label><input type="text" name="h_w_replace_history" id="modal_h_w_replace_history" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['maintenance'] ?? [] as $cc): ?>
              <div class="col-sm-3" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_database" data-sec="database">
          <div class="field-card-title"><i class="fas fa-database"></i> 10. Database Engine</div>
          <div class="row g-3">
            <div class="col-sm-4" id="modal_f_db_user"><label class="form-label">DB User</label><input type="text" name="db_user" id="modal_db_user" class="form-control mono" /></div>
            <div class="col-sm-4" id="modal_f_db_password">
              <label class="form-label">DB Password</label>
              <div class="input-group">
                <input type="password" name="db_password" id="modal_db_password" class="form-control mono border-end-0" />
                <span class="input-group-text bg-white border-start-0" style="cursor:pointer;" onclick="togglePassword('modal_db_password', this)"><i class="fas fa-eye text-muted"></i></span>
              </div>
            </div>
            <div class="col-sm-4" id="modal_f_db_version"><label class="form-label">DB Version</label><input type="text" name="db_version" id="modal_db_version" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['database'] ?? [] as $cc): ?>
              <div class="col-sm-4" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field-card section-pane" id="modal_card_additional" data-sec="additional">
          <div class="field-card-title"><i class="fas fa-plus-circle"></i> 11. Comments &amp; Custom Attributes</div>
          <div class="row g-3">
            <div class="col-sm-6" id="modal_f_p2p"><label class="form-label">P2P Cloud UID</label><input type="text" name="p2p" id="modal_p2p" class="form-control" /></div>
            <div class="col-sm-6" id="modal_f_others_info"><label class="form-label">Others Info</label><input type="text" name="others_info" id="modal_others_info" class="form-control" /></div>
            <?php foreach ($custom_cols_by_sec['additional'] ?? [] as $cc): ?>
              <div class="col-sm-6" id="modal_f_<?= htmlspecialchars($cc['column_name']) ?>">
                <label class="form-label" for="modal_<?= htmlspecialchars($cc['column_name']) ?>"><?= htmlspecialchars($cc['label']) ?> <span class="badge bg-light text-muted border font-mono ms-1" style="font-size:9px;">custom</span></label>
                <input type="<?= $cc['data_type'] === 'number' ? 'number' : ($cc['data_type'] === 'date' ? 'date' : 'text') ?>" step="any" name="<?= htmlspecialchars($cc['column_name']) ?>" id="modal_<?= htmlspecialchars($cc['column_name']) ?>" class="form-control" />
              </div>
            <?php endforeach; ?>
            <div class="col-12" id="modal_f_remarks">
              <label class="form-label">Comments</label>
              <textarea name="remarks" id="modal_remarks" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>

        <!-- Section Linear Navigation Buttons -->
        <div class="modal-section-nav-bar" id="modalSectionNavButtons">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnPrevSection" onclick="navigateSection(-1)" disabled>
            <i class="fas fa-chevron-left me-1"></i> Previous Section
          </button>
          <span class="text-muted small fw-semibold" id="currentSectionIndicator">Section 1 of 11: Identification</span>
          <button type="button" class="btn btn-sm btn-outline-primary" id="btnNextSection" onclick="navigateSection(1)">
            Next Section <i class="fas fa-chevron-right ms-1"></i>
          </button>
        </div>

      </form>
      </div><!-- /#modalContentPane -->
    </div><!-- /#editModalBody -->
    <div class="stripe-modal-footer" id="editModalFooter">
      <button type="button" class="btn-stripe-secondary" onclick="closeEditModal()">Cancel</button>
      <button type="submit" form="editModalForm" id="btnSaveAsset" class="btn-stripe-primary px-4"><i class="fas fa-save"></i> Save Changes</button>
      <div class="modal-resize-handle" id="editModalResizeHandle" title="Drag to resize width and height">
        <svg width="12" height="12" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M10 2L2 10M10 6L6 10M10 10L9.5 10.5" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round"/>
        </svg>
      </div>
    </div>
  </div>
</div>

<!-- ==========================================================================
     COLUMN MANAGER MODAL
     ========================================================================== -->
<div class="stripe-modal-overlay" id="columnManagerModalOverlay">
  <div class="stripe-modal" style="max-width:600px;">
    <div class="stripe-modal-header">
      <h5><i class="fas fa-columns text-primary me-2"></i> Dynamic Custom Column Manager</h5>
      <button type="button" class="btn-close" onclick="closeColumnManagerModal()"></button>
    </div>
    <div class="stripe-modal-body">
      <form method="POST" class="mb-4 p-3 bg-light rounded-3 border">
        <input type="hidden" name="cc_action" value="add_column" />
        <h6 class="fw-bold mb-3"><i class="fas fa-plus-circle text-success me-1"></i> Add New Custom Attribute</h6>
        <div class="row g-2">
          <div class="col-sm-7">
            <label class="form-label">Column Label <span class="text-danger">*</span></label>
            <input type="text" name="cc_label" class="form-control" placeholder="e.g. Asset Tag" required />
          </div>
          <div class="col-sm-5">
            <label class="form-label">Data Type</label>
            <select name="cc_type" class="form-select">
              <option value="text">Text (String)</option>
              <option value="number">Number (Decimal/Int)</option>
              <option value="date">Date</option>
            </select>
          </div>
          <div class="col-12 mt-2">
            <label class="form-label">Place in Section</label>
            <select name="cc_section" class="form-select">
              <option value="identity">1. Asset Identification</option>
              <option value="hardware">2. Hardware Specifications</option>
              <option value="user_alloc">3. User Allocation</option>
              <option value="network">4. Network Configuration</option>
              <option value="auth">5. Credentials</option>
              <option value="wireless">6. Wireless</option>
              <option value="imaging">7. Imaging &amp; Consumables</option>
              <option value="environment">8. System Environment</option>
              <option value="maintenance">9. Maintenance &amp; Repair</option>
              <option value="database">10. Database Engine</option>
              <option value="additional" selected>11. Comments &amp; Custom Attributes</option>
            </select>
          </div>
          <div class="col-12 text-end mt-3">
            <button type="submit" class="btn-stripe-primary"><i class="fas fa-plus"></i> Add Column</button>
          </div>
        </div>
      </form>

      <h6 class="fw-bold mb-2"><i class="fas fa-list text-primary me-1"></i> Active Custom Columns (<?= count($custom_cols) ?>)</h6>
      <?php if (!empty($custom_cols)): ?>
        <ul class="list-group">
          <?php foreach ($custom_cols as $cc): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
              <div>
                <strong><?= htmlspecialchars($cc['label']) ?></strong>
                <span class="badge badge-stripe badge-stripe-amber ms-2"><?= htmlspecialchars($cc['data_type']) ?></span>
                <?php if (!empty($cc['section'])): ?>
                  <span class="badge bg-light text-primary border ms-1" style="font-size:10px;"><i class="fas fa-layer-group me-1"></i><?= htmlspecialchars($cc['section']) ?></span>
                <?php endif; ?>
                <small class="text-muted font-mono ms-2">(<?= htmlspecialchars($cc['column_name']) ?>)</small>
              </div>
              <form method="POST" onsubmit="return confirm('Delete column \'<?= htmlspecialchars($cc['label']) ?>\'?');">
                <input type="hidden" name="cc_action" value="drop_column" />
                <input type="hidden" name="cc_column" value="<?= htmlspecialchars($cc['column_name']) ?>" />
                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Remove"><i class="fas fa-trash"></i></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="text-muted small mb-0">No dynamic custom columns added yet.</p>
      <?php endif; ?>
    </div>
    <div class="stripe-modal-footer">
      <button type="button" class="btn-stripe-secondary" onclick="closeColumnManagerModal()">Close</button>
    </div>
  </div>
</div>

<!-- ==========================================================================
     JAVASCRIPT: PER-PRODUCT EXCEL COLUMN ENGINE
     ========================================================================== -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// All records fetched from server
const ALL_RECORDS = <?= json_encode($records, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let CURRENT_CATEGORY = "<?= htmlspecialchars($filter_category ?? '') ?>";
const CATEGORY_UNIQUE_CODES = <?= json_encode($category_unique_codes_map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

/**
 * Unique Code Helpers
 */
function getCategoryApplicableCodes(catName) {
    if (!catName) return [];
    const clean = catName.toLowerCase().replace(/[^a-z0-9]/g, '');
    if (CATEGORY_UNIQUE_CODES[clean] && CATEGORY_UNIQUE_CODES[clean].length) {
        return CATEGORY_UNIQUE_CODES[clean];
    }
    for (const [k, codes] of Object.entries(CATEGORY_UNIQUE_CODES)) {
        if (k && (clean.includes(k) || k.includes(clean))) {
            return codes;
        }
    }
    return [clean.substring(0, 3).toUpperCase()];
}

function getCategoryDefaultUniqueCode(catName) {
    const codes = getCategoryApplicableCodes(catName);
    return codes.length ? codes[0] : '';
}

function assignCategoryUniqueCode(catName) {
    const codes = getCategoryApplicableCodes(catName);
    const uInput = document.getElementById('modal_unique_code');
    const hintsEl = document.getElementById('modal_unique_code_hints');
    if (!codes.length) {
        if (hintsEl) hintsEl.style.display = 'none';
        return;
    }
    
    // Auto-assign primary code
    if (uInput) {
        uInput.value = codes[0];
        updateFieldFillState(uInput);
        uInput.classList.add('is-valid');
        setTimeout(() => uInput.classList.remove('is-valid'), 1200);
    }
    
    updateUniqueCodeHints(catName, codes[0]);
    if (typeof updateAllFieldFillStates === 'function') updateAllFieldFillStates();
}

function setUniqueCodeValue(code) {
    const uInput = document.getElementById('modal_unique_code');
    if (uInput) {
        uInput.value = code;
        updateFieldFillState(uInput);
        uInput.classList.add('is-valid');
        setTimeout(() => uInput.classList.remove('is-valid'), 1200);
    }
    const devSelect = document.getElementById('modal_device_type');
    updateUniqueCodeHints(devSelect ? devSelect.value : '', code);
    if (typeof updateAllFieldFillStates === 'function') updateAllFieldFillStates();
}

function updateUniqueCodeHints(catName, activeCode) {
    const codes = getCategoryApplicableCodes(catName);
    const hintsEl = document.getElementById('modal_unique_code_hints');
    if (!hintsEl) return;
    
    if (!codes.length) {
        hintsEl.style.display = 'none';
        return;
    }
    
    hintsEl.style.display = 'block';
    if (codes.length === 1) {
        hintsEl.innerHTML = `<span class="text-success" style="font-size:11px;"><i class="fas fa-check-circle me-1"></i> Unique Code: <strong>${escapeHtml(codes[0])}</strong></span>`;
    } else {
        let pills = '<span class="text-muted me-1" style="font-size:11px;">Applicable:</span>';
        codes.forEach(c => {
            const isSelected = (activeCode && activeCode.toUpperCase() === c.toUpperCase()) || (!activeCode && c === codes[0]);
            const btnClass = isSelected ? 'bg-primary text-white' : 'bg-light text-dark border';
            pills += `<button type="button" class="badge ${btnClass} me-1 border-0" style="cursor:pointer; padding:3px 6px; font-size:10px;" onclick="setUniqueCodeValue('${escapeHtml(c)}')">${escapeHtml(c)}</button>`;
        });
        hintsEl.innerHTML = pills;
    }
}

/**
 * EXACT EXCEL SCHEMAS PER PRODUCT CATEGORY
 * Defined directly from the 9 Excel sheets provided in C:\Users\User\Downloads\System Info
 */
const EXCEL_CATEGORY_SCHEMAS = {
    // ── 1. Server (08 Server.xlsx) ──────────────────────────────────────────
    'server': {
        title: 'Server Master Ledger',
        fields: [
            { key: 'company', label: 'Company Code' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'specification', label: 'Specification' },
            { key: 'installed_services', label: 'Used For (Service Name)' },
            { key: 'Host_name', label: 'Server Host Name' },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'mac_address', label: 'Mac Address (Lan & Wifi)' },
            { key: 'login_credentials', label: 'User/Pass', secret: true, user_key: 'login_user', pass_key: 'login_password' },
            { key: 'vnc_password', label: 'VNC Pass', secret: true },
            { key: 'os_version', label: 'OS Version' },
            { key: 'antivirus', label: 'Antivirus (Yes/No)' },
            { key: 'ups', label: 'UPS (Yes/No)' },
            { key: 'installed_location', label: 'Installed Location' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: false, network: true, auth: true, wireless: false, imaging: false, environment: true, maintenance: false, database: true, additional: true },
        form_labels: { Host_name: 'Server Host Name', installed_services: 'Used For (Service Name)' }
    },

    // ── 2. Router & AP (05 Router-AP-WiFi.xlsx) ─────────────────────────────
    'router & ap': {
        title: 'Router & AP Master Ledger',
        fields: [
            { key: 'company', label: 'Company Code' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'wifi_mode', label: 'Mode' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'specification', label: 'Specification' },
            { key: 'wifi_ssid', label: 'SSID 2.4 Ghz' },
            { key: 'ssid_password', label: '2.4 Ghz Password', secret: true },
            { key: 'wifi_ssid_5g', label: 'SSID 5 Ghz' },
            { key: 'ssid_password_5g', label: '5 Ghz Password', secret: true },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'login_user', label: 'Login User' },
            { key: 'login_password', label: 'Login Password', secret: true },
            { key: 'installation_date', label: 'Installation Date' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: false, network: true, auth: true, wireless: true, imaging: false, environment: false, maintenance: false, database: false, additional: true },
        form_labels: { Host_name: 'Device Name', wifi_mode: 'Mode' }
    },

    // ── 3. Switch (07 Switch.xlsx) ──────────────────────────────────────────
    'switch': {
        title: 'Network Switch Master Ledger',
        fields: [
            { key: 'company', label: 'Company' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'specification', label: 'Specification' },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'login_user', label: 'Login User' },
            { key: 'login_password', label: 'Login Pass', secret: true },
            { key: 'installed_location', label: 'Install Location' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: false, network: true, auth: true, wireless: false, imaging: false, environment: false, maintenance: false, database: false, additional: true },
        form_labels: { Host_name: 'Switch Name' }
    },

    // ── 4. Desktop-PC (02.Desktop.xlsx) ─────────────────────────────────────
    'desktop-pc': {
        title: 'Desktop PC Master Ledger',
        fields: [
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'motherboard', label: 'Motherboard' },
            { key: 'processor', label: 'Processor' },
            { key: 'ram', label: 'RAM' },
            { key: 'ssd', label: 'SSD' },
            { key: 'hdd', label: 'Hard Disk' },
            { key: 'existing_user', label: 'Existing User Name' },
            { key: 'existing_user_id', label: 'Existing Empolyee ID' },
            { key: 'existing_user_designation', label: "Existing User's Designation" },
            { key: 'existing_section', label: 'Section' },
            { key: 'existing_dept', label: "Existing User's Dept." },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'mac_address', label: 'Mac Address (Lan & Wifi)' },
            { key: 'Host_name', label: 'PC Name' },
            { key: 'login_credentials', label: 'Login User/Pass', secret: true, user_key: 'login_user', pass_key: 'login_password' },
            { key: 'vnc_password', label: 'VNC Pass', secret: true },
            { key: 'os_version', label: 'OS Version' },
            { key: 'antivirus', label: 'Antivirus (Yes/No)' },
            { key: 'urbackup_status', label: 'UrBackup(Status)' },
            { key: 'local_printer', label: 'Local Printer (Yes/No)' },
            { key: 'ups', label: 'UPS (Yes/No)' },
            { key: 'pabx_no', label: 'PABX No.' },
            { key: 'last_repairing_date', label: 'Last Repairing Date' },
            { key: 'last_repairing_parts', label: 'Last Repairing Parts' },
            { key: 'new_purchase_parts', label: 'New Purchase Parts' },
            { key: 'last_repairing_cost', label: 'Last Repairing Cost' },
            { key: 'total_repairing_cost', label: 'Total Repairing Cost So far' },
            { key: 'repair_count', label: 'How many Times Repaired' },
            { key: 'h_w_replace_history', label: 'Replacement History' },
            { key: 'replacement_cost', label: 'Replacement Cost' },
            { key: 'present_condition', label: 'Present Condition' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: true, user_alloc: true, network: true, auth: true, wireless: false, imaging: false, environment: true, maintenance: true, database: false, additional: true },
        form_labels: { Host_name: 'PC Name', existing_user: 'Existing User Name' }
    },

    // ── 5. Laptop & RF Laptop (03 Laptop.xlsx & 01 RF Laptop) ───────────────
    'laptop': {
        title: 'Laptop Master Ledger',
        fields: [
            { key: 'company', label: 'Company Code' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'processor', label: 'Processor' },
            { key: 'ram', label: 'RAM (GB)' },
            { key: 'nv', label: 'M.2 NVMe' },
            { key: 'ssd', label: 'SSD' },
            { key: 'hdd', label: 'HDD' },
            { key: 'display_size', label: 'Display Size inch.' },
            { key: 'existing_user', label: 'Existing User' },
            { key: 'existing_user_id', label: 'Existing User ID' },
            { key: 'existing_user_designation', label: 'Existing User Designation' },
            { key: 'existing_section', label: 'User Section' },
            { key: 'existing_dept', label: "Existing User's Dept." },
            { key: 'existing_company', label: "Existing User's Company" },
            { key: 'mac_address', label: 'Mac Address (Lan & Wifi)' },
            { key: 'Host_name', label: 'PC Name' },
            { key: 'login_credentials', label: 'Login User/Pass', secret: true, user_key: 'login_user', pass_key: 'login_password' },
            { key: 'vnc_password', label: 'VNC Pass', secret: true },
            { key: 'os_version', label: 'OS Version' },
            { key: 'antivirus', label: 'Antivirus (Yes/No)' },
            { key: 'urbackup_status', label: 'URBackup' },
            { key: 'local_printer', label: 'Local Printer (Yes/No)' },
            { key: 'pabx_no', label: 'PABX No.' },
            { key: 'last_repairing_date', label: 'Last Repairing Date' },
            { key: 'last_repairing_parts', label: 'Last Repairing Parts' },
            { key: 'new_purchase_parts', label: 'New Purchase Parts' },
            { key: 'last_repairing_cost', label: 'Last Repairing Cost' },
            { key: 'total_repairing_cost', label: 'Total Repairing Cost So far' },
            { key: 'repair_count', label: 'How many Times Repaired' },
            { key: 'h_w_replace_history', label: 'Replace History' },
            { key: 'assign_date', label: 'Assign Date' },
            { key: 'replacement_cost', label: 'Replacement Cost' },
            { key: 'present_condition', label: 'Present Condition' },
            { key: 'servicing_date', label: 'Servicing Date' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: true, user_alloc: true, network: true, auth: true, wireless: true, imaging: false, environment: true, maintenance: true, database: false, additional: true },
        form_labels: { Host_name: 'PC Name / Laptop Name' }
    },

    // ── 6. Printer (04 Printer.xlsx) ────────────────────────────────────────
    'printer': {
        title: 'Printer Master Ledger',
        fields: [
            { key: 'company', label: 'Company Code' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'specification', label: 'Specification' },
            { key: 'installed_location', label: 'Installed Location' },
            { key: 'printer_type', label: 'Type / Printer Type' },
            { key: 'color_bw', label: 'Color/ B&W' },
            { key: 'toner_cartiage', label: 'Toner / Cartiage' },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'login_credentials', label: 'User/Password', secret: true, user_key: 'login_user', pass_key: 'login_password' },
            { key: 'last_repairing_date', label: 'Last Repairing Date' },
            { key: 'last_repairing_parts', label: 'Last Repairing Parts' },
            { key: 'new_purchase_parts', label: 'New Purchase Parts' },
            { key: 'last_repairing_cost', label: 'Last Repairing Cost' },
            { key: 'total_repairing_cost', label: 'Total Repairing Cost So far' },
            { key: 'repair_count', label: 'How many Times Repaired' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: false, network: true, auth: true, wireless: false, imaging: true, environment: false, maintenance: true, database: false, additional: true },
        form_labels: { Host_name: 'Printer Name' }
    },

    // ── 7. Photocopy Machine (06 Photocopy Machine.xlsx) ───────────────────
    'photocopier': {
        title: 'Photocopy Machine Master Ledger',
        fields: [
            { key: 'company', label: 'Company Code' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'sn', label: 'Serial No.' },
            { key: 'purbani_serial_number', label: 'Purbani Serial Number' },
            { key: 'device_type', label: 'Item Name' },
            { key: 'brand_model', label: 'Brand/Model' },
            { key: 'specification', label: 'Specification' },
            { key: 'installed_location', label: 'Installed Location' },
            { key: 'toner_cartiage', label: 'Toner Cartridge' },
            { key: 'last_repairing_date', label: 'Last Repairing Date' },
            { key: 'last_repairing_parts', label: 'Last Reparing Parts' },
            { key: 'new_purchase_parts', label: 'New Purchase Parts' },
            { key: 'last_repairing_cost', label: 'Last Repairing Cost' },
            { key: 'total_repairing_cost', label: 'Total Repairing Cost So far' },
            { key: 'repair_count', label: 'How many Times Repaired' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: false, network: false, auth: false, wireless: false, imaging: true, environment: false, maintenance: true, database: false, additional: true },
        form_labels: { Host_name: 'Machine Name' }
    },

    // ── 8. PABX / IP Phone (11 PABX EXTENSION & IP PHONE.xlsx) ──────────────
    'pabx': {
        title: 'PABX & IP Phone Master Directory',
        fields: [
            { key: 'sn', label: 'Sl No' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'existing_user', label: 'Name / User' },
            { key: 'existing_user_designation', label: 'Designation' },
            { key: 'pabx_no', label: 'Ext.No.' },
            { key: 'installed_location', label: 'Department / Location' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: false, user_alloc: true, network: true, auth: false, wireless: false, imaging: false, environment: false, maintenance: false, database: false, additional: true },
        form_labels: { Host_name: 'Device Name', pabx_no: 'Ext.No.' }
    }
};

// Aliases
EXCEL_CATEGORY_SCHEMAS['rf laptop']     = EXCEL_CATEGORY_SCHEMAS['laptop'];
EXCEL_CATEGORY_SCHEMAS['rf-laptop']     = EXCEL_CATEGORY_SCHEMAS['laptop'];
EXCEL_CATEGORY_SCHEMAS['desktop']       = EXCEL_CATEGORY_SCHEMAS['desktop-pc'];
EXCEL_CATEGORY_SCHEMAS['pc']            = EXCEL_CATEGORY_SCHEMAS['desktop-pc'];
EXCEL_CATEGORY_SCHEMAS['router and ap'] = EXCEL_CATEGORY_SCHEMAS['router & ap'];
EXCEL_CATEGORY_SCHEMAS['photocopy machine'] = EXCEL_CATEGORY_SCHEMAS['photocopier'];
EXCEL_CATEGORY_SCHEMAS['ip phone']      = EXCEL_CATEGORY_SCHEMAS['pabx'];

function resolveCategorySchema(catName) {
    if (!catName) return null;
    const norm = catName.toLowerCase().trim();
    if (EXCEL_CATEGORY_SCHEMAS[norm]) return EXCEL_CATEGORY_SCHEMAS[norm];
    for (const [key, schema] of Object.entries(EXCEL_CATEGORY_SCHEMAS)) {
        if (norm.includes(key) || key.includes(norm)) return schema;
    }
    // Generic fallback for newly added categories from Manage Categories
    return {
        title: catName + ' Ledger',
        fields: [
            { key: 'company', label: 'Scope / Company' },
            { key: 'device_type', label: 'Category' },
            { key: 'unique_code', label: 'Unique Code' },
            { key: 'Host_name', label: 'Host / Device Name' },
            { key: 'brand_model', label: 'Brand / Model' },
            { key: 'purbani_serial_number', label: 'Purbani Serial No' },
            { key: 'sn', label: 'Hardware Serial No' },
            { key: 'ip_address', label: 'IP Address' },
            { key: 'installed_location', label: 'Installed Location' },
            { key: 'existing_user', label: 'Assigned User' },
            { key: 'present_condition', label: 'Present Condition' },
            { key: 'remarks', label: 'Comments' }
        ],
        form_sections: { identity: true, hardware: true, user_alloc: true, network: true, auth: true, wireless: true, imaging: false, environment: true, maintenance: true, database: false, additional: true },
        form_labels: { Host_name: 'Device Name' }
    };
}

/**
 * Switch Category View from Filter Pills or Dropdowns
 */
function switchCategoryView(catName, pillBtn) {
    CURRENT_CATEGORY = catName || '';

    // Update pills active state
    document.querySelectorAll('.cat-pill').forEach(p => p.classList.remove('active'));
    if (pillBtn) {
        pillBtn.classList.add('active');
    } else {
        const foundPill = Array.from(document.querySelectorAll('.cat-pill')).find(p => p.textContent.trim().toLowerCase().includes(catName.toLowerCase()));
        if (foundPill) foundPill.classList.add('active');
    }

    // Update category filter dropdown
    const filterDrop = document.getElementById('tableTypeFilter');
    if (filterDrop) filterDrop.value = catName;

    // Update title code badge
    const badgeEl = document.getElementById('tableTitleCodeBadge');
    if (badgeEl) {
        if (catName) {
            const codes = getCategoryApplicableCodes(catName);
            badgeEl.innerHTML = codes.length ? `<span class="badge badge-stripe badge-stripe-blue ms-1 font-mono" style="font-size:11px;">Code: ${escapeHtml(codes.join(', '))}</span>` : '';
        } else {
            badgeEl.innerHTML = '';
        }
    }

    // Dynamically re-render the Ledger Table based on the selected Product
    renderDynamicLedgerTable();
}

function switchCategoryDropdown(catName) {
    switchCategoryView(catName, null);
}

// ── Two-Pane Modal Section Navigation ─────────────────────────────────────────
let currentModalSection = 'identity';

const MODAL_SECTION_TITLES = {
    identity: 'Asset Identification',
    hardware: 'Hardware Specifications',
    user_alloc: 'User Allocation',
    network: 'Network Configuration',
    auth: 'Credentials & Passwords',
    wireless: 'Wireless Network',
    imaging: 'Imaging & Software',
    environment: 'Environmental Specs',
    maintenance: 'Maintenance & Service',
    database: 'Database Engine',
    additional: 'Comments & Custom Attributes'
};

function switchModalSection(secKey) {
    const secKeys = ['identity', 'hardware', 'user_alloc', 'network', 'auth', 'wireless', 'imaging', 'environment', 'maintenance', 'database', 'additional'];
    const catSelect = document.getElementById('modal_device_type');
    const catName = catSelect ? catSelect.value : (CURRENT_CATEGORY || 'Server');
    const schema = resolveCategorySchema(catName);

    const visibleSecs = secKeys.filter(s => !schema || !schema.form_sections || schema.form_sections[s] !== false);

    if (!visibleSecs.includes(secKey)) {
        secKey = visibleSecs.length > 0 ? visibleSecs[0] : 'identity';
    }
    currentModalSection = secKey;

    // 1. Update Sidebar Nav Items
    document.querySelectorAll('.nav-sidebar-item').forEach(item => {
        if (item.dataset.sec === secKey) {
            item.classList.add('active');
        } else {
            item.classList.remove('active');
        }
    });

    // 2. Update Content Panes
    document.querySelectorAll('.section-pane').forEach(pane => {
        if (pane.dataset.sec === secKey) {
            pane.classList.add('active-section-pane');
        } else {
            pane.classList.remove('active-section-pane');
        }
    });

    // 3. Update Bottom Navigation Controls
    const currIdx = visibleSecs.indexOf(secKey);
    const totalVisible = visibleSecs.length;

    const ind = document.getElementById('currentSectionIndicator');
    const prevBtn = document.getElementById('btnPrevSection');
    const nextBtn = document.getElementById('btnNextSection');

    if (ind) {
        ind.innerHTML = `<strong>Section ${currIdx + 1} of ${totalVisible}:</strong> <span class="text-dark">${MODAL_SECTION_TITLES[secKey] || secKey}</span>`;
    }

    if (prevBtn) {
        prevBtn.disabled = (currIdx <= 0);
    }

    if (nextBtn) {
        if (currIdx < totalVisible - 1) {
            const nextKey = visibleSecs[currIdx + 1];
            nextBtn.innerHTML = `Next: ${MODAL_SECTION_TITLES[nextKey] || 'Section'} <i class="fas fa-chevron-right ms-1"></i>`;
        } else {
            nextBtn.innerHTML = `<i class="fas fa-check-double me-1"></i> Review & Save`;
        }
    }

    // 4. Scroll content pane to top
    const pane = document.getElementById('modalContentPane');
    if (pane) pane.scrollTop = 0;
}

function navigateSection(delta) {
    const secKeys = ['identity', 'hardware', 'user_alloc', 'network', 'auth', 'wireless', 'imaging', 'environment', 'maintenance', 'database', 'additional'];
    const catSelect = document.getElementById('modal_device_type');
    const catName = catSelect ? catSelect.value : (CURRENT_CATEGORY || 'Server');
    const schema = resolveCategorySchema(catName);
    const visibleSecs = secKeys.filter(s => !schema || !schema.form_sections || schema.form_sections[s] !== false);

    const currIdx = visibleSecs.indexOf(currentModalSection);
    const targetIdx = currIdx + delta;

    if (targetIdx >= 0 && targetIdx < visibleSecs.length) {
        switchModalSection(visibleSecs[targetIdx]);
    } else if (targetIdx >= visibleSecs.length) {
        // If user clicks "Review & Save" when at the last section, focus save button
        const saveBtn = document.getElementById('btnSaveAsset');
        if (saveBtn) {
            saveBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
            saveBtn.focus();
        }
    }
}

/**
 * Adapt Form Cards & Labels dynamically for the Modal
 */
function adaptProductFields(catName, context) {
    const prefix = 'modal_';
    const schema = resolveCategorySchema(catName);
    if (!schema) return;

    if (context === 'modal') {
        assignCategoryUniqueCode(catName);
    }

    // Toggle Sidebar Nav Items & Mark Cards based on Excel Category Schema
    const secKeys = ['identity', 'hardware', 'user_alloc', 'network', 'auth', 'wireless', 'imaging', 'environment', 'maintenance', 'database', 'additional'];
    secKeys.forEach(s => {
        const isSecActive = !schema.form_sections || schema.form_sections[s] !== false;

        const navItem = document.querySelector(`.nav-sidebar-item[data-sec="${s}"]`);
        if (navItem) {
            navItem.style.display = isSecActive ? 'flex' : 'none';
        }

        const el = document.getElementById(prefix + 'card_' + s);
        if (el) {
            el.dataset.schemaActive = isSecActive ? '1' : '0';
        }
    });

    // Ensure active section is valid for this schema
    const visibleSecs = secKeys.filter(s => !schema.form_sections || schema.form_sections[s] !== false);
    if (!visibleSecs.includes(currentModalSection)) {
        switchModalSection(visibleSecs[0] || 'identity');
    } else {
        switchModalSection(currentModalSection);
    }

    // Adapt specific labels
    if (schema.form_labels) {
        for (const [fKey, labelText] of Object.entries(schema.form_labels)) {
            const lbl = document.getElementById(prefix + 'lbl_' + fKey);
            if (lbl) lbl.textContent = labelText;
        }
    }

    updateAllFieldFillStates();
}

/**
 * RENDER DYNAMIC LEDGER TABLE
 * If a category is selected: Render the EXACT columns from that Excel workbook.
 * If 'All Categories' is selected: Render the unified master overview.
 */
function renderDynamicLedgerTable() {
    const thead = document.getElementById('ledgerThead');
    const tbody = document.getElementById('ledgerTbody');
    const title = document.getElementById('tableTitleCategory');
    const cntBadge = document.getElementById('tableRecordCount');

    // Filter records
    const searchVal  = document.getElementById('tableQuickSearch')?.value.toLowerCase().trim() || '';
    const compVal    = document.getElementById('tableCompanyFilter')?.value.toLowerCase().trim() || '';

    const filtered = ALL_RECORDS.filter(r => {
        const matchCat  = !CURRENT_CATEGORY || (r.device_type || '').toLowerCase() === CURRENT_CATEGORY.toLowerCase();
        const matchComp = !compVal || (r.company || '').toLowerCase() === compVal;
        const rowStr    = Object.values(r).join(' ').toLowerCase();
        const matchSearch = !searchVal || rowStr.includes(searchVal);
        return matchCat && matchComp && matchSearch;
    });

    cntBadge.textContent = filtered.length + ' Assets';

    // ── CASE A: CATEGORY SELECTED (EXACT EXCEL COLUMNS) ────────────────────────
    if (CURRENT_CATEGORY) {
        const schema = resolveCategorySchema(CURRENT_CATEGORY);
        title.textContent = schema.title || (CURRENT_CATEGORY + ' Master Ledger');

        // Build <thead> with exact Excel columns
        let thHtml = '<tr><th>#</th>';
        schema.fields.forEach(f => {
            thHtml += `<th>${escapeHtml(f.label)}</th>`;
        });
        thHtml += '<th class="text-end">Actions</th></tr>';
        thead.innerHTML = thHtml;

        // Build <tbody>
        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${schema.fields.length + 2}" class="text-center py-5 text-muted">
                <i class="fas fa-folder-open fa-2x mb-2 d-block opacity-25"></i>
                No ${escapeHtml(CURRENT_CATEGORY)} records logged yet in this scope.
            </td></tr>`;
            return;
        }

        let tbHtml = '';
        filtered.forEach(r => {
            tbHtml += `<tr><td class="font-mono text-muted" style="font-size:11px;">${r.id}</td>`;

            schema.fields.forEach(f => {
                // Special handling for credentials
                if (f.key === 'login_credentials') {
                    const u = r[f.user_key] || '';
                    const p = r[f.pass_key] || '';
                    if (u || p) {
                        tbHtml += `<td>
                            <span class="font-mono text-muted">${escapeHtml(u)}:</span>
                            ${p ? `<span class="masked-secret" data-secret="${escapeHtml(p)}">
                                <span class="secret-dots">••••••••</span>
                                <button type="button" class="btn-secret-toggle" onclick="toggleSecret(this)" title="Reveal Pass"><i class="fas fa-eye"></i></button>
                            </span>` : ''}
                        </td>`;
                    } else {
                        tbHtml += '<td><span class="text-muted">—</span></td>';
                    }
                } else if (f.secret) {
                    const val = r[f.key] || '';
                    if (val) {
                        tbHtml += `<td>
                            <span class="masked-secret" data-secret="${escapeHtml(val)}">
                                <span class="secret-dots">••••••••</span>
                                <button type="button" class="btn-secret-toggle" onclick="toggleSecret(this)" title="Reveal"><i class="fas fa-eye"></i></button>
                            </span>
                        </td>`;
                    } else {
                        tbHtml += '<td><span class="text-muted">—</span></td>';
                    }
                } else if (f.key === 'unique_code') {
                    const val = r[f.key] || getCategoryDefaultUniqueCode(r.device_type || CURRENT_CATEGORY);
                    tbHtml += `<td><span class="badge bg-light text-primary border font-mono" style="font-size:11px; font-weight:700;">${escapeHtml(val || '—')}</span></td>`;
                } else if (f.key === 'ip_address') {
                    const val = r[f.key] || '';
                    tbHtml += `<td>${val ? `<span class="badge badge-stripe badge-stripe-green font-mono">${escapeHtml(val)}</span>` : '<span class="text-muted">—</span>'}</td>`;
                } else if (f.key === 'present_condition') {
                    const val = r[f.key] || 'Running';
                    const bg  = (val.toLowerCase().includes('run') || val.toLowerCase().includes('act')) ? 'badge-stripe-green' : 'badge-stripe-amber';
                    tbHtml += `<td><span class="badge badge-stripe ${bg}">${escapeHtml(val)}</span></td>`;
                } else {
                    const val = r[f.key];
                    tbHtml += `<td class="text-trunc-cell" title="${escapeHtml(val || '')}">${escapeHtml(val || '—')}</td>`;
                }
            });

            // Actions column
            tbHtml += `<td class="text-end">
                <div class="d-inline-flex gap-1">
                    <button type="button" class="btn-table-action" title="View Full Profile" onclick='openViewModal(${JSON.stringify(r)})'><i class="fas fa-eye text-primary"></i></button>
                    <button type="button" class="btn-table-action" title="Edit Record" onclick='openEditModal(${JSON.stringify(r)})'><i class="fas fa-pen"></i></button>
                    <button type="button" class="btn-table-action" title="Duplicate Record" onclick='duplicateRow(${JSON.stringify(r)})'><i class="fas fa-copy"></i></button>
                    <a href="?delete_id=${r.id}" class="btn-table-action delete" title="Delete" onclick="return confirm('Delete record #${r.id}?');"><i class="fas fa-trash"></i></a>
                </div>
            </td></tr>`;
        });

        tbody.innerHTML = tbHtml;

    // ── CASE B: ALL CATEGORIES (MASTER OVERVIEW) ──────────────────────────────
    } else {
        title.textContent = 'Infrastructure Ledger (All Categories)';
        thead.innerHTML = `<tr>
            <th>#</th>
            <th>Scope</th>
            <th>Category</th>
            <th>Unique Code</th>
            <th>Host / Asset Name</th>
            <th>Brand / Model</th>
            <th>IP Address</th>
            <th>Location / Ext</th>
            <th>Assigned User</th>
            <th>Serial / Purbani No.</th>
            <th>Credentials</th>
            <th>Condition</th>
            <th class="text-end">Actions</th>
        </tr>`;

        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="13" class="text-center py-5 text-muted">
                <i class="fas fa-server fa-2x mb-2 d-block opacity-25"></i> No assets found.
            </td></tr>`;
            return;
        }

        let tbHtml = '';
        filtered.forEach(r => {
            const cond = r.present_condition || 'Running';
            const condBg = (cond.toLowerCase().includes('run') || cond.toLowerCase().includes('act')) ? 'badge-stripe-green' : 'badge-stripe-amber';
            const uCode = r.unique_code || getCategoryDefaultUniqueCode(r.device_type || '');

            tbHtml += `<tr>
                <td class="font-mono text-muted" style="font-size:11px;">${r.id}</td>
                <td class="fw-semibold text-dark">${escapeHtml(r.company || '')}</td>
                <td><span class="badge badge-stripe badge-stripe-blue">${escapeHtml(r.device_type || '')}</span></td>
                <td><span class="badge bg-light text-primary border font-mono" style="font-size:11px; font-weight:700;">${escapeHtml(uCode || '—')}</span></td>
                <td class="fw-bold font-mono">${escapeHtml(r.Host_name || r.brand_model || 'Asset #' + r.id)}</td>
                <td class="text-trunc-cell" title="${escapeHtml(r.brand_model || '')}">${escapeHtml(r.brand_model || '—')}</td>
                <td>${r.ip_address ? `<span class="badge badge-stripe badge-stripe-green font-mono">${escapeHtml(r.ip_address)}</span>` : '<span class="text-muted">—</span>'}</td>
                <td>${escapeHtml(r.installed_location || (r.pabx_no ? 'Ext: ' + r.pabx_no : '—'))}</td>
                <td>${r.existing_user ? `<span class="fw-semibold text-dark">${escapeHtml(r.existing_user)}</span>` : '<span class="text-muted">—</span>'}</td>
                <td class="font-mono text-muted" style="font-size:11px;">${escapeHtml(r.purbani_serial_number || r.sn || '—')}</td>
                <td>
                    ${r.login_user || r.login_password ? `
                        <div class="d-inline-flex align-items-center gap-1">
                            <span class="font-mono text-muted">${escapeHtml(r.login_user || 'user')}:</span>
                            ${r.login_password ? `
                                <span class="masked-secret" data-secret="${escapeHtml(r.login_password)}">
                                    <span class="secret-dots">••••••••</span>
                                    <button type="button" class="btn-secret-toggle" onclick="toggleSecret(this)"><i class="fas fa-eye"></i></button>
                                </span>` : ''}
                        </div>` : '<span class="text-muted">—</span>'}
                </td>
                <td><span class="badge badge-stripe ${condBg}">${escapeHtml(cond)}</span></td>
                <td class="text-end">
                    <div class="d-inline-flex gap-1">
                        <button type="button" class="btn-table-action" title="View Details" onclick='openViewModal(${JSON.stringify(r)})'><i class="fas fa-eye text-primary"></i></button>
                        <button type="button" class="btn-table-action" title="Edit" onclick='openEditModal(${JSON.stringify(r)})'><i class="fas fa-pen"></i></button>
                        <button type="button" class="btn-table-action" title="Duplicate" onclick='duplicateRow(${JSON.stringify(r)})'><i class="fas fa-copy"></i></button>
                        <a href="?delete_id=${r.id}" class="btn-table-action delete" title="Delete" onclick="return confirm('Delete asset #${r.id}?');"><i class="fas fa-trash"></i></a>
                    </div>
                </td>
            </tr>`;
        });
        tbody.innerHTML = tbHtml;
    }
}

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// ── Masked Secret Password Toggles ─────────────────────────────────────────────
function togglePassword(inputId, spanEl) {
    const input = document.getElementById(inputId);
    const icon  = spanEl.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

function toggleSecret(btn) {
    const wrap     = btn.closest('.masked-secret');
    const dotsSpan = wrap.querySelector('.secret-dots');
    const secret   = wrap.dataset.secret;
    const icon     = btn.querySelector('i');
    if (dotsSpan.textContent.trim() === '••••••••') {
        dotsSpan.textContent = secret;
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        dotsSpan.textContent = '••••••••';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

// ── Quick View Modal ───────────────────────────────────────────────────────────
function openViewModal(data) {
    document.getElementById('viewBadge').textContent = (data.device_type || 'Asset') + ' #' + data.id;

    const sections = [
        {
            title: '1. Identification & Model',
            icon: 'fas fa-id-card',
            fields: [
                ['Company Code', data.company],
                ['Unique Code', data.unique_code],
                ['Category (Item Name)', data.device_type],
                ['Host / PC Name', data.Host_name],
                ['Brand / Model', data.brand_model],
                ['Purbani Serial Number', data.purbani_serial_number],
                ['Serial Number (SN)', data.sn],
                ['Specification', data.specification],
                ['Installed Location', data.installed_location],
                ['Present Condition', data.present_condition],
                ['Used For (Services)', data.installed_services],
                ['Rack Number', data.rack_number]
            ]
        },
        {
            title: '2. Hardware Specifications',
            icon: 'fas fa-microchip',
            fields: [
                ['Processor', data.processor],
                ['RAM (GB)', data.ram],
                ['Motherboard', data.motherboard],
                ['SSD', data.ssd],
                ['M.2 NVMe', data.nv],
                ['Hard Disk (HDD)', data.hdd],
                ['Display Size inch.', data.display_size]
            ]
        },
        {
            title: '3. User Allocation & Assignment',
            icon: 'fas fa-user-check',
            fields: [
                ['Existing User Name', data.existing_user],
                ['Existing Employee ID', data.existing_user_id],
                ['Designation', data.existing_user_designation],
                ['Department', data.existing_dept],
                ['Section', data.existing_section],
                ['Existing User Company', data.existing_company],
                ['Assign Date', data.assign_date],
                ['Installation Date', data.installation_date],
                ['PABX No. / Ext.No.', data.pabx_no]
            ]
        },
        {
            title: '4. Network & Connectivity',
            icon: 'fas fa-network-wired',
            fields: [
                ['IP Address', data.ip_address],
                ['Mac Address (Lan & Wifi)', data.mac_address],
                ['Gateway', data.gateway],
                ['Login URL', data.login_url],
                ['HTTP Port', data.login_port],
                ['SSH Port', data.ssh_port],
                ['Other Port', data.other_device_port],
                ['P2P Cloud UID', data.p2p]
            ]
        },
        {
            title: '5. Security Credentials',
            icon: 'fas fa-key',
            fields: [
                ['Login User', data.login_user],
                ['Login Password', data.login_password ? '•••••••• (' + data.login_password + ')' : '—'],
                ['VNC Pass', data.vnc_password ? '•••••••• (' + data.vnc_password + ')' : '—'],
                ['DB User', data.db_user],
                ['DB Password', data.db_password ? '•••••••• (' + data.db_password + ')' : '—'],
                ['DB Version', data.db_version]
            ]
        },
        {
            title: '6. Wireless (Router & AP)',
            icon: 'fas fa-wifi',
            fields: [
                ['Mode', data.wifi_mode],
                ['SSID 2.4 Ghz', data.wifi_ssid],
                ['2.4 Ghz Password', data.ssid_password ? '•••••••• (' + data.ssid_password + ')' : '—'],
                ['SSID 5 Ghz', data.wifi_ssid_5g],
                ['5 Ghz Password', data.ssid_password_5g ? '•••••••• (' + data.ssid_password_5g + ')' : '—']
            ]
        },
        {
            title: '7. Imaging, Environment & Maintenance',
            icon: 'fas fa-tools',
            fields: [
                ['Printer Type', data.printer_type],
                ['Color/ B&W', data.color_bw],
                ['Toner / Cartiage', data.toner_cartiage],
                ['OS Version', data.os_version],
                ['Antivirus (Yes/No)', data.antivirus],
                ['UrBackup(Status)', data.urbackup_status],
                ['Local Printer (Yes/No)', data.local_printer],
                ['UPS (Yes/No)', data.ups],
                ['Last Repairing Date', data.last_repairing_date],
                ['Last Repairing Parts', data.last_repairing_parts],
                ['New Purchase Parts', data.new_purchase_parts],
                ['Last Repairing Cost', data.last_repairing_cost ? 'Tk ' + data.last_repairing_cost : '—'],
                ['Total Repairing Cost So far', data.total_repairing_cost ? 'Tk ' + data.total_repairing_cost : '—'],
                ['How many Times Repaired', data.repair_count],
                ['Replacement Cost', data.replacement_cost ? 'Tk ' + data.replacement_cost : '—'],
                ['Replacement History', data.h_w_replace_history],
                ['Servicing Date', data.servicing_date],
                ['Comments', data.remarks]
            ]
        }
    ];

    let html = '';
    sections.forEach(sec => {
        const active = sec.fields.filter(f => f[1] !== null && f[1] !== undefined && f[1] !== '' && f[1] !== '—');
        if (active.length > 0) {
            html += `<div class="field-card">
                <div class="field-card-title"><i class="${sec.icon}"></i> ${sec.title}</div>
                <div class="detail-grid">`;
            active.forEach(([lbl, val]) => {
                html += `<div class="detail-item"><div class="detail-label">${lbl}</div><div class="detail-value font-mono">${String(val)}</div></div>`;
            });
            html += `</div></div>`;
        }
    });

    document.getElementById('viewModalBody').innerHTML = html || '<p class="text-muted text-center py-4">No attributes recorded.</p>';
    document.getElementById('viewModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeViewModal() {
    document.getElementById('viewModalOverlay').classList.remove('active');
    document.body.style.overflow = '';
}

// ── Form Field Fill State Tracking ──────────────────────────────────────────
function isValueFilled(val) {
    if (val === null || val === undefined) return false;
    const str = String(val).trim();
    return str !== '' && str !== 'Select Option' && str !== 'Select Company' && str !== 'Select Product Category';
}

function updateFieldFillState(input) {
    if (!input || input.type === 'hidden' || input.type === 'button' || input.type === 'submit') return;
    const isFilled = isValueFilled(input.value);

    if (isFilled) {
        input.classList.add('is-filled');
    } else {
        input.classList.remove('is-filled');
    }

    const container = input.closest('[class*="col-"]') || input.parentElement;
    if (container) {
        const inputsInContainer = Array.from(container.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea'));
        const anyFilled = inputsInContainer.some(el => isValueFilled(el.value));
        if (anyFilled) {
            container.classList.add('has-filled-field');
        } else {
            container.classList.remove('has-filled-field');
        }
    }
}

function updateAllFieldFillStates() {
    const form = document.getElementById('editModalForm');
    if (!form) return;
    const inputs = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea');
    let filledCount = 0;
    const secCounts = {};

    inputs.forEach(input => {
        const card = input.closest('.field-card');
        const isSchemaActive = !card || card.dataset.schemaActive !== '0';
        const isFilled = isValueFilled(input.value);

        if (isFilled) {
            input.classList.add('is-filled');
        } else {
            input.classList.remove('is-filled');
        }

        const container = input.closest('[class*="col-"]') || input.parentElement;
        if (container) {
            const inputsInContainer = Array.from(container.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea'));
            const anyFilled = inputsInContainer.some(el => isValueFilled(el.value));
            if (anyFilled) {
                container.classList.add('has-filled-field');
            } else {
                container.classList.remove('has-filled-field');
            }
        }

        if (isSchemaActive && isFilled) {
            filledCount++;
            if (card) {
                const sec = card.dataset.sec || (card.id ? card.id.replace('modal_card_', '') : '');
                if (sec) {
                    secCounts[sec] = (secCounts[sec] || 0) + 1;
                }
            }
        }
    });

    // Update section card header badges
    const allCards = form.querySelectorAll('.field-card');
    allCards.forEach(card => {
        const sec = card.dataset.sec || (card.id ? card.id.replace('modal_card_', '') : '');
        const titleEl = card.querySelector('.field-card-title');
        if (!titleEl) return;
        let badge = titleEl.querySelector('.sec-filled-badge');
        const c = secCounts[sec] || 0;
        if (c > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-auto py-1 px-2 font-mono sec-filled-badge';
                badge.style.fontSize = '11px';
                titleEl.appendChild(badge);
            }
            badge.innerHTML = `<i class="fas fa-check-circle me-1"></i>${c} filled`;
            badge.style.display = 'inline-flex';
        } else if (badge) {
            badge.style.display = 'none';
        }
    });

    // Update Sidebar Navigation Badges
    const secKeys = ['identity', 'hardware', 'user_alloc', 'network', 'auth', 'wireless', 'imaging', 'environment', 'maintenance', 'database', 'additional'];
    secKeys.forEach(s => {
        const badgeEl = document.getElementById('navBadge_' + s);
        if (badgeEl) {
            const c = secCounts[s] || 0;
            if (c > 0) {
                badgeEl.innerHTML = `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size:9.5px; padding:1px 5px;"><i class="fas fa-check me-1"></i>${c}</span>`;
            } else {
                badgeEl.innerHTML = `<i class="far fa-circle text-muted" style="font-size:8.5px; opacity:0.4;"></i>`;
            }
        }
    });

    const badge = document.getElementById('modalFilledCount');
    const badgeNum = document.getElementById('filledCountNum');
    if (badge) {
        if (badgeNum) badgeNum.textContent = filledCount;
        if (filledCount > 0) {
            badge.style.display = 'inline-flex';
        } else {
            badge.style.display = 'none';
        }
    }
}

// ── Draggable & Resizable Modal Controller ────────────────────────────────────
let modalDragState = {
    isDragging: false,
    startX: 0,
    startY: 0,
    startLeft: 0,
    startTop: 0
};

let modalResizeState = {
    isResizing: false,
    startX: 0,
    startY: 0,
    startWidth: 0,
    startHeight: 0
};

let modalPreMaxBounds = null;

function initDraggableAndResizableModal() {
    const modal = document.getElementById('editModalContainer');
    const header = document.getElementById('editModalHeader');
    const resizer = document.getElementById('editModalResizeHandle');
    if (!modal || !header) return;

    // Header drag to move
    header.addEventListener('mousedown', function(e) {
        if (modal.classList.contains('maximized')) return;
        if (e.target.closest('button') || e.target.closest('input') || e.target.closest('select') || e.target.closest('a') || e.target.closest('.badge')) {
            return;
        }

        modalDragState.isDragging = true;
        modalDragState.startX = e.clientX;
        modalDragState.startY = e.clientY;
        modalDragState.startLeft = modal.offsetLeft;
        modalDragState.startTop = modal.offsetTop;

        document.body.style.userSelect = 'none';

        function onMouseMove(ev) {
            if (!modalDragState.isDragging) return;
            const dx = ev.clientX - modalDragState.startX;
            const dy = ev.clientY - modalDragState.startY;

            const maxLeft = Math.max(0, window.innerWidth - modal.offsetWidth);
            const maxTop = Math.max(0, window.innerHeight - modal.offsetHeight);

            const newLeft = Math.min(Math.max(0, modalDragState.startLeft + dx), maxLeft);
            const newTop = Math.min(Math.max(0, modalDragState.startTop + dy), maxTop);

            modal.style.left = newLeft + 'px';
            modal.style.top = newTop + 'px';
        }

        function onMouseUp() {
            modalDragState.isDragging = false;
            document.body.style.userSelect = '';
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
        }

        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
    });

    // Custom corner handle drag to resize
    if (resizer) {
        resizer.addEventListener('mousedown', function(e) {
            if (modal.classList.contains('maximized')) return;
            e.preventDefault();
            e.stopPropagation();

            modalResizeState.isResizing = true;
            modalResizeState.startX = e.clientX;
            modalResizeState.startY = e.clientY;
            modalResizeState.startWidth = modal.offsetWidth;
            modalResizeState.startHeight = modal.offsetHeight;

            document.body.style.userSelect = 'none';

            function onMouseMove(ev) {
                if (!modalResizeState.isResizing) return;
                const dx = ev.clientX - modalResizeState.startX;
                const dy = ev.clientY - modalResizeState.startY;

                const minW = 420;
                const minH = 320;
                const maxW = Math.max(minW, window.innerWidth - modal.offsetLeft - 15);
                const maxH = Math.max(minH, window.innerHeight - modal.offsetTop - 15);

                const newW = Math.min(Math.max(minW, modalResizeState.startWidth + dx), maxW);
                const newH = Math.min(Math.max(minH, modalResizeState.startHeight + dy), maxH);

                modal.style.width = newW + 'px';
                modal.style.height = newH + 'px';
            }

            function onMouseUp() {
                modalResizeState.isResizing = false;
                document.body.style.userSelect = '';
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('mouseup', onMouseUp);
            }

            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
        });
    }
}

function toggleMaximizeEditModal() {
    const modal = document.getElementById('editModalContainer');
    const icon = document.getElementById('maximizeIcon');
    if (!modal) return;

    if (modal.classList.contains('maximized')) {
        modal.classList.remove('maximized');
        if (icon) {
            icon.classList.replace('fa-compress', 'fa-expand');
        }
        if (modalPreMaxBounds) {
            modal.style.left = modalPreMaxBounds.left;
            modal.style.top = modalPreMaxBounds.top;
            modal.style.width = modalPreMaxBounds.width;
            modal.style.height = modalPreMaxBounds.height;
        }
    } else {
        modalPreMaxBounds = {
            left: modal.style.left || modal.offsetLeft + 'px',
            top: modal.style.top || modal.offsetTop + 'px',
            width: modal.style.width || modal.offsetWidth + 'px',
            height: modal.style.height || modal.offsetHeight + 'px'
        };
        modal.classList.add('maximized');
        if (icon) {
            icon.classList.replace('fa-expand', 'fa-compress');
        }
    }
}

function centerAndResetEditModal() {
    const modal = document.getElementById('editModalContainer');
    if (!modal) return;

    modal.classList.remove('maximized');
    const icon = document.getElementById('maximizeIcon');
    if (icon) icon.classList.replace('fa-compress', 'fa-expand');

    const ww = window.innerWidth;
    const wh = window.innerHeight;

    const targetW = Math.min(920, Math.floor(ww * 0.85));
    const targetH = Math.min(680, Math.floor(wh * 0.80));
    const targetL = Math.max(10, Math.floor((ww - targetW) / 2));
    const targetT = Math.max(10, Math.floor((wh - targetH) / 2));

    modal.style.width = targetW + 'px';
    modal.style.height = targetH + 'px';
    modal.style.left = targetL + 'px';
    modal.style.top = targetT + 'px';
    modal.style.margin = '0';
}

// ── In-Modal Dynamic Custom Column Module ──────────────────────────────────
function toggleModalColumnModule() {
    const card = document.getElementById('modalAddColumnCard');
    const btn = document.getElementById('btnToggleAddCol');
    if (!card) return;
    const isHidden = card.style.display === 'none' || !card.style.display;
    if (isHidden) {
        card.style.display = 'block';
        if (btn) btn.innerHTML = '<i class="fas fa-times me-1"></i> Close Column Module';
        const labelInput = document.getElementById('modal_new_cc_label');
        if (labelInput) labelInput.focus();
    } else {
        card.style.display = 'none';
        if (btn) btn.innerHTML = '<i class="fas fa-plus me-1"></i> Add Custom Column';
    }
}

function submitModalNewColumn() {
    const labelInput = document.getElementById('modal_new_cc_label');
    const typeSelect = document.getElementById('modal_new_cc_type');
    const secSelect  = document.getElementById('modal_new_cc_section');
    const feedback   = document.getElementById('modal_new_cc_msg');
    const btnSubmit  = document.getElementById('btnConfirmAddColumn');

    if (!labelInput || !labelInput.value.trim()) {
        if (feedback) {
            feedback.className = 'mt-2 small text-danger fw-bold';
            feedback.textContent = 'Please enter a column label.';
            feedback.style.display = 'block';
        }
        if (labelInput) labelInput.focus();
        return;
    }

    const label   = labelInput.value.trim();
    const type    = typeSelect ? typeSelect.value : 'text';
    const section = secSelect ? secSelect.value : 'additional';

    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding...';
    }
    if (feedback) {
        feedback.className = 'mt-2 small text-primary';
        feedback.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding column to database...';
        feedback.style.display = 'block';
    }

    const formData = new FormData();
    formData.append('cc_action', 'add_column');
    formData.append('cc_label', label);
    formData.append('cc_type', type);
    formData.append('cc_section', section);
    formData.append('ajax', '1');

    fetch('system_info.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fas fa-plus me-1"></i> Add';
        }
        if (res.success || res.status === 'success') {
            const colName = res.column_name;
            const inputType = type === 'number' ? 'number' : (type === 'date' ? 'date' : 'text');
            const stepAttr = type === 'number' ? 'step="any"' : '';

            // Find target section card
            const targetCard = document.getElementById('modal_card_' + section);
            let row = targetCard ? targetCard.querySelector('.row') : null;
            if (!row) {
                row = document.querySelector('#modal_card_additional .row');
            }

            if (row) {
                const colDiv = document.createElement('div');
                colDiv.className = (section === 'hardware' || section === 'wireless' || section === 'maintenance') ? 'col-sm-3' : (section === 'additional' ? 'col-sm-6' : 'col-sm-4');
                colDiv.id = 'modal_f_' + colName;
                colDiv.innerHTML = `
                    <label class="form-label" for="modal_${escapeHtml(colName)}">${escapeHtml(label)} <span class="badge bg-light text-primary border font-mono ms-1" style="font-size:9px;">custom</span></label>
                    <input type="${inputType}" ${stepAttr} name="${escapeHtml(colName)}" id="modal_${escapeHtml(colName)}" class="form-control" />
                `;

                row.appendChild(colDiv);
                allInputFields.push(colName);

                switchModalSection(section);

                const newInput = document.getElementById('modal_' + colName);
                if (newInput) {
                    newInput.addEventListener('input', () => {
                        updateFieldFillState(newInput);
                        updateAllFieldFillStates();
                    });
                    newInput.addEventListener('change', () => {
                        updateFieldFillState(newInput);
                        updateAllFieldFillStates();
                    });
                    newInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    newInput.focus();
                }
            }

            if (feedback) {
                feedback.className = 'mt-2 small text-success fw-bold';
                feedback.innerHTML = `<i class="fas fa-check-circle me-1"></i> Column "<strong>${escapeHtml(label)}</strong>" successfully added!`;
                feedback.style.display = 'block';
            }
            labelInput.value = '';

            setTimeout(() => {
                toggleModalColumnModule();
                if (feedback) {
                    feedback.style.display = 'none';
                    feedback.innerHTML = '';
                }
            }, 1500);

        } else {
            if (feedback) {
                feedback.className = 'mt-2 small text-danger fw-bold';
                feedback.textContent = res.message || 'Failed to add column.';
                feedback.style.display = 'block';
            }
        }
    })
    .catch(err => {
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fas fa-plus me-1"></i> Add';
        }
        if (feedback) {
            feedback.className = 'mt-2 small text-danger fw-bold';
            feedback.textContent = 'Server communication error while adding column.';
            feedback.style.display = 'block';
        }
    });
}

// ── Edit Modal ─────────────────────────────────────────────────────────────────
const allInputFields = [
    'company','unique_code','device_type','brand_model','specification','installed_services',
    'Host_name','os_version','ip_address','mac_address','gateway','login_url','login_port',
    'ssh_port','other_device_port','login_user','login_password','vnc_password','db_user',
    'db_password','db_version','wifi_ssid','ssid_password','wifi_ssid_5g','ssid_password_5g',
    'wifi_mode','installed_location','present_condition','p2p','sn','purbani_serial_number',
    'rack_number','motherboard','processor','ram','ssd','hdd','nv','display_size','existing_user',
    'existing_user_id','existing_dept','existing_section','existing_company','existing_user_designation',
    'assign_date','installation_date','antivirus','urbackup_status','local_printer','ups','pabx_no',
    'printer_type','color_bw','toner_cartiage','last_repairing_date','last_repairing_parts',
    'new_purchase_parts','last_repairing_cost','total_repairing_cost','replacement_cost',
    'h_w_replace_history','repair_count','servicing_date','others_info','remarks'
];

function openEditModal(data) {
    centerAndResetEditModal();
    document.getElementById('modal_id').value = data.id;

    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = (val !== null && val !== undefined) ? val : '';
    };

    allInputFields.forEach(f => setVal('modal_' + f, data[f]));

    <?php if (!$is_super_admin && !empty($user_factory)): ?>
    if (document.getElementById('modal_company')) {
        document.getElementById('modal_company').value = '<?= addslashes($user_factory) ?>';
    }
    <?php endif; ?>

    // Dynamic custom columns
    <?php foreach ($custom_cols as $cc): ?>
    setVal('modal_<?= $cc['column_name'] ?>', data['<?= $cc['column_name'] ?>']);
    <?php endforeach; ?>

    adaptProductFields(data.device_type || 'Server', 'modal');
    switchModalSection('identity');

    // Display unique code hints and preserve/auto-assign code
    if (!data.unique_code && data.device_type) {
        assignCategoryUniqueCode(data.device_type);
    } else {
        updateUniqueCodeHints(data.device_type || '', data.unique_code || '');
    }

    // Reset employee feedback
    const empFb = document.getElementById('modal_emp_feedback');
    if (empFb) { empFb.innerHTML = ''; empFb.style.display = 'none'; }

    document.getElementById('modalBadge').textContent = 'ID #' + data.id;
    document.getElementById('editModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
    setTimeout(updateAllFieldFillStates, 50);
}

function closeEditModal() {
    document.getElementById('editModalOverlay').classList.remove('active');
    document.body.style.overflow = '';
    const empFb = document.getElementById('modal_emp_feedback');
    if (empFb) { empFb.innerHTML = ''; empFb.style.display = 'none'; }
    const hintsEl = document.getElementById('modal_unique_code_hints');
    if (hintsEl) hintsEl.style.display = 'none';
    const addColCard = document.getElementById('modalAddColumnCard');
    if (addColCard) addColCard.style.display = 'none';
    const btnAddCol = document.getElementById('btnToggleAddCol');
    if (btnAddCol) btnAddCol.innerHTML = '<i class="fas fa-plus me-1"></i> Add Custom Column';
}

// ── Create & Duplicate Asset (Modal-Driven) ──────────────────────────────────
function openAddModal() {
    centerAndResetEditModal();
    const form = document.getElementById('editModalForm');
    if (form) form.reset();
    document.getElementById('modal_id').value = '';
    document.getElementById('modalBadge').textContent = 'New Asset';

    <?php if (!$is_super_admin && !empty($user_factory)): ?>
    const compSel = document.getElementById('modal_company');
    if (compSel) compSel.value = '<?= addslashes($user_factory) ?>';
    <?php endif; ?>

    const targetCat = CURRENT_CATEGORY || 'Server';
    const devSelect = document.getElementById('modal_device_type');
    if (devSelect) {
        devSelect.value = targetCat;
    }
    adaptProductFields(targetCat, 'modal');
    assignCategoryUniqueCode(targetCat);
    switchModalSection('identity');

    // Reset employee feedback
    const empFb = document.getElementById('modal_emp_feedback');
    if (empFb) { empFb.innerHTML = ''; empFb.style.display = 'none'; }

    document.getElementById('editModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
    setTimeout(updateAllFieldFillStates, 50);
}

function duplicateRow(data) {
    openEditModal(data);
    document.getElementById('modal_id').value = '';
    document.getElementById('modalBadge').textContent = 'Duplicate Asset (ID #' + data.id + ')';
    const host = document.getElementById('modal_Host_name');
    if (host && host.value) host.value = host.value + '-COPY';
    const sn = document.getElementById('modal_sn');
    if (sn) sn.value = '';
    const purb = document.getElementById('modal_purbani_serial_number');
    if (purb) purb.value = '';
    setTimeout(updateAllFieldFillStates, 50);
}

// ── Modal Backdrop Click Handlers ──────────────────────────────────────────────
['editModalOverlay', 'columnManagerModalOverlay', 'viewModalOverlay'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditModal();
                closeColumnManagerModal();
                closeViewModal();
            }
        });
    }
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeEditModal();
        closeColumnManagerModal();
        closeViewModal();
    }
});

function openColumnManagerModal() {
    document.getElementById('columnManagerModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeColumnManagerModal() {
    document.getElementById('columnManagerModalOverlay').classList.remove('active');
    document.body.style.overflow = '';
}

// ── Table Search Filter ────────────────────────────────────────────────────────
function filterLedgerTable() {
    renderDynamicLedgerTable();
}

function resetLedgerFilters() {
    document.getElementById('tableQuickSearch').value   = '';
    const compFilter = document.getElementById('tableCompanyFilter');
    if (compFilter) {
        if (compFilter.querySelector('option[value=""]')) {
            compFilter.value = '';
        } else if (compFilter.options.length > 0) {
            compFilter.selectedIndex = 0;
        }
    }
    document.getElementById('tableTypeFilter').value    = '';
    switchCategoryView('', null);
}

// ── Employee ID Auto-Fetch & Auto-Population ──────────────────────────────────
let empFetchTimer = null;

function fetchEmployeeDetails(empId) {
    empId = (empId || '').trim();
    const feedbackEl = document.getElementById('modal_emp_feedback');
    if (!empId) {
        if (feedbackEl) {
            feedbackEl.innerHTML = '';
            feedbackEl.style.display = 'none';
        }
        return;
    }

    if (feedbackEl) {
        feedbackEl.style.display = 'block';
        feedbackEl.innerHTML = '<span class="text-primary"><i class="fas fa-spinner fa-spin me-1"></i> Fetching employee info...</span>';
    }

    fetch('fetch_employee.php?emp_id=' + encodeURIComponent(empId))
        .then(response => response.json())
        .then(res => {
            if (res.status === 'success' && res.data) {
                const emp = res.data;
                const setVal = (id, val) => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.value = (val !== null && val !== undefined) ? val : '';
                        el.classList.add('is-valid');
                        setTimeout(() => el.classList.remove('is-valid'), 2000);
                    }
                };

                setVal('modal_existing_user', emp.name || '');
                setVal('modal_existing_user_designation', emp.designation || '');
                setVal('modal_existing_dept', emp.department || '');
                setVal('modal_existing_section', emp.section || '');
                setVal('modal_existing_company', emp.company || '');
                updateAllFieldFillStates();

                if (feedbackEl) {
                    const infoLabel = [emp.name, emp.designation, emp.department].filter(Boolean).join(' • ');
                    feedbackEl.innerHTML = `<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i> ${escapeHtml(infoLabel)}</span>`;
                }
            } else {
                if (feedbackEl) {
                    feedbackEl.innerHTML = `<span class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i> ${escapeHtml(res.message || 'Employee ID not found')}</span>`;
                }
            }
        })
        .catch(err => {
            if (feedbackEl) {
                feedbackEl.innerHTML = '<span class="text-danger"><i class="fas fa-times-circle me-1"></i> Error fetching employee</span>';
            }
        });
}

function initEmployeeAutofill() {
    const empInput = document.getElementById('modal_existing_user_id');
    const btnManual = document.getElementById('btnFetchEmpManual');
    
    if (empInput) {
        // Debounced input lookup
        empInput.addEventListener('input', function() {
            clearTimeout(empFetchTimer);
            const val = this.value.trim();
            if (val.length >= 3) {
                empFetchTimer = setTimeout(() => fetchEmployeeDetails(val), 350);
            }
        });

        // Instant fetch on change and blur
        empInput.addEventListener('change', function() {
            fetchEmployeeDetails(this.value.trim());
        });
        empInput.addEventListener('blur', function() {
            if (this.value.trim().length > 0) {
                fetchEmployeeDetails(this.value.trim());
            }
        });
    }

    if (btnManual) {
        btnManual.addEventListener('click', function() {
            if (empInput) {
                fetchEmployeeDetails(empInput.value.trim());
            }
        });
    }
}

// ── Block Form Submission on Enter Key & Enforce Explicit Button Click ────────
let isExplicitSubmit = false;

function initEnterKeyAndSubmitGuards() {
    const saveBtn = document.getElementById('btnSaveAsset') || document.querySelector('button[form="editModalForm"]');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            isExplicitSubmit = true;
        });
    }

    const editForm = document.getElementById('editModalForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            if (!isExplicitSubmit) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
            // Reset for next submit
            isExplicitSubmit = false;
        });
    }

    // Intercept Enter key across the document / forms
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            const target = e.target;
            // Allow Enter key in textareas for multi-line notes
            if (target && target.tagName === 'TEXTAREA') {
                return;
            }

            // If target is an input or select
            if (target && (target.tagName === 'INPUT' || target.tagName === 'SELECT')) {
                // If it is explicitly a submit button, allow it
                if (target.type === 'submit' || target.type === 'button') {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();

                // If user hit Enter on Employee ID input, trigger fetch immediately
                if (target.id === 'modal_existing_user_id') {
                    fetchEmployeeDetails(target.value);
                }

                // Advance focus to next visible field in the form
                const form = target.closest('form');
                if (form) {
                    const focusables = Array.from(form.querySelectorAll('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])'))
                        .filter(el => el.offsetParent !== null && el.tabIndex !== -1);
                    const idx = focusables.indexOf(target);
                    if (idx > -1 && idx < focusables.length - 1) {
                        focusables[idx + 1].focus();
                    }
                }
                return false;
            }
        }
    }, true);
}

// ── Initialization on Page Load ───────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    initEmployeeAutofill();
    initEnterKeyAndSubmitGuards();
    initDraggableAndResizableModal();
    renderDynamicLedgerTable();

    // Attach real-time field fill state listeners
    const editForm = document.getElementById('editModalForm');
    if (editForm) {
        ['input', 'change', 'keyup', 'paste'].forEach(evt => {
            editForm.addEventListener(evt, function(e) {
                updateFieldFillState(e.target);
                updateAllFieldFillStates();
            });
        });
    }
});
</script>
</body>
</html>
