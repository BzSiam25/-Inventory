<?php
require_once 'config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ensure_requisition_receiving_schema($pdo);

if (isset($_GET['action']) && $_GET['action'] == 'get_employee') {
    header('Content-Type: application/json');
    $emp_id = (int)$_GET['emp_id'];
    try {
        $stmt = $pdo->prepare("SELECT name, designation, department, section, company FROM employee_info WHERE emp_id = ?");
        $stmt->execute([$emp_id]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($emp) {
            echo json_encode(['status' => 'success', 'employee' => $emp]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_tracking_info') {
    header('Content-Type: application/json');
    $product_id = (int)($_GET['product_id'] ?? 0);
    $category_id = (int)($_GET['category_id'] ?? 0);
    if (function_exists('is_super_admin') && !is_super_admin()) {
        $company_code = function_exists('get_user_company') ? get_user_company() : 'HO';
    } else {
        $company_code = trim($_GET['company_code'] ?? 'HO');
    }
    $unique_id = trim($_GET['unique_id'] ?? '');
    
    $product = null;
    if ($product_id > 0) {
        $stmt = $pdo->prepare("SELECT tracking_type, category FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$product && ($category_id > 0 || !empty($unique_id))) {
        if ($category_id > 0) {
            $cat_stmt = $pdo->prepare("SELECT name, slug, short_name FROM categories WHERE id = ? LIMIT 1");
            $cat_stmt->execute([$category_id]);
        } else {
            $cat_stmt = $pdo->prepare("SELECT name, slug, short_name FROM categories WHERE short_name = ? LIMIT 1");
            $cat_stmt->execute([$unique_id]);
        }
        $c_info = $cat_stmt->fetch(PDO::FETCH_ASSOC);
        if ($c_info) {
            $product = [
                'category' => $c_info['name'],
                'tracking_type' => 'Serialized Asset'
            ];
        }
    }
    
    if ($product) {
        $category = $product['category'] ?? '';
        $tracking_type = $product['tracking_type'] ?? 'Quantity Only';
        $table = get_table_for_category($pdo, $category);
        $short_name = get_shortname_for_category($pdo, $category);
        
        $next_serial = function_exists('get_next_category_serial_no') 
            ? get_next_category_serial_no($pdo, $category, $company_code) 
            : 1;
        
        echo json_encode([
            'status' => 'success',
            'tracking_type' => $tracking_type,
            'category' => $category,
            'table' => $table,
            'short_name' => $short_name,
            'next_serial' => $next_serial
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Product or Category not found']);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_stock_in_category_details') {
    header('Content-Type: application/json');
    $category = trim($_GET['category'] ?? '');
    if (empty($category)) {
        echo json_encode(['status' => 'error', 'message' => 'Category parameter is required']);
        exit;
    }

    try {
        // Resolve category metadata
        $cat_stmt = $pdo->prepare("SELECT id, name, slug, short_name FROM categories WHERE slug = ? OR slug = ? OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = ? OR short_name = ? LIMIT 1");
        $norm_cat = strtolower(str_replace(['-', ' '], '_', $category));
        $cat_stmt->execute([$category, str_replace('_', '-', $category), $norm_cat, strtoupper($category)]);
        $cat_row = $cat_stmt->fetch(PDO::FETCH_ASSOC);

        $cat_name = $cat_row ? $cat_row['name'] : ucfirst(str_replace('_', ' ', $category));
        $cat_slug = $cat_row ? $cat_row['slug'] : $norm_cat;
        $short_name = $cat_row ? $cat_row['short_name'] : get_shortname_for_category($pdo, $category);

        $comp_condition  = "";
        $exec_params = [
            ':cat_name'      => $cat_name,
            ':cat_slug'      => $cat_slug,
            ':short_name'    => $short_name ?: '__NONE__',
            ':serial_prefix' => '%-' . ($short_name ?: '__NONE__') . '-%',
            ':cat_like'      => '%' . $cat_slug . '%',
            ':prod_like'     => '%' . $cat_slug . '%'
        ];

        // ── STRICT COMPANY ISOLATION ──────────────────────────────────────────────
        // Resolve the authenticated user's company from helpers or session directly.
        // Default assumption: NOT a super-admin (safe fallback).
        $is_sa_check     = function_exists('is_super_admin') ? is_super_admin() : false;
        $resolved_company = '';

        if (!$is_sa_check) {
            if (function_exists('get_user_company')) {
                $resolved_company = trim((string) get_user_company());
            }
            // Belt-and-braces: fall back to raw session if helper returned empty
            if ($resolved_company === '' && !empty($_SESSION['company'])) {
                $resolved_company = trim((string) $_SESSION['company']);
            }

            if ($resolved_company !== '') {
                // PRIMARY filter: company_code must match exactly.
                // SECONDARY fallback: consignee_company matches when company_code is
                // NULL or '' — covers legacy rows inserted before the column existed.
                // This is a strict AND around the whole category group, so STML/KSML
                // records can never appear in an HO user's modal regardless of serial tags.
                $comp_condition = "
                    AND (
                        s.company_code = :user_comp
                        OR (
                            (s.company_code IS NULL OR TRIM(s.company_code) = '')
                            AND s.consignee_company = :user_comp
                        )
                    )";
                $exec_params[':user_comp'] = $resolved_company;
            }
        }

        $sql = "
            SELECT
                s.id,
                s.product_id,
                s.company_code,
                s.consignee_company,
                s.unique_id,
                s.sl_no,
                s.purbani_serial_number,
                s.prd_serial_number,
                s.product_prd_serial_number,
                s.brand_model,
                s.specification,
                s.sr_date,
                s.challan_no,
                s.purchase_from,
                s.unit_price,
                s.total_cost,
                s.quantity,
                s.present_status,
                s.replacement_warranty,
                s.service_warranty,
                s.purchase_for_user,
                s.purchased_for_user_id,
                s.purchased_user_dept,
                s.purchased_user_designation,
                s.comments,
                s.created_at,
                s.requisition_id,
                s.requisition_item_id,
                s.details_status,
                p.product_name,
                p.category AS product_category,
                p.current_stock AS product_current_stock,
                doc.file_path,
                doc.original_file_name,
                doc.document_type
            FROM stock_in s
            LEFT JOIN products p ON s.product_id = p.id
            LEFT JOIN (
                SELECT stock_in_id, file_path, original_file_name, document_type
                FROM stock_in_documents
                WHERE status = 'active'
                GROUP BY stock_in_id
            ) doc ON s.id = doc.stock_in_id
            WHERE (
                LOWER(p.category) = LOWER(:cat_name)
                OR LOWER(REPLACE(REPLACE(p.category, ' ', '_'), '-', '_')) = LOWER(:cat_slug)
                OR s.unique_id = :short_name
                OR s.purbani_serial_number LIKE :serial_prefix
                OR LOWER(p.category) LIKE LOWER(:cat_like)
                OR LOWER(p.product_name) LIKE LOWER(:prod_like)
            ) {$comp_condition}
            ORDER BY s.id DESC
        ";


        $stmt = $pdo->prepare($sql);
        $stmt->execute($exec_params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate summary metrics
        $total_in_stock = 0;
        $total_assigned = 0;
        $total_items = 0;
        $total_valuation = 0.0;

        foreach ($records as &$r) {
            $qty = max(1, (int)($r['quantity'] ?? 1));
            $total_items += $qty;
            $price = (float)($r['unit_price'] ?? 0);
            $total_valuation += ($price * $qty);

            // Dynamic User Info Enrichment across any product / category / company
            $emp_id_target = trim((string)($r['purchased_for_user_id'] ?? ($r['assigned_employee_id'] ?? '')));
            $user_name = trim((string)($r['purchase_for_user'] ?? ''));

            if (empty($user_name) && !empty($emp_id_target)) {
                try {
                    $e_stmt = $pdo->prepare("SELECT name, designation, department FROM employee_info WHERE emp_id = ? OR CAST(emp_id AS CHAR) = ? LIMIT 1");
                    $e_stmt->execute([$emp_id_target, $emp_id_target]);
                    $emp_row = $e_stmt->fetch(PDO::FETCH_ASSOC);
                    if ($emp_row) {
                        $r['purchase_for_user'] = $emp_row['name'];
                        if (empty($r['purchased_user_designation'])) $r['purchased_user_designation'] = $emp_row['designation'];
                        if (empty($r['purchased_user_dept'])) $r['purchased_user_dept'] = $emp_row['department'];
                    }
                } catch (Exception $e) {}
            }

            if (empty($r['purchase_for_user'])) {
                $p_sn = trim((string)($r['purbani_serial_number'] ?? ''));
                $m_sn = trim((string)($r['prd_serial_number'] ?? ''));
                if (!empty($p_sn) || !empty($m_sn)) {
                    try {
                        $a_stmt = $pdo->prepare("
                            SELECT 
                                COALESCE(NULLIF(TRIM(user_name),''), NULLIF(TRIM(emp_id),'')) as assigned_usr
                            FROM assets
                            WHERE (
                                (purbani_serial_number IS NOT NULL AND purbani_serial_number = :psn)
                                OR (serial_no IS NOT NULL AND serial_no = :msn)
                            ) AND (delete_flag = 0 OR delete_flag IS NULL)
                            LIMIT 1
                        ");
                        $a_stmt->execute([':psn' => $p_sn, ':msn' => $m_sn]);
                        $a_usr = $a_stmt->fetchColumn();
                        if ($a_usr) {
                            $r['purchase_for_user'] = $a_usr;
                        }
                    } catch (Exception $e) {}
                }
            }

            $user_name_final = trim((string)($r['purchase_for_user'] ?? ''));

            $status = trim($r['present_status'] ?? '');
            if (($r['details_status'] ?? '') === 'pending') {
                $r['status_badge'] = 'Pending Details';
                $total_in_stock += $qty;
            } elseif (empty($status) || strcasecmp($status, 'In Stock') === 0) {
                if (!empty($user_name_final)) {
                    $r['status_badge'] = 'Assigned';
                    $total_assigned += $qty;
                } else {
                    $r['status_badge'] = 'In Stock';
                    $total_in_stock += $qty;
                }
            } elseif (stripos($status, 'assigned') !== false) {
                $r['status_badge'] = 'Assigned';
                $total_assigned += $qty;
            } else {
                $r['status_badge'] = $status;
            }

            $r['formatted_date'] = !empty($r['sr_date']) && $r['sr_date'] !== '0000-00-00'
                ? date('M d, Y', strtotime($r['sr_date']))
                : (!empty($r['created_at']) ? date('M d, Y', strtotime($r['created_at'])) : '-');

            $r['formatted_price'] = $price > 0 ? number_format($price, 2) : '0.00';
            $r['model_display'] = !empty($r['brand_model']) ? $r['brand_model'] : (!empty($r['product_name']) ? $r['product_name'] : 'N/A');
        }
        unset($r);

        // Group by product model for real-time model summary breakdown
        $products_summary = [];
        foreach ($records as $rec) {
            $m_name = trim($rec['model_display'] ?: 'General Model');
            if (!isset($products_summary[$m_name])) {
                $products_summary[$m_name] = [
                    'model_name' => $m_name,
                    'total_qty'  => 0,
                    'in_stock'   => 0,
                    'assigned'   => 0
                ];
            }
            $r_qty = max(1, (int)($rec['quantity'] ?? 1));
            $products_summary[$m_name]['total_qty'] += $r_qty;
            if (stripos($rec['status_badge'] ?? '', 'assigned') !== false) {
                $products_summary[$m_name]['assigned'] += $r_qty;
            } else {
                $products_summary[$m_name]['in_stock'] += $r_qty;
            }
        }
        $products_summary = array_values($products_summary);

        echo json_encode([
            'status'           => 'success',
            'category_name'    => $cat_name,
            'category_slug'    => $cat_slug,
            'short_name'       => $short_name,
            'count'            => count($records),
            'total_items'      => $total_items,
            'total_in_stock'   => $total_in_stock,
            'total_assigned'   => $total_assigned,
            'total_valuation'  => number_format($total_valuation, 2),
            'products_summary' => $products_summary,
            'records'          => $records
        ]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_branch = get_user_company();

// 1. DATABASE MIGRATION (Silent Execution)
$new_columns = [
    "company_code VARCHAR(100)", "unique_id VARCHAR(100)", "sl_no VARCHAR(100)",
    "purbani_serial_number VARCHAR(150)", "product_prd_serial_number VARCHAR(150)",
    "brand_model VARCHAR(150)", "specification TEXT",
    "prd_serial_number VARCHAR(150)", "sr_date DATE", "consignee_company VARCHAR(150)",
    "challan_no VARCHAR(100)", "purchase_from VARCHAR(150)", "replacement_warranty VARCHAR(100)",
    "service_warranty VARCHAR(100)", "purchase_for_user VARCHAR(150)", "purchased_for_user_id VARCHAR(100)",
    "purchased_user_designation VARCHAR(150)", "purchased_user_dept VARCHAR(150)",
    "existing_user_company VARCHAR(150)", "present_status VARCHAR(100)", "comments TEXT",
    "unit_price DECIMAL(12,2) DEFAULT 0.00", "total_cost DECIMAL(12,2) DEFAULT 0.00",
    "requisition_id VARCHAR(100) NULL DEFAULT NULL", "requisition_item_id INT NULL DEFAULT NULL",
    "assigned_employee_id VARCHAR(100) NULL DEFAULT NULL",
    "details_status VARCHAR(50) NOT NULL DEFAULT 'completed'"
];

foreach ($new_columns as $col) {
    $col_name = explode(" ", $col)[0];
    try {
        $pdo->exec("ALTER TABLE stock_in ADD COLUMN IF NOT EXISTS $col");
    } catch (PDOException $e) { }
}

$old_columns = ['in_date', 'supplier', 'invoice_no', 'remarks', 'company_name'];
foreach ($old_columns as $old_col) {
    try {
        $pdo->exec("ALTER TABLE stock_in DROP COLUMN IF EXISTS $old_col");
    } catch (PDOException $e) { }
}

// Ensure centralized requisition receiving schema & indexes exist
require_once __DIR__ . '/requisition_receiving_helper.php';
ensure_requisition_receiving_schema($pdo);

// ── REQUISITION PENDING DETAILS AJAX ENDPOINTS ──────────────────────────────
if (isset($_GET['action']) && $_GET['action'] == 'get_pending_requisitions') {
    header('Content-Type: application/json');
    try {
        $comp_filter = "";
        $params = [];
        if (!$is_super_admin) {
            $user_comp = function_exists('get_user_company') ? get_user_company() : ($_SESSION['company'] ?? 'HO');
            if (!empty($user_comp)) {
                $comp_filter = " AND (s.company_code = :user_comp OR ((s.company_code IS NULL OR TRIM(s.company_code) = '') AND s.consignee_company = :user_comp))";
                $params[':user_comp'] = $user_comp;
            }
        }

        $sql = "
            SELECT 
                s.requisition_id,
                s.requisition_item_id,
                s.brand_model,
                s.specification,
                s.product_id,
                s.company_code,
                p.category,
                COUNT(*) as total_units,
                SUM(CASE WHEN s.details_status = 'pending' THEN 1 ELSE 0 END) as pending_units,
                MIN(s.sr_date) as min_date,
                MIN(s.challan_no) as challan_no,
                MIN(s.purchase_from) as purchase_from
            FROM stock_in s
            LEFT JOIN products p ON s.product_id = p.id
            WHERE (s.requisition_id IS NOT NULL AND s.requisition_id != '')
              {$comp_filter}
            GROUP BY s.requisition_id, s.requisition_item_id, s.brand_model, s.specification, s.product_id, s.company_code, p.category
            HAVING pending_units > 0
            ORDER BY s.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($groups as &$g) {
            $u_sql = "
                SELECT 
                    id, product_id, company_code, unique_id, sl_no,
                    purbani_serial_number, prd_serial_number,
                    replacement_warranty, service_warranty,
                    purchase_for_user, purchased_for_user_id, assigned_employee_id,
                    purchased_user_designation, purchased_user_dept, purchased_user_section,
                    details_status
                FROM stock_in
                WHERE requisition_id = :req_id
                  AND details_status = 'pending'
                  " . ($g['requisition_item_id'] ? "AND requisition_item_id = :item_id" : "AND brand_model = :brand") . "
                ORDER BY id ASC
            ";
            $u_params = [':req_id' => $g['requisition_id']];
            if ($g['requisition_item_id']) {
                $u_params[':item_id'] = $g['requisition_item_id'];
            } else {
                $u_params[':brand'] = $g['brand_model'];
            }
            $u_stmt = $pdo->prepare($u_sql);
            $u_stmt->execute($u_params);
            $g['units'] = $u_stmt->fetchAll(PDO::FETCH_ASSOC);

            $cat_name = $g['category'] ?: 'General';
            $g['category_name'] = $cat_name;
            $g['category_short'] = get_shortname_for_category($pdo, $cat_name);
            $g['next_serial'] = function_exists('get_next_category_serial_no') 
                ? get_next_category_serial_no($pdo, $cat_name, $g['company_code']) 
                : 1;
        }
        unset($g);

        echo json_encode(['status' => 'success', 'groups' => $groups]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'save_pending_units' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['user_id']) && empty($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized: Please log in to perform this action.']);
        exit;
    }

    $raw_input = file_get_contents('php://input');
    $input = json_decode($raw_input, true);
    if (!$input || empty($input['units']) || !is_array($input['units'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid or missing unit data.']);
        exit;
    }

    $units = $input['units'];
    $count = count($units);
    if ($count === 0) {
        echo json_encode(['status' => 'error', 'message' => 'No units submitted for update.']);
        exit;
    }

    // 1. Validate inputs and gather IDs/serials
    $unit_ids = [];
    $submitted_serials = [];
    $submitted_tags = [];
    foreach ($units as $idx => $u) {
        $uid = (int)($u['id'] ?? 0);
        $sn = trim($u['prd_serial_number'] ?? '');
        $tag = trim($u['purbani_serial_number'] ?? '');
        if ($uid <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid record ID at unit #' . ($idx + 1)]);
            exit;
        }
        if (empty($sn)) {
            echo json_encode(['status' => 'error', 'message' => 'Hardware serial number is required for unit #' . ($idx + 1)]);
            exit;
        }
        $unit_ids[] = $uid;
        $submitted_serials[] = $sn;
        if (!empty($tag)) {
            $submitted_tags[] = $tag;
        }
    }

    // 2. Validate internal batch uniqueness with row references
    $seen_serials = [];
    foreach ($submitted_serials as $idx => $s) {
        $s_lower = strtolower($s);
        if (isset($seen_serials[$s_lower])) {
            echo json_encode(['status' => 'error', 'message' => "Duplicate serial number '" . htmlspecialchars($s) . "' on Row #" . ($idx + 1) . " (matches Row #" . ($seen_serials[$s_lower] + 1) . ")."]);
            exit;
        }
        $seen_serials[$s_lower] = $idx;
    }
    $lower_serials = array_keys($seen_serials);

    // 3. Check existing rows & enforce company isolation & pending status
    $placeholders = implode(',', array_fill(0, count($unit_ids), '?'));
    $chk_stmt = $pdo->prepare("SELECT id, company_code, consignee_company, brand_model, product_id, details_status FROM stock_in WHERE id IN ($placeholders)");
    $chk_stmt->execute($unit_ids);
    $existing_rows = $chk_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($existing_rows) !== count($unit_ids)) {
        echo json_encode(['status' => 'error', 'message' => 'Some submitted units do not exist in stock.']);
        exit;
    }

    foreach ($existing_rows as $er) {
        if (strtolower(trim($er['details_status'] ?? '')) !== 'pending') {
            echo json_encode(['status' => 'error', 'message' => "Unit #{$er['id']} is no longer pending details or has already been saved."]);
            exit;
        }
    }

    if (!$is_super_admin) {
        $user_comp = function_exists('get_user_company') ? get_user_company() : '';
        if (empty($user_comp) && !empty($_SESSION['company'])) {
            $user_comp = $_SESSION['company'];
        }
        foreach ($existing_rows as $er) {
            $row_c = !empty($er['company_code']) ? $er['company_code'] : $er['consignee_company'];
            $has_access = function_exists('check_company_access') ? check_company_access($row_c) : false;
            if (!$has_access && !empty($user_comp) && strtoupper(trim($row_c)) === strtoupper(trim($user_comp))) {
                $has_access = true;
            }
            if (!$has_access) {
                echo json_encode(['status' => 'error', 'message' => 'Access Denied: You cannot update assets belonging to ' . htmlspecialchars($row_c)]);
                exit;
            }
        }
    }

    // 4. Validate serials against existing stock_in (excluding these row IDs)
    $sn_placeholders = implode(',', array_fill(0, count($lower_serials), '?'));
    $dup_stmt = $pdo->prepare("
        SELECT prd_serial_number 
        FROM stock_in 
        WHERE LOWER(TRIM(prd_serial_number)) IN ($sn_placeholders) 
          AND id NOT IN ($placeholders)
        LIMIT 1
    ");
    $dup_params = array_merge($lower_serials, $unit_ids);
    $dup_stmt->execute($dup_params);
    $dup_row = $dup_stmt->fetch(PDO::FETCH_ASSOC);
    if ($dup_row) {
        $dup_sn = strtolower(trim($dup_row['prd_serial_number']));
        $dup_idx = isset($seen_serials[$dup_sn]) ? ($seen_serials[$dup_sn] + 1) : null;
        $row_info = $dup_idx ? " on Row #{$dup_idx}" : "";
        echo json_encode(['status' => 'error', 'message' => 'Hardware serial number already exists in stock: ' . htmlspecialchars($dup_row['prd_serial_number']) . $row_info]);
        exit;
    }

    // Check against assets table
    try {
        $dup_asset = $pdo->prepare("
            SELECT prd_serial_number 
            FROM assets 
            WHERE LOWER(TRIM(prd_serial_number)) IN ($sn_placeholders) 
              AND delete_flag = 0 
            LIMIT 1
        ");
        $dup_asset->execute($lower_serials);
        $dup_a_row = $dup_asset->fetch(PDO::FETCH_ASSOC);
        if ($dup_a_row) {
            $dup_sn = strtolower(trim($dup_a_row['prd_serial_number']));
            $dup_idx = isset($seen_serials[$dup_sn]) ? ($seen_serials[$dup_sn] + 1) : null;
            $row_info = $dup_idx ? " on Row #{$dup_idx}" : "";
            echo json_encode(['status' => 'error', 'message' => 'Hardware serial number already exists in active assets: ' . htmlspecialchars($dup_a_row['prd_serial_number']) . $row_info]);
            exit;
        }
    } catch (Exception $e) {}

    // 5. Wrap in transaction and update
    $pdo->beginTransaction();
    try {
        $up_stmt = $pdo->prepare("
            UPDATE stock_in SET
                prd_serial_number = ?,
                purbani_serial_number = ?,
                unique_id = ?,
                sl_no = ?,
                replacement_warranty = ?,
                service_warranty = ?,
                purchase_for_user = ?,
                purchased_for_user_id = ?,
                assigned_employee_id = ?,
                purchased_user_designation = ?,
                purchased_user_dept = ?,
                purchased_user_section = ?,
                details_status = 'completed'
            WHERE id = ?
        ");

        foreach ($units as $u) {
            $uid = (int)$u['id'];
            $mfg_sn = trim($u['prd_serial_number']);
            $comp_tag = trim($u['purbani_serial_number'] ?? '');
            $uniq_code = trim($u['unique_id'] ?? '');
            $sl_num = !empty($u['sl_no']) ? (int)$u['sl_no'] : null;
            $rep_war = trim($u['replacement_warranty'] ?? '');
            $ser_war = trim($u['service_warranty'] ?? '');
            $emp_name = trim($u['purchase_for_user'] ?? '');
            $emp_id = trim($u['purchased_for_user_id'] ?? ($u['assigned_employee_id'] ?? ''));
            $assigned_emp = !empty($emp_id) ? $emp_id : null;
            $emp_desig = trim($u['purchased_user_designation'] ?? '');
            $emp_dept = trim($u['purchased_user_dept'] ?? '');
            $emp_sec = trim($u['purchased_user_section'] ?? '');

            // Enrich designation and department from employee_info if missing
            if (!empty($emp_id) && (empty($emp_desig) || empty($emp_dept))) {
                try {
                    $st_emp_lookup = $pdo->prepare("SELECT name, designation, department, section FROM employee_info WHERE emp_id = ? LIMIT 1");
                    $st_emp_lookup->execute([$emp_id]);
                    $emp_info_row = $st_emp_lookup->fetch(PDO::FETCH_ASSOC);
                    if ($emp_info_row) {
                        if (empty($emp_name)) $emp_name = $emp_info_row['name'];
                        if (empty($emp_desig)) $emp_desig = $emp_info_row['designation'];
                        if (empty($emp_dept)) $emp_dept = $emp_info_row['department'];
                        if (empty($emp_sec)) $emp_sec = $emp_info_row['section'];
                    }
                } catch (Exception $e) {}
            }

            $up_stmt->execute([
                $mfg_sn,
                $comp_tag,
                $uniq_code,
                $sl_num,
                $rep_war,
                $ser_war,
                $emp_name,
                $emp_id,
                $assigned_emp,
                $emp_desig,
                $emp_dept,
                $emp_sec,
                $uid
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'message' => "Successfully updated and completed details for {$count} units."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_employees_list') {
    header('Content-Type: application/json');
    try {
        if (!$is_super_admin) {
            $u_comp = function_exists('get_user_company') ? get_user_company() : ($_SESSION['company'] ?? 'HO');
            $st_emp = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE company = ? OR company = 'HO' OR company IS NULL OR TRIM(company) = '' ORDER BY name ASC");
            $st_emp->execute([$u_comp]);
        } else {
            $st_emp = $pdo->query("SELECT emp_id, name, designation, department, section, company FROM employee_info ORDER BY name ASC");
        }
        echo json_encode(['status' => 'success', 'employees' => $st_emp->fetchAll(PDO::FETCH_ASSOC)]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

$message = '';

// 2. HANDLE NEW FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_stock_in'])) {
    $company_code = $is_super_admin ? trim($_POST['company_code'] ?? '') : $user_branch;
    $product_id = (int)($_POST['product_id'] ?? 0);
    $brand_model = trim($_POST['brand_model'] ?? '');

    // Dynamic specification extraction
    if (isset($_POST['specification']) && trim($_POST['specification']) !== '') {
        $specification = trim($_POST['specification']);
    } else {
        $spec_parts = [];
        $spec_keys = ['processor', 'ram', 'ssd', 'hdd', 'nv', 'display_size', 'motherboard', 'casing', 'psu', 'graphics_card', 'color_bw', 'toner_cartiage', 'mode', 'channel', 'port_count', 'camera_type'];
        foreach ($spec_keys as $k) {
            if (!empty($_POST[$k])) {
                $spec_parts[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . trim($_POST[$k]);
            }
        }
        $specification = !empty($spec_parts) ? implode(' | ', $spec_parts) : '';
    }

    $quantity = (int)($_POST['quantity'] ?? 1);
    $sr_date = trim($_POST['sr_date'] ?? date('Y-m-d'));
    $consignee_company = trim($_POST['consignee_company'] ?? '');
    $challan_no = trim($_POST['challan_no'] ?? '');
    $purchase_from = trim($_POST['purchase_from'] ?? '');
    $unit_price = floatval($_POST['unit_price'] ?? 0);
    $replacement_warranty = trim($_POST['replacement_warranty'] ?? '');
    $service_warranty = trim($_POST['service_warranty'] ?? '');
    $purchase_for_user = trim($_POST['purchase_for_user'] ?? '');
    $purchased_for_user_id = trim($_POST['purchased_for_user_id'] ?? '');
    $purchased_user_designation = trim($_POST['purchased_user_designation'] ?? '');
    $purchased_user_dept = trim($_POST['purchased_user_dept'] ?? '');
    $purchased_user_section = trim($_POST['purchased_user_section'] ?? '');
    $existing_user_company = trim($_POST['existing_user_company'] ?? '');
    $present_status = trim($_POST['present_status'] ?? '');
    $comments = trim($_POST['comments'] ?? '');

    try {
        $pdo->beginTransaction();

        // 0. Validate mandatory procurement document upload
        $valid_docs_count = 0;
        if (isset($_FILES['document_file']) && is_array($_FILES['document_file']['name'])) {
            $count_docs_check = count($_FILES['document_file']['name']);
            for ($d = 0; $d < $count_docs_check; $d++) {
                if (isset($_FILES['document_file']['error'][$d]) && $_FILES['document_file']['error'][$d] === UPLOAD_ERR_OK && ($_FILES['document_file']['size'][$d] ?? 0) > 0) {
                    $valid_docs_count++;
                }
            }
        }
        if ($valid_docs_count === 0) {
            throw new Exception("Procurement Document is required. Please upload at least one valid procurement document (e.g. Supplier Challan, Purchase Invoice, or Warranty Card) in Section 5.");
        }

        // Resolve Master Product information
        $product_info = null;
        if ($product_id > 0) {
            $stmt_p = $pdo->prepare("SELECT tracking_type, category, product_name FROM products WHERE id = ?");
            $stmt_p->execute([$product_id]);
            $product_info = $stmt_p->fetch(PDO::FETCH_ASSOC);
        }

        if (!$product_info) {
            $cat_id = (int)($_POST['category_id'] ?? 0);
            $cat_name = '';
            if ($cat_id > 0) {
                $st_c = $pdo->prepare("SELECT name FROM categories WHERE id = ?");
                $st_c->execute([$cat_id]);
                $cat_name = $st_c->fetchColumn() ?: '';
            }
            if (empty($cat_name) && !empty($_POST['unique_id'])) {
                $st_c = $pdo->prepare("SELECT name FROM categories WHERE short_name = ? LIMIT 1");
                $st_c->execute([trim($_POST['unique_id'])]);
                $cat_name = $st_c->fetchColumn() ?: '';
            }

            if (!empty($brand_model)) {
                $st_chk = $pdo->prepare("SELECT id, tracking_type, category, product_name FROM products WHERE LOWER(TRIM(product_name)) = LOWER(TRIM(?)) LIMIT 1");
                $st_chk->execute([$brand_model]);
                $product_info = $st_chk->fetch(PDO::FETCH_ASSOC);

                if ($product_info) {
                    $product_id = (int)$product_info['id'];
                } else {
                    $st_ins = $pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type, unit_price) VALUES (?, ?, 0, 'Serialized Asset', ?)");
                    $st_ins->execute([$brand_model, $cat_name ?: 'General', $unit_price]);
                    $product_id = (int)$pdo->lastInsertId();
                    $product_info = [
                        'id' => $product_id,
                        'product_name' => $brand_model,
                        'category' => $cat_name ?: 'General',
                        'tracking_type' => 'Serialized Asset',
                        'current_stock' => 0
                    ];
                }
            }
        }

        if (!$product_info) {
            throw new Exception("Master Product or Category not found.");
        }
        $tracking_type = $product_info['tracking_type'] ?? 'Serialized Asset';
        $category = $product_info['category'] ?? '';
        $product_name = $product_info['product_name'] ?? $brand_model;

        if ($tracking_type === 'Serialized Asset') {
            $table_name = get_table_for_category($pdo, $category);
            if (!$table_name) {
                throw new Exception("No asset table mapped for category: " . htmlspecialchars($category));
            }
            ensure_category_table_exists($pdo, $table_name);
            
            // Validate that we have N serial arrays matching quantity
            if (!isset($_POST['prd_serial_number']) || count($_POST['prd_serial_number']) !== $quantity) {
                throw new Exception("Mismatch between quantity and entered serial numbers.");
            }
            
            $inserted_stock_in_ids = [];
            $sql_in = "INSERT INTO stock_in (
                product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                brand_model, specification, prd_serial_number, sr_date, consignee_company,
                challan_no, purchase_from, replacement_warranty, service_warranty,
                purchase_for_user, purchased_for_user_id, purchased_user_designation,
                purchased_user_dept, purchased_user_section, existing_user_company,
                present_status, comments, unit_price, total_cost
            ) VALUES (
                ?, 1, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                'In Stock', ?, ?, ?
            )";
            $stmt_in = $pdo->prepare($sql_in);

            for ($i = 0; $i < $quantity; $i++) {
                $unique_id = trim($_POST['serial_unique_id'][$i] ?? $_POST['unique_id'] ?? '');
                $sl_no = (int)($_POST['serial_sl_no'][$i] ?? 0);
                $product_prd_serial_number = trim($_POST['serial_purbani_serial_number'][$i] ?? $_POST['serial_product_prd_serial_number'][$i] ?? '');
                $mfg_serial = trim($_POST['prd_serial_number'][$i] ?? '');
                
                if (empty($mfg_serial)) {
                    throw new Exception("Manufacturer Serial Number is required for item #" . ($i + 1));
                }

                // If specific per-item specs exist, assemble them
                $item_spec = $specification;

                // Per-unit employee if specified in repeater row, else fallback to top section employee
                $row_emp_name = !empty($_POST['serial_purchase_for_user'][$i]) ? trim($_POST['serial_purchase_for_user'][$i]) : $purchase_for_user;
                $row_emp_id = !empty($_POST['serial_purchased_for_user_id'][$i]) ? trim($_POST['serial_purchased_for_user_id'][$i]) : $purchased_for_user_id;
                $row_emp_desig = !empty($_POST['serial_purchased_user_designation'][$i]) ? trim($_POST['serial_purchased_user_designation'][$i]) : $purchased_user_designation;
                $row_emp_dept = !empty($_POST['serial_purchased_user_dept'][$i]) ? trim($_POST['serial_purchased_user_dept'][$i]) : $purchased_user_dept;
                $row_emp_sec = !empty($_POST['serial_purchased_user_section'][$i]) ? trim($_POST['serial_purchased_user_section'][$i]) : $purchased_user_section;

                $stmt_in->execute([
                    $product_id, $company_code, $unique_id, $sl_no,
                    $product_prd_serial_number, $product_prd_serial_number,
                    $brand_model, $item_spec, $mfg_serial,
                    $sr_date, $consignee_company, $challan_no, $purchase_from,
                    $replacement_warranty, $service_warranty,
                    $row_emp_name, $row_emp_id, $row_emp_desig,
                    $row_emp_dept, $row_emp_sec, $existing_user_company,
                    $comments, $unit_price, $unit_price
                ]);
                $cur_id = (int)$pdo->lastInsertId();
                $inserted_stock_in_ids[] = $cur_id;

                // Only register into active assets table if an employee/user is explicitly assigned
                $is_explicitly_assigned = (!empty($row_emp_name) || !empty($row_emp_id));
                if ($is_explicitly_assigned && function_exists('insert_asset_record')) {
                    $asset_data = [
                        'company_code' => $company_code,
                        'unique_code' => $unique_id,
                        'sl_no' => $sl_no,
                        'serial_no' => $sl_no,
                        'purbani_serial_number' => $product_prd_serial_number,
                        'product_id' => $product_id,
                        'item_name' => $product_name,
                        'prd_serial_number' => $mfg_serial,
                        'brand_model' => $brand_model,
                        'specification' => $item_spec,
                        'purchase_date' => $sr_date,
                        'purchase_from' => $purchase_from,
                        'purchase_from_vendor' => $purchase_from,
                        'replacement_warranty' => $replacement_warranty,
                        'service_warranty' => $service_warranty,
                        'warranty_period' => (!empty($replacement_warranty) ? $replacement_warranty : $service_warranty),
                        'purchased_for_user' => $row_emp_name,
                        'purchased_for_user_id' => $row_emp_id,
                        'purchased_user_designation' => $row_emp_desig,
                        'purchased_user_dept' => $row_emp_dept,
                        'purchased_user_section' => $row_emp_sec,
                        'existing_user_company' => $existing_user_company,
                        'present_condition' => 'Assigned',
                        'comments' => $comments,
                        'unit_price' => $unit_price
                    ];
                    $spec_keys = ['processor', 'ram', 'ssd', 'hdd', 'nv', 'display_size', 'motherboard', 'casing', 'psu', 'graphics_card', 'color_bw', 'toner_cartiage', 'mode', 'channel', 'port_count', 'camera_type'];
                    foreach ($spec_keys as $k) {
                        if (isset($_POST[$k]) && $_POST[$k] !== '') {
                            $asset_data[$k] = trim($_POST[$k]);
                        }
                    }
                    insert_asset_record($pdo, $table_name, $asset_data, $_SESSION['emp_id'] ?? null);
                }
            }
            $stock_in_id = !empty($inserted_stock_in_ids) ? $inserted_stock_in_ids[0] : 0;

        } else {
            // Quantity Only Asset
            $unique_id = trim($_POST['unique_id'] ?? '');
            $total_calc_cost = $unit_price * $quantity;

            $sql_in = "INSERT INTO stock_in (
                product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                brand_model, specification, prd_serial_number, sr_date, consignee_company,
                challan_no, purchase_from, replacement_warranty, service_warranty,
                purchase_for_user, purchased_for_user_id, purchased_user_designation,
                purchased_user_dept, purchased_user_section, existing_user_company,
                present_status, comments, unit_price, total_cost
            ) VALUES (
                ?, ?, ?, ?, NULL, '', '',
                ?, ?, '', ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?
            )";

            $stmt_in = $pdo->prepare($sql_in);
            $stmt_in->execute([
                $product_id, $quantity, $company_code, $unique_id,
                $brand_model, $specification,
                $sr_date, $consignee_company, $challan_no, $purchase_from, $replacement_warranty,
                $service_warranty, $purchase_for_user, $purchased_for_user_id, $purchased_user_designation,
                $purchased_user_dept, $purchased_user_section, $existing_user_company,
                $present_status, $comments, $unit_price, $total_calc_cost
            ]);
            $stock_in_id = $pdo->lastInsertId();
        }

        // Update Products Stock
        $stmt_u = $pdo->prepare("UPDATE products SET current_stock = current_stock + ? WHERE id = ?");
        $stmt_u->execute([$quantity, $product_id]);

        // Update Branch Stocks
        $stmt_branch = $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = current_stock + ?");
        $stmt_branch->execute([$product_id, $company_code, $quantity, $quantity]);

        // Process Documents Upload
        $uploaded_paths = [];
        if (isset($_FILES['document_file']) && is_array($_FILES['document_file']['name'])) {
            $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png'];
            $allowed_mimes = [
                'application/pdf', 'image/jpeg', 'image/png', 'image/pjpeg', 'image/x-png'
            ];
            $max_file_size = 20 * 1024 * 1024; // 20 MB

            $upload_dir = __DIR__ . '/uploads/stock_in_docs/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            // Create index.html and .htaccess to protect uploads directory
            if (!file_exists($upload_dir . 'index.html')) {
                file_put_contents($upload_dir . 'index.html', '');
            }
            if (!file_exists($upload_dir . '.htaccess')) {
                file_put_contents($upload_dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\.(php|phtml|php3|php4|php5|phps|exe|sh|pl|cgi)$\">\nOrder Allow,Deny\nDeny from all\n</FilesMatch>");
            }

            $count_docs = count($_FILES['document_file']['name']);
            for ($d = 0; $d < $count_docs; $d++) {
                if ($_FILES['document_file']['error'][$d] !== UPLOAD_ERR_OK) {
                    continue;
                }

                $doc_type = trim($_POST['document_type'][$d] ?? 'Other');
                $remarks = trim($_POST['document_remarks'][$d] ?? '');
                $file_name = $_FILES['document_file']['name'][$d];
                $file_tmp = $_FILES['document_file']['tmp_name'][$d];
                $file_size = $_FILES['document_file']['size'][$d];

                if ($file_size > $max_file_size) {
                    throw new Exception("File '" . htmlspecialchars($file_name) . "' exceeds the maximum allowed size of 20 MB.");
                }

                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                if (!in_array($file_ext, $allowed_exts)) {
                    throw new Exception("File type '." . htmlspecialchars($file_ext) . "' is not allowed. Only PDF, JPG, JPEG, and PNG files are accepted.");
                }

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $real_mime = finfo_file($finfo, $file_tmp);
                finfo_close($finfo);

                if (!in_array($real_mime, $allowed_mimes)) {
                    throw new Exception("MIME type validation failed for '" . htmlspecialchars($file_name) . "'.");
                }

                $original_name_clean = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', pathinfo($file_name, PATHINFO_FILENAME));
                $stored_name = 'stockin_' . $stock_in_id . '_' . bin2hex(random_bytes(8)) . '.' . $file_ext;
                $dest_path = $upload_dir . $stored_name;
                $rel_path = 'uploads/stock_in_docs/';

                if (!move_uploaded_file($file_tmp, $dest_path)) {
                    throw new Exception("Failed to move uploaded file '" . htmlspecialchars($file_name) . "'.");
                }
                $uploaded_paths[] = $dest_path;

                $target_ids = !empty($inserted_stock_in_ids) ? $inserted_stock_in_ids : [$stock_in_id];
                $sql_doc = "INSERT INTO stock_in_documents (
                    stock_in_id, document_type, original_file_name, stored_file_name,
                    file_extension, mime_type, file_size, file_path,
                    uploaded_by, status, remarks
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?
                )";
                $stmt_doc = $pdo->prepare($sql_doc);
                foreach ($target_ids as $tid) {
                    $stmt_doc->execute([
                        $tid, $doc_type, $original_name_clean, $stored_name,
                        $file_ext, $real_mime, $file_size, $rel_path . $stored_name,
                        $_SESSION['emp_id'] ?? 'unknown', $remarks
                    ]);
                }
            }
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }

        require_once 'notification_helper.php';
        create_notification(
            $pdo,
            'Stock In',
            'Stock In Completed',
            "Received {$quantity} unit(s) into {$company_code} inventory",
            'ID #' . $stock_in_id,
            'Stock In',
            $stock_in_id,
            $_SESSION['emp_id'] ?? 'Admin User',
            'stock_in.php'
        );

        $message = "<div class='alert alert-success d-flex align-items-center shadow-sm border-0 mb-4' role='alert'><i class='fas fa-check-circle fs-4 me-3 text-success'></i><div><strong>Success!</strong> Stock In entry recorded successfully for company <b>$company_code</b>.</div><button type='button' class='btn-close ms-auto' data-bs-dismiss='alert'></button></div>";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if (isset($uploaded_paths) && is_array($uploaded_paths)) {
            foreach ($uploaded_paths as $path) {
                if (file_exists($path)) {
                    @unlink($path);
                }
            }
        }
        $message = "<div class='alert alert-danger d-flex align-items-center shadow-sm border-0 mb-4' role='alert'><i class='fas fa-exclamation-triangle fs-4 me-3 text-danger'></i><div><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div><button type='button' class='btn-close ms-auto' data-bs-dismiss='alert'></button></div>";
    }
}

$products_result = $pdo->query("SELECT id, product_name, current_stock FROM products ORDER BY product_name ASC");

// Define structured category metadata for bottom dashboard & drill-down modal
$categories_meta = [
    'laptop' => [
        'title' => 'Laptop',
        'icon' => 'fa-laptop',
        'class' => 'kpi-laptop',
        'slug' => 'laptop',
        'short_name' => 'LP',
        'aliases' => ['laptop', 'rf_laptop', 'rf-laptop', 'rf laptop']
    ],
    'desktop' => [
        'title' => 'Desktop PC',
        'icon' => 'fa-desktop',
        'class' => 'kpi-desktop',
        'slug' => 'desktop_pc',
        'short_name' => 'DC',
        'aliases' => ['desktop_pc', 'desktop-pc', 'desktop pc', 'desktop']
    ],
    'server' => [
        'title' => 'Server',
        'icon' => 'fa-server',
        'class' => 'kpi-server',
        'slug' => 'server',
        'short_name' => 'SVR',
        'aliases' => ['server']
    ],
    'printer' => [
        'title' => 'Printer',
        'icon' => 'fa-print',
        'class' => 'kpi-printer',
        'slug' => 'printer',
        'short_name' => 'PNTR',
        'aliases' => ['printer']
    ],
    'scanner' => [
        'title' => 'Scanner',
        'icon' => 'fa-qrcode',
        'class' => 'kpi-scanner',
        'slug' => 'scanner',
        'short_name' => 'SCN',
        'aliases' => ['scanner']
    ],
    'router-ap' => [
        'title' => 'Router & AP',
        'icon' => 'fa-wifi',
        'class' => 'kpi-router',
        'slug' => 'router_and_ap',
        'short_name' => 'RT',
        'aliases' => ['router and ap', 'router_and_ap', 'router-ap', 'router ap', 'router']
    ],
    'switch' => [
        'title' => 'Switch',
        'icon' => 'fa-network-wired',
        'class' => 'kpi-switch',
        'slug' => 'switch',
        'short_name' => 'SW',
        'aliases' => ['switch']
    ],
    'cctv' => [
        'title' => 'CCTV Camera',
        'icon' => 'fa-video',
        'class' => 'kpi-cctv',
        'slug' => 'cctv',
        'short_name' => 'CCTV',
        'aliases' => ['cctv', 'cctv camera', 'cctv_camera']
    ],
    'dvr-nvr' => [
        'title' => 'DVR / NVR',
        'icon' => 'fa-hard-drive',
        'class' => 'kpi-dvr',
        'slug' => 'dvr_nvr',
        'short_name' => 'DVR',
        'aliases' => ['dvr_nvr', 'dvr-nvr', 'dvr nvr', 'dvr', 'nvr']
    ],
    'photocopier' => [
        'title' => 'Photocopier',
        'icon' => 'fa-copy',
        'class' => 'kpi-photocopier',
        'slug' => 'photocopier',
        'short_name' => 'PHTR',
        'aliases' => ['photocopier']
    ],
    'projector' => [
        'title' => 'Projector',
        'icon' => 'fa-film',
        'class' => 'kpi-projector',
        'slug' => 'projector',
        'short_name' => 'PRJ',
        'aliases' => ['projector']
    ],
    'pabx' => [
        'title' => 'PABX',
        'icon' => 'fa-phone-volume',
        'class' => 'kpi-pabx',
        'slug' => 'pabx',
        'short_name' => 'PBX',
        'aliases' => ['pabx']
    ],
    'attendance' => [
        'title' => 'Attendance',
        'icon' => 'fa-fingerprint',
        'class' => 'kpi-attendance',
        'slug' => 'attendance_device',
        'short_name' => 'ATT',
        'aliases' => ['attendance_device', 'attendance-device', 'attendance device', 'attendance']
    ],
    'accessories' => [
        'title' => 'Accessories',
        'icon' => 'fa-boxes-stacked',
        'class' => 'kpi-accessories',
        'slug' => 'accessories_and_others',
        'short_name' => 'OTH',
        'aliases' => ['accessories_and_others', 'accessories and others', 'accessories']
    ]
];

// Fetch dynamic category counts for the bottom dashboard.
// Counts are sourced directly from stock_in SUM(quantity) per category,
// using the IDENTICAL company filter and category matching as the drill-down modal
// to guarantee KPI card numbers perfectly align with modal popup totals.
$dash_counts = [];
foreach (array_keys($categories_meta) as $k) {
    $dash_counts[$k] = 0;
}
try {
    // Resolve user company — mirrors the exact same logic in the AJAX endpoint above.
    $dash_resolved_company = '';
    if (!$is_super_admin) {
        $dash_resolved_company = trim((string) $user_branch);
        if ($dash_resolved_company === '' && !empty($_SESSION['company'])) {
            $dash_resolved_company = trim((string) $_SESSION['company']);
        }
    }

    // Build the company isolation clause.
    // PRIMARY: company_code must match exactly.
    // SECONDARY: consignee_company only when company_code IS NULL or '' (legacy rows).
    // This is the byte-for-byte equivalent of $comp_condition in the modal endpoint.
    $dash_comp_clause  = '';
    $dash_comp_params  = [];
    if (!$is_super_admin && $dash_resolved_company !== '') {
        $dash_comp_clause = "
            AND (
                s.company_code = :dash_user_comp
                OR (
                    (s.company_code IS NULL OR TRIM(s.company_code) = '')
                    AND s.consignee_company = :dash_user_comp
                )
            )";
        $dash_comp_params[':dash_user_comp'] = $dash_resolved_company;
    }

    // 1. Aggregate SUM(quantity) from stock_in per category using identical comprehensive matching
    // as the drill-down modal (category name/alias, unique_id, purbani serial, product/brand name)
    $dash_sql = "
        SELECT
            s.id,
            s.quantity,
            s.unique_id,
            s.purbani_serial_number,
            s.brand_model,
            p.category,
            p.product_name
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE 1=1
        {$dash_comp_clause}
    ";
    $dash_stmt = $pdo->prepare($dash_sql);
    $dash_stmt->execute($dash_comp_params);
    $all_stock_entries = $dash_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($all_stock_entries as $s_entry) {
        $qty    = max(1, (int)($s_entry['quantity'] ?? 1));
        $p_cat  = strtolower(trim((string)($s_entry['category'] ?? '')));
        $p_norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $p_cat));
        $u_id   = strtoupper(trim((string)($s_entry['unique_id'] ?? '')));
        $psn    = strtoupper(trim((string)($s_entry['purbani_serial_number'] ?? '')));
        $p_name = strtolower(trim((string)($s_entry['product_name'] ?? '')));
        $b_name = strtolower(trim((string)($s_entry['brand_model'] ?? '')));

        foreach ($categories_meta as $cfg_key => $cfg) {
            $matched = false;
            // A. Match short name / serial prefix (e.g. 'LP', '%-LP-%')
            if (!empty($cfg['short_name']) && ($u_id === $cfg['short_name'] || strpos($psn, '-' . $cfg['short_name'] . '-') !== false)) {
                $matched = true;
            }
            // B. Match category aliases
            if (!$matched) {
                foreach ($cfg['aliases'] as $alias) {
                    $a_norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $alias));
                    if ($p_cat === strtolower($alias) || $p_norm === $a_norm) {
                        $matched = true;
                        break;
                    }
                }
            }
            // C. Fallback match by product name or brand model keyword
            if (!$matched && (!empty($p_name) || !empty($b_name))) {
                $target_slug = str_replace('_', '', $cfg['slug']);
                if (strpos(str_replace([' ', '_', '-'], '', $p_name), $target_slug) !== false || 
                    strpos(str_replace([' ', '_', '-'], '', $b_name), $target_slug) !== false) {
                    $matched = true;
                }
            }
            if ($matched) {
                $dash_counts[$cfg_key] += $qty;
                break;
            }
        }
    }

    // 2. Fetch real-time live stock data for EACH individual product
    $product_live_stock = [];
    $prod_sql = "
        SELECT 
            p.id,
            p.product_name,
            p.category,
            p.tracking_type,
            p.unit_price,
            " . (!$is_super_admin && $dash_resolved_company !== '' 
                ? "COALESCE(bs.current_stock, 0) AS live_stock" 
                : "p.current_stock AS live_stock") . ",
            COALESCE((
                SELECT SUM(s.quantity) 
                FROM stock_in s 
                WHERE s.product_id = p.id 
                " . (!$is_super_admin && $dash_resolved_company !== '' ? " AND (s.company_code = :p_user_comp_sub1 OR ((s.company_code IS NULL OR s.company_code = '') AND s.consignee_company = :p_user_comp_sub1))" : "") . "
            ), 0) AS total_stock_in_qty,
            COALESCE((
                SELECT SUM(s.quantity) 
                FROM stock_in s 
                WHERE s.product_id = p.id 
                  AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '')
                " . (!$is_super_admin && $dash_resolved_company !== '' ? " AND (s.company_code = :p_user_comp_sub2 OR ((s.company_code IS NULL OR s.company_code = '') AND s.consignee_company = :p_user_comp_sub2))" : "") . "
            ), 0) AS unassigned_stock_in_qty,
            COALESCE((
                SELECT SUM(s.quantity) 
                FROM stock_in s 
                WHERE s.product_id = p.id 
                  AND s.present_status LIKE '%assigned%'
                " . (!$is_super_admin && $dash_resolved_company !== '' ? " AND (s.company_code = :p_user_comp_sub3 OR ((s.company_code IS NULL OR s.company_code = '') AND s.consignee_company = :p_user_comp_sub3))" : "") . "
            ), 0) AS assigned_stock_in_qty
        FROM products p
        " . (!$is_super_admin && $dash_resolved_company !== '' ? "LEFT JOIN branch_stocks bs ON p.id = bs.product_id AND bs.company_name = :p_user_comp" : "") . "
        ORDER BY live_stock DESC, p.product_name ASC
    ";

    $prod_stmt = $pdo->prepare($prod_sql);
    if (!$is_super_admin && $dash_resolved_company !== '') {
        $prod_stmt->execute([
            ':p_user_comp' => $dash_resolved_company,
            ':p_user_comp_sub1' => $dash_resolved_company,
            ':p_user_comp_sub2' => $dash_resolved_company,
            ':p_user_comp_sub3' => $dash_resolved_company,
        ]);
    } else {
        $prod_stmt->execute();
    }
    $product_live_stock = $prod_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detailed Asset Stock In - IT Asset Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --primary-soft: #eff6ff;
            --dark-slate: #0f172a;
            --slate-800: #1e293b;
            --slate-700: #334155;
            --slate-600: #475569;
            --slate-400: #94a3b8;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
            --emerald: #10b981;
            --emerald-soft: #ecfdf5;
            --rose: #e11d48;
            --rose-soft: #fff1f2;
            --amber: #f59e0b;
            --amber-soft: #fef3c7;
            --card-radius: 12px;
            --card-shadow: 0 4px 12px -2px rgba(15, 23, 42, 0.04), 0 2px 6px -1px rgba(15, 23, 42, 0.02);
            --card-hover-shadow: 0 12px 24px -4px rgba(15, 23, 42, 0.08), 0 4px 8px -2px rgba(15, 23, 42, 0.03);
        }

        body { 
            background-color: #f8fafc;
            font-family: 'Inter', system-ui, -apple-system, sans-serif; 
            color: var(--slate-700);
            min-height: 100vh;
        }

        /* Hero Banner & Breadcrumb */
        .page-header-banner {
            background: #ffffff;
            border-bottom: 1px solid var(--slate-200);
            padding: 10px 18px;
            margin-bottom: 12px;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
        }
        .breadcrumb-nav {
            font-size: 0.75rem;
            color: var(--slate-400);
            margin-bottom: 2px;
            font-weight: 500;
        }
        .breadcrumb-nav a {
            color: var(--primary);
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .breadcrumb-nav a:hover {
            color: var(--primary-hover);
        }
        .page-title {
            color: var(--dark-slate);
            font-size: 1.15rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin: 0;
            display: flex;
            align-items: center;
        }
        .page-title-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            margin-right: 10px;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
        }
        .page-subtitle {
            font-size: 0.78rem;
            color: var(--slate-600);
            margin-top: 2px;
            margin-bottom: 0;
        }

        /* Modern Enterprise Section Cards */
        .section-card {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            margin-bottom: 10px;
            border: 1px solid var(--slate-200);
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }
        .section-card:hover {
            border-color: #cbd5e1;
            box-shadow: var(--card-hover-shadow);
        }
        
        .section-header {
            background-color: #ffffff;
            padding: 7px 14px;
            color: var(--dark-slate); 
            font-weight: 700;
            font-size: 0.82rem;
            border-bottom: 1px solid var(--slate-100);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .section-header-left {
            display: flex;
            align-items: center;
        }
        .section-header-icon {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: var(--primary-soft);
            color: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            margin-right: 8px;
        }
        .section-body {
            padding: 10px 14px;
        }

        /* Modern Typography & Form Controls */
        .form-label { 
            font-weight: 600; 
            color: var(--slate-700); 
            font-size: 0.68rem; 
            text-transform: uppercase;
            letter-spacing: 0.25px;
            margin-bottom: 2px;
            display: block;
        }
        .form-label.required::after {
            content: " *";
            color: var(--rose);
            font-weight: 700;
        }
        .form-control, .form-select {
            border-radius: 6px;
            border: 1px solid var(--slate-200);
            padding: 4px 9px;
            font-size: 0.8rem;
            color: var(--dark-slate);
            background-color: #ffffff;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02);
            height: 31px;
        }
        .form-control::placeholder {
            color: var(--slate-400);
            font-size: 0.78rem;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: var(--primary);
            color: var(--dark-slate);
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        /* Highlighted Controls */
        .form-control-primary, .form-select-primary {
            border-color: #bfdbfe;
            background-color: #fafcff;
        }
        .form-control-primary:focus, .form-select-primary:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }

        /* Buttons */
        .btn-primary-action {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.82rem;
            letter-spacing: 0.2px;
            padding: 6px 18px;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.2);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-primary-action:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
            color: #ffffff;
        }
        .btn-secondary-outline {
            background: #ffffff;
            color: var(--dark-slate);
            border: 1px solid var(--slate-200);
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 6px 14px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        .btn-secondary-outline:hover {
            background: var(--slate-50);
            border-color: #cbd5e1;
            color: var(--dark-slate);
            transform: translateY(-1px);
        }

        .btn-add-doc {
            background: var(--primary-soft);
            color: var(--primary);
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.76rem;
            padding: 4px 12px;
            transition: all 0.15s ease;
        }
        .btn-add-doc:hover {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }

        .highlight-pulse {
            animation: highlightPulse 1.8s ease-in-out infinite;
            border-color: #ef4444 !important;
        }
        @keyframes highlightPulse {
            0%, 100% {
                box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.25);
                border-color: #ef4444;
            }
            50% {
                box-shadow: 0 0 0 8px rgba(239, 68, 68, 0.45);
                border-color: #dc2626;
            }
        }

        /* Modern Tables */
        .table-custom-wrapper {
            background: #ffffff;
            border-radius: 8px;
            border: 1px solid var(--slate-200);
            overflow: hidden;
        }
        .table-custom-wrapper .table {
            margin-bottom: 0;
        }
        .table-custom-wrapper .table th {
            background: var(--slate-50);
            color: var(--slate-700);
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 6px 10px;
            border-bottom: 1px solid var(--slate-200);
        }
        .table-custom-wrapper .table td {
            padding: 5px 10px;
            font-size: 0.8rem;
            color: var(--slate-700);
            vertical-align: middle;
            border-bottom: 1px solid var(--slate-100);
        }

        /* Dynamic Category Badge */
        .spec-badge {
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 5px;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }
        .spec-badge.bg-general {
            background: var(--slate-100);
            color: var(--slate-600);
            border: 1px solid var(--slate-200);
        }
        .spec-badge.bg-dynamic {
            background: #dbeafe;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        /* Bottom Real-Time Stock KPI Cards */
        .stock-overview-header {
            color: var(--dark-slate);
            font-size: 0.8rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-top: 16px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .stock-kpi-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 9px;
            padding: 9px 11px;
            box-shadow: var(--card-shadow);
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            cursor: pointer;
            position: relative;
            user-select: none;
        }
        .stock-kpi-card:hover {
            transform: translateY(-3px);
            border-color: #3b82f6;
            box-shadow: 0 10px 20px -4px rgba(37, 99, 235, 0.15), 0 4px 6px -2px rgba(37, 99, 235, 0.05);
        }
        .stock-kpi-card:active {
            transform: translateY(-1px);
        }
        .kpi-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 4px;
        }
        .kpi-title {
            font-size: 0.68rem;
            font-weight: 700;
            color: var(--slate-700);
            text-transform: uppercase;
            letter-spacing: 0.25px;
        }
        .kpi-icon-circle {
            width: 26px;
            height: 26px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
        }
        .kpi-count {
            font-size: 1.22rem;
            font-weight: 800;
            color: var(--dark-slate);
            letter-spacing: -0.02em;
            line-height: 1.1;
        }
        .kpi-action-hint {
            font-size: 0.64rem;
            color: var(--slate-400);
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 6px;
            padding-top: 4px;
            border-top: 1px dashed #f1f5f9;
            font-weight: 600;
            transition: color 0.18s ease;
        }
        .stock-kpi-card:hover .kpi-action-hint {
            color: var(--primary);
        }

        /* Palette styling for category tiles */
        .kpi-server { background: #eff6ff; color: #2563eb; }
        .kpi-laptop { background: #e0e7ff; color: #4338ca; }
        .kpi-desktop { background: #f0f9ff; color: #0284c7; }
        .kpi-printer { background: #ecfdf5; color: #059669; }
        .kpi-scanner { background: #f0fdfa; color: #0d9488; }
        .kpi-router { background: #fffbeb; color: #d97706; }
        .kpi-switch { background: #ecfeff; color: #0891b2; }
        .kpi-cctv { background: #faf5ff; color: #7c3aed; }
        .kpi-dvr { background: #fdf4ff; color: #c026d3; }
        .kpi-photocopier { background: #f0fdf4; color: #16a34a; }
        .kpi-projector { background: #fff1f2; color: #e11d48; }
        .kpi-pabx { background: #fff7ed; color: #ea580c; }
        .kpi-attendance { background: #f5f3ff; color: #6d28d9; }
        .kpi-accessories { background: #f8fafc; color: #475569; }
        .kpi-firewall { background: #fef2f2; color: #dc2626; }

        /* Drill-down modal custom styles */
        .drill-metric-pill {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 3px 10px;
            font-size: 0.74rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
    <link rel="stylesheet" href="css/stock_in_page.css?v=20261027">
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-3 stock-page-workspace" style="height: 100vh; overflow-y: auto;">
    
    <!-- Hero Header & Breadcrumb -->
    <div class="page-header-banner d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="breadcrumb-nav">
                <a href="dashboard.php"><i class="fas fa-home me-1"></i> Dashboard</a>
                <span class="mx-1">/</span>
                <span>Inventory</span>
                <span class="mx-1">/</span>
                <span class="text-slate-600">Stock In</span>
            </div>
            <h4 class="page-title">
                <span class="page-title-icon"><i class="fas fa-dolly-flatbed"></i></span>
                Detailed Asset Stock In
            </h4>
            <p class="page-subtitle">Receive inventory items, configure hardware specifications, allocate tags, and upload procurement files.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="purchase_history.php" class="btn btn-secondary-outline">
                <i class="fas fa-chart-line text-primary"></i> Purchase Analytics
            </a>
        </div>
    </div>

    <?= $message ?>


    
    <?php
    // Fetch Pending Requisition Groups for Section B
    $pending_groups = [];
    $pending_units_total = 0;
    try {
        $p_comp_filter = "";
        $p_params = [];
        if (!$is_super_admin && !empty($user_branch)) {
            $p_comp_filter = " AND (s.company_code = :u_comp OR ((s.company_code IS NULL OR TRIM(s.company_code) = '') AND s.consignee_company = :u_comp))";
            $p_params[':u_comp'] = $user_branch;
        }

        $p_sql = "
            SELECT 
                s.requisition_id,
                s.requisition_item_id,
                s.brand_model,
                s.specification,
                s.product_id,
                s.company_code,
                p.category,
                COUNT(*) as total_units,
                SUM(CASE WHEN s.details_status = 'pending' THEN 1 ELSE 0 END) as pending_units,
                MIN(s.sr_date) as min_date,
                MIN(s.challan_no) as challan_no,
                MIN(s.purchase_from) as purchase_from
            FROM stock_in s
            LEFT JOIN products p ON s.product_id = p.id
            WHERE (s.requisition_id IS NOT NULL AND s.requisition_id != '')
              {$p_comp_filter}
            GROUP BY s.requisition_id, s.requisition_item_id, s.brand_model, s.specification, s.product_id, s.company_code, p.category
            HAVING pending_units > 0
            ORDER BY s.id DESC
        ";
        $p_stmt = $pdo->prepare($p_sql);
        $p_stmt->execute($p_params);
        $pending_groups = $p_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pending_groups as &$pg) {
            $pending_units_total += (int)$pg['pending_units'];

            $u_sql = "
                SELECT 
                    id, product_id, company_code, unique_id, sl_no,
                    purbani_serial_number, prd_serial_number,
                    replacement_warranty, service_warranty,
                    purchase_for_user, purchased_for_user_id,
                    purchased_user_designation, purchased_user_dept, purchased_user_section,
                    details_status
                FROM stock_in
                WHERE requisition_id = :req_id
                  AND details_status = 'pending'
                  " . ($pg['requisition_item_id'] ? "AND requisition_item_id = :item_id" : "AND brand_model = :brand") . "
                ORDER BY id ASC
            ";
            $u_p = [':req_id' => $pg['requisition_id']];
            if ($pg['requisition_item_id']) {
                $u_p[':item_id'] = $pg['requisition_item_id'];
            } else {
                $u_p[':brand'] = $pg['brand_model'];
            }
            $u_st = $pdo->prepare($u_sql);
            $u_st->execute($u_p);
            $pg['units'] = $u_st->fetchAll(PDO::FETCH_ASSOC);

            $cat_name = $pg['category'] ?: 'General';
            $pg['category_name'] = $cat_name;
            $pg['category_short'] = get_shortname_for_category($pdo, $cat_name);
            $pg['next_serial'] = function_exists('get_next_category_serial_no') 
                ? get_next_category_serial_no($pdo, $cat_name, $pg['company_code']) 
                : 1;
        }
        unset($pg);
    } catch (Exception $e) {}

    $employees_cache = [];
    try {
        if (!$is_super_admin && !empty($user_branch)) {
            $st_emp = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE company = ? OR company = 'HO' OR company IS NULL OR TRIM(company) = '' ORDER BY name ASC");
            $st_emp->execute([$user_branch]);
            $employees_cache = $st_emp->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $st_emp = $pdo->query("SELECT emp_id, name, designation, department, section, company FROM employee_info ORDER BY name ASC");
            $employees_cache = $st_emp->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {}
    ?>

    <!-- SECTION B: FROM REQUISITION, DETAILS PENDING — now on its own page -->
    <?php if ($pending_units_total > 0): ?>
    <div class="alert d-flex align-items-center justify-content-between p-2 px-3 mb-3 border rounded-3 shadow-xs"
         style="background: linear-gradient(90deg,#fffbeb 0%,#fef3c7 100%); border-color:#fcd34d !important;">
        <div class="d-flex align-items-center gap-2">
            <span style="width:32px;height:32px;border-radius:8px;background:rgba(217,119,6,.15);color:#d97706;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0;">
                <i class="fas fa-boxes-packing"></i>
            </span>
            <div>
                <strong style="color:#92400e;font-size:.84rem;">Requisition Units Pending Serial / Employee Details</strong>
                <div style="font-size:.73rem;color:#b45309;">
                    <strong><?= $pending_units_total ?></strong> unit<?= $pending_units_total === 1 ? '' : 's' ?> across
                    <strong><?= count($pending_groups) ?></strong> line<?= count($pending_groups) === 1 ? '' : 's' ?> are waiting for hardware serial numbers and employee assignments.
                </div>
            </div>
        </div>
        <a href="pending_details.php" class="btn btn-sm btn-warning text-dark fw-bold shadow-sm d-inline-flex align-items-center gap-1" style="font-size:.75rem;padding:4px 12px;">
            <i class="fas fa-boxes-packing"></i> Fill in Pending Details &rarr;
        </a>
    </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data">
        <!-- Section 1: Basic & Identity Information -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-layer-group"></i></span>
                    <span>1. Basic & Identity Information</span>
                </div>
            </div>
            <div class="section-body">
                <div class="row g-2">
                    <div class="col-md-2">
                        <?php if($is_super_admin): ?>
                            <label class="form-label required">Company Code</label>
                            <select name="company_code" class="form-select form-select-primary" required>
                                <option value="">-- Select Company --</option>
                                <?php
                                $companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS'];
                                foreach($companies as $cmp) echo "<option value='$cmp'>$cmp</option>";
                                ?>
                            </select>
                        <?php else: ?>
                            <label class="form-label">Company Code (Auto)</label>
                            <input type="text" class="form-control" style="background-color: var(--slate-100);" value="<?= htmlspecialchars($user_branch) ?>" disabled>
                            <input type="hidden" name="company_code" value="<?= htmlspecialchars($user_branch) ?>">
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Category / Master Product</label>
                        <select name="category_id" id="category_select" class="form-select form-select-primary fw-semibold" required>
                            <option value="">-- Select Category / Master Product --</option>
                            <?php
                            $cat_stmt = $pdo->query("SELECT id, name, slug, short_name FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
                            while ($c_row = $cat_stmt->fetch(PDO::FETCH_ASSOC)): 
                            ?>
                                <option value="<?= $c_row['id'] ?>" data-slug="<?= htmlspecialchars($c_row['slug']) ?>" data-short="<?= htmlspecialchars($c_row['short_name'] ?? '') ?>"><?= htmlspecialchars($c_row['name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Model Name</label>
                        <select name="model_select" id="model_select" class="form-select form-select-primary fw-semibold" required disabled>
                            <option value="">-- Choose Category First --</option>
                        </select>
                        <input type="text" name="custom_model_input" id="custom_model_input" class="form-control form-control-primary mt-1 d-none" placeholder="Type custom model name...">
                        <input type="hidden" name="product_id" id="product_id" value="">
                        <input type="hidden" name="brand_model" id="brand_model_hidden" value="">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label required">Unique Code (Prefix)</label>
                        <select name="unique_id" id="unique_id" class="form-select form-select-primary fw-semibold" required>
                            <option value="">Select Code...</option>
                            <?php
                            $list_stmt = $pdo->query("SELECT name, short_name FROM categories WHERE short_name IS NOT NULL AND short_name != '' ORDER BY short_name ASC");
                            while ($l_row = $list_stmt->fetch(PDO::FETCH_ASSOC)):
                            ?>
                                <option value="<?= htmlspecialchars($l_row['short_name']) ?>"><?= htmlspecialchars($l_row['short_name']) ?> — <?= htmlspecialchars($l_row['name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label required">Quantity</label>
                        <input type="number" name="quantity" id="quantity" class="form-control form-control-primary text-center fw-bold" min="1" value="1" required>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dynamic Category Specification Section -->
        <div class="section-card" id="spec-section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-microchip"></i></span>
                    <span>Asset Specifications</span>
                    <span id="spec-category-badge" class="spec-badge bg-general ms-2">General Asset</span>
                </div>
            </div>
            <div class="section-body">
                <div class="row g-2" id="dynamic-spec-container">
                    <div class="col-md-4">
                        <label class="form-label required">Brand / Model</label>
                        <input type="text" name="brand_model" id="brand_model" class="form-control" placeholder="e.g. HP EliteBook 840 G6" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Specification Details</label>
                        <input type="text" name="specification" class="form-control" placeholder="Enter general specification details...">
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 2: Serial & Tracking Numbers -->
        <div class="section-card" id="serial-section-card" style="display: none;">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-barcode"></i></span>
                    <span>2. Serial & Tracking Numbers (Serialized Hardware)</span>
                </div>
            </div>
            <div class="section-body" id="serial-section-body">
                <!-- Dynamic Serial Rows will be rendered here for Serialized Assets -->
            </div>
        </div>

        <!-- Section 3: Purchase & Warranty Details -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-receipt"></i></span>
                    <span>3. Purchase & Warranty Details</span>
                </div>
            </div>
            <div class="section-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label required">SR Date</label>
                        <input type="date" name="sr_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Consignee Company</label>
                        <input type="text" name="consignee_company" class="form-control" placeholder="Delivered to branch/company">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Challan / Invoice No.</label>
                        <input type="text" name="challan_no" class="form-control" placeholder="e.g. CH-90210">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Purchase From (Vendor)</label>
                        <input type="text" name="purchase_from" class="form-control" placeholder="Vendor / Supplier name">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Unit Price (BDT / ৳)</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-slate-600 fw-bold">৳</span>
                            <input type="number" name="unit_price" id="unit_price" class="form-control text-end fw-semibold" placeholder="0.00" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Replacement Warranty</label>
                        <input type="text" name="replacement_warranty" class="form-control" placeholder="e.g. 1 Year Replacement">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Service Warranty</label>
                        <input type="text" name="service_warranty" class="form-control" placeholder="e.g. 3 Years Service Warranty">
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 4: Assignment & Status -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-user-check"></i></span>
                    <span>4. Initial Assignment & Status</span>
                </div>
            </div>
            <div class="section-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label">Purchased For User ID</label>
                        <input type="text" name="purchased_for_user_id" class="form-control" placeholder="Enter Emp ID (Auto-fills)">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Purchased For User</label>
                        <input type="text" name="purchase_for_user" class="form-control" placeholder="Employee Name">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">User Designation</label>
                        <input type="text" name="purchased_user_designation" class="form-control" placeholder="e.g. Executive">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">User Department</label>
                        <input type="text" name="purchased_user_dept" class="form-control" placeholder="e.g. IT / Marketing">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">User Section</label>
                        <input type="text" name="purchased_user_section" class="form-control" placeholder="e.g. Software / Accounts">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Existing User Company</label>
                        <input type="text" name="existing_user_company" class="form-control" placeholder="e.g. HO">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Present Status</label>
                        <select name="present_status" class="form-select">
                            <option value="In Stock">In Stock</option>
                            <option value="Assigned">Assigned</option>
                            <option value="Damaged">Damaged</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Comments / Remarks</label>
                        <input type="text" name="comments" class="form-control" placeholder="Additional notes...">
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 5: Procurement Documents -->
        <div class="section-card" id="procurement-docs-section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-file-invoice"></i></span>
                    <span>5. Procurement Documents</span>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-2 px-2 py-1" style="font-size: 0.72rem; font-weight: 700; letter-spacing: 0.3px;">
                        <i class="fas fa-asterisk me-1" style="font-size: 0.65rem;"></i> Mandatory Section
                    </span>
                </div>
                <div class="text-muted" style="font-size: 0.78rem;">
                    <span class="text-danger fw-bold">* At least 1 document file required</span>
                </div>
            </div>
            <div class="section-body">
                <div class="table-custom-wrapper">
                    <div class="table-responsive">
                        <table class="table align-middle text-center" id="documents-table">
                            <thead>
                                <tr>
                                    <th width="25%" class="text-start ps-3">Document Type *</th>
                                    <th width="35%" class="text-start">Document File *</th>
                                    <th width="32%" class="text-start">Remarks</th>
                                    <th width="8%">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="document-row">
                                    <td class="text-start ps-3">
                                        <select name="document_type[]" class="form-select form-select-sm" required>
                                            <option value="Challan">Supplier Challan</option>
                                            <option value="Invoice">Purchase Invoice</option>
                                            <option value="Warranty">Warranty Card</option>
                                            <option value="Purchase Order">Purchase Order</option>
                                            <option value="Delivery Note">Delivery Note</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </td>
                                    <td class="text-start">
                                        <input type="file" name="document_file[]" class="form-control form-control-sm doc-file-input" accept=".pdf,.jpg,.jpeg,.png">
                                        <div class="invalid-feedback" style="font-size: 0.76rem;">Please select a valid document file (.pdf, .jpg, .png).</div>
                                    </td>
                                    <td class="text-start">
                                        <input type="text" name="document_remarks[]" class="form-control form-control-sm" placeholder="Optional document remarks">
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-doc-row" title="Remove Document"><i class="fas fa-trash-can"></i></button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-1">
                    <button type="button" class="btn btn-add-doc" id="add-doc-row">
                        <i class="fas fa-plus me-1"></i> Add Another Document
                    </button>
                    <div class="text-muted" style="font-size: 0.78rem;">
                        <i class="fas fa-circle-info text-primary me-1"></i> <strong>Accepted Formats:</strong> PDF, JPG, PNG (Max: 20 MB per file)
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Submit Actions -->
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-2 mb-3">
            <button type="submit" name="submit_stock_in" id="btn_submit_stock_in" class="btn btn-primary-action">
                <i class="fas fa-floppy-disk"></i> Save Stock In Entry
            </button>
        </div>
    </form>

    <!-- Mandatory Procurement Document Popup Modal -->
    <div class="modal fade" id="procurementDocRequiredModal" tabindex="-1" aria-labelledby="procurementDocRequiredModalLabel" aria-hidden="true" data-bs-backdrop="static">
      <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 20px 40px -10px rgba(15, 23, 42, 0.25); overflow: hidden;">
          <div class="modal-header border-0 pb-0 pt-4 px-4 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
              <div style="width: 46px; height: 46px; border-radius: 12px; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 1.35rem;">
                <i class="fas fa-file-circle-exclamation"></i>
              </div>
              <div>
                <h5 class="modal-title fw-bold text-dark mb-0" id="procurementDocRequiredModalLabel" style="font-size: 1.15rem; letter-spacing: -0.01em;">Procurement Document Required</h5>
                <span class="text-muted" style="font-size: 0.8rem;">Section 5 cannot be left empty</span>
              </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body px-4 py-3" style="font-size: 0.92rem; color: #475569; line-height: 1.55;">
            <p class="mb-2">
              You must upload at least <strong>one valid procurement document</strong> (such as a <strong>Supplier Challan</strong>, <strong>Purchase Invoice</strong>, or <strong>Warranty Card</strong>) before saving this Stock In record.
            </p>
            <div class="p-2.5 px-3 rounded-3" style="background: #f8fafc; border: 1px solid #e2e8f0; font-size: 0.82rem;">
              <i class="fas fa-shield-halved text-primary me-1.5"></i> All previous form entries and serial numbers are <strong>fully preserved</strong>.
            </div>
          </div>
          <div class="modal-footer border-0 pt-0 pb-4 px-4 d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-secondary-outline px-3 py-2" data-bs-dismiss="modal" style="font-size: 0.875rem;">Cancel</button>
            <button type="button" class="btn btn-primary-action px-4 py-2" id="btn-focus-doc-section" style="font-size: 0.875rem;">
              <i class="fas fa-arrow-up-from-bracket me-1"></i> Attach Document Now
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Real-Time Stock-In Category Drill-Down Modal -->
    <div class="modal fade" id="stockInDrillDownModal" tabindex="-1" aria-labelledby="stockInDrillDownModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.25); overflow: hidden;">
          
          <!-- Modal Header -->
          <div class="modal-header py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #f1f5f9;">
            <div class="d-flex align-items-center gap-3">
              <div id="modalCategoryIconCircle" class="kpi-icon-circle kpi-laptop" style="width: 38px; height: 38px; font-size: 1.1rem; border-radius: 10px;">
                <i id="modalCategoryIcon" class="fas fa-laptop"></i>
              </div>
              <div>
                <div class="d-flex align-items-center gap-2">
                  <h5 class="modal-title fw-bold text-dark mb-0" id="modalCategoryTitle" style="font-size: 1.15rem; letter-spacing: -0.01em;">Category Stock-In Records</h5>
                  <span id="modalHeaderBadge" class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-0.5" style="font-size: 0.72rem; font-weight: 700;">Active Inventory</span>
                </div>
                <p class="text-muted mb-0" style="font-size: 0.78rem;">Detailed view of procurement batches, hardware specifications, serial identifiers, and documents.</p>
              </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <!-- Quick Metrics Bar & Search Controls -->
          <div class="px-4 py-2.5 d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
            <div class="d-flex flex-wrap align-items-center gap-2">
              <div class="drill-metric-pill">
                <span class="text-muted">Total Units:</span> <strong id="drillTotalRecords" class="text-dark">0</strong>
              </div>
              <div class="drill-metric-pill">
                <span class="text-muted">In Stock:</span> <strong id="drillInStockCount" class="text-success">0</strong>
              </div>
              <div class="drill-metric-pill">
                <span class="text-muted">Assigned:</span> <strong id="drillAssignedCount" class="text-primary">0</strong>
              </div>
              <div class="drill-metric-pill">
                <span class="text-muted">Total Valuation:</span> <strong id="drillTotalValuation" class="text-dark">৳ 0.00</strong>
              </div>
            </div>

            <!-- Filter Controls -->
            <div class="d-flex align-items-center gap-2">
              <div class="input-group input-group-sm" style="width: 240px;">
                <span class="input-group-text bg-white border-end-0 text-muted" style="border-radius: 6px 0 0 6px;"><i class="fas fa-search"></i></span>
                <input type="text" id="drillSearchInput" class="form-control border-start-0" placeholder="Filter model, serial, challan..." style="border-radius: 0 6px 6px 0; font-size: 0.78rem;">
              </div>
              <select id="drillStatusFilter" class="form-select form-select-sm" style="width: 130px; font-size: 0.78rem; border-radius: 6px;">
                <option value="">All Statuses</option>
                <option value="In Stock">In Stock</option>
                <option value="Assigned">Assigned</option>
              </select>
            </div>
          </div>

          <!-- Modal Body -->
          <div class="modal-body p-0" style="min-height: 280px; max-height: calc(80vh - 180px); background: #ffffff;">
            
            <!-- Loading State -->
            <div id="drillLoading" class="text-center py-5">
              <div class="spinner-border text-primary" role="status" style="width: 2.2rem; height: 2.2rem;">
                <span class="visually-hidden">Loading...</span>
              </div>
              <div class="text-muted mt-2 fw-medium" style="font-size: 0.85rem;">Retrieving stock-in procurement details...</div>
            </div>

            <!-- Empty State -->
            <div id="drillEmpty" class="text-center py-5 d-none">
              <div class="mb-3 text-slate-300">
                <i class="fas fa-box-open fa-3x" style="color: #cbd5e1;"></i>
              </div>
              <h6 class="fw-bold text-dark mb-1" style="font-size: 0.95rem;">No Stock-In Records Found</h6>
              <p class="text-muted small mb-3">No procurement entries have been recorded yet for this category.</p>
              <button type="button" class="btn btn-sm btn-primary-action px-3 py-1.5" id="btnDrillStockInNow">
                <i class="fas fa-plus me-1"></i> Stock In New Asset
              </button>
            </div>

            <!-- Product Summary Bar (Per-Model Quick Filter) -->
            <div id="drillProductSummarySection" class="p-2.5 px-4 bg-light border-bottom d-none" style="font-size:0.78rem;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="text-muted fw-bold" style="font-size:0.72rem; text-transform:uppercase;"><i class="fas fa-boxes-stacked me-1 text-primary"></i> Products in this category:</span>
                    <div class="d-flex align-items-center gap-1.5 flex-wrap" id="drillProductSummaryPills">
                        <!-- Populated dynamically via JS -->
                    </div>
                </div>
            </div>

            <!-- Data Table Container -->
            <div id="drillTableContainer" class="d-none">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.78rem; border-collapse: separate; border-spacing: 0;">
                  <thead style="background: #f8fafc; position: sticky; top: 0; z-index: 2; border-bottom: 1px solid #e2e8f0;">
                    <tr>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700; width: 60px;">ID / Co.</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700;">Serial Identifiers</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700;">Model & Specifications</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700;">Assigned User / Employee</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700;">Vendor & Challan</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700;">Cost & Pricing</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace" style="font-size: 0.68rem; font-weight: 700; width: 110px;">Status</th>
                      <th class="py-2.5 px-3 text-uppercase text-secondary font-monospace text-center" style="font-size: 0.68rem; font-weight: 700; width: 95px;">Document</th>
                    </tr>
                  </thead>
                  <tbody id="drillTableBody">
                    <!-- Populated dynamically via JS -->
                  </tbody>
                </table>
              </div>
            </div>

          </div>

          <!-- Modal Footer -->
          <div class="modal-footer py-2.5 px-4 d-flex align-items-center justify-content-between" style="background: #ffffff; border-top: 1px solid #f1f5f9;">
            <div class="text-muted" style="font-size: 0.75rem;">
              <span id="drillFooterCount">Showing 0 records</span>
            </div>
            <div class="d-flex align-items-center gap-2">
              <button type="button" class="btn btn-secondary-outline py-1 px-3" data-bs-dismiss="modal" style="font-size: 0.8rem;">
                <i class="fas fa-times me-1"></i> Close
              </button>
            </div>
          </div>

        </div>
      </div>
    </div>

    <!-- Bottom Real-Time Stock Overview -->
    <div class="stock-overview-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="d-flex align-items-center text-dark fw-bold" style="font-size: 0.84rem;">
                <i class="fas fa-chart-pie text-primary me-2"></i> Real-Time Live Stock Overview
            </span>
            <div class="btn-group btn-group-sm ms-2 shadow-xs" role="group" id="stockOverviewViewToggle">
                <button type="button" class="btn btn-primary active py-1 px-2.5" id="btnViewByCategory" style="font-size: 0.74rem; font-weight: 600;">
                    <i class="fas fa-layer-group me-1"></i> By Category (<?= count($categories_meta) ?>)
                </button>
                <button type="button" class="btn btn-outline-primary py-1 px-2.5" id="btnViewByProduct" style="font-size: 0.74rem; font-weight: 600;">
                    <i class="fas fa-boxes-stacked me-1"></i> By Product (<?= count($product_live_stock) ?>)
                </button>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <small class="text-muted d-none d-sm-inline" style="font-size: 0.72rem;"><i class="fas fa-hand-pointer text-primary me-1"></i> Click category cards to drill-down or switch to By Product view</small>
        </div>
    </div>
    
    <!-- View 1: Category KPI Cards Grid -->
    <div id="viewCategoryContainer" class="row g-2 mb-3">
    <?php
    foreach($categories_meta as $key => $meta):
        $count = isset($dash_counts[$key]) ? $dash_counts[$key] : 0;
    ?>
    <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 col-6">
        <div class="stock-kpi-card"
             data-category="<?= htmlspecialchars($meta['slug']) ?>"
             data-category-name="<?= htmlspecialchars($meta['title']) ?>"
             data-category-icon="<?= htmlspecialchars($meta['icon']) ?>"
             data-category-class="<?= htmlspecialchars($meta['class']) ?>"
             role="button"
             tabindex="0"
             title="Click to view all <?= htmlspecialchars($meta['title']) ?> stock-in records">
            <div class="kpi-top-row">
                <span class="kpi-title"><?= htmlspecialchars($meta['title']) ?></span>
                <span class="kpi-icon-circle <?= $meta['class'] ?>">
                    <i class="fas <?= $meta['icon'] ?>"></i>
                </span>
            </div>
            <div class="kpi-count"><?= number_format($count) ?></div>
            <div class="kpi-action-hint">
                <span>View Details</span>
                <i class="fas fa-arrow-right"></i>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>

    <!-- View 2: Product-wise Real-Time Live Stock Table -->
    <div id="viewProductContainer" class="mb-3 d-none">
        <div class="card border rounded-3 shadow-xs overflow-hidden" style="background:#ffffff; border-color: #e2e8f0 !important;">
            <!-- Filter Toolbar -->
            <div class="p-2.5 px-3 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap flex-grow-1">
                    <div class="input-group input-group-sm" style="max-width: 280px;">
                        <span class="input-group-text bg-white border-end-0 text-muted" style="border-radius: 6px 0 0 6px;"><i class="fas fa-search"></i></span>
                        <input type="text" id="productLiveSearchInput" class="form-control border-start-0" placeholder="Search product name, category..." style="border-radius: 0 6px 6px 0; font-size: 0.78rem;">
                    </div>
                    <select id="productLiveCategoryFilter" class="form-select form-select-sm" style="width: auto; min-width: 150px; font-size: 0.78rem; border-radius: 6px;">
                        <option value="">All Categories (All)</option>
                        <?php 
                        $distinct_cats = [];
                        foreach ($product_live_stock as $pls) {
                            if (!empty($pls['category'])) {
                                $distinct_cats[$pls['category']] = true;
                            }
                        }
                        ksort($distinct_cats);
                        foreach (array_keys($distinct_cats) as $dc): 
                        ?>
                            <option value="<?= htmlspecialchars(strtolower($dc)) ?>"><?= htmlspecialchars($dc) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="productLiveStatusFilter" class="form-select form-select-sm" style="width: auto; font-size: 0.78rem; border-radius: 6px;">
                        <option value="">All Stock Levels</option>
                        <option value="instock">In Stock Only (&gt; 0)</option>
                        <option value="outofstock">Out of Stock (0)</option>
                    </select>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-white text-dark border px-2.5 py-1.5" style="font-size:0.75rem;">
                        Products: <strong id="prodFilterCount"><?= count($product_live_stock) ?></strong>
                    </span>
                    <span class="badge bg-primary text-white px-2.5 py-1.5" style="font-size:0.75rem;">
                        Total Live Units: <strong><?= number_format(array_sum(array_column($product_live_stock, 'live_stock'))) ?></strong>
                    </span>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                <table class="table table-hover align-middle mb-0" id="productLiveStockTable" style="font-size: 0.79rem;">
                    <thead class="table-light sticky-top" style="z-index: 2; font-size: 0.71rem; text-transform: uppercase; letter-spacing: 0.3px; border-bottom: 1px solid #e2e8f0;">
                        <tr>
                            <th style="width: 4%;" class="text-center">#</th>
                            <th style="width: 32%;">Product / Model Name</th>
                            <th style="width: 18%;">Category</th>
                            <th style="width: 14%;" class="text-center">Real-Time Stock</th>
                            <th style="width: 16%;" class="text-center">Stock-In Status</th>
                            <th style="width: 10%;" class="text-end">Unit Price</th>
                            <th style="width: 6%;" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($product_live_stock)): ?>
                            <tr id="rowProductEmpty">
                                <td colspan="7" class="text-center py-4 text-muted">No products registered yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($product_live_stock as $p_idx => $p_item): 
                                $stk = (int)$p_item['live_stock'];
                                $in_stk_units = (int)$p_item['unassigned_stock_in_qty'];
                                $assigned_units = (int)$p_item['assigned_stock_in_qty'];
                                $cat_badge_class = 'bg-secondary-subtle text-secondary border';
                                $c_lower = strtolower($p_item['category'] ?? '');
                                if (strpos($c_lower, 'laptop') !== false) $cat_badge_class = 'bg-primary-subtle text-primary border border-primary-subtle';
                                elseif (strpos($c_lower, 'printer') !== false) $cat_badge_class = 'bg-success-subtle text-success border border-success-subtle';
                                elseif (strpos($c_lower, 'cctv') !== false) $cat_badge_class = 'bg-info-subtle text-info border border-info-subtle';
                                elseif (strpos($c_lower, 'server') !== false) $cat_badge_class = 'bg-dark-subtle text-dark border';
                            ?>
                            <tr class="product-live-row"
                                data-product-id="<?= (int)$p_item['id'] ?>"
                                data-name="<?= htmlspecialchars(strtolower($p_item['product_name'])) ?>"
                                data-category="<?= htmlspecialchars(strtolower($p_item['category'])) ?>"
                                data-has-stock="<?= $stk > 0 ? '1' : '0' ?>">
                                <td class="text-center text-muted fw-bold"><?= $p_idx + 1 ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="kpi-icon-circle kpi-accessories" style="width: 26px; height: 26px; font-size: 0.75rem; border-radius: 6px; flex-shrink: 0;">
                                            <i class="fas fa-cube"></i>
                                        </div>
                                        <div>
                                            <strong class="text-dark d-block" style="font-size:0.83rem;"><?= htmlspecialchars($p_item['product_name']) ?></strong>
                                            <span class="badge bg-light text-muted border px-1.5 py-0.5" style="font-size:0.64rem;"><?= htmlspecialchars($p_item['tracking_type'] ?: 'Serialized Asset') ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= $cat_badge_class ?> px-2 py-1 fw-bold" style="font-size:0.71rem;">
                                        <?= htmlspecialchars($p_item['category'] ?: 'General') ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <?php if ($stk > 0): ?>
                                        <span class="badge bg-success text-white fw-bold px-2.5 py-1" style="font-size: 0.8rem; border-radius: 6px;">
                                            <i class="fas fa-check-circle me-1"></i><?= $stk ?> Unit<?= $stk === 1 ? '' : 's' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border px-2 py-0.5" style="font-size: 0.72rem;">
                                            0 (Out of Stock)
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center" style="font-size:0.74rem;">
                                    <?php if ($p_item['total_stock_in_qty'] > 0): ?>
                                        <span class="text-success fw-semibold" title="Unassigned in Stock"><?= $in_stk_units ?> in stock</span>
                                        <?php if ($assigned_units > 0): ?>
                                            <span class="text-muted"> &middot; </span>
                                            <span class="text-primary fw-semibold" title="Assigned to Employees"><?= $assigned_units ?> assigned</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold font-monospace" style="font-size:0.79rem;">
                                    <?= ((float)$p_item['unit_price'] > 0) ? ('৳ ' . number_format($p_item['unit_price'], 2)) : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" 
                                            class="btn btn-sm btn-outline-primary btn-quick-stockin-product py-0.5 px-2 text-nowrap" 
                                            style="font-size:0.72rem; font-weight:600;"
                                            data-product-id="<?= (int)$p_item['id'] ?>"
                                            data-product-name="<?= htmlspecialchars($p_item['product_name']) ?>"
                                            data-category="<?= htmlspecialchars($p_item['category']) ?>"
                                            title="Quick Stock In this Product">
                                        <i class="fas fa-plus me-1"></i>Stock In
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showToast(message, type) {
        type = type || 'success';
        var bgClass = type === 'success' ? 'bg-success text-white' : (type === 'danger' || type === 'error' ? 'bg-danger text-white' : 'bg-primary text-white');
        var iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
        var $container = $('.toast-container');
        if ($container.length === 0) {
            $('body').append('<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999; margin-top: 15px; margin-right: 15px;"></div>');
            $container = $('.toast-container');
        }
        var toastId = 'toast-' + Date.now();
        var toastHtml = '<div id="' + toastId + '" class="toast align-items-center ' + bgClass + ' border-0 shadow-lg fade show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="4000">' +
            '<div class="d-flex align-items-center py-2 px-3">' +
                '<i class="fas ' + iconClass + ' me-2 fs-5"></i>' +
                '<div class="flex-grow-1" style="font-size: 0.88rem; font-weight: 500;">' + escapeHtml(message) + '</div>' +
                '<button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast" aria-label="Close"></button>' +
            '</div>' +
        '</div>';
        $container.append(toastHtml);
        var el = document.getElementById(toastId);
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            var bsToast = new bootstrap.Toast(el, { delay: 4000, autohide: true });
            bsToast.show();
        } else {
            setTimeout(function() { $('#' + toastId).fadeOut(400, function() { $(this).remove(); }); }, 4000);
        }
    }

    function syncBrandModelToSpecs(val) {
        var $specBm = $('#dynamic-spec-container #brand_model');
        if ($specBm.length) {
            $specBm.val(val);
        }
    }

    function updateSerialFields() {
        var productId = $('#product_id').val();
        var categoryId = $('#category_select').val();
        var uniqueId = $('#unique_id').val();
        var quantity = parseInt($('#quantity').val()) || 1;
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        
        if (!productId && !categoryId && !uniqueId) {
            $('#serial-section-card').hide();
            return;
        }
        
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: {
                action: 'get_tracking_info',
                product_id: productId,
                category_id: categoryId,
                unique_id: uniqueId,
                company_code: companyCode
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    var shortName = response.short_name || '';
                    if (!$('#unique_id').val()) {
                        $('#unique_id').val(shortName);
                    }
                    
                    var activeUniqueCode = $('#unique_id').val() || shortName;

                    if (response.tracking_type === 'Serialized Asset') {
                        $('#serial-section-card').show();
                        var html = '<div class="table-custom-wrapper">';
                        if (quantity > 1) {
                            html += '<div class="p-2.5 mb-2 bg-light rounded-2 border d-flex align-items-center justify-content-between gap-2">' +
                                '<div class="flex-grow-1">' +
                                '<textarea id="manual_paste_serials" class="form-control form-control-sm font-monospace" rows="1" style="font-size: 0.8rem;" placeholder="Paste hardware serial numbers in bulk (one per line)..."></textarea>' +
                                '</div>' +
                                '<button type="button" class="btn btn-sm btn-primary text-nowrap py-1 px-2.5" id="btn_apply_manual_paste" style="font-size: 0.75rem; font-weight: 600;"><i class="fas fa-arrow-down me-1"></i>Distribute Serials</button>' +
                                '</div>';
                        }
                        html += '<div class="table-responsive"><table class="table align-middle text-center">' +
                            '<thead><tr>' +
                            '<th width="4%">#</th>' +
                            '<th width="12%">Unique ID</th>' +
                            '<th width="10%">SL No</th>' +
                            '<th width="18%">Company Tag (Auto)</th>' +
                            '<th width="28%">Hardware Serial Number (S/N) *</th>' +
                            '<th width="28%">Assigned Employee (Optional)</th>' +
                            '</tr></thead><tbody>';
                        
                        var nextSerial = parseInt(response.next_serial);
                        
                        for (var i = 0; i < quantity; i++) {
                            var slNo = nextSerial + i;
                            var prodSerial = companyCode + '-' + activeUniqueCode + '-' + slNo;
                            html += '<tr>' +
                                '<td class="fw-bold text-slate-400">' + (i + 1) + '</td>' +
                                '<td><input type="text" name="serial_unique_id[]" class="form-control form-control-sm text-center unique-id-input fw-semibold" value="' + activeUniqueCode + '" required></td>' +
                                '<td><input type="number" name="serial_sl_no[]" class="form-control form-control-sm text-center sl-no-input fw-semibold" value="' + slNo + '" required></td>' +
                                '<td><input type="text" name="serial_purbani_serial_number[]" class="form-control form-control-sm text-center prod-serial-input fw-bold" style="background-color: var(--slate-100);" value="' + prodSerial + '" readonly required></td>' +
                                '<td><input type="text" name="prd_serial_number[]" class="form-control form-control-sm mfg-serial-input font-monospace fw-semibold" placeholder="Enter hardware S/N *" required></td>' +
                                '<td><input type="text" name="serial_purchase_for_user[]" list="employees-datalist" class="form-control form-control-sm text-start" placeholder="Select / Type Employee..."></td>' +
                                '</tr>';
                        }
                        
                        html += '</tbody></table></div></div>';
                        $('#serial-section-body').html(html);
                    } else {
                        $('#serial-section-card').hide();
                        $('#serial-section-body').empty();
                    }
                }
            }
        });
    }
    
    // Listen for changes
    function updateCategorySpecFields() {
        var categoryId = $('#category_select').val();
        var productId = $('#product_id').val();
        var uniqueId = $('#unique_id').val();
        
        if (!categoryId && !productId && !uniqueId) return;

        $.ajax({
            url: 'get_category_spec_fields.php',
            type: 'GET',
            data: {
                category_id: categoryId,
                product_id: productId,
                unique_id: uniqueId
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success' && response.html) {
                    $('#dynamic-spec-container').html(response.html);
                    if (response.category) {
                        $('#spec-category-badge').text(response.category.toUpperCase()).removeClass('bg-general').addClass('bg-dynamic');
                    }
                    var curModel = $('#model_select').val();
                    if (curModel && curModel !== '__custom__') {
                        syncBrandModelToSpecs(curModel);
                    } else if ($('#custom_model_input').val()) {
                        syncBrandModelToSpecs($('#custom_model_input').val().trim());
                    }
                }
            }
        });
    }

    // Category / Master Product selection -> AJAX fetch models
    $('#category_select').on('change', function() {
        var catId = $(this).val();
        var selectedOpt = $(this).find('option:selected');
        var catSlug = selectedOpt.data('slug') || '';
        var shortName = selectedOpt.data('short') || '';

        var $modelSelect = $('#model_select');
        var $customInput = $('#custom_model_input');
        $customInput.addClass('d-none').val('');
        $('#brand_model_hidden').val('');
        $('#product_id').val('');
        syncBrandModelToSpecs('');

        if (!catId) {
            $modelSelect.html('<option value="">-- Choose Category First --</option>').prop('disabled', true);
            $('#unique_id').val('');
            $('#serial-section-card').hide();
            return;
        }

        // Auto-select Unique Code if available
        if (shortName) {
            $('#unique_id').val(shortName);
        }

        // Fetch models via AJAX
        $modelSelect.prop('disabled', true).html('<option value="">Loading registered models...</option>');

        $.ajax({
            url: 'get_category_models.php',
            type: 'GET',
            data: { category_id: catId },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    var opts = '<option value="">-- Select Model Name --</option>';

                    if (res.pending_models && res.pending_models.length > 0) {
                        opts += '<optgroup label="📋 From Requisitions (Details Pending)">';
                        res.pending_models.forEach(function(pm) {
                            opts += '<option value="__pending_req__' + pm.requisition_id + '_' + pm.requisition_item_id + '" ' +
                                'data-is-pending="1" ' +
                                'data-req-id="' + escapeHtml(pm.requisition_id) + '" ' +
                                'data-req-item-id="' + pm.requisition_item_id + '" ' +
                                'data-brand="' + escapeHtml(pm.brand_model) + '" ' +
                                'data-spec="' + escapeHtml(pm.specification) + '" ' +
                                'data-product-id="' + (pm.product_id || 0) + '">' +
                                escapeHtml(pm.display_label) +
                                '</option>';
                        });
                        opts += '</optgroup>';
                    }

                    opts += '<optgroup label="📦 Catalog / Master Products">';
                    if (res.models && res.models.length > 0) {
                        res.models.forEach(function(m) {
                            var stockInfo = m.current_stock > 0 ? ' (' + m.current_stock + ' in stock)' : '';
                            opts += '<option value="' + escapeHtml(m.model_name) + '" data-product-id="' + (m.product_id || 0) + '">' + escapeHtml(m.model_name) + stockInfo + '</option>';
                        });
                    } else {
                        opts += '<option value="" disabled>(No pre-registered models found)</option>';
                    }
                    opts += '</optgroup>';
                    opts += '<option value="__custom__">+ Enter New / Custom Model...</option>';
                    $modelSelect.html(opts).prop('disabled', false);

                    if (res.category && res.category.short_name) {
                        $('#unique_id').val(res.category.short_name).trigger('change');
                    }
                } else {
                    $modelSelect.html('<option value="">Failed to load models</option><option value="__custom__">+ Enter New / Custom Model...</option>').prop('disabled', false);
                }
            },
            error: function() {
                $modelSelect.html('<option value="">Error loading models</option><option value="__custom__">+ Enter New / Custom Model...</option>').prop('disabled', false);
            }
        });

        updateCategorySpecFields();
        updateSerialFields();
    });

    // Highlight and scroll to pending group in Section B
    function highlightAndScrollToPendingGroup(reqId, reqItemId) {
        var safeId = (reqId || '').replace(/[^a-zA-Z0-9_\-]/g, '_');
        var targetId = 'pending-group-' + safeId + '-' + reqItemId;
        var $group = $('#' + targetId);
        if ($group.length) {
            $('html, body').animate({
                scrollTop: $group.offset().top - 90
            }, 500);
            $group.css({
                'box-shadow': '0 0 0 4px rgba(245, 158, 11, 0.4)',
                'border-color': '#f59e0b',
                'transition': 'all 0.3s ease'
            });
            setTimeout(function() {
                $group.css({
                    'box-shadow': '',
                    'border-color': ''
                });
            }, 3000);
        }
    }

    // Model selection
    $('#model_select').on('change', function() {
        var val = $(this).val();
        var selectedOpt = $(this).find('option:selected');
        var $customInput = $('#custom_model_input');
        var isPending = selectedOpt.data('is-pending') == '1';

        if (isPending) {
            var reqId = selectedOpt.data('req-id');
            var reqItemId = selectedOpt.data('req-item-id');
            var brand = selectedOpt.data('brand');
            var spec = selectedOpt.data('spec');
            var prodId = selectedOpt.data('product-id');

            $('#brand_model_hidden').val(brand);
            $('#brand_model').val(brand);
            $('#product_id').val(prodId);
            $customInput.addClass('d-none');

            if ($('input[name="specification"]').length) {
                $('input[name="specification"]').val(spec);
            }
            syncBrandModelToSpecs(brand);

            highlightAndScrollToPendingGroup(reqId, reqItemId);
            return;
        }

        if (val === '__custom__') {
            $customInput.removeClass('d-none').val('').focus();
            $('#product_id').val('');
            $('#brand_model_hidden').val('');
            syncBrandModelToSpecs('');
        } else if (val) {
            $customInput.addClass('d-none').val('');
            var prodId = selectedOpt.data('product-id') || 0;
            $('#product_id').val(prodId);
            $('#brand_model_hidden').val(val);
            syncBrandModelToSpecs(val);
            updateSerialFields();
        } else {
            $customInput.addClass('d-none').val('');
            $('#product_id').val('');
            $('#brand_model_hidden').val('');
            syncBrandModelToSpecs('');
        }
    });

    // Manual Stock In: Distribute bulk pasted serials
    $(document).on('click', '#btn_apply_manual_paste', function() {
        var rawText = $('#manual_paste_serials').val();
        if (!rawText || !rawText.trim()) return;
        var lines = rawText.split(/\r?\n/).map(function(s) { return s.trim(); }).filter(function(s) { return s.length > 0; });
        var $inputs = $('#serial-section-body .mfg-serial-input');
        lines.forEach(function(sn, i) {
            if (i < $inputs.length) {
                $($inputs[i]).val(sn);
            }
        });
    });

    // Section B: Distribute bulk pasted serials
    $(document).on('click', '.btn-apply-paste', function() {
        var $card = $(this).closest('.pending-group-card');
        var rawText = $card.find('.paste-serials-input').val();
        if (!rawText || !rawText.trim()) {
            alert('Please paste hardware serial numbers into the textarea first.');
            return;
        }
        var lines = rawText.split(/\r?\n/).map(function(s) { return s.trim(); }).filter(function(s) { return s.length > 0; });
        var $inputs = $card.find('.unit-hardware-serial');
        if (lines.length === 0) {
            alert('No serial numbers detected in pasted text.');
            return;
        }
        lines.forEach(function(sn, i) {
            if (i < $inputs.length) {
                $($inputs[i]).val(sn).removeClass('is-invalid');
            }
        });
        if (lines.length < $inputs.length) {
            $card.find('.group-msg-box').html('<span class="text-warning fw-semibold"><i class="fas fa-info-circle me-1"></i>Pasted ' + lines.length + ' serials for ' + $inputs.length + ' units (' + ($inputs.length - lines.length) + ' remaining).</span>');
        } else {
            $card.find('.group-msg-box').html('<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Applied ' + $inputs.length + ' serial numbers.</span>');
        }
    });

    // Section B: Quick employee dropdown item click
    $(document).on('click', '.employee-quick-dropdown a', function(e) {
        e.preventDefault();
        var $a = $(this);
        var $tr = $a.closest('tr');
        $tr.find('.unit-emp-name').val($a.data('name'));
        $tr.find('.unit-emp-id').val($a.data('id'));
        $tr.find('.unit-emp-desig').val($a.data('desig') || '');
        $tr.find('.unit-emp-dept').val($a.data('dept') || '');
        $tr.find('.unit-emp-sec').val($a.data('sec') || '');
    });

    // Section B: Employee Name input change from datalist
    $(document).on('input change', '.unit-emp-name', function() {
        var val = $(this).val().trim();
        var $tr = $(this).closest('tr');
        var $opt = $('#employees-datalist option').filter(function() {
            return $(this).val().toLowerCase() === val.toLowerCase();
        });
        if ($opt.length > 0) {
            $tr.find('.unit-emp-id').val($opt.data('id') || '');
            $tr.find('.unit-emp-desig').val($opt.data('desig') || '');
            $tr.find('.unit-emp-dept').val($opt.data('dept') || '');
            $tr.find('.unit-emp-sec').val($opt.data('sec') || '');
        }
    });

    // Section B: Save All Units for Group
    $(document).on('click', '.btn-save-group', function() {
        var $btn = $(this);
        var $card = $btn.closest('.pending-group-card');
        var $msgBox = $card.find('.group-msg-box');

        var units = [];
        var hasError = false;
        var serialsList = [];

        $card.find('.pending-units-tbody tr').each(function(idx) {
            var $tr = $(this);
            var unitId = $tr.data('unit-id');
            var sn = $tr.find('.unit-hardware-serial').val().trim();
            var empName = $tr.find('.unit-emp-name').val().trim();
            var empId = $tr.find('.unit-emp-id').val().trim();
            var empDesig = $tr.find('.unit-emp-desig').val().trim();
            var empDept = $tr.find('.unit-emp-dept').val().trim();
            var empSec = $tr.find('.unit-emp-sec').val().trim();
            var compTag = $tr.find('.unit-company-tag').val().trim();
            var uniqCode = $tr.find('.unit-unique-code').val().trim();
            var slNo = $tr.find('.unit-sl-no').val().trim();
            var repWar = $tr.find('.unit-rep-warranty').val().trim();
            var serWar = $tr.find('.unit-ser-warranty').val().trim();

            if (!sn) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Hardware Serial Number is required on unit #' + (idx + 1) + '</span>');
                hasError = true;
                return false;
            } else {
                $tr.find('.unit-hardware-serial').removeClass('is-invalid');
            }

            if (serialsList.indexOf(sn.toLowerCase()) !== -1) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Duplicate serial number "' + escapeHtml(sn) + '" in unit #' + (idx + 1) + '</span>');
                hasError = true;
                return false;
            }
            serialsList.push(sn.toLowerCase());

            units.push({
                id: unitId,
                prd_serial_number: sn,
                purbani_serial_number: compTag,
                unique_id: uniqCode,
                sl_no: slNo,
                replacement_warranty: repWar,
                service_warranty: serWar,
                purchase_for_user: empName,
                purchased_for_user_id: empId,
                purchased_user_designation: empDesig,
                purchased_user_dept: empDept,
                purchased_user_section: empSec
            });
        });

        if (hasError || units.length === 0) return;

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving...');
        $msgBox.html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Validating and updating...</span>');

        $.ajax({
            url: 'stock_in.php?action=save_pending_units',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ units: units }),
            dataType: 'json',
            success: function(resp) {
                $btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i>Save All Units for this Line');
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    $msgBox.html('<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    $card.find('.group-status-badge').removeClass('bg-warning text-dark').addClass('bg-success text-white').html('<i class="fas fa-check me-1"></i>' + units.length + ' units completed');
                    $card.addClass('border-success').css('background', '#f0fdf4');
                    setTimeout(function() {
                        $card.slideUp(500, function() {
                            $(this).remove();
                            if ($('#pending-groups-container .pending-group-card').length === 0) {
                                $('#pending-groups-container').html('<div class="p-4 text-center text-muted" id="pending-empty-state"><i class="fas fa-circle-check text-success fa-2x mb-2 d-block"></i>All requisition shipments are fully serialized and assigned. No units are currently pending details.</div>');
                                $('#pending-header-badge').text('0 lines · 0 units pending');
                            }
                        });
                    }, 1500);
                } else {
                    $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    var rowMatch = (resp.message || '').match(/Row #(\d+)/i);
                    if (rowMatch && rowMatch[1]) {
                        var rNum = parseInt(rowMatch[1], 10);
                        var $targetTr = $card.find('.pending-units-tbody tr').eq(rNum - 1);
                        if ($targetTr.length) {
                            $targetTr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                        }
                    }
                }
            },
            error: function(xhr) {
                $btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i>Save All Units for this Line');
                $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>Failed to save units. Please check network or try again.</span>');
            }
        });
    });

    // Refresh pending groups button
    $('#btn-refresh-pending').on('click', function() {
        var $btn = $(this);
        $btn.find('i').addClass('fa-spin');
        window.location.reload();
    });

    $('#custom_model_input').on('input', function() {
        var val = $(this).val().trim();
        $('#brand_model_hidden').val(val);
        syncBrandModelToSpecs(val);
    });

    $('#quantity').on('input change', updateSerialFields);
    $('select[name="company_code"]').on('change', updateSerialFields);
    
    // Synchronize Section 1 Unique Code dropdown with Serial Table Unique IDs & Dynamic Specs
    $(document).on('change input', '#unique_id', function() {
        updateCategorySpecFields();
        var newCode = $(this).val().trim();
        $('.unique-id-input').val(newCode);
        $('.unique-id-input').each(function() {
            var row = $(this).closest('tr');
            var slNo = row.find('.sl-no-input').val();
            var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
            row.find('.prod-serial-input').val(companyCode + '-' + newCode + '-' + slNo);
        });
    });

    // Live update of product serial tag if unique id or sl no is changed manually in table row
    $(document).on('input', '.unique-id-input, .sl-no-input', function() {
        var row = $(this).closest('tr');
        var shortName = row.find('.unique-id-input').val();
        var slNo = row.find('.sl-no-input').val();
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        row.find('.prod-serial-input').val(companyCode + '-' + shortName + '-' + slNo);
    });

    // Prevent Enter key from submitting form inside input fields
    $(document).on('keydown', 'form input:not([type="submit"]):not([type="button"])', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            if ($(this).attr('name') === 'purchased_for_user_id') {
                $(this).trigger('change');
            }
            return false;
        }
    });

    // Auto-fill user details when Purchased For User ID changes
    $('input[name="purchased_for_user_id"]').on('input change', function() {
        var empId = $(this).val().trim();
        if (empId === '') {
            return;
        }
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: { action: 'get_employee', emp_id: empId },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success' && response.employee) {
                    var emp = response.employee;
                    $('input[name="purchase_for_user"]').val(emp.name || '');
                    $('input[name="purchased_user_designation"]').val(emp.designation || '');
                    $('input[name="purchased_user_dept"]').val(emp.department || '');
                    $('input[name="purchased_user_section"]').val(emp.section || '');
                    $('input[name="existing_user_company"]').val(emp.company || '');
                }
            }
        });
    });

    // Add document row
    $('#add-doc-row').on('click', function() {
        var row = '<tr class="document-row">' +
            '<td class="text-start ps-3">' +
            '<select name="document_type[]" class="form-select form-select-sm" required>' +
            '<option value="Challan">Supplier Challan</option>' +
            '<option value="Invoice">Purchase Invoice</option>' +
            '<option value="Warranty">Warranty Card</option>' +
            '<option value="Purchase Order">Purchase Order</option>' +
            '<option value="Delivery Note">Delivery Note</option>' +
            '<option value="Other">Other</option>' +
            '</select>' +
            '</td>' +
            '<td class="text-start">' +
            '<input type="file" name="document_file[]" class="form-control form-control-sm doc-file-input" accept=".pdf,.jpg,.jpeg,.png">' +
            '<div class="invalid-feedback" style="font-size: 0.76rem;">Please select a valid document file (.pdf, .jpg, .png).</div>' +
            '</td>' +
            '<td class="text-start">' +
            '<input type="text" name="document_remarks[]" class="form-control form-control-sm" placeholder="Optional document remarks">' +
            '</td>' +
            '<td>' +
            '<button type="button" class="btn btn-sm btn-outline-danger remove-doc-row" title="Remove Document"><i class="fas fa-trash-can"></i></button>' +
            '</td>' +
            '</tr>';
        $('#documents-table tbody').append(row);
    });

    // Remove document row
    $(document).on('click', '.remove-doc-row', function() {
        if ($('#documents-table tbody tr').length > 1) {
            $(this).closest('tr').remove();
        } else {
            var row = $(this).closest('tr');
            row.find('select').val('Challan');
            row.find('input[type="file"]').val('').removeClass('is-valid').addClass('is-invalid');
            row.find('input[type="text"]').val('');
        }
    });

    // Real-time dynamic file validation on file selection
    $(document).on('change', '.doc-file-input', function() {
        var allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
        var maxFileSize = 20 * 1024 * 1024; // 20 MB

        if (this.files && this.files.length > 0) {
            var file = this.files[0];
            var ext = file.name.split('.').pop().toLowerCase();
            
            if (!allowedExts.includes(ext)) {
                alert('Invalid file format (' + file.name + '). Only PDF, JPG, JPEG, and PNG files are allowed.');
                $(this).val('').removeClass('is-valid').addClass('is-invalid');
                return;
            }
            if (file.size > maxFileSize) {
                alert('File size exceeds the maximum limit of 20 MB.');
                $(this).val('').removeClass('is-valid').addClass('is-invalid');
                return;
            }
            if (file.size === 0) {
                alert('The selected file appears to be empty.');
                $(this).val('').removeClass('is-valid').addClass('is-invalid');
                return;
            }
            $(this).removeClass('is-invalid').addClass('is-valid');
            $('#procurement-docs-section-card').removeClass('highlight-pulse');
        } else {
            $(this).removeClass('is-valid').addClass('is-invalid');
        }
    });

    // Focus on document section from modal popup
    $('#btn-focus-doc-section').on('click', function() {
        var docModalEl = document.getElementById('procurementDocRequiredModal');
        if (docModalEl) {
            var docModal = bootstrap.Modal.getInstance(docModalEl);
            if (docModal) docModal.hide();
        }
        setTimeout(function() {
            var sec = $('#procurement-docs-section-card');
            if (sec.length) {
                $('html, body').animate({
                    scrollTop: sec.offset().top - 80
                }, 400);
                sec.addClass('highlight-pulse');
                setTimeout(function() {
                    sec.removeClass('highlight-pulse');
                }, 4000);
                var firstInput = sec.find('.doc-file-input:first');
                if (firstInput.length) {
                    firstInput.focus();
                }
            }
        }, 300);
    });

    // Function to check Section 5 procurement documents
    function validateProcurementDocs(showModal) {
        var validFilesCount = 0;
        var invalidFilesCount = 0;
        var allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
        var maxFileSize = 20 * 1024 * 1024;

        $('.doc-file-input').each(function() {
            if (this.files && this.files.length > 0) {
                var file = this.files[0];
                var ext = file.name.split('.').pop().toLowerCase();
                if (allowedExts.includes(ext) && file.size > 0 && file.size <= maxFileSize) {
                    $(this).removeClass('is-invalid').addClass('is-valid');
                    validFilesCount++;
                } else {
                    $(this).removeClass('is-valid').addClass('is-invalid');
                    invalidFilesCount++;
                }
            } else {
                $(this).removeClass('is-valid').addClass('is-invalid');
            }
        });

        if (validFilesCount === 0 || invalidFilesCount > 0) {
            if (showModal) {
                // Highlight section
                var sec = $('#procurement-docs-section-card');
                if (sec.length) {
                    sec.addClass('highlight-pulse');
                    setTimeout(function() {
                        sec.removeClass('highlight-pulse');
                    }, 4000);
                }

                // Trigger the modal popup
                var docModalEl = document.getElementById('procurementDocRequiredModal');
                if (docModalEl) {
                    var docModal = bootstrap.Modal.getOrCreateInstance(docModalEl);
                    docModal.show();
                }
            }
            return false;
        }
        return true;
    }

    // Intercept click on save button
    $(document).on('click', '#btn_submit_stock_in, button[name="submit_stock_in"]', function(e) {
        if (!validateProcurementDocs(true)) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }
    });

    // Intercept form submission
    $('form').on('submit', function(e) {
        if (!validateProcurementDocs(true)) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }
    });

    // ==========================================
    // Real-Time Live Stock Overview Drill-Down
    // ==========================================
    var drillDownModalEl = document.getElementById('stockInDrillDownModal');
    var drillDownModal = drillDownModalEl ? bootstrap.Modal.getOrCreateInstance(drillDownModalEl) : null;
    var cachedDrillRecords = [];
    var currentDrillCategory = '';

    // Click category card to trigger drill-down
    $(document).on('click', '.stock-kpi-card', function(e) {
        var $card = $(this);
        var categorySlug = $card.data('category');
        var categoryName = $card.data('category-name') || categorySlug;
        var categoryIcon = $card.data('category-icon') || 'fa-box';
        var categoryClass = $card.data('category-class') || 'kpi-laptop';

        if (!categorySlug) return;
        currentDrillCategory = categorySlug;

        // Reset UI elements
        $('#modalCategoryTitle').text(categoryName + ' — Stock-In Procurement Records');
        $('#modalCategoryIcon').attr('class', 'fas ' + categoryIcon);
        $('#modalCategoryIconCircle').attr('class', 'kpi-icon-circle ' + categoryClass);
        $('#drillSearchInput').val('');
        $('#drillStatusFilter').val('');
        $('#drillLoading').removeClass('d-none');
        $('#drillEmpty').addClass('d-none');
        $('#drillTableContainer').addClass('d-none');
        $('#drillProductSummarySection').addClass('d-none');
        $('#drillProductSummaryPills').empty();
        $('#drillTotalRecords').text('...');
        $('#drillInStockCount').text('...');
        $('#drillAssignedCount').text('...');
        $('#drillTotalValuation').text('...');
        $('#drillFooterCount').text('Loading...');

        if (drillDownModal) {
            drillDownModal.show();
        }

        // Fetch records via AJAX
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: {
                action: 'get_stock_in_category_details',
                category: categorySlug
            },
            dataType: 'json',
            success: function(res) {
                $('#drillLoading').addClass('d-none');

                if (res.status === 'success') {
                    cachedDrillRecords = res.records || [];
                    // Use total_items (SUM of quantities) so this matches the KPI card count
                    $('#drillTotalRecords').text(res.total_items || 0);
                    $('#drillInStockCount').text(res.total_in_stock || 0);
                    $('#drillAssignedCount').text(res.total_assigned || 0);
                    $('#drillTotalValuation').text('৳ ' + (res.total_valuation || '0.00'));

                    // Render Product Summary Pills if available
                    renderDrillProductPills(res.products_summary || []);

                    renderDrillDownTable(cachedDrillRecords);
                } else {
                    cachedDrillRecords = [];
                    $('#drillProductSummarySection').addClass('d-none');
                    $('#drillProductSummaryPills').empty();
                    showDrillEmpty();
                }
            },
            error: function() {
                $('#drillLoading').addClass('d-none');
                cachedDrillRecords = [];
                $('#drillProductSummarySection').addClass('d-none');
                $('#drillProductSummaryPills').empty();
                showDrillEmpty();
            }
        });
    });

    // Also support keyboard Enter / Space on KPI card
    $(document).on('keydown', '.stock-kpi-card', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    function showDrillEmpty() {
        $('#drillEmpty').removeClass('d-none');
        $('#drillTableContainer').addClass('d-none');
        $('#drillFooterCount').text('Showing 0 records');
    }

    function renderDrillDownTable(records) {
        if (!records || records.length === 0) {
            showDrillEmpty();
            return;
        }

        $('#drillEmpty').addClass('d-none');
        $('#drillTableContainer').removeClass('d-none');
        $('#drillFooterCount').text('Showing ' + records.length + ' of ' + cachedDrillRecords.length + ' records');

        var html = '';
        records.forEach(function(r) {
            var coCode = escapeHtml(r.consignee_company || r.company_code || 'HO');
            var purbaniSn = escapeHtml(r.purbani_serial_number || 'N/A');
            var prdSn = r.prd_serial_number ? escapeHtml(r.prd_serial_number) : '';
            var modelName = escapeHtml(r.model_display || 'N/A');
            var specs = r.specification ? escapeHtml(r.specification) : '';
            var vendor = escapeHtml(r.purchase_from || 'N/A');
            var challan = r.challan_no ? escapeHtml(r.challan_no) : '';
            var date = escapeHtml(r.formatted_date || '-');
            var price = escapeHtml(r.formatted_price || '0.00');
            var qty = parseInt(r.quantity) || 1;
            var status = r.status_badge || 'In Stock';
            var filePath = r.file_path ? escapeHtml(r.file_path) : '';
            var repWarr = r.replacement_warranty ? escapeHtml(r.replacement_warranty) : '';
            var svcWarr = r.service_warranty ? escapeHtml(r.service_warranty) : '';
            var userAssigned = r.purchase_for_user ? escapeHtml(r.purchase_for_user) : '';

            // Status Badge
            var statusBadge = '';
            if (status.toLowerCase() === 'in stock') {
                statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="fas fa-warehouse me-1"></i> In Stock</span>';
            } else if (status.toLowerCase().indexOf('assigned') !== -1) {
                statusBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><i class="fas fa-user-check me-1"></i> Assigned</span>';
                if (userAssigned) {
                    statusBadge += '<div class="text-muted mt-1" style="font-size: 0.69rem;" title="' + userAssigned + '"><i class="fas fa-user-circle me-1"></i>' + userAssigned + '</div>';
                }
            } else {
                statusBadge = '<span class="badge bg-secondary-subtle text-secondary border px-2 py-1">' + escapeHtml(status) + '</span>';
            }

            // Document Button
            var docBtn = '<span class="text-muted small" style="font-size: 0.72rem;">None</span>';
            if (filePath) {
                docBtn = '<a href="' + filePath + '" target="_blank" class="btn btn-xs btn-outline-primary px-2 py-1 rounded shadow-none" style="font-size: 0.72rem; font-weight: 600;" title="View Attached Challan / Invoice"><i class="fas fa-file-pdf text-danger me-1"></i> View</a>';
            }

            // Warranty badges
            var warrHtml = '';
            if (repWarr || svcWarr) {
                warrHtml = '<div class="d-flex flex-wrap gap-1 mt-1">';
                if (repWarr) warrHtml += '<span class="badge bg-light text-secondary border px-1.5 py-0.5" style="font-size: 0.65rem;" title="Replacement Warranty">Rep: ' + repWarr + '</span>';
                if (svcWarr) warrHtml += '<span class="badge bg-light text-secondary border px-1.5 py-0.5" style="font-size: 0.65rem;" title="Service Warranty">Svc: ' + svcWarr + '</span>';
                warrHtml += '</div>';
            }

            html += '<tr>';
            // Col 1: ID & Company
            html += '<td class="py-2.5 px-3">';
            html += '  <div class="fw-bold text-dark font-monospace">#' + r.id + '</div>';
            html += '  <span class="badge bg-slate-100 text-dark border px-1.5 py-0.5" style="font-size: 0.68rem;">' + coCode + '</span>';
            html += '</td>';

            // Col 2: Serial Identifiers
            html += '<td class="py-2.5 px-3">';
            html += '  <span class="badge font-monospace bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold" style="font-size: 0.76rem;"><i class="fas fa-tag me-1"></i>' + purbaniSn + '</span>';
            if (prdSn) {
                html += '  <div class="text-muted font-monospace mt-1" style="font-size: 0.7rem;"><i class="fas fa-barcode me-1 text-slate-400"></i>' + prdSn + '</div>';
            }
            html += '</td>';

            // Col 3: Model & Hardware Specs
            html += '<td class="py-2.5 px-3" style="max-width: 240px;">';
            html += '  <strong class="text-dark d-block" style="font-size: 0.82rem;">' + modelName + '</strong>';
            if (specs) {
                html += '  <div class="text-muted small text-truncate" style="max-width: 230px;" title="' + specs + '">' + specs + '</div>';
            }
            html += warrHtml;
            html += '</td>';

            // Col 4: Assigned User / Employee
            html += '<td class="py-2.5 px-3" style="min-width: 170px;">';
            if (userAssigned) {
                html += '  <div class="fw-bold text-dark d-flex align-items-center gap-1" style="font-size: 0.82rem;"><i class="fas fa-user-circle text-primary me-1"></i>' + userAssigned + '</div>';
                var userSubParts = [];
                if (r.purchased_user_designation) userSubParts.push(escapeHtml(r.purchased_user_designation));
                if (r.purchased_user_dept) userSubParts.push(escapeHtml(r.purchased_user_dept));
                if (userSubParts.length > 0) {
                    html += '  <div class="text-muted small mt-0.5" style="font-size: 0.71rem;">' + userSubParts.join(' · ') + '</div>';
                }
                var empIdVal = escapeHtml(r.purchased_for_user_id || r.assigned_employee_id || '');
                if (empIdVal) {
                    html += '  <div class="text-muted font-monospace mt-0.5" style="font-size: 0.68rem;"><i class="fas fa-id-badge me-1 opacity-75"></i>ID: ' + empIdVal + '</div>';
                }
            } else {
                html += '  <span class="badge bg-light text-muted border px-2 py-1 fw-normal" style="font-size: 0.72rem;"><i class="fas fa-warehouse me-1 text-secondary"></i>Unassigned (In Stock)</span>';
            }
            html += '</td>';

            // Col 4: Vendor & Challan
            html += '<td class="py-2.5 px-3">';
            html += '  <strong class="text-dark d-block">' + vendor + '</strong>';
            if (challan) {
                html += '  <div class="text-muted small" style="font-size: 0.72rem;"><i class="fas fa-file-invoice me-1 text-slate-400"></i>Challan: ' + challan + '</div>';
            }
            html += '  <div class="text-muted" style="font-size: 0.7rem;"><i class="far fa-calendar-alt me-1 text-slate-400"></i>' + date + '</div>';
            html += '</td>';

            // Col 5: Cost & Pricing
            html += '<td class="py-2.5 px-3">';
            html += '  <div class="fw-bold text-dark font-monospace" style="font-size: 0.82rem;">৳ ' + price + '</div>';
            if (qty > 1) {
                html += '  <div class="text-muted small">Qty: ' + qty + '</div>';
            }
            html += '</td>';

            // Col 6: Status
            html += '<td class="py-2.5 px-3">' + statusBadge + '</td>';

            // Col 7: Document
            html += '<td class="py-2.5 px-3 text-center">' + docBtn + '</td>';

            html += '</tr>';
        });

        $('#drillTableBody').html(html);
    }

    function renderDrillProductPills(products) {
        var $section = $('#drillProductSummarySection');
        var $pills = $('#drillProductSummaryPills');
        $pills.empty();

        if (!products || products.length === 0) {
            $section.addClass('d-none');
            return;
        }

        var totalItems = 0;
        products.forEach(function(p) { totalItems += (parseInt(p.count) || 0); });

        var pillsHtml = '<button type="button" class="btn btn-xs btn-primary drill-model-filter-btn active py-0.5 px-2.5 rounded-pill fw-semibold" data-model="" style="font-size:0.72rem;">' +
            'All Products (' + totalItems + ')' +
            '</button>';

        products.forEach(function(p) {
            var modelName = p.model_name || 'Unspecified';
            var count = parseInt(p.count) || 0;
            pillsHtml += '<button type="button" class="btn btn-xs btn-outline-secondary drill-model-filter-btn py-0.5 px-2.5 rounded-pill fw-semibold" data-model="' + escapeHtml(modelName) + '" style="font-size:0.72rem;">' +
                escapeHtml(modelName) + ' <span class="badge bg-light text-dark border ms-1">' + count + '</span>' +
                '</button>';
        });

        $pills.html(pillsHtml);
        $section.removeClass('d-none');
    }

    $(document).on('click', '.drill-model-filter-btn', function() {
        $('.drill-model-filter-btn').removeClass('btn-primary active').addClass('btn-outline-secondary');
        $(this).removeClass('btn-outline-secondary').addClass('btn-primary active');

        var model = $(this).data('model') || '';
        $('#drillSearchInput').val(model);
        applyDrillDownFilter();
    });

    // Client-side instant filter function
    function applyDrillDownFilter() {
        var query = ($('#drillSearchInput').val() || '').toLowerCase().trim();
        var statusFilter = ($('#drillStatusFilter').val() || '').toLowerCase().trim();

        var filtered = cachedDrillRecords.filter(function(r) {
            // Status match
            if (statusFilter) {
                var st = (r.status_badge || '').toLowerCase();
                if (st !== statusFilter && st.indexOf(statusFilter) === -1) {
                    return false;
                }
            }
            // Search query match
            if (query) {
                var searchTarget = [
                    r.id,
                    r.purbani_serial_number,
                    r.prd_serial_number,
                    r.brand_model,
                    r.product_name,
                    r.specification,
                    r.purchase_from,
                    r.challan_no,
                    r.consignee_company,
                    r.purchase_for_user,
                    r.purchased_for_user_id,
                    r.assigned_employee_id,
                    r.purchased_user_designation,
                    r.purchased_user_dept
                ].join(' ').toLowerCase();

                if (searchTarget.indexOf(query) === -1) {
                    return false;
                }
            }
            return true;
        });

        renderDrillDownTable(filtered);
    }

    $('#drillSearchInput').on('input', function() {
        var val = $(this).val().toLowerCase().trim();
        $('.drill-model-filter-btn').each(function() {
            var m = ($(this).data('model') || '').toLowerCase().trim();
            if ((!val && !m) || (val && m && val === m)) {
                $(this).removeClass('btn-outline-secondary').addClass('btn-primary active');
            } else {
                $(this).removeClass('btn-primary active').addClass('btn-outline-secondary');
            }
        });
        applyDrillDownFilter();
    });
    $('#drillStatusFilter').on('change', applyDrillDownFilter);

    // Empty state "Stock In New Asset" button
    $('#btnDrillStockInNow').on('click', function() {
        if (drillDownModal) {
            drillDownModal.hide();
        }
        if (currentDrillCategory) {
            $('#category_select option').each(function() {
                var slug = $(this).data('slug');
                if (slug && slug.toLowerCase() === currentDrillCategory.toLowerCase()) {
                    $('#category_select').val($(this).val()).trigger('change');
                    return false;
                }
            });
        }
        var $catSelect = $('#category_select');
        if ($catSelect.length) {
            $('html, body').animate({
                scrollTop: $catSelect.offset().top - 120
            }, 400);
        }
    });

    // Toggle between "By Category" and "By Product"
    $('#btnViewByCategory').on('click', function() {
        $(this).removeClass('btn-outline-primary').addClass('btn-primary active');
        $('#btnViewByProduct').removeClass('btn-primary active').addClass('btn-outline-primary');
        $('#viewCategoryContainer').removeClass('d-none');
        $('#viewProductContainer').addClass('d-none');
    });

    $('#btnViewByProduct').on('click', function() {
        $(this).removeClass('btn-outline-primary').addClass('btn-primary active');
        $('#btnViewByCategory').removeClass('btn-primary active').addClass('btn-outline-primary');
        $('#viewProductContainer').removeClass('d-none');
        $('#viewCategoryContainer').addClass('d-none');
    });

    // Real-Time Product Table Instant Search & Filter
    function filterProductLiveStock() {
        var q = ($('#productLiveSearchInput').val() || '').toLowerCase().trim();
        var cat = ($('#productLiveCategoryFilter').val() || '').toLowerCase().trim();
        var st = ($('#productLiveStatusFilter').val() || '').toLowerCase().trim();

        var visibleCount = 0;
        $('#productLiveStockTable tbody tr.product-live-row').each(function() {
            var $row = $(this);
            var name = ($row.data('name') || '').toString().toLowerCase();
            var rowCat = ($row.data('category') || '').toString().toLowerCase();
            var hasStock = $row.data('has-stock') == '1';

            var matchSearch = !q || name.indexOf(q) !== -1 || rowCat.indexOf(q) !== -1;
            var matchCat = !cat || rowCat.indexOf(cat) !== -1;
            var matchStatus = true;
            if (st === 'instock') {
                matchStatus = hasStock;
            } else if (st === 'outofstock') {
                matchStatus = !hasStock;
            }

            if (matchSearch && matchCat && matchStatus) {
                $row.show();
                visibleCount++;
            } else {
                $row.hide();
            }
        });

        $('#prodFilterCount').text(visibleCount);
        if (visibleCount === 0) {
            if ($('#rowProductNoMatch').length === 0) {
                $('#productLiveStockTable tbody').append('<tr id="rowProductNoMatch"><td colspan="7" class="text-center py-4 text-muted"><i class="fas fa-search me-1"></i> No matching products found.</td></tr>');
            }
            $('#rowProductNoMatch').show();
        } else {
            $('#rowProductNoMatch').hide();
        }
    }

    $('#productLiveSearchInput').on('input', filterProductLiveStock);
    $('#productLiveCategoryFilter').on('change', filterProductLiveStock);
    $('#productLiveStatusFilter').on('change', filterProductLiveStock);

    // Quick Stock In button inside product table
    $(document).on('click', '.btn-quick-stockin-product', function() {
        var prodId = $(this).data('product-id');
        var prodName = $(this).data('product-name');
        var prodCategory = $(this).data('category');

        var matchedCatVal = '';
        var pCatLower = (prodCategory || '').toString().toLowerCase();

        $('#category_select option').each(function() {
            var optText = ($(this).text() || '').toLowerCase();
            var optVal = $(this).val();
            var optSlug = ($(this).data('slug') || '').toString().toLowerCase();
            if (optVal && (optText.indexOf(pCatLower) !== -1 || pCatLower.indexOf(optSlug) !== -1 || optSlug === pCatLower)) {
                matchedCatVal = optVal;
                return false;
            }
        });

        if (matchedCatVal) {
            $('#category_select').val(matchedCatVal).trigger('change');
            setTimeout(function() {
                var foundModel = false;
                $('#model_select option').each(function() {
                    if ($(this).data('product-id') == prodId || $(this).val() === prodName) {
                        $('#model_select').val($(this).val()).trigger('change');
                        foundModel = true;
                        return false;
                    }
                });
                if (!foundModel) {
                    $('#custom_model_input').removeClass('d-none').val(prodName);
                    $('#brand_model_hidden').val(prodName);
                    syncBrandModelToSpecs(prodName);
                }
            }, 600);
        } else {
            $('#custom_model_input').removeClass('d-none').val(prodName);
            $('#brand_model_hidden').val(prodName);
            syncBrandModelToSpecs(prodName);
        }

        var $topSection = $('#category_select');
        if ($topSection.length) {
            $('html, body').animate({
                scrollTop: $topSection.offset().top - 120
            }, 400);
        }
        showToast('Pre-selected ' + prodName + ' for Stock In', 'success');
    });
});
</script>
</body>
</html>
