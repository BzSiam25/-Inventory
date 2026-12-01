<?php
// requisition_history.php
// Clean, Compact, Human-Centric Enterprise Requisition Ledger with Tab Filtering & Server-Side Pagination
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}
require_once __DIR__ . '/config.php';
require_once __DIR__.'/email_requisition_storage.php';
ensure_email_requisition_storage($pdo);
require_once __DIR__ . '/requisition_receiving_helper.php';
require_once __DIR__ . '/requisition_documents_helper.php';
ensure_requisition_receiving_schema($pdo);
require_once __DIR__.'/requisition_invoice_helper.php';
require_once __DIR__.'/requisition_summary_helper.php';
ensure_requisition_invoice_schema($pdo);
$_SESSION['requisition_invoice_csrf']??=bin2hex(random_bytes(32));
require_once __DIR__.'/service_requisition_helper.php';
ensure_service_requisition_schema($pdo);
$_SESSION['service_requisition_csrf']??=bin2hex(random_bytes(32));

// --------------------------------------------------------------------
// 0A. AJAX: GET REQUISITION RECEIVING DATA
// --------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_req_receive_data') {
    header('Content-Type: application/json');
    $req_id = trim($_GET['req_id'] ?? '');
    $data = get_product_requisition_receiving_data($pdo, $req_id);
    if ($data) {
        $req_comp = $data['requisition']['company_name'] ?? 'HO';
        if (function_exists('check_company_access') && !check_company_access($req_comp)) {
            echo json_encode(['status' => 'error', 'message' => 'Access denied: You do not have permission to view requisitions belonging to ' . $req_comp]);
            exit;
        }
        $data['invoices']=get_requisition_invoices($pdo,$req_id);
        $data['invoice_csrf']=$_SESSION['requisition_invoice_csrf'];
        echo json_encode(['status' => 'success', 'data' => $data]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Requisition not found or has no product items.']);
    }
    exit;
}

// --------------------------------------------------------------------
// 0B. POST: PROCESS PARTIAL / FULL RECEIVE & STOCK-IN HOOK
// --------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'process_receive') {
    $is_super = function_exists('is_super_admin') && is_super_admin();
    $user_comp = function_exists('get_user_company') ? get_user_company() : 'HO';
    $target_comp = $is_super ? trim($_POST['company_code'] ?? 'HO') : $user_comp;

    $req_id    = trim($_POST['requisition_id'] ?? '');
    $recv_qtys = $_POST['receiving_now'] ?? [];
    $metadata  = [
        'challan_no'    => trim($_POST['challan_no'] ?? ''),
        'sr_date'       => trim($_POST['sr_date'] ?? date('Y-m-d')),
        'purchase_from' => trim($_POST['purchase_from'] ?? ''),
        'company_code'  => $target_comp,
        'comments'      => trim($_POST['comments'] ?? ''),
        'unit_price'    => $_POST['unit_price'] ?? [],
        'vendor_lines'  => $_POST['vendor_lines'] ?? [],
        'invoice_ids' => $_POST['invoice_ids'] ?? [],
        'serial_no'     => $_POST['serial_no'] ?? [],
        'payment_slip_path'          => '',
        'payment_slip_original_name' => '',
        'payment_slip_mime'          => '',
        'payment_slip_size'          => 0,
        'payment_slip_ext'           => '',
    ];

    if(!hash_equals($_SESSION['requisition_invoice_csrf'],(string)($_POST['invoice_csrf']??''))){http_response_code(403);exit('Session expired. Reload the receiving form.');}
    $metadata['payment_documents'] = [];
    try {
        $metadata['payment_documents']=store_requisition_receipt_documents($_FILES['payment_slip_file']??[],$_FILES['vendor_invoice_files']??[],$metadata['vendor_lines'],$recv_qtys);
        // Preserve the single-path reference used by existing print/history views.
        if($metadata['payment_documents'])$metadata=array_merge($metadata,$metadata['payment_documents'][0]);
    } catch(Throwable $e){
        foreach($metadata['payment_documents'] as $document)@unlink(__DIR__.'/'.$document['payment_slip_path']);
        $_SESSION['flash_error']=$e->getMessage();header('Location: requisition_history.php');exit;
    }

    try {
        $res = process_requisition_partial_receiving($pdo, $req_id, $recv_qtys, $metadata);
        $_SESSION['flash_success'] = $res['message'];
    } catch (Exception $e) {
        foreach($metadata['payment_documents'] as $document){
            $check=$pdo->prepare('SELECT COUNT(*) FROM stock_in_documents WHERE file_path=?');$check->execute([$document['payment_slip_path']]);
            if(!$check->fetchColumn())@unlink(__DIR__.'/'.$document['payment_slip_path']);
        }
        $_SESSION['flash_error'] = 'Failed to process receipt: ' . $e->getMessage();
    }

    $redirect_params = $_GET;
    unset($redirect_params['action'], $redirect_params['req_id']);
    $url = 'requisition_history.php' . (!empty($redirect_params) ? '?' . http_build_query($redirect_params) : '');
    header('Location: ' . $url);
    exit;
}


// --------------------------------------------------------------------
// 0C. HANDLE REQUISITION DELETION
// --------------------------------------------------------------------
if (isset($_GET['delete_all']) && $_GET['delete_all'] === '1') {
    if (!is_super_admin()) {
        $_SESSION['flash_error'] = "Permission denied: Only Super Admin can delete all requisition history.";
        header("Location: requisition_history.php");
        exit;
    }
    try {
        $pdo->beginTransaction();

        // Invoices and vendor receipts are purchase history linked to stock rows;
        // the foreign keys keep them, so refuse instead of leaving them orphaned.
        $receiving_rows = (int)$pdo->query("SELECT (SELECT COUNT(*) FROM requisition_invoices) + (SELECT COUNT(*) FROM requisition_vendor_receipts)")->fetchColumn();
        if ($receiving_rows > 0) {
            throw new RuntimeException("Product requisitions with invoices or received products cannot be bulk deleted. Their purchase history must be kept.");
        }

        // 1. Delete child items
        $pdo->exec("DELETE FROM requisition_items");

        // 2. Delete child beneficiaries
        $pdo->exec("DELETE FROM requisition_beneficiaries");

        // 3. Delete parent requisition records
        $pdo->exec("DELETE FROM product_requisition");
        $pdo->exec("DELETE FROM email_requisition");
        $pdo->exec("DELETE FROM service_requisitions");

        // 4. Delete associated requisition notifications
        $pdo->exec("DELETE FROM notifications WHERE type LIKE '%Requisition%' OR module = 'Requisition' OR reference_no LIKE 'REQ%'");

        $pdo->commit();
        $_SESSION['flash_success'] = "All requisition history (Product, Email and Service requisitions) has been permanently deleted.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_error'] = "Failed to delete all requisitions: " . $e->getMessage();
    }

    header("Location: requisition_history.php");
    exit;
}

if (isset($_GET['delete_req_id'])) {
    $del_id = trim($_GET['delete_req_id']);
    $del_type = isset($_GET['req_type']) ? trim($_GET['req_type']) : '';

    if ($del_type === 'service') {
        $_SESSION['flash_error'] = 'Use the Service Requisition delete button to confirm deletion.';
        header('Location: requisition_history.php?category=service'); exit;
    }
    if (!empty($del_id)) {
        // Enforce RBAC company ownership before allowing deletion
        if (function_exists('is_super_admin') && !is_super_admin()) {
            $chk_comp = $pdo->prepare("
                SELECT pr.company_name, ri.company_name AS item_company 
                FROM product_requisition pr 
                LEFT JOIN requisition_items ri ON pr.requisition_id = ri.requisition_id 
                WHERE pr.requisition_id = ? 
                UNION 
                SELECT er.company_name, NULL AS item_company 
                FROM email_requisition er 
                WHERE er.requisition_id = ? 
                LIMIT 1
            ");
            $chk_comp->execute([$del_id, $del_id]);
            $comp_row = $chk_comp->fetch(PDO::FETCH_ASSOC);
            $req_comp = !empty($comp_row['company_name']) ? $comp_row['company_name'] : (!empty($comp_row['item_company']) ? $comp_row['item_company'] : 'HO');
            if (function_exists('check_company_access') && !check_company_access($req_comp)) {
                $_SESSION['flash_error'] = "Permission denied: You do not have permission to delete requisitions belonging to " . htmlspecialchars($req_comp) . ".";
                header("Location: requisition_history.php");
                exit;
            }
        }

        try {
            $pdo->beginTransaction();

            if ($del_type === 'email') {
                $is_email_req = true;
            } elseif ($del_type === 'product') {
                $is_email_req = false;
            } else {
                $stmt_chk = $pdo->prepare("SELECT 1 FROM email_requisition WHERE requisition_id = ? LIMIT 1");
                $stmt_chk->execute([$del_id]);
                $is_email_req = (bool)$stmt_chk->fetchColumn();
            }

            if ($is_email_req) {
                // 1. Delete child items if any
                // 2. Delete child beneficiaries
                // 3. Delete parent email requisition
                $pdo->prepare("DELETE FROM email_requisition WHERE requisition_id = ?")->execute([$del_id]);
            } else {
                // Invoices and vendor receipts are purchase history linked to stock rows.
                $receiving_check = $pdo->prepare("SELECT (SELECT COUNT(*) FROM requisition_invoices WHERE requisition_id = ?) + (SELECT COUNT(*) FROM requisition_vendor_receipts WHERE requisition_id = ?)");
                $receiving_check->execute([$del_id, $del_id]);
                if ((int)$receiving_check->fetchColumn() > 0) {
                    throw new RuntimeException("This requisition has invoices or received products, so it cannot be deleted. Its purchase history must be kept.");
                }
                // 1. Delete child items
                $pdo->prepare("DELETE FROM requisition_items WHERE requisition_id = ?")->execute([$del_id]);
                // 2. Delete child beneficiaries
                $pdo->prepare("DELETE FROM requisition_beneficiaries WHERE requisition_id = ?")->execute([$del_id]);
                // 3. Delete parent product requisition
                $pdo->prepare("DELETE FROM product_requisition WHERE requisition_id = ?")->execute([$del_id]);
            }

            // 4. Delete associated notifications
            $pdo->prepare("DELETE FROM notifications WHERE reference_no = ?")->execute([$del_id]);

            $pdo->commit();
            $_SESSION['flash_success'] = "Requisition <strong>" . htmlspecialchars($del_id) . "</strong> has been permanently deleted.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_error'] = "Failed to delete requisition: " . $e->getMessage();
        }
    }

    // Preserve filter and pagination parameters
    $redirect_params = $_GET;
    unset($redirect_params['delete_req_id'], $redirect_params['req_type']);
    $redirect_url = 'requisition_history.php' . (!empty($redirect_params) ? '?' . http_build_query($redirect_params) : '');
    header("Location: " . $redirect_url);
    exit;
}

$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// --------------------------------------------------------------------
// 1. INPUT PARAMETERS & SANITIZATION
// --------------------------------------------------------------------
$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_company   = get_user_company();

$search_id   = isset($_GET['search_id']) ? trim($_GET['search_id']) : '';
$selected_cat = isset($_GET['category']) ? trim($_GET['category']) : 'all';
$page         = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page     = isset($_GET['per_page']) ? max(5, min(100, (int)$_GET['per_page'])) : 10;
$filter_q     = isset($_GET['q']) ? trim($_GET['q']) : '';

// --------------------------------------------------------------------
// 2. CATEGORY CLASSIFICATION & BADGE DEFINITIONS
// --------------------------------------------------------------------
if (!function_exists('get_category_badge_definition')) {
    function get_category_badge_definition($category_name_or_key) {
        $raw = strtolower(trim((string)$category_name_or_key));
        $norm = str_replace(['_', '-'], ' ', $raw);
        $norm = preg_replace('/\s+/', ' ', $norm);

        if (preg_match('/\b(laptop|notebook|macbook|thinkpad|elitebook|probook|zenbook|pavilion|latitude|inspiron|vostro|tuf)\b/i', $norm)) {
            return ['key' => 'laptop', 'name' => 'Laptop', 'icon' => 'fas fa-laptop', 'badge_class' => 'badge-cat-laptop'];
        }
        if (preg_match('/\b(desktop|desktop pc|workstation|all in one|optiplex|tower|\bpc\b|\bcpu\b|imac)\b/i', $norm)) {
            return ['key' => 'desktop', 'name' => 'Desktop-PC', 'icon' => 'fas fa-desktop', 'badge_class' => 'badge-cat-desktop'];
        }
        if (preg_match('/\b(printer|laserjet|inkjet|toner|cartridge|plotter)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Printer', 'icon' => 'fas fa-print', 'badge_class' => 'badge-cat-printer'];
        }
        if (preg_match('/\b(scanner)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Scanner', 'icon' => 'fas fa-print', 'badge_class' => 'badge-cat-scanner'];
        }
        if (preg_match('/\b(photocopier|copier)\b/i', $norm)) {
            return ['key' => 'printer_scanner', 'name' => 'Photocopier', 'icon' => 'fas fa-copy', 'badge_class' => 'badge-cat-photocopier'];
        }
        if (preg_match('/\b(server|poweredge|proliant|rack|\bnas\b|\bsan\b|storage)\b/i', $norm)) {
            return ['key' => 'server', 'name' => 'Server', 'icon' => 'fas fa-server', 'badge_class' => 'badge-cat-server'];
        }
        if (preg_match('/\b(switch|catalyst)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Switch', 'icon' => 'fas fa-network-wired', 'badge_class' => 'badge-cat-switch'];
        }
        if (preg_match('/\b(router|access point|\bap\b|wifi)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Router & AP', 'icon' => 'fas fa-wifi', 'badge_class' => 'badge-cat-network'];
        }
        if (preg_match('/\b(cctv|camera|dahua|hikvision|bullet|dome)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'CCTV Camera', 'icon' => 'fas fa-video', 'badge_class' => 'badge-cat-cctv'];
        }
        if (preg_match('/\b(dvr|nvr)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'DVR-NVR', 'icon' => 'fas fa-hdd', 'badge_class' => 'badge-cat-dvr'];
        }
        if (preg_match('/\b(projector)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Projector', 'icon' => 'fas fa-film', 'badge_class' => 'badge-cat-projector'];
        }
        if (preg_match('/\b(pabx|ip phone|telephone|phone|intercom)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'PABX', 'icon' => 'fas fa-phone-alt', 'badge_class' => 'badge-cat-pabx'];
        }
        if (preg_match('/\b(attendance|biometric|zkteco)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Attendance Device', 'icon' => 'fas fa-fingerprint', 'badge_class' => 'badge-cat-attendance'];
        }
        if (preg_match('/\b(smart tv|television|\btv\b)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Smart TV', 'icon' => 'fas fa-tv', 'badge_class' => 'badge-cat-tv'];
        }
        if (preg_match('/\b(firewall|fortigate|sophos)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Firewall', 'icon' => 'fas fa-shield-alt', 'badge_class' => 'badge-cat-firewall'];
        }
        if (preg_match('/\b(sensor)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Sensor', 'icon' => 'fas fa-microchip', 'badge_class' => 'badge-cat-sensor'];
        }
        if (preg_match('/\b(starlink)\b/i', $norm)) {
            return ['key' => 'network', 'name' => 'Starlink Device', 'icon' => 'fas fa-satellite-dish', 'badge_class' => 'badge-cat-starlink'];
        }
        if (preg_match('/\b(accessories|ram|ssd|hdd|hard disk|memory|mouse|keyboard|monitor|display|ups|cable|adapter|headphone|parts)\b/i', $norm)) {
            return ['key' => 'accessories', 'name' => 'Accessories', 'icon' => 'fas fa-tools', 'badge_class' => 'badge-cat-accessories'];
        }
        if ($raw === 'email' || $norm === 'email requisition') {
            return ['key' => 'email', 'name' => 'Email Requisition', 'icon' => 'fas fa-envelope', 'badge_class' => 'badge-cat-email'];
        }

        return [
            'key' => 'others',
            'name' => (!empty($category_name_or_key) && strtolower($category_name_or_key) !== 'general hardware') ? ucwords($norm) : 'General Hardware',
            'icon' => 'fas fa-box',
            'badge_class' => 'badge-cat-others'
        ];
    }
}

if (!function_exists('match_category_keywords')) {
    function match_category_keywords($text, $categories_master = []) {
        if (!empty($categories_master)) {
            foreach ($categories_master as $cm) {
                $c_clean = strtolower(trim($cm['name']));
                if ($c_clean === '' || $c_clean === 'others' || $c_clean === 'accessories and others') continue;
                if (preg_match('/(^|[^a-z0-9])' . preg_quote($c_clean, '/') . '([^a-z0-9]|$)/i', $text)) {
                    return $cm['name'];
                }
            }
        }
        return null;
    }
}

if (!function_exists('resolve_requisition_categories')) {
    function resolve_requisition_categories($items, $req_type = '', $is_email = false, $products_cat_map = [], $categories_master = []) {
        if ($is_email) {
            $badge = get_category_badge_definition('email');
            return [
                'badges' => [$badge],
                'keys' => ['email'],
                'primary' => $badge
            ];
        }

        $detected_categories = [];

        if (!empty($items) && is_array($items)) {
            foreach ($items as $it) {
                $name_clean = strtolower(trim((string)($it['item_name'] ?? '')));
                $spec_clean = strtolower(trim((string)($it['specification'] ?? '')));
                $resolved_cat = null;

                // 1. Direct catalog lookup in products table
                if (!empty($name_clean) && isset($products_cat_map[$name_clean])) {
                    $resolved_cat = $products_cat_map[$name_clean];
                }

                // 2. Direct match in categories table
                if (empty($resolved_cat) && !empty($categories_master)) {
                    foreach ($categories_master as $cm) {
                        $c_name = strtolower(trim($cm['name']));
                        $c_slug = strtolower(trim($cm['slug']));
                        if ($name_clean === $c_name || $name_clean === $c_slug) {
                            $resolved_cat = $cm['name'];
                            break;
                        }
                    }
                }

                // 3. Keyword / alias detection on item name & specification
                if (empty($resolved_cat)) {
                    $combined = $name_clean . ' ' . $spec_clean;
                    $resolved_cat = match_category_keywords($combined, $categories_master);
                    if (empty($resolved_cat)) {
                        $b_test = get_category_badge_definition($combined);
                        if ($b_test['key'] !== 'others') {
                            $resolved_cat = $b_test['name'];
                        }
                    }
                }

                if (!empty($resolved_cat)) {
                    $badge = get_category_badge_definition($resolved_cat);
                    $detected_categories[$badge['name']] = $badge;
                }
            }
        }

        // 4. Fallback to req_type / others_type
        if (empty($detected_categories) && !empty($req_type) && strtolower($req_type) !== 'it product' && strtolower($req_type) !== 'general hardware') {
            $badge = get_category_badge_definition($req_type);
            $detected_categories[$badge['name']] = $badge;
        }

        // 5. Default fallback
        if (empty($detected_categories)) {
            $badge = get_category_badge_definition('General Hardware');
            $detected_categories[$badge['name']] = $badge;
        }

        $badges = array_values($detected_categories);
        $keys = array_values(array_unique(array_column($badges, 'key')));
        $primary = $badges[0];

        return [
            'badges' => $badges,
            'keys' => $keys,
            'primary' => $primary
        ];
    }
}

if (!function_exists('classify_requisition_category')) {
    function classify_requisition_category($items, $req_type = '', $is_email = false) {
        global $products_cat_map, $categories_master;
        $res = resolve_requisition_categories($items, $req_type, $is_email, $products_cat_map ?? [], $categories_master ?? []);
        return $res['primary'];
    }
}

// --------------------------------------------------------------------
// 3. MASTER DATA EXTRACTION & RELATIONAL EAGER-LOADING
// --------------------------------------------------------------------
$is_search_mode = !empty($search_id);
$beneficiary_profile = null;

// Beneficiary Profile Lookup when in Search Mode
if ($is_search_mode) {
    try {
        $stmt_emp = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
        $stmt_emp->execute([$search_id]);
        $beneficiary_profile = $stmt_emp->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

// Preload Master Categories & Product Catalog for Dynamic Category Resolution
$categories_master = [];
try {
    $stmt_cats = $pdo->query("SELECT id, name, slug, short_name FROM categories ORDER BY CHAR_LENGTH(name) DESC");
    $categories_master = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$products_cat_map = [];
try {
    $stmt_prods = $pdo->query("SELECT LOWER(TRIM(product_name)) as p_name, category FROM products WHERE category IS NOT NULL AND category != ''");
    while ($pr = $stmt_prods->fetch(PDO::FETCH_ASSOC)) {
        $products_cat_map[$pr['p_name']] = trim($pr['category']);
    }
} catch (Exception $e) {}

// Preload child table items for optimal performance
$all_items_by_req = [];
try {
    $stmt_items = $pdo->query("SELECT * FROM requisition_items ORDER BY id ASC");
    while ($it = $stmt_items->fetch(PDO::FETCH_ASSOC)) {
        $all_items_by_req[$it['requisition_id']][] = $it;
    }
} catch (Exception $e) {}

$all_beneficiaries_by_req = [];
try {
    $stmt_rb = $pdo->query("SELECT * FROM requisition_beneficiaries ORDER BY id ASC");
    while ($rb = $stmt_rb->fetch(PDO::FETCH_ASSOC)) {
        $all_beneficiaries_by_req[$rb['requisition_id']][] = $rb;
    }
} catch (Exception $e) {}

$all_email_beneficiaries_by_req = [];
try {
    foreach($pdo->query('SELECT requisition_id FROM email_requisition')->fetchAll(PDO::FETCH_COLUMN) as $id) $all_email_beneficiaries_by_req[$id]=email_storage_people($pdo,$id);
} catch (Exception $e) {}

// Fetch Product Requisitions
$product_raw_records = [];
try {
    $comp_sql_filter = "";
    $comp_params = [];
    if (!$is_super_admin) {
        $comp_sql_filter = " AND (COALESCE(NULLIF(pr.company_name, ''), (SELECT ri_sub.company_name FROM requisition_items ri_sub WHERE ri_sub.requisition_id = pr.requisition_id AND ri_sub.company_name IS NOT NULL AND ri_sub.company_name != '' LIMIT 1), 'HO') = :user_company)";
        $comp_params[':user_company'] = !empty($user_company) ? $user_company : 'HO';
    }

    if ($is_search_mode) {
        $sql_p = "SELECT pr.*" . product_requisition_summary_sql('pr') . ", 
                  (SELECT GROUP_CONCAT(CONCAT(ri.item_name, ' (Qty: ', ri.requested_qty, ' ', COALESCE(NULLIF(ri.unit, ''), 'P'), IF(ri.specification != '' AND ri.specification IS NOT NULL, CONCAT(', ', ri.specification), ''), ')') SEPARATOR '\n') 
                   FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) as items_summary
                  FROM product_requisition pr 
                  WHERE (
                     EXISTS (
                        SELECT 1 FROM requisition_beneficiaries rb 
                        WHERE rb.requisition_id = pr.requisition_id AND rb.beneficiary_emp_id = :id
                     ) 
                     OR (NOT EXISTS (SELECT 1 FROM requisition_beneficiaries rb0 WHERE rb0.requisition_id = pr.requisition_id) AND pr.emp_id = :id)
                  )
                  {$comp_sql_filter}
                  ORDER BY pr.id DESC";
        $stmt_p = $pdo->prepare($sql_p);
        $exec_params = array_merge([':id' => $search_id], $comp_params);
        $stmt_p->execute($exec_params);
        $product_raw_records = $stmt_p->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sql_p = "SELECT pr.*" . product_requisition_summary_sql('pr') . ", 
                  (SELECT GROUP_CONCAT(CONCAT(ri.item_name, ' (Qty: ', ri.requested_qty, ' ', COALESCE(NULLIF(ri.unit, ''), 'P'), IF(ri.specification != '' AND ri.specification IS NOT NULL, CONCAT(', ', ri.specification), ''), ')') SEPARATOR '\n') 
                   FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) as items_summary
                  FROM product_requisition pr 
                  WHERE 1=1 {$comp_sql_filter}
                  ORDER BY pr.id DESC";
        $stmt_p = $pdo->prepare($sql_p);
        $stmt_p->execute($comp_params);
        $product_raw_records = $stmt_p->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// Fetch Email Requisitions
$email_raw_records = [];
try {
    $e_comp_filter = "";
    $e_comp_params = [];
    if (!$is_super_admin) {
        $e_comp_filter = " AND (COALESCE(NULLIF(er.company_name, ''), 'HO') = :user_company)";
        $e_comp_params[':user_company'] = !empty($user_company) ? $user_company : 'HO';
    }

    if ($is_search_mode) {
        $sql_e = "SELECT er.* FROM email_requisition er 
                  WHERE (
                     JSON_SEARCH(er.beneficiaries_json,'one',:id,NULL,'$[*].beneficiary_emp_id') IS NOT NULL
                     OR er.beneficiary_emp_id = :id 
                     OR (COALESCE(er.beneficiary_emp_id, '') = '' AND er.emp_id = :id)
                  )
                  {$e_comp_filter}
                  ORDER BY er.id DESC";
        $stmt_e = $pdo->prepare($sql_e);
        $exec_e_params = array_merge([':id' => $search_id], $e_comp_params);
        $stmt_e->execute($exec_e_params);
        $email_raw_records = $stmt_e->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sql_e = "SELECT er.* FROM email_requisition er WHERE 1=1 {$e_comp_filter} ORDER BY er.id DESC";
        $stmt_e = $pdo->prepare($sql_e);
        $stmt_e->execute($e_comp_params);
        $email_raw_records = $stmt_e->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// --------------------------------------------------------------------
// 4. UNIFY & NORMALIZE ALL REQUISITION RECORDS
// --------------------------------------------------------------------
$all_requisitions = [];
$distinct_beneficiary_ids = [];

// Process Product Requisitions
foreach ($product_raw_records as $p) {
    $req_id = $p['requisition_id'];
    $items = $all_items_by_req[$req_id] ?? [];
    $b_rows = $all_beneficiaries_by_req[$req_id] ?? [];

    $b_summary = [];
    if (!empty($b_rows)) {
        foreach ($b_rows as $b_item) {
            $b_summary[] = [
                'name' => $b_item['beneficiary_name'],
                'emp_id' => $b_item['beneficiary_emp_id'],
                'designation' => $b_item['beneficiary_designation'] ?? 'N/A'
            ];
            if (!empty($b_item['beneficiary_emp_id'])) {
                $distinct_beneficiary_ids[$b_item['beneficiary_emp_id']] = true;
            }
        }
    } else {
        $b_name = !empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? '');
        $b_emp = !empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? '');
        $b_desig = !empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? '');
        $b_summary[] = [
            'name' => $b_name,
            'emp_id' => $b_emp,
            'designation' => $b_desig
        ];
        if (!empty($b_emp)) {
            $distinct_beneficiary_ids[$b_emp] = true;
        }
    }

    $primary_b_name = !empty($b_rows[0]['beneficiary_name']) ? $b_rows[0]['beneficiary_name'] : (!empty($p['beneficiary_name']) ? $p['beneficiary_name'] : ($p['requested_by'] ?? ''));
    $primary_b_emp = !empty($b_rows[0]['beneficiary_emp_id']) ? $b_rows[0]['beneficiary_emp_id'] : (!empty($p['beneficiary_emp_id']) ? $p['beneficiary_emp_id'] : ($p['emp_id'] ?? ''));
    $primary_b_desig = !empty($b_rows[0]['beneficiary_designation']) ? $b_rows[0]['beneficiary_designation'] : (!empty($p['beneficiary_designation']) ? $p['beneficiary_designation'] : ($p['designation'] ?? ''));
    $primary_b_dept = !empty($b_rows[0]['beneficiary_dept']) ? $b_rows[0]['beneficiary_dept'] : (!empty($p['beneficiary_dept']) ? $p['beneficiary_dept'] : ($p['dept'] ?? ''));
    $primary_b_sec = !empty($b_rows[0]['beneficiary_section']) ? $b_rows[0]['beneficiary_section'] : (!empty($p['beneficiary_section']) ? $p['beneficiary_section'] : ($p['section'] ?? ''));

    $cat_resolution = resolve_requisition_categories($items, $p['required_type'] ?? '', false, $products_cat_map, $categories_master);
    $cat_meta = $cat_resolution['primary'];
    $cat_badges = $cat_resolution['badges'];
    $cat_keys = $cat_resolution['keys'];

    // Calculate receiving metrics for this product requisition
    $sum_req = 0;
    $sum_recv = 0;
    $sum_due = 0;
    $normalized_items = [];
    if (!empty($items)) {
        foreach ($items as $it_chk) {
            $r_q = (int)($it_chk['requested_qty'] > 0 ? $it_chk['requested_qty'] : $it_chk['quantity']);
            $rc_q = (int)($it_chk['received_qty'] ?? 0);
            $d_q = max(0, $r_q - $rc_q);
            $it_status = ($d_q <= 0 && $r_q > 0) ? 'Completed' : (($rc_q > 0) ? 'Partial' : 'Pending');

            $it_chk['requested_qty'] = $r_q;
            $it_chk['received_qty'] = $rc_q;
            $it_chk['due_qty'] = $d_q;
            $it_chk['receiving_status'] = $it_status;

            $sum_req += $r_q;
            $sum_recv += $rc_q;
            $sum_due += $d_q;
            $normalized_items[] = $it_chk;
        }
    }

    // Ground truth receiving status
    if ($sum_due <= 0 && $sum_req > 0) {
        $rec_status = 'Completed';
    } elseif ($sum_recv > 0) {
        $rec_status = 'Partial';
    } else {
        $rec_status = 'Pending';
    }

    $all_requisitions[] = [
        'type' => 'Product Requisition',
        'is_email' => false,
        'category_meta' => $cat_meta,
        'category_badges' => $cat_badges,
        'category_keys' => $cat_keys,
        'requisition_id' => $p['requisition_id'],
        'req_date' => $p['req_date'],
        'beneficiary_name' => $primary_b_name,
        'beneficiary_emp_id' => $primary_b_emp,
        'beneficiary_designation' => $primary_b_desig,
        'beneficiary_dept' => $primary_b_dept,
        'beneficiary_section' => $primary_b_sec,
        'beneficiaries_list' => $b_summary,
        'items_list' => $normalized_items,
        'details' => !empty($p['items_summary']) ? $p['items_summary'] : ($p['required_type'] ?? 'N/A'),
        'print_url' => 'print_product_req.php?req_id=' . urlencode($p['requisition_id']),
        'edit_url' => 'edit_product_req.php?req_id=' . urlencode($p['requisition_id']),
        'receiving_status' => $rec_status,
        'sum_requested' => $sum_req,
        'sum_received' => $sum_recv,
        'sum_due' => $sum_due,
        'payment_slip_path' => !empty($p['payment_slip_path']) ? $p['payment_slip_path'] : null,
        'created_at' => $p['created_at'] ?? $p['req_date']
    ];
}

// Process Email Requisitions
foreach ($email_raw_records as $e) {
    $req_id = $e['requisition_id'];
    $eb_rows = $all_email_beneficiaries_by_req[$req_id] ?? [];

    $eb_summary = [];
    if (!empty($eb_rows)) {
        foreach ($eb_rows as $eb_item) {
            $eb_summary[] = [
                'name' => $eb_item['beneficiary_name'],
                'emp_id' => $eb_item['beneficiary_emp_id'],
                'designation' => $eb_item['beneficiary_designation'] ?? 'N/A'
            ];
            if (!empty($eb_item['beneficiary_emp_id'])) {
                $distinct_beneficiary_ids[$eb_item['beneficiary_emp_id']] = true;
            }
        }
    } else {
        $b_name = !empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? '');
        $b_emp = !empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? '');
        $b_desig = !empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? '');
        $eb_summary[] = [
            'name' => $b_name,
            'emp_id' => $b_emp,
            'designation' => $b_desig
        ];
        if (!empty($b_emp)) {
            $distinct_beneficiary_ids[$b_emp] = true;
        }
    }

    $primary_b_name = !empty($eb_rows[0]['beneficiary_name']) ? $eb_rows[0]['beneficiary_name'] : (!empty($e['beneficiary_name']) ? $e['beneficiary_name'] : ($e['requested_by'] ?? ''));
    $primary_b_emp = !empty($eb_rows[0]['beneficiary_emp_id']) ? $eb_rows[0]['beneficiary_emp_id'] : (!empty($e['beneficiary_emp_id']) ? $e['beneficiary_emp_id'] : ($e['emp_id'] ?? ''));
    $primary_b_desig = !empty($eb_rows[0]['beneficiary_designation']) ? $eb_rows[0]['beneficiary_designation'] : (!empty($e['beneficiary_designation']) ? $e['beneficiary_designation'] : ($e['designation'] ?? ''));
    $primary_b_dept = !empty($eb_rows[0]['beneficiary_dept']) ? $eb_rows[0]['beneficiary_dept'] : (!empty($e['beneficiary_dept']) ? $e['beneficiary_dept'] : ($e['dept'] ?? ''));
    $primary_b_sec = !empty($eb_rows[0]['beneficiary_section']) ? $eb_rows[0]['beneficiary_section'] : (!empty($e['beneficiary_section']) ? $e['beneficiary_section'] : ($e['section'] ?? ''));

    $details_parts = [];
    if (!empty($e['suggested_email'])) {
        $email_addr = (strpos($e['suggested_email'], '@') === false) ? $e['suggested_email'] . '@purbanigroup.com' : $e['suggested_email'];
        $details_parts[] = "Suggested Email: " . $email_addr;
    }
    if (!empty($e['group_access'])) {
        $details_parts[] = "Group Access: " . $e['group_access'];
    }
    if (!empty($e['justification'])) {
        $details_parts[] = "Justification: " . $e['justification'];
    }

    $cat_resolution = resolve_requisition_categories([], '', true);
    $cat_meta = $cat_resolution['primary'];
    $cat_badges = $cat_resolution['badges'];
    $cat_keys = $cat_resolution['keys'];

    $all_requisitions[] = [
        'type' => 'Email Requisition',
        'is_email' => true,
        'category_meta' => $cat_meta,
        'category_badges' => $cat_badges,
        'category_keys' => $cat_keys,
        'requisition_id' => $e['requisition_id'],
        'req_date' => $e['req_date'],
        'beneficiary_name' => $primary_b_name,
        'beneficiary_emp_id' => $primary_b_emp,
        'beneficiary_designation' => $primary_b_desig,
        'beneficiary_dept' => $primary_b_dept,
        'beneficiary_section' => $primary_b_sec,
        'beneficiaries_list' => $eb_summary,
        'items_list' => [],
        'details' => !empty($details_parts) ? implode("\n", $details_parts) : 'N/A',
        'print_url' => 'print_email_req.php?req_id=' . urlencode($e['requisition_id']),
        'edit_url' => 'edit_email_req.php?req_id=' . urlencode($e['requisition_id']),
        'receiving_status' => 'N/A',
        'sum_requested' => 0,
        'sum_received' => 0,
        'sum_due' => 0,
        'created_at' => $e['created_at'] ?? $e['req_date']
    ];
}

foreach (service_requisition_history($pdo, $is_super_admin ? null : $user_company, $search_id) as $service_record) {
    $all_requisitions[] = $service_record;
    foreach ($service_record['beneficiaries_list'] as $beneficiary) {
        if ($beneficiary['emp_id'] !== '') $distinct_beneficiary_ids[$beneficiary['emp_id']] = true;
    }
}

// Fallback for Beneficiary Profile if not found in employee_info
if ($is_search_mode && !$beneficiary_profile && !empty($all_requisitions)) {
    $first = $all_requisitions[0];
    $beneficiary_profile = [
        'name' => $first['beneficiary_name'],
        'emp_id' => $first['beneficiary_emp_id'],
        'designation' => $first['beneficiary_designation'],
        'department' => $first['beneficiary_dept'],
        'section' => $first['beneficiary_section']
    ];
}

// Sort all records chronologically (Newest first)
usort($all_requisitions, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// --------------------------------------------------------------------
// --------------------------------------------------------------------
// 5. CATEGORY COUNTS & TAB DEFINITION
// --------------------------------------------------------------------
$tab_counts = [
    'all' => count($all_requisitions),
    'due' => 0,
    'laptop' => 0,
    'desktop' => 0,
    'printer_scanner' => 0,
    'server' => 0,
    'network' => 0,
    'accessories' => 0,
    'email' => 0,
    'service' => 0,
    'others' => 0
];

$product_count_total = 0;
$email_count_total = 0;
$service_count_total = 0;
$pending_count_total = 0;
$partial_count_total = 0;
$completed_count_total = 0;
$total_due_qty_all = 0;

foreach ($all_requisitions as $req) {
    if (!empty($req['is_service'])) {
        $service_count_total++;
        $tab_counts['service']++;
        $total_due_qty_all += (int)$req['sum_due'];
        if ($req['sum_due'] > 0) $tab_counts['due']++;
        if ($req['sum_due'] === 0) $completed_count_total++;
        elseif ($req['sum_received'] > 0) $partial_count_total++;
        else $pending_count_total++;
    } elseif ($req['is_email']) {
        $email_count_total++;
        $tab_counts['email']++;
    } else {
        $product_count_total++;
        $sum_d = (int)($req['sum_due'] ?? 0);
        $total_due_qty_all += $sum_d;
        if ($sum_d > 0) {
            $tab_counts['due']++;
        }

        if ($req['receiving_status'] === 'Completed') {
            $completed_count_total++;
        } elseif ($req['receiving_status'] === 'Partial') {
            $partial_count_total++;
        } else {
            $pending_count_total++;
        }

        $seen_tab_keys = [];
        if (!empty($req['category_badges'])) {
            foreach ($req['category_badges'] as $b) {
                $k = $b['key'];
                if (!isset($seen_tab_keys[$k])) {
                    $seen_tab_keys[$k] = true;
                    if (isset($tab_counts[$k])) {
                        $tab_counts[$k]++;
                    } else {
                        $tab_counts['others']++;
                    }
                }
            }
        } else {
            $tab_counts['others']++;
        }
    }
}

// Master Tab Definitions
$category_tabs = [
    'all' => [
        'label' => 'All Requisitions',
        'icon' => 'fas fa-layer-group',
        'count' => $tab_counts['all']
    ],
    'due' => [
        'label' => 'Due Items',
        'icon' => 'fas fa-exclamation-circle text-danger',
        'count' => $tab_counts['due']
    ],
    'laptop' => [
        'label' => 'Laptops',
        'icon' => 'fas fa-laptop',
        'count' => $tab_counts['laptop']
    ],
    'desktop' => [
        'label' => 'Desktops',
        'icon' => 'fas fa-desktop',
        'count' => $tab_counts['desktop']
    ],
    'printer_scanner' => [
        'label' => 'Printers & Scanners',
        'icon' => 'fas fa-print',
        'count' => $tab_counts['printer_scanner']
    ],
    'server' => [
        'label' => 'Servers & Storage',
        'icon' => 'fas fa-server',
        'count' => $tab_counts['server']
    ],
    'network' => [
        'label' => 'Network & Security',
        'icon' => 'fas fa-network-wired',
        'count' => $tab_counts['network']
    ],
    'accessories' => [
        'label' => 'Peripherals / Parts',
        'icon' => 'fas fa-tools',
        'count' => $tab_counts['accessories']
    ],
    'email' => [
        'label' => 'Email Requisitions',
        'icon' => 'fas fa-envelope',
        'count' => $tab_counts['email']
    ],
    'service' => ['label'=>'Service Requisitions','icon'=>'fas fa-screwdriver-wrench','count'=>$tab_counts['service']],
    'others' => [
        'label' => 'General Hardware',
        'icon' => 'fas fa-box',
        'count' => $tab_counts['others']
    ]
];

// Validate selected category
if (!isset($category_tabs[$selected_cat])) {
    $selected_cat = 'all';
}

// --------------------------------------------------------------------
// 6. FILTERING & SERVER-SIDE PAGINATION
// --------------------------------------------------------------------
$filtered_requisitions = [];
foreach ($all_requisitions as $req) {
    // 1. Category Tab Filter
    if ($selected_cat !== 'all') {
        if ($selected_cat === 'due') {
            if ($req['is_email'] || ($req['sum_due'] ?? 0) <= 0) continue;
        } elseif ($selected_cat === 'email') {
            if (!$req['is_email']) continue;
        } else {
            $keys = $req['category_keys'] ?? [$req['category_meta']['key'] ?? 'others'];
            if ($req['is_email'] || !in_array($selected_cat, $keys)) {
                continue;
            }
        }
    }

    // 2. Keyword Filter (if any)
    if ($filter_q !== '') {
        $cat_names = !empty($req['category_badges']) ? implode(' ', array_column($req['category_badges'], 'name')) : ($req['category_meta']['name'] ?? '');
        $haystack = strtolower(
            $req['requisition_id'] . ' ' .
            $req['beneficiary_name'] . ' ' .
            $req['beneficiary_emp_id'] . ' ' .
            $req['beneficiary_designation'] . ' ' .
            $req['details'] . ' ' .
            $cat_names
        );
        if (strpos($haystack, strtolower($filter_q)) === false) {
            continue;
        }
    }

    $filtered_requisitions[] = $req;
}

$total_records = count($filtered_requisitions);
$total_pages   = max(1, (int)ceil($total_records / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset        = ($page - 1) * $per_page;
$paged_records = array_slice($filtered_requisitions, $offset, $per_page);
require_once __DIR__.'/email_progress_helper.php';
ensure_email_progress_schema($pdo);
$email_progress_summaries=[];$email_visible_ids=[];foreach($paged_records as $record)if($record['is_email'])$email_visible_ids[]=$record['requisition_id'];
$ep_groups=[];foreach($email_visible_ids as $id){$ep_groups[$id]=email_storage_items($pdo,$id);$email_progress_summaries[$id]=email_progress_summary($ep_groups[$id]);}


// URL Generator Helper for Tabs & Pagination
function build_req_url($new_params = []) {
    global $search_id, $selected_cat, $per_page, $filter_q;
    $params = [
        'search_id' => $search_id,
        'category'  => $selected_cat,
        'per_page'  => $per_page,
        'q'         => $filter_q,
    ];
    $merged = array_merge($params, $new_params);
    
    // Clean up defaults
    if (empty($merged['search_id'])) unset($merged['search_id']);
    if (empty($merged['category']) || $merged['category'] === 'all') unset($merged['category']);
    if (empty($merged['q'])) unset($merged['q']);
    if (isset($merged['page']) && $merged['page'] <= 1) unset($merged['page']);
    if (isset($merged['per_page']) && (int)$merged['per_page'] === 10) unset($merged['per_page']);

    return 'requisition_history.php' . (!empty($merged) ? '?' . http_build_query($merged) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Requisition History &amp; Master Ledger | IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
    
    :root {
      --primary: #2563eb;
      --primary-dark: #1d4ed8;
      --primary-light: #eff6ff;
      --navy: #0f172a;
      --slate: #475569;
      --muted: #64748b;
      --border: #e2e8f0;
      --card-bg: #ffffff;
      --page-bg: #f8fafc;
    }

    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background-color: var(--page-bg);
      color: #1e293b;
      font-size: 0.84rem;
      line-height: 1.45;
    }

    /* Blurred background backdrop when receiveModal is open */
    body.modal-open .modal-backdrop.show {
      backdrop-filter: blur(8px) !important;
      -webkit-backdrop-filter: blur(8px) !important;
      background-color: rgba(15, 23, 42, 0.6) !important;
    }

    /* Draggable Modal Header Styling */
    #receiveModal .modal-header {
      cursor: move !important;
      user-select: none !important;
      -webkit-user-select: none !important;
    }
    #receiveModal .modal-header:hover {
      background-color: #f1f5f9 !important;
    }

    /* Container Spacing */
    .app-container {
      max-width: 1440px;
      margin: 0 auto;
      padding: 16px 20px 40px;
    }

    /* Header Bar */
    .compact-header {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 12px 18px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      box-shadow: 0 1px 2px rgba(0,0,0,0.02);
    }
    .compact-header-title {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 0;
    }
    .compact-header-title .icon-box {
      width: 34px;
      height: 34px;
      background: var(--primary-light);
      color: var(--primary);
      border: 1px solid #dbeafe;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
    }
    .compact-header-title h1 {
      font-size: 1.12rem;
      font-weight: 700;
      color: var(--navy);
      margin: 0;
      letter-spacing: -0.01em;
    }
    .compact-header-title span {
      font-size: 0.75rem;
      color: var(--muted);
      font-weight: 400;
      display: block;
    }

    /* Search Bar Inline */
    .search-form-inline {
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .search-input-wrap {
      position: relative;
      width: 260px;
    }
    .search-input-wrap i {
      position: absolute;
      left: 10px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
      font-size: 0.8rem;
      pointer-events: none;
    }
    .search-input-wrap input {
      height: 33px;
      padding-left: 30px;
      padding-right: 10px;
      font-size: 0.8rem;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      width: 100%;
      background: #ffffff;
      transition: all 0.15s;
    }
    .search-input-wrap input:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 2px rgba(37,99,235,0.12);
      outline: none;
    }
    .btn-search {
      height: 33px;
      padding: 0 12px;
      font-size: 0.78rem;
      font-weight: 600;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    /* Beneficiary Profile Strip (Search Mode) */
    .beneficiary-strip {
      background: #ffffff;
      border: 1px solid #bfdbfe;
      border-left: 4px solid var(--primary);
      border-radius: 8px;
      padding: 10px 16px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
      box-shadow: 0 1px 3px rgba(37,99,235,0.04);
    }
    .beneficiary-info-box {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .b-avatar {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: linear-gradient(135deg, #2563eb, #4f46e5);
      color: #ffffff;
      font-weight: 700;
      font-size: 0.95rem;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .b-name {
      font-size: 0.92rem;
      font-weight: 700;
      color: var(--navy);
      margin-bottom: 1px;
    }
    .b-meta-row {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      font-size: 0.76rem;
      color: var(--slate);
    }
    .b-meta-tag {
      background: #f1f5f9;
      padding: 1px 7px;
      border-radius: 4px;
      border: 1px solid #e2e8f0;
      font-weight: 500;
    }
    .b-meta-tag strong {
      color: var(--navy);
    }

    /* Summary KPI Strip */
    .summary-strip {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 12px;
    }
    .kpi-pill {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 5px 11px;
      font-size: 0.77rem;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      color: var(--slate);
      box-shadow: 0 1px 2px rgba(0,0,0,0.015);
    }
    .kpi-pill i { font-size: 0.8rem; }
    .kpi-pill .val {
      font-weight: 700;
      color: var(--navy);
      font-size: 0.82rem;
    }
    .kpi-pill.blue i { color: #2563eb; }
    .kpi-pill.emerald i { color: #16a34a; }
    .kpi-pill.purple i { color: #9333ea; }
    .kpi-pill.amber i { color: #d97706; }

    /* Tab Filter Bar */
    .tab-filter-container {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 6px 8px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      gap: 4px;
      overflow-x: auto;
      white-space: nowrap;
      scrollbar-width: thin;
      box-shadow: 0 1px 2px rgba(0,0,0,0.015);
    }
    .cat-tab-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 11px;
      font-size: 0.78rem;
      font-weight: 600;
      color: #475569;
      background: transparent;
      border: 1px solid transparent;
      border-radius: 6px;
      text-decoration: none;
      transition: all 0.15s ease;
      cursor: pointer;
    }
    .cat-tab-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
    }
    .cat-tab-btn.active {
      background: #0f172a;
      color: #ffffff;
      border-color: #0f172a;
    }
    .cat-tab-btn .tab-badge {
      font-size: 0.7rem;
      font-weight: 700;
      padding: 1px 6px;
      border-radius: 10px;
      background: #e2e8f0;
      color: #334155;
    }
    .cat-tab-btn.active .tab-badge {
      background: rgba(255, 255, 255, 0.25);
      color: #ffffff;
    }
    .cat-tab-btn.is-empty {
      opacity: 0.6;
    }

    /* Main Table Card */
    .table-card {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.02);
      /* overflow:clip preserves rounded-corner clipping visually
         WITHOUT creating a scroll container — so position:sticky works */
      overflow: clip;
    }
    .table-card .table-responsive {
      max-height: 480px;
      overflow-y: auto;
      overflow-x: auto;
      /* Must NOT have overflow:hidden — that kills sticky */
    }

    /* Table Toolbar */
    .table-toolbar {
      padding: 6px 12px;
      background: #f8fafc;
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 8px;
    }
    .table-toolbar-left {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.78rem;
      color: var(--muted);
      font-weight: 500;
    }
    .table-toolbar-right {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .table-quick-filter {
      position: relative;
      width: 220px;
    }
    .table-quick-filter input {
      height: 27px;
      padding-left: 26px;
      padding-right: 8px;
      font-size: 0.74rem;
      border-radius: 5px;
      border: 1px solid #cbd5e1;
      width: 100%;
    }
    .table-quick-filter i {
      position: absolute;
      left: 8px;
      top: 50%;
      transform: translateY(-50%);
      font-size: 0.70rem;
      color: #94a3b8;
    }

    /* Compact Table */
    .compact-table {
      width: 100%;
      margin-bottom: 0;
      border-collapse: collapse;   /* collapse needed for sticky border to render cleanly */
      font-size: 0.78rem;
    }
    /* ── Table Column Header – Highlighted & Sticky ── */
    .compact-table thead tr {
      background-color: #1e293b !important;
    }
    .compact-table th,
    .compact-table thead th {
      /* Solid opaque dark slate background: rows scrolling under the header MUST be hidden */
      background-color: #1e293b !important;
      background-image: none !important;
      color: #f8fafc !important;
      font-size: 0.70rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.75px;
      padding: 10px 12px;
      border-bottom: 2px solid #2563eb !important;
      border-right: 1px solid rgba(255, 255, 255, 0.08) !important;
      white-space: nowrap;
      /* ── STICKY HEADER FIX ── */
      position: sticky;
      top: 0;
      z-index: 10;   /* high enough to sit above all td / badge / button content */
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.18);
      transition: background-color 0.15s, color 0.15s;
    }
    .compact-table th:last-child,
    .compact-table thead th:last-child {
      border-right: none !important;
    }
    .compact-table th i,
    .compact-table thead th i {
      color: #60a5fa !important;
      opacity: 1 !important;
      margin-right: 5px;
      font-size: 0.72rem;
    }
    .compact-table td {
      padding: 5px 10px;
      vertical-align: middle;
      border-bottom: 1px solid #f1f5f9;
      color: #334155;
    }
    .compact-table tbody tr:hover td {
      background-color: #fbfcfe;
    }

    /* Category Badges */
    .badge-cat {
      display: inline-flex;
      align-items: center;
      gap: 3px;
      padding: 2px 6px;
      border-radius: 4px;
      font-size: 0.69rem;
      font-weight: 600;
      white-space: nowrap;
    }
    .badge-cat-laptop { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .badge-cat-desktop { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
    .badge-cat-printer { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .badge-cat-scanner { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    .badge-cat-photocopier { background: #fefce8; color: #a16207; border: 1px solid #fef08a; }
    .badge-cat-server { background: #faf5ff; color: #7e22ce; border: 1px solid #e9d5ff; }
    .badge-cat-network { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
    .badge-cat-switch { background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc; }
    .badge-cat-cctv { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
    .badge-cat-dvr { background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; }
    .badge-cat-projector { background: #fdf4ff; color: #a21caf; border: 1px solid #f5d0fe; }
    .badge-cat-pabx { background: #f0fdfa; color: #0f766e; border: 1px solid #99f6e4; }
    .badge-cat-attendance { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .badge-cat-tv { background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; }
    .badge-cat-firewall { background: #fff1f2; color: #9f1239; border: 1px solid #fda4af; }
    .badge-cat-sensor { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
    .badge-cat-starlink { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
    .badge-cat-accessories { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .badge-cat-email { background: #faf5ff; color: #6b21a8; border: 1px solid #e9d5ff; }
    .badge-cat-others { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }

    /* Requisition ID Badge */
    .req-code {
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      font-size: 0.74rem;
      font-weight: 700;
      color: #0f172a;
      background: #f1f5f9;
      border: 1px solid #cbd5e1;
      padding: 1px 5px;
      border-radius: 3px;
      text-decoration: none;
      display: inline-block;
    }
    .req-code:hover {
      background: #e2e8f0;
      color: var(--primary);
    }

    /* Beneficiary Chips */
    .b-cell-item {
      display: flex;
      flex-direction: column;
      gap: 1px;
    }
    .b-cell-name {
      font-weight: 600;
      color: #0f172a;
      font-size: 0.76rem;
      line-height: 1.2;
    }
    .b-cell-name a {
      color: inherit;
      text-decoration: none;
    }
    .b-cell-name a:hover {
      color: var(--primary);
      text-decoration: underline;
    }
    .b-cell-meta {
      font-size: 0.68rem;
      color: #64748b;
      line-height: 1.1;
    }
    .b-more-pill {
      font-size: 0.66rem;
      font-weight: 700;
      color: #2563eb;
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      border-radius: 3px;
      padding: 0 4px;
      cursor: pointer;
      display: inline-block;
      margin-top: 1px;
      width: fit-content;
    }
    .b-more-pill:hover {
      background: #dbeafe;
    }

    /* Details Snippet */
    .details-snippet {
      font-size: 0.72rem;
      color: #334155;
      line-height: 1.22;
      max-width: 380px;
      white-space: pre-line;
      background: #fafafa;
      padding: 2px 6px;
      border-radius: 4px;
      border: 1px solid #f1f5f9;
    }

    /* Action Buttons */
    .btn-act {
      height: 22px;
      padding: 0 6px;
      font-size: 0.69rem;
      font-weight: 600;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 3px;
      text-decoration: none;
      transition: all 0.15s;
    }
    .btn-act-print {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }
    .btn-act-print:hover {
      background: #dbeafe;
      color: #1e40af;
    }
    .btn-act-edit {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #cbd5e1;
    }
    .btn-act-edit:hover {
      background: #e2e8f0;
      color: #0f172a;
    }
    .btn-act-delete {
      background: #fff1f2;
      color: #e11d48;
      border: 1px solid #fecdd3;
    }
    .btn-act-delete:hover {
      background: #ffe4e6;
      color: #be123c;
    }
    .btn-act-receive {
      background: #ecfdf5;
      color: #059669;
      border: 1px solid #a7f3d0;
      cursor: pointer;
    }
    .btn-act-receive:hover {
      background: #d1fae5;
      color: #047857;
      border-color: #6ee7b7;
    }
    .btn-act-completed {
      background: #f1f5f9;
      color: #059669;
      border: 1px solid #e2e8f0;
      cursor: default;
    }

    /* Receiving Status Badges */
    .badge-status-pending {
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #fde68a;
      font-size: 0.68rem;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 3px;
    }
    .badge-status-partial {
      background: #eff6ff;
      color: #1e40af;
      border: 1px solid #bfdbfe;
      font-size: 0.68rem;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 3px;
    }
    .badge-status-completed {
      background: #ecfdf5;
      color: #065f46;
      border: 1px solid #a7f3d0;
      font-size: 0.68rem;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 3px;
    }

    /* Pagination Bar */
    .pagination-bar {
      padding: 10px 16px;
      background: #ffffff;
      border-top: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
    }
    .pagination-info {
      font-size: 0.77rem;
      color: var(--muted);
      font-weight: 500;
    }
    .pagination-nav {
      display: flex;
      align-items: center;
      gap: 3px;
      margin: 0;
      padding: 0;
      list-style: none;
    }
    .page-link-btn {
      min-width: 28px;
      height: 28px;
      padding: 0 6px;
      font-size: 0.76rem;
      font-weight: 600;
      color: var(--slate);
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
      transition: all 0.15s;
    }
    .page-link-btn:hover:not(.disabled) {
      background: #f1f5f9;
      color: var(--navy);
      border-color: #94a3b8;
    }
    .page-link-btn.active {
      background: var(--primary);
      color: #ffffff;
      border-color: var(--primary);
      box-shadow: 0 1px 3px rgba(37,99,235,0.25);
    }
    .page-link-btn.disabled {
      color: #cbd5e1;
      pointer-events: none;
      background: #f8fafc;
      border-color: #e2e8f0;
    }

    /* Empty State */
    .empty-state {
      padding: 40px 20px;
      text-align: center;
      color: var(--muted);
    }
    .empty-state i {
      font-size: 2.2rem;
      color: #cbd5e1;
      margin-bottom: 8px;
      display: block;
    }
    .empty-state-title {
      font-size: 0.95rem;
      font-weight: 700;
      color: var(--navy);
      margin-bottom: 4px;
    }
    .empty-state-desc {
      font-size: 0.78rem;
      max-width: 400px;
      margin: 0 auto;
    }
  </style>
  <link rel="stylesheet" href="css/requisition_history_page.css?v=20261029-10">
<script src="js/requisition_vendor_receiving.js?v=20261031-3" defer></script>
<link rel="stylesheet" href="css/requisition_vendor_receiving.css?v=20261031-3">
<link rel="stylesheet" href="css/requisition_invoices.css?v=20261112-2">
</head>
<body class="requisition-history-page">
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: #f8fafc;">
<div class="app-container">
  
  <!-- 1. COMPACT TOP HEADER BAR -->
  <div class="compact-header">
    <div class="compact-header-title">
      <div class="icon-box">
        <i class="fas fa-history"></i>
      </div>
      <div>
        <h1>Requisition History &amp; Master Ledger</h1>
        <span>Product, email and service requisition history</span>
      </div>
    </div>

    <!-- Search Form (Search by Employee ID) -->
    <form action="requisition_history.php" method="GET" class="search-form-inline">
      <?php if (!empty($selected_cat) && $selected_cat !== 'all'): ?>
        <input type="hidden" name="category" value="<?= htmlspecialchars($selected_cat) ?>">
      <?php endif; ?>
      <div class="search-input-wrap">
        <i class="fas fa-id-card"></i>
        <input type="text" name="search_id" value="<?= htmlspecialchars($search_id) ?>" placeholder="Search Beneficiary ID (e.g. 18003835)">
      </div>
      <button type="submit" class="btn btn-primary btn-search">
        <i class="fas fa-search"></i> Search
      </button>
      <?php if ($is_search_mode): ?>
        <a href="requisition_history.php<?= !empty($selected_cat) && $selected_cat !== 'all' ? '?category=' . urlencode($selected_cat) : '' ?>" class="btn btn-outline-secondary btn-search" title="Clear Employee Search">
          <i class="fas fa-times"></i> Clear
        </a>
      <?php endif; ?>
    </form>
  </div>

  <!-- Flash Messages -->
  <?php if (!empty($flash_success)): ?>
    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 0.82rem; padding: 10px 14px; border-radius: 8px;">
      <i class="fas fa-check-circle me-2 fs-6"></i>
      <div><?= $flash_success ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 12px;"></button>
    </div>
  <?php endif; ?>
  <?php if (!empty($flash_error)): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 0.82rem; padding: 10px 14px; border-radius: 8px;">
      <i class="fas fa-exclamation-circle me-2 fs-6"></i>
      <div><?= htmlspecialchars($flash_error) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 12px;"></button>
    </div>
  <?php endif; ?>

  <!-- 2. BENEFICIARY PROFILE STRIP (If Search Mode Active) -->
  <?php if ($is_search_mode): ?>
    <div class="beneficiary-strip">
      <div class="beneficiary-info-box">
        <div class="b-avatar">
          <?= strtoupper(substr($beneficiary_profile['name'] ?? ($search_id ? 'E' : 'U'), 0, 1)) ?>
        </div>
        <div>
          <div class="b-name">
            <?= htmlspecialchars($beneficiary_profile['name'] ?? 'Beneficiary Record') ?>
          </div>
          <div class="b-meta-row">
            <span class="b-meta-tag">ID: <strong><?= htmlspecialchars($search_id) ?></strong></span>
            <?php if (!empty($beneficiary_profile['designation']) && $beneficiary_profile['designation'] !== 'N/A'): ?>
              <span class="b-meta-tag">Desig: <strong><?= htmlspecialchars($beneficiary_profile['designation']) ?></strong></span>
            <?php endif; ?>
            <?php if (!empty($beneficiary_profile['department']) && $beneficiary_profile['department'] !== 'N/A'): ?>
              <span class="b-meta-tag">Dept: <strong><?= htmlspecialchars($beneficiary_profile['department']) ?></strong></span>
            <?php endif; ?>
            <?php if (!empty($beneficiary_profile['section']) && $beneficiary_profile['section'] !== 'N/A'): ?>
              <span class="b-meta-tag">Section: <strong><?= htmlspecialchars($beneficiary_profile['section']) ?></strong></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1.5" style="font-size:0.75rem;">
          <i class="fas fa-filter me-1"></i> Beneficiary Filter Active
        </span>
        <a href="requisition_history.php" class="btn btn-sm btn-outline-primary" style="font-size:0.75rem; padding: 3px 9px;">
          <i class="fas fa-globe me-1"></i> View All Requisitions
        </a>
      </div>
    </div>
  <?php endif; ?>

  <!-- 3. COMPACT SUMMARY METRICS STRIP -->
  <div class="summary-strip">
    <div class="kpi-pill blue">
      <i class="fas fa-clipboard-list"></i>
      <span>Total:</span>
      <span class="val"><?= count($all_requisitions) ?></span>
    </div>
    <div class="kpi-pill emerald">
      <i class="fas fa-laptop"></i>
      <span>Product:</span>
      <span class="val"><?= $product_count_total ?></span>
    </div>
    <div class="kpi-pill purple">
      <i class="fas fa-envelope"></i>
      <span>Email:</span>
      <span class="val"><?= $email_count_total ?></span>
    </div>
    <div class="kpi-pill"><i class="fas fa-screwdriver-wrench"></i><span>Service:</span><span class="val"><?= $service_count_total ?></span></div>
    <div class="kpi-pill amber">
      <i class="fas fa-users"></i>
      <span>Beneficiaries:</span>
      <span class="val"><?= count($distinct_beneficiary_ids) ?></span>
    </div>
    <div class="kpi-pill" style="border-color:#fde68a; background:#fefce8; color:#92400e;">
      <i class="fas fa-clock" style="color:#d97706;"></i>
      <span>Pending:</span>
      <span class="val" style="color:#92400e;"><?= $pending_count_total ?></span>
    </div>
    <div class="kpi-pill" style="border-color:#bfdbfe; background:#eff6ff; color:#1e40af;">
      <i class="fas fa-boxes-packing" style="color:#2563eb;"></i>
      <span>Partial:</span>
      <span class="val" style="color:#1e40af;"><?= $partial_count_total ?></span>
    </div>
    <div class="kpi-pill" style="border-color:#bbf7d0; background:#f0fdf4; color:#065f46;">
      <i class="fas fa-check-circle" style="color:#16a34a;"></i>
      <span>Completed:</span>
      <span class="val" style="color:#065f46;"><?= $completed_count_total ?></span>
    </div>
    <a href="due_products.php" class="kpi-pill text-decoration-none" style="border-color:#fca5a5; background:#fef2f2; color:#b91c1c;" title="View comprehensive Due Products Ledger">
      <i class="fas fa-exclamation-triangle" style="color:#dc2626;"></i>
      <span>Total Due:</span>
      <span class="val" style="color:#b91c1c;"><?= $total_due_qty_all ?> Units</span>
      <span class="badge bg-danger ms-1" style="font-size:0.65rem; padding:1px 5px;">Ledger &rarr;</span>
    </a>
    <?php if ($selected_cat !== 'all'): ?>
      <div class="kpi-pill" style="border-color: #cbd5e1; background: #f1f5f9;">
        <i class="fas fa-filter text-primary"></i>
        <span>Filtered [<?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?>]:</span>
        <span class="val text-primary"><?= $total_records ?></span>
      </div>
    <?php endif; ?>
  </div>

  <!-- 4. TAB-BASED CATEGORY & EMAIL FILTERING -->
  <div class="tab-filter-container">
    <?php foreach ($category_tabs as $cat_k => $tab): 
        $is_active = ($selected_cat === $cat_k);
        $tab_url = build_req_url(['category' => $cat_k, 'page' => 1]);
        $empty_cls = ($tab['count'] === 0) ? 'is-empty' : '';
    ?>
      <a href="<?= htmlspecialchars($tab_url) ?>" class="cat-tab-btn <?= $is_active ? 'active' : '' ?> <?= $empty_cls ?>" title="Filter by <?= htmlspecialchars($tab['label']) ?>">
        <i class="<?= $tab['icon'] ?>"></i>
        <span><?= htmlspecialchars($tab['label']) ?></span>
        <span class="tab-badge"><?= $tab['count'] ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- 5. MAIN REQUISITION LEDGER TABLE CARD -->
  <div class="table-card">
    
    <!-- Table Toolbar (Quick Filter + Records Count) -->
    <div class="table-toolbar">
      <div class="table-toolbar-left">
        <span>
          Showing <strong><?= $total_records > 0 ? ($offset + 1) : 0 ?></strong> - <strong><?= min($offset + $per_page, $total_records) ?></strong> of <strong><?= $total_records ?></strong> records
          <?php if ($selected_cat !== 'all'): ?>
            in <span class="badge bg-secondary-subtle text-secondary border"><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></span>
          <?php endif; ?>
        </span>
      </div>

      <div class="table-toolbar-right">
        <!-- Client-Side Quick Live Filter -->
        <div class="table-quick-filter">
          <i class="fas fa-search"></i>
          <input type="text" id="liveTableSearch" placeholder="Filter this page...">
        </div>

        <!-- Per-Page Selector -->
        <select class="form-select form-select-sm" style="width: auto; font-size: 0.74rem; height: 27px; padding-top: 2px; padding-bottom: 2px;" onchange="location = this.value;">
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 10, 'page' => 1])) ?>" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 15, 'page' => 1])) ?>" <?= $per_page == 15 ? 'selected' : '' ?>>15 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 25, 'page' => 1])) ?>" <?= $per_page == 25 ? 'selected' : '' ?>>25 / page</option>
          <option value="<?= htmlspecialchars(build_req_url(['per_page' => 50, 'page' => 1])) ?>" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
        </select>

        <!-- Delete All Requisition History Button -->
        <?php if (!empty($all_requisitions)): ?>
          <a href="requisition_history.php?delete_all=1" 
             class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" 
             style="font-size: 0.73rem; height: 27px; padding: 0 9px; font-weight: 600; white-space: nowrap;" 
             onclick="return confirm('⚠️ DANGER: Are you sure you want to permanently delete ALL requisition history?\n\nThis will erase all product requisitions, email requisitions, items, beneficiaries, and related requisition notifications.\n\nThis action CANNOT be undone!');" 
             title="Delete all requisition records permanently">
            <i class="fas fa-trash-alt"></i> Delete All History
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Responsive Table -->
    <div class="table-responsive">
      <table class="table compact-table" id="requisitionTable">
        <thead>
          <tr>
            <th width="3%"  class="text-center"><i class="fas fa-hashtag"></i>#</th>
            <th width="14%"><i class="fas fa-file-alt"></i>Req ID &amp; Date</th>
            <th width="12%"><i class="fas fa-tag"></i>Category</th>
            <th width="19%"><i class="fas fa-user"></i>Beneficiary / User</th>
            <th width="24%"><i class="fas fa-list-ul"></i>Requisition Details</th>
            <th width="13%"><i class="fas fa-tasks"></i>Fulfillment</th>
            <th width="15%" class="text-end"><i class="fas fa-bolt"></i>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($paged_records)): ?>
            <tr>
              <td colspan="7">
                <div class="empty-state">
                  <i class="fas fa-inbox"></i>
                  <div class="empty-state-title">No Requisitions Found</div>
                  <div class="empty-state-desc">
                    <?php if ($is_search_mode): ?>
                      No requisitions match Beneficiary ID <strong><?= htmlspecialchars($search_id) ?></strong> in category <strong><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></strong>.
                    <?php else: ?>
                      No requisitions found in <strong><?= htmlspecialchars($category_tabs[$selected_cat]['label']) ?></strong>.
                    <?php endif; ?>
                  </div>
                  <div class="mt-2">
                    <a href="<?= htmlspecialchars(build_req_url(['category' => 'all', 'search_id' => ''])) ?>" class="btn btn-sm btn-outline-primary" style="font-size:0.75rem;">
                      <i class="fas fa-redo me-1"></i> Reset All Filters
                    </a>
                  </div>
                </div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($paged_records as $idx => $req): 
                $row_num = $offset + $idx + 1;
                $cat = $req['category_meta'];
                $b_list = $req['beneficiaries_list'];
                $total_b = count($b_list);
            ?>
              <tr class="req-row">
                <td class="text-center text-muted fw-bold" style="font-size:0.75rem;"><?= $row_num ?></td>
                <td>
                  <a href="<?= $req['print_url'] ?>" target="_blank" class="req-code" title="View Document">
                    <?= htmlspecialchars($req['requisition_id']) ?>
                  </a>
                  <div class="text-muted mt-1" style="font-size: 0.72rem;">
                    <i class="far fa-calendar-alt me-1"></i><?= !empty($req['req_date']) ? date('M d, Y', strtotime($req['req_date'])) : 'N/A' ?>
                  </div>
                  <?php if (!empty($req['payment_slip_path'])): ?>
                    <div class="mt-1">
                      <a href="<?= htmlspecialchars($req['payment_slip_path']) ?>" target="_blank" class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0.5 text-decoration-none" style="font-size:0.67rem; font-weight:600;" title="View Attached Payment Slip / Invoice Document">
                        <i class="fas fa-file-invoice me-1"></i>Slip Attached
                      </a>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="d-flex flex-wrap gap-1 align-items-center">
                    <?php if (!empty($req['category_badges'])): ?>
                      <?php foreach ($req['category_badges'] as $c_badge): ?>
                        <span class="badge-cat <?= $c_badge['badge_class'] ?>" title="<?= htmlspecialchars($c_badge['name']) ?>">
                          <i class="<?= $c_badge['icon'] ?>"></i> <?= htmlspecialchars($c_badge['name']) ?>
                        </span>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <span class="badge-cat <?= $cat['badge_class'] ?>">
                        <i class="<?= $cat['icon'] ?>"></i> <?= htmlspecialchars($cat['name']) ?>
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="b-cell-item" id="b_stack_<?= $idx ?>">
                    <?php 
                    $visible_limit = 1;
                    foreach ($b_list as $b_i => $b_item): 
                      $is_hidden = ($b_i >= $visible_limit);
                    ?>
                      <div class="b-item-entry <?= $is_hidden ? 'd-none b-hidden-item' : '' ?>">
                        <div class="b-cell-name">
                          <a href="requisition_history.php?search_id=<?= urlencode($b_item['emp_id']) ?>" title="Filter by this employee">
                            <?= htmlspecialchars($b_item['name']) ?>
                          </a>
                        </div>
                        <div class="b-cell-meta">
                          ID: <strong><?= htmlspecialchars($b_item['emp_id']) ?></strong>
                          <?php if (!empty($b_item['designation']) && $b_item['designation'] !== 'N/A'): ?>
                            &bull; <?= htmlspecialchars($b_item['designation']) ?>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>

                    <?php if ($total_b > $visible_limit): ?>
                      <div class="b-more-pill" onclick="toggleBeneficiaryList(this, 'b_stack_<?= $idx ?>')">
                        +<?= $total_b - $visible_limit ?> more beneficiaries
                      </div>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="details-snippet">
                    <?php if (!empty($req['is_service'])): ?>
                      <?php foreach ($req['items_list'] as $service_item): ?>
                        <div class="req-detail-item"><strong><?=htmlspecialchars($service_item['item_name'])?></strong><div class="text-muted" style="font-size:.7rem"><?=nl2br(htmlspecialchars($service_item['purpose_reason']))?></div><small>Qty: <?=(int)$service_item['quantity']?><?php if($service_item['purbani_serial']):?> · <?=htmlspecialchars($service_item['purbani_serial'])?><?php endif;?></small></div>
                      <?php endforeach; ?>
                    <?php elseif (!$req['is_email'] && !empty($req['items_list'])): ?>
                      <?php foreach ($req['items_list'] as $it): 
                          $it_req = (int)($it['requested_qty'] > 0 ? $it['requested_qty'] : $it['quantity']);
                          $it_recv = (int)($it['received_qty'] ?? 0);
                          $it_due = max(0, $it_req - $it_recv);
                      ?>
                        <div class="req-detail-item">
                          <div class="fw-semibold text-dark"><?= htmlspecialchars($it['item_name']) ?></div>
                          <?php if (!empty($it['specification'])): ?>
                            <div class="text-muted" style="font-size: 0.68rem;"><?= htmlspecialchars($it['specification']) ?></div>
                          <?php endif; ?>
                          <div class="d-flex align-items-center gap-1 mt-1 flex-wrap" style="font-size: 0.69rem;">
                            <span class="badge bg-light text-secondary border px-1 py-0">Req: <?= $it_req ?> <?= htmlspecialchars(!empty($it['unit']) ? $it['unit'] : 'P') ?></span>
                            <span class="badge bg-light text-primary border px-1 py-0">Recv: <?= $it_recv ?></span>
                            <?php if ($it_due > 0): ?>
                              <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-1 py-0 fw-bold">Due: <?= $it_due ?></span>
                            <?php else: ?>
                              <span class="badge bg-success-subtle text-success border border-success-subtle px-1 py-0"><i class="fas fa-check"></i> Fulfilled</span>
                            <?php endif; ?>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    <?php elseif($req['is_email']&&!empty($ep_groups[$req['requisition_id']])): ?>
                      <?php foreach($ep_groups[$req['requisition_id']] as $email_item):$email_address=trim($email_item['suggested_email']??'');if($email_address!==''&&strpos($email_address,'@')===false)$email_address.='@purbanigroup.com';?>
                      <div class="req-detail-item"><strong class="req-detail-email"><?=htmlspecialchars($email_address)?></strong><?php if(!empty($email_item['group_access'])):?><div class="req-detail-field"><span>Groups</span><div><?=nl2br(htmlspecialchars($email_item['group_access']))?></div></div><?php endif;?><?php if(!empty($email_item['justification'])):?><div class="req-detail-field"><span>Reason</span><div><?=nl2br(htmlspecialchars($email_item['justification']))?></div></div><?php endif;?></div>
                      <?php endforeach;?>
                    <?php else: ?>
                      <?= nl2br(htmlspecialchars($req['details'])) ?>
                    <?php endif; ?>
                  </div>
                </td>
                <td>
                  <?php if (!empty($req['is_service'])): ?><span class="badge bg-primary-subtle text-primary border"><?=htmlspecialchars($req['receiving_status'])?></span><div class="mt-1" style="font-size:.71rem">Returned: <strong><?=(int)$req['sum_received']?></strong> / <?=(int)$req['sum_requested']?></div>
                  <?php elseif (!$req['is_email']):
                      $st = $req['receiving_status'];
                      $st_class = ($st === 'Completed') ? 'badge-status-completed' : (($st === 'Partial') ? 'badge-status-partial' : 'badge-status-pending');
                      $st_icon = ($st === 'Completed') ? 'fas fa-check-circle' : (($st === 'Partial') ? 'fas fa-boxes-packing' : 'fas fa-clock');
                  ?>
                    <div>
                      <span class="<?= $st_class ?>">
                        <i class="<?= $st_icon ?>"></i> <?= htmlspecialchars($st) ?>
                      </span>
                    </div>
                    <div class="mt-1" style="font-size: 0.71rem; color: #475569; font-weight: 500;">
                      Recv: <strong><?= $req['sum_received'] ?></strong> / <?= $req['sum_requested'] ?>
                      <?php if ($req['sum_due'] > 0): ?>
                        <span class="text-danger fw-bold ms-1" title="Remaining Due Balance">(Due: <?= $req['sum_due'] ?>)</span>
                      <?php endif; ?>
                    </div>
                  <?php elseif (isset($email_progress_summaries[$req['requisition_id']])):
                      // Email requests: account creation / handover progress from Email Request Progress
                      $eps = $email_progress_summaries[$req['requisition_id']];
                      $ep_label = $eps['status'];
                      $ep_class = $ep_label === 'Completed' ? 'badge-status-completed' : (in_array($ep_label, ['Partially Completed', 'In Progress'], true) ? 'badge-status-partial' : 'badge-status-pending');
                      $ep_icon = $ep_label === 'Completed' ? 'fas fa-check-circle' : ($ep_label === 'Cancelled' ? 'fas fa-ban' : (in_array($ep_label, ['Partially Completed', 'In Progress'], true) ? 'fas fa-spinner' : 'fas fa-clock'));
                      $ep_dates = [];
                      foreach ($ep_groups[$req['requisition_id']] ?? [] as $ep_item) {
                          $ep_d = json_decode($ep_item['fulfillment_details'] ?? '{}', true) ?: [];
                          if (($ep_d['status'] ?? '') === 'handed_over' && !empty($ep_d['handed_over_on'])) $ep_dates[] = $ep_d['handed_over_on'];
                      }
                  ?>
                    <div><span class="<?= $ep_class ?>"><i class="<?= $ep_icon ?>"></i> <?= htmlspecialchars($ep_label) ?></span></div>
                    <div class="mt-1" style="font-size: 0.71rem; color: #475569; font-weight: 500;">
                      Handed over: <strong><?= (int)$eps['completed'] ?></strong> / <?= (int)$eps['active'] ?>
                      <?php if ($ep_dates): ?><br><span class="text-muted">on <?= htmlspecialchars(implode(', ', array_unique($ep_dates))) ?></span><?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="text-muted" style="font-size: 0.75rem;">—</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <div class="d-inline-flex gap-1 justify-content-end flex-nowrap">
                    <?php if (!$req['is_email'] && $req['receiving_status'] === 'Completed'): ?>
                        <span class="btn-act btn-act-completed" title="Requisition completely fulfilled">
                          <i class="fas fa-check-double text-success"></i> Full
                        </span>
                    <?php endif; ?>
                    <?php if($req['is_email']):?><a href="email_requisition_progress.php?req_id=<?=urlencode($req['requisition_id'])?>" class="btn-act btn-act-receive" title="Track account creation and handover"><i class="fas fa-tasks"></i> View Progress<?php $ep_summary=$email_progress_summaries[$req['requisition_id']]??null;if($ep_summary):?> <span title="<?=htmlspecialchars($ep_summary['status'],ENT_QUOTES)?>">(<?=$ep_summary['completed']?>/<?=$ep_summary['active']?>)</span><?php endif;?></a><?php endif;?>
                    <a href="<?= $req['print_url'] ?>" target="_blank" class="btn-act btn-act-print" title="Print Requisition">
                      <i class="fas fa-print"></i> Print
                    </a>
                    <?php if (!empty($req['payment_slip_path'])): ?>
                      <a href="<?= htmlspecialchars($req['payment_slip_path']) ?>" target="_blank" class="btn-act" style="color:#0f766e; background:#f0fdfa; border-color:#ccfbf1;" title="View Attached Payment Slip / Invoice">
                        <i class="fas fa-file-invoice"></i> Slip
                      </a>
                    <?php endif; ?>
                    <?php $req_fully_received = !$req['is_email'] && empty($req['is_service']) && ($req['sum_requested'] ?? 0) > 0 && ($req['sum_due'] ?? 0) <= 0; ?>
                    <?php if (!$req_fully_received): // fully received product requisitions are closed for editing ?>
                    <a href="<?= $req['edit_url'] ?>" class="btn-act btn-act-edit" title="Edit Requisition">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($req['is_service'])): ?>
                    <form method="post" action="service_requisition.php" onsubmit="return confirm('Delete this service requisition?');">
                      <input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['service_requisition_csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="requisition_id" value="<?=htmlspecialchars($req['requisition_id'])?>"><button type="submit" class="btn-act btn-act-delete"><i class="fas fa-trash-alt"></i> Delete</button>
                    </form>
                    <?php else: ?>
                    <a href="<?= htmlspecialchars(build_req_url(['delete_req_id' => $req['requisition_id'], 'req_type' => $req['is_email'] ? 'email' : 'product', 'page' => $page])) ?>" 
                       class="btn-act btn-act-delete" 
                       onclick="return confirm('Are you sure you want to permanently delete requisition &quot;<?= htmlspecialchars($req['requisition_id'], ENT_QUOTES) ?>&quot;? This action cannot be undone.');" 
                       title="Delete Requisition">
                      <i class="fas fa-trash-alt"></i> Delete
                    </a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- 6. CLEAN RESPONSIVE PAGINATION BAR -->
    <?php if ($total_pages > 1): ?>
      <div class="pagination-bar">
        <div class="pagination-info">
          Page <strong><?= $page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total items)
        </div>

        <ul class="pagination-nav">
          <!-- First Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => 1])) ?>" class="page-link-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="First Page">
              <i class="fas fa-angle-double-left"></i>
            </a>
          </li>

          <!-- Previous Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $page - 1])) ?>" class="page-link-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="Previous Page">
              <i class="fas fa-angle-left"></i>
            </a>
          </li>

          <!-- Numeric Pages (Window of 5 around current page) -->
          <?php
            $start_p = max(1, $page - 2);
            $end_p   = min($total_pages, $start_p + 4);
            if ($end_p - $start_p < 4) {
                $start_p = max(1, $end_p - 4);
            }

            if ($start_p > 1): ?>
              <li><a href="<?= htmlspecialchars(build_req_url(['page' => 1])) ?>" class="page-link-btn">1</a></li>
              <?php if ($start_p > 2): ?>
                <li><span class="page-link-btn disabled" style="border:none; background:none;">&hellip;</span></li>
              <?php endif; ?>
          <?php endif; ?>

          <?php for ($p_i = $start_p; $p_i <= $end_p; $p_i++): ?>
            <li>
              <a href="<?= htmlspecialchars(build_req_url(['page' => $p_i])) ?>" class="page-link-btn <?= $p_i == $page ? 'active' : '' ?>">
                <?= $p_i ?>
              </a>
            </li>
          <?php endfor; ?>

          <?php if ($end_p < $total_pages): ?>
            <?php if ($end_p < $total_pages - 1): ?>
              <li><span class="page-link-btn disabled" style="border:none; background:none;">&hellip;</span></li>
            <?php endif; ?>
            <li><a href="<?= htmlspecialchars(build_req_url(['page' => $total_pages])) ?>" class="page-link-btn"><?= $total_pages ?></a></li>
          <?php endif; ?>

          <!-- Next Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $page + 1])) ?>" class="page-link-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Next Page">
              <i class="fas fa-angle-right"></i>
            </a>
          </li>

          <!-- Last Page -->
          <li>
            <a href="<?= htmlspecialchars(build_req_url(['page' => $total_pages])) ?>" class="page-link-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Last Page">
              <i class="fas fa-angle-double-right"></i>
            </a>
          </li>
        </ul>
      </div>
    <?php endif; ?>
  </div>

</div>
</div>
</div>
</div>

<!-- PARTIAL RECEIVING & STOCK-IN MODAL -->
<div class="modal fade" id="receiveModal" tabindex="-1" aria-labelledby="receiveModalLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 90vw; width: 1150px;">
    <div class="modal-content border-0 shadow">
      
      <!-- Modal Header (Draggable) -->
      <div class="modal-header bg-light py-2 px-3 border-bottom d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
          <div class="bg-primary text-white rounded p-1.5 d-inline-flex align-items-center justify-content-center" style="width:30px; height:30px; font-size:0.85rem;">
            <i class="fas fa-dolly"></i>
          </div>
          <div>
            <h6 class="modal-title fw-bold text-dark mb-0" id="receiveModalLabel" style="font-size: 0.95rem;">
              Receive Requisition Items &amp; Stock-In
            </h6>
            <span class="text-muted" style="font-size: 0.72rem;">Log arriving shipments, manage remaining due balances, and auto-push items to stock</span>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-white text-secondary border px-2 py-1 me-1 shadow-sm" style="font-size:0.68rem; font-weight:500;" title="Click &amp; drag header to move popup">
            <i class="fas fa-arrows-alt me-1 text-primary"></i> Draggable
          </span>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
      </div>

      <!-- Modal Body (Compact Height) -->
      <div class="modal-body p-3">
        
        <!-- Loading State -->
        <div id="recv_modal_loading" class="text-center py-4">
          <div class="spinner-border text-primary" role="status" style="width: 2rem; height: 2rem;">
            <span class="visually-hidden">Loading...</span>
          </div>
          <div class="text-muted mt-2" style="font-size: 0.8rem;">Loading requisition items and due balance...</div>
        </div>

        <!-- Error State -->
        <div id="recv_modal_error" class="alert alert-danger d-none py-2 px-3" style="font-size: 0.82rem;">
          <i class="fas fa-exclamation-triangle me-1"></i> <span id="recv_modal_error_text"></span>
        </div>

        <!-- Loaded Content / Form -->
        <form id="receiveItemForm" method="POST" action="requisition_history.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="d-none" onsubmit="return validateReceiveSubmission();" enctype="multipart/form-data">
          <input type="hidden" name="action" value="process_receive">
          <input type="hidden" name="requisition_id" id="recv_form_req_id" value="">

          <!-- Requisition Summary Banner -->
          <div class="p-2 mb-2.5 rounded bg-light border d-flex align-items-center justify-content-between flex-wrap gap-2" style="font-size: 0.8rem;">
            <div>
              <span class="text-muted">Requisition ID:</span>
              <strong id="recv_summary_req_id" class="text-primary font-monospace ms-1"></strong>
            </div>
            <div>
              <span class="text-muted">Beneficiary:</span>
              <strong id="recv_summary_beneficiary" class="text-dark ms-1"></strong>
            </div>
            <div>
              <span class="text-muted">Dept / Sec:</span>
              <strong id="recv_summary_dept" class="text-dark ms-1"></strong>
            </div>
            <div>
              <span class="text-muted">Status:</span>
              <span id="recv_summary_status" class="badge ms-1"></span>
            </div>
          </div>

          <div class="receipt-state-key"><span>Filled in</span><span>Empty — add details where needed</span></div>
          <!-- Shipment Info & Procurement Details Inputs (ALL 6 FIELDS MANDATORY) -->
          <div class="row g-2 mb-2">
            <div class="col-md-3">
              <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 0.75rem;">Receiving Date <span class="text-danger">*</span></label>
              <input type="date" name="sr_date" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm" required style="font-size: 0.78rem;">
            </div>
            <div class="col-md-3">
              <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 0.75rem;">Challan / Invoice No <span class="text-danger">*</span></label>
              <input type="text" name="challan_no" placeholder="e.g. CH-2026-091" class="form-control form-control-sm" required style="font-size: 0.78rem;">
            </div>
            <!-- Positioned directly alongside Challan / Invoice details -->
            <div class="col-md-6">
              <div class="d-flex align-items-center justify-content-between mb-1">
                <label class="form-label mb-0 fw-bold text-secondary" style="font-size: 0.75rem;">
                  <i class="fas fa-file-invoice text-primary me-1"></i> Payment Slip / Invoice Document <span class="text-danger">*</span>
                </label>
                <div id="recv_existing_doc_link" class="d-none"></div>
              </div>
              <input type="file"
                     name="payment_slip_file[]" multiple
                     id="recv_payment_slip_file"
                     class="form-control form-control-sm"
                     accept=".pdf,.jpg,.jpeg,.png"
                     style="font-size: 0.75rem;">
              <div class="d-flex align-items-center justify-content-between mt-1" style="font-size: 0.68rem;">
                <span class="text-muted"><i class="fas fa-info-circle text-primary me-1"></i>Up to 10 files: PDF, JPG, PNG &le; 20 MB each</span>
                <span id="recv_slip_feedback" class="d-none"></span>
              </div>
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-md-4">
              <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 0.75rem;">Default Supplier / Vendor <span class="text-danger">*</span></label>
              <input type="text" name="purchase_from" placeholder="e.g. Star Tech / Global Brand" class="form-control form-control-sm" required style="font-size: 0.78rem;">
            </div>
            <div class="col-md-3">
              <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 0.75rem;">Target Branch <span class="text-danger">*</span></label>
              <select name="company_code" id="recv_company_code" class="form-select form-select-sm" required style="font-size: 0.78rem;">
                <option value="HO" selected>HO (Head Office)</option>
                <option value="PCL">PCL</option>
                <option value="PFL">PFL</option>
                <option value="PML">PML</option>
                <option value="PDL">PDL</option>
                <option value="PNTL">PNTL</option>
                <option value="PKL">PKL</option>
                <option value="KTL">KTL</option>
                <option value="DML">DML</option>
                <option value="OTHER">OTHER</option>
              </select>
            </div>
            <div class="col-md-5">
              <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 0.75rem;">Remarks / Shipment Notes <span class="text-danger">*</span></label>
              <input type="text" name="comments" placeholder="Notes about this shipment (e.g., partial batch 1 of 2)..." class="form-control form-control-sm" required style="font-size: 0.78rem;">
            </div>
          </div>

          <!-- Items Table (Compact Controlled Height) -->
          <div class="table-responsive border rounded mb-2" style="max-height: 210px; min-height: 140px; overflow-y: auto;">
            <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.78rem;">
              <thead class="table-light sticky-top" style="z-index: 10;">
                <tr>
                  <th width="28%">Item &amp; Specification</th>
                  <th width="10%" class="text-center">Requested</th>
                  <th width="10%" class="text-center">Received</th>
                  <th width="10%" class="text-center">Due Qty</th>
                  <th width="14%" class="text-center text-primary">Receive Now</th>
                  <th width="16%">Serial No (S/N)</th>
                  <th width="12%" class="text-end">Unit Price</th>
                </tr>
              </thead>
              <tbody id="recv_items_tbody">
                <!-- Populated via JS -->
              </tbody>
            </table>
          </div>

          <div class="modal-footer border-top px-0 pb-0 pt-2 mt-2 d-flex justify-content-between align-items-center">
            <div style="font-size: 0.76rem;" class="text-muted">
              Total Receiving Now: <strong id="recv_total_now_pill" class="text-primary fs-6">0</strong> unit(s)
            </div>
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal" style="font-size:0.76rem;">Cancel</button>
              <button type="submit" id="btn_confirm_receive" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 px-3" style="font-size:0.76rem; font-weight:600;">
                <i class="fas fa-check-circle"></i> Confirm &amp; Push to Stock-In
              </button>
            </div>
          </div>
        </form>

      </div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Expand / Collapse Multiple Beneficiaries inside table cells
function toggleBeneficiaryList(btn, containerId) {
    const $container = $('#' + containerId);
    const $hidden = $container.find('.b-hidden-item');
    if ($hidden.hasClass('d-none')) {
        $hidden.removeClass('d-none');
        $(btn).text('Show less');
    } else {
        $hidden.addClass('d-none');
        const count = $hidden.length;
        $(btn).text('+' + count + ' more beneficiaries');
    }
}

// Client-side quick filter on current page rows
document.addEventListener('DOMContentLoaded', () => {
    const liveSearch = document.getElementById('liveTableSearch');
    if (liveSearch) {
        liveSearch.addEventListener('input', () => {
            const term = liveSearch.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#requisitionTable tbody tr.req-row');
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(term) ? '' : 'none';
            });
        });
    }
});

let currentReceiveData = null;

function openReceiveModal(reqId) {
    const modalEl = document.getElementById('receiveModal');
    if (!modalEl) return;
    // Escape any parent stacking/scroll context before Bootstrap opens the window.
    if(modalEl.parentElement!==document.body)document.body.appendChild(modalEl);
    if(!modalEl.dataset.backdropBound){modalEl.addEventListener('show.bs.modal',()=>document.body.classList.add('receive-modal-open'));modalEl.addEventListener('hidden.bs.modal',()=>document.body.classList.remove('receive-modal-open'));modalEl.dataset.backdropBound='1';}
    const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
    
    document.getElementById('recv_modal_loading').classList.remove('d-none');
    document.getElementById('receiveItemForm').classList.add('d-none');
    document.getElementById('recv_modal_error').classList.add('d-none');
    document.getElementById('recv_form_req_id').value = reqId;

    // Reset file input & feedback
    const fileInput = document.getElementById('recv_payment_slip_file');
    if (fileInput) fileInput.value = '';
    const feedback = document.getElementById('recv_slip_feedback');
    if (feedback) {
        feedback.className = 'd-none';
        feedback.textContent = '';
    }
    const docLink = document.getElementById('recv_existing_doc_link');
    if (docLink) {
        docLink.innerHTML = '';
        docLink.classList.add('d-none');
    }

    bsModal.show();

    fetch('requisition_history.php?action=get_req_receive_data&req_id=' + encodeURIComponent(reqId))
        .then(res => res.json())
        .then(res => {
            document.getElementById('recv_modal_loading').classList.add('d-none');
            if (res.status === 'success' && res.data) {
                currentReceiveData = res.data;
                renderReceiveModalData(res.data);
                document.getElementById('receiveItemForm').classList.remove('d-none');
            } else {
                document.getElementById('recv_modal_error_text').textContent = res.message || 'Failed to load requisition items.';
                document.getElementById('recv_modal_error').classList.remove('d-none');
            }
        })
        .catch(err => {
            document.getElementById('recv_modal_loading').classList.add('d-none');
            document.getElementById('recv_modal_error_text').textContent = 'Network or server error while loading requisition data.';
            document.getElementById('recv_modal_error').classList.remove('d-none');
        });
}

function renderReceiveModalData(data) {
    const p = data.requisition || {};
    const b = (data.beneficiaries && data.beneficiaries.length > 0) ? data.beneficiaries[0] : {};
    
    document.getElementById('recv_summary_req_id').textContent = p.requisition_id || '';
    const bName = b.beneficiary_name || p.beneficiary_name || p.requested_by || 'N/A';
    const bEmp = b.beneficiary_emp_id || p.beneficiary_emp_id || p.emp_id || '';
    document.getElementById('recv_summary_beneficiary').textContent = bName + (bEmp ? ' (' + bEmp + ')' : '');
    
    const bDept = b.beneficiary_dept || p.beneficiary_dept || p.dept || 'N/A';
    const bSec = b.beneficiary_section || p.beneficiary_section || p.section || '';
    document.getElementById('recv_summary_dept').textContent = bDept + (bSec ? ' / ' + bSec : '');

    const statusBadge = document.getElementById('recv_summary_status');
    const st = data.overall_status || 'Pending';
    statusBadge.textContent = st;
    statusBadge.className = 'badge ' + (st === 'Completed' ? 'bg-success' : (st === 'Partial' ? 'bg-primary' : 'bg-warning text-dark'));

    // Display existing document if one was attached in previous sessions
    const docLink = document.getElementById('recv_existing_doc_link');
    if (docLink) {
        if (data.existing_documents && data.existing_documents.length > 0) {
            docLink.innerHTML = data.existing_documents.map((firstDoc,index) => `<a href="${escapeHtml(firstDoc.file_path)}" target="_blank" class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0.5 text-decoration-none" style="font-size:0.67rem;" title="View previously attached document"><i class="fas fa-file-invoice me-1"></i>${escapeHtml(firstDoc.vendor_name ? firstDoc.vendor_name + (firstDoc.invoice_no ? ' / ' + firstDoc.invoice_no : '') : 'Slip ' + (index + 1))}</a>`).join(' ');
            docLink.classList.remove('d-none');
        } else if (data.payment_slip_path) {
            docLink.innerHTML = `<a href="${escapeHtml(data.payment_slip_path)}" target="_blank" class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0.5 text-decoration-none" style="font-size:0.67rem;" title="View previously attached document"><i class="fas fa-file-invoice me-1"></i>View Current Slip</a>`;
            docLink.classList.remove('d-none');
        } else {
            docLink.innerHTML = '';
            docLink.classList.add('d-none');
        }
    }

    const tbody = document.getElementById('recv_items_tbody');
    tbody.innerHTML = '';

    const items = data.items || [];
    items.forEach(it => {
        const tr = document.createElement('tr');
        const req = parseInt(it.requested_qty || it.quantity || 0);
        const recv = parseInt(it.received_qty || 0);
        const due = (it.due_qty !== undefined && it.due_qty !== null) ? parseInt(it.due_qty) : Math.max(0, req - recv);
        const isFull = (due <= 0);

        tr.innerHTML = `
            <td>
                <div class="fw-bold text-dark">${escapeHtml(it.item_name || '')}</div>
                ${it.specification ? `<div class="text-muted" style="font-size:0.7rem;">${escapeHtml(it.specification)}</div>` : ''}
            </td>
            <td class="text-center font-monospace">${req} ${escapeHtml(it.unit || 'P')}</td>
            <td class="text-center font-monospace text-secondary">${recv}</td>
            <td class="text-center font-monospace ${due > 0 ? 'text-danger fw-bold' : 'text-success'}">
                ${due > 0 ? due : '<i class="fas fa-check"></i> Full'}
            </td>
            <td class="text-center">
                ${isFull ? `
                    <span class="badge bg-light text-muted border" style="font-size:0.7rem;">Completed</span>
                    <input type="hidden" name="receiving_now[${it.id}]" value="0">
                ` : `
                    <input type="number" 
                           name="receiving_now[${it.id}]" 
                           class="form-control form-control-sm text-center fw-bold text-primary recv-qty-input" 
                           value="${due}" 
                           min="0" 
                           max="${due}" 
                           style="height:26px; font-size:0.76rem;" 
                           oninput="updateTotalReceivingSum()">
                `}
            </td>
            <td>
                <input type="text" 
                       name="serial_no[${it.id}]" 
                       class="form-control form-control-sm" 
                       value="${escapeHtml(it.serial_no || '')}" 
                       placeholder="S/N (e.g. SN-12345)" 
                       style="height:26px; font-size:0.74rem;">
            </td>
            <td class="text-end">
                <input type="number" 
                       step="0.01" 
                       name="unit_price[${it.id}]" 
                       class="form-control form-control-sm text-end" 
                       placeholder="0.00" 
                       min="0" 
                       style="height:26px; font-size:0.76rem;">
            </td>
        `;
        tbody.appendChild(tr);
    });

    window.dispatchEvent(new CustomEvent('requisition-receive-rendered',{detail:data}));
    updateTotalReceivingSum();
}

function updateTotalReceivingSum() {
    let total = 0;
    document.querySelectorAll('.recv-qty-input').forEach(input => {
        const val = parseInt(input.value || 0);
        if (!isNaN(val) && val > 0) {
            total += val;
        }
    });
    const pill = document.getElementById('recv_total_now_pill');
    if (pill) pill.textContent = total;
    const btn = document.getElementById('btn_confirm_receive');
    if (btn) btn.disabled = (total <= 0);
}

function validateReceiveSubmission() {
    if (document.getElementById('riInvoiceManager') && window.requisitionInvoicesCoverReceiving?.() !== true) {
        alert('Choose a saved invoice for each product or vendor entry you are receiving. Use Add invoice to upload another shop slip, or set Receive Now to 0 for products arriving later.');
        return false;
    }
    const srDate = (document.querySelector('#receiveItemForm input[name="sr_date"]')?.value || '').trim();
    const challanNo = (document.querySelector('#receiveItemForm input[name="challan_no"]')?.value || '').trim();
    const purchaseFrom = (document.querySelector('#receiveItemForm input[name="purchase_from"]')?.value || '').trim();
    const companyCode = (document.querySelector('#receiveItemForm select[name="company_code"]')?.value || '').trim();
    const comments = (document.querySelector('#receiveItemForm input[name="comments"]')?.value || '').trim();
    const fileInput = document.getElementById('recv_payment_slip_file');
    const hasVendorDoc=Array.from(document.querySelectorAll('#receiveItemForm .vendor-invoice-upload input')).some(input=>input.files.length>0);
    const hasExistingDoc = $('#recv_existing_doc_link a').length > 0 || (window.requisitionInvoicesCoverReceiving?.() === true);

    if (!srDate) {
        alert('Validation Error: Receiving Date is mandatory.');
        return false;
    }
    if (!challanNo) {
        alert('Validation Error: Challan / Invoice No is mandatory.');
        return false;
    }
    if ((!fileInput || !fileInput.files || fileInput.files.length === 0) && !hasExistingDoc && !hasVendorDoc) {
        alert('Validation Error: Payment Slip / Invoice Document is mandatory.');
        return false;
    }
    if (!purchaseFrom) {
        alert('Validation Error: Supplier / Vendor is mandatory.');
        return false;
    }
    if (!companyCode) {
        alert('Validation Error: Target Branch is mandatory.');
        return false;
    }
    if (!comments) {
        alert('Validation Error: Remarks / Shipment Notes are mandatory.');
        return false;
    }

    let total = 0;
    let hasOver = false;
    let overMsg = '';

    document.querySelectorAll('.recv-qty-input').forEach(input => {
        const val = parseInt(input.value || 0);
        const max = parseInt(input.getAttribute('max') || 0);
        if (val < 0) {
            overMsg = 'Quantity cannot be negative.';
            hasOver = true;
        } else if (val > max) {
            overMsg = `Quantity ${val} exceeds remaining due balance (${max}).`;
            hasOver = true;
        }
        if (!isNaN(val) && val > 0) {
            total += val;
        }
    });

    if (hasOver) {
        alert('Validation Error: ' + overMsg);
        return false;
    }

    if (total <= 0) {
        alert('Please specify at least 1 item to receive.');
        return false;
    }

    return confirm(`Are you sure you want to receive ${total} item(s) and automatically update inventory stock?`);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text || '';
    return div.innerHTML;
}

// ── Payment Slip File Validation ──────────────────────────────────────────────
(function () {
    const allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
    const maxBytes    = 20 * 1024 * 1024; // 20 MB

    document.addEventListener('change', function (e) {
        if (e.target && e.target.id === 'recv_payment_slip_file') {
            const input    = e.target;
            const feedback = document.getElementById('recv_slip_feedback');
            if (!feedback) return;

            if (!input.files || input.files.length === 0) {
                feedback.className = 'mt-1 d-none';
                feedback.textContent = '';
                return;
            }

            if(input.files.length>10){input.value='';feedback.className='mt-1 text-danger';feedback.textContent='Select at most 10 documents.';return;}
            for(const file of input.files){
            const ext  = file.name.split('.').pop().toLowerCase();

            if (!allowedExts.includes(ext)) {
                input.value = '';
                feedback.className = 'mt-1 text-danger';
                feedback.textContent = '✗ Invalid format ".' + ext + '". Only PDF, JPG, JPEG, and PNG are accepted.';
                return;
            }
            if (file.size > maxBytes) {
                input.value = '';
                feedback.className = 'mt-1 text-danger';
                feedback.textContent = '✗ File exceeds the 20 MB maximum allowed size.';
                return;
            }
            if (file.size === 0) {
                input.value = '';
                feedback.className = 'mt-1 text-danger';
                feedback.textContent = '✗ The selected file appears to be empty.';
                return;
            }

            }
            feedback.className = 'mt-1 text-success';
            feedback.textContent = Array.from(input.files).map(file=>file.name+' ('+(file.size/1048576).toFixed(2)+' MB)').join(' | ')+' - ready to upload.';
        }
    });
})();

// ── Make receiveModal Draggable via Header ──────────────────────────────────────
(function initDraggableModal() {
    let isDragging = false;
    let startX = 0, startY = 0;
    let initialLeft = 0, initialTop = 0;

    $(document).on('mousedown', '#receiveModal .modal-header', function(e) {
        if ($(e.target).closest('button, a, input, select, textarea, .btn-close').length) return;

        const $dialog = $('#receiveModal .modal-dialog');
        isDragging = true;

        const offset = $dialog.offset();
        const rect = $dialog[0].getBoundingClientRect();
        e.preventDefault();
        startX = e.clientX;
        startY = e.clientY;
        initialLeft = offset.left - $(window).scrollLeft();
        initialTop = offset.top - $(window).scrollTop();

        $dialog.addClass('receipt-user-sized');
        Object.entries({margin:'0',position:'fixed',top:initialTop+'px',left:initialLeft+'px',width:rect.width+'px',height:rect.height+'px',transform:'none'}).forEach(([key,value]) => $dialog[0].style.setProperty(key,value,'important'));

        $(document).on('mousemove.dragModal', function(e) {
            if (!isDragging) return;
            const dx = e.clientX - startX;
            const dy = e.clientY - startY;
            const top = Math.max(0, Math.min($(window).height() - 60, initialTop + dy));
            const left = Math.max(0, Math.min($(window).width() - $dialog.outerWidth(), initialLeft + dx));
            $dialog[0].style.setProperty('top', top + 'px', 'important');
            $dialog[0].style.setProperty('left', left + 'px', 'important');
        });

        $(document).on('mouseup.dragModal', function() {
            isDragging = false;
            $(document).off('.dragModal');
        });
    });

    $('#receiveModal').on('show.bs.modal', function() {
        const $dialog = $(this).find('.modal-dialog');
        $dialog.css({
            'margin': '',
            'position': '',
            'top': '',
            'left': '',
            'transform': ''
        });
    });
})();

</script>
<script src="js/requisition_invoices.js?v=20261112-2"></script>
</body>
</html>
