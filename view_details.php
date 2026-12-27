<?php
require_once __DIR__.'/stock_availability_helper.php';
include 'config.php';
require_once __DIR__ . '/main_stock_helper.php';
require_once __DIR__ . '/asset_serial_columns_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['category_change_csrf'] ??= bin2hex(random_bytes(32));

if (!isset($_SESSION['emp_id'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

$emp_id  = $_SESSION['emp_id'];
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

$is_user = false;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM admin WHERE super_identity=0 AND emp_id = :emp_id");
    $stmt->execute(['emp_id' => $emp_id]);
    $is_user = $stmt->fetchColumn() > 0;
} catch (PDOException $e) { $is_user = false; }

/* ── Company lookup ─────────────────────────────────────────── */
$factory_names = get_factory_names();
$is_super_admin = is_super_admin();
$user_factory = get_user_company();
$short_code   = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;

if (!$is_super_admin) {
    if (empty($short_code) || strcasecmp($short_code, $user_factory) !== 0) {
        $target = !empty($user_factory) ? $user_factory : 'STML';
        header("Location: view_details.php?company=" . urlencode($target));
        exit();
    }
} elseif (empty($short_code)) {
    $short_code = 'HO';
}

$company_name = $factory_names[$short_code] ?? 'Unknown Company';
$is_live_overview = isset($_GET['live_overview']);
header('Cache-Control: no-store, no-cache, must-revalidate');

/* ── Live AJAX Category Details Endpoint ─────────────────────── */
if (isset($_GET['ajax_category_info'])) {
    header('Content-Type: application/json');
    $cat_id = (int)($_GET['cat_id'] ?? 0);
    $req_company = $_GET['company'] ?? $short_code;
    
    $cat_stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $cat_stmt->execute([$cat_id]);
    $cat = $cat_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cat) {
        echo json_encode(['success' => false, 'message' => 'Category not found']);
        exit();
    }
    
    // 1. Current company counts across assets, specific category table, and stock_in
    $cat_slug = strtolower(str_replace('-', '_', $cat['slug']));
    
    // Assets table
    $stmt_comp = $pdo->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN (LOWER(COALESCE(present_condition, '')) LIKE '%running%' OR LOWER(COALESCE(present_condition, '')) LIKE '%active%' OR LOWER(COALESCE(present_condition, '')) LIKE '%ok%' OR LOWER(COALESCE(present_condition, '')) LIKE '%assigned%') THEN 1 ELSE 0 END) as active_cnt,
            SUM(CASE WHEN (LOWER(COALESCE(present_condition, '')) LIKE '%repair%' OR LOWER(COALESCE(present_condition, '')) LIKE '%maintenance%' OR LOWER(COALESCE(present_condition, '')) LIKE '%out of order%') THEN 1 ELSE 0 END) as maint_cnt,
            SUM(CASE WHEN (LOWER(COALESCE(present_condition, '')) LIKE '%stock%' OR LOWER(COALESCE(present_condition, '')) LIKE '%idle%' OR LOWER(COALESCE(present_condition, '')) LIKE '%inactive%' OR LOWER(COALESCE(present_condition, '')) LIKE '%available%') THEN 1 ELSE 0 END) as inact_cnt
        FROM assets
        WHERE category_id = :cat_id
          AND (delete_flag = 0 OR delete_flag IS NULL)
          AND (scrap_flag = 0 OR scrap_flag IS NULL)
          AND (company_code = :cc OR location = :cc)
    ");
    $stmt_comp->execute([':cat_id' => $cat_id, ':cc' => $req_company]);
    $comp_stats = $stmt_comp->fetch(PDO::FETCH_ASSOC);

    // Specific category table fallback/combine
    $table_total = 0; $table_active = 0; $table_maint = 0; $table_inact = 0;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM `$cat_slug`")->fetchAll(PDO::FETCH_COLUMN);
        $w = ["(delete_flag = 0 OR delete_flag IS NULL)", "(scrap_flag = 0 OR scrap_flag IS NULL)"];
        if (in_array('company_code', $cols) && in_array('location', $cols)) {
            $w[] = "(company_code = '$req_company' OR location = '$req_company')";
        } elseif (in_array('company_code', $cols)) {
            $w[] = "company_code = '$req_company'";
        } elseif (in_array('location', $cols)) {
            $w[] = "location = '$req_company'";
        }

        $cond_col = in_array('present_condition', $cols) ? "present_condition" : "NULL";
        $t_sql = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN (LOWER(COALESCE($cond_col, '')) LIKE '%running%' OR LOWER(COALESCE($cond_col, '')) LIKE '%active%' OR LOWER(COALESCE($cond_col, '')) LIKE '%ok%' OR LOWER(COALESCE($cond_col, '')) LIKE '%assigned%') THEN 1 ELSE 0 END) as active_cnt,
                SUM(CASE WHEN (LOWER(COALESCE($cond_col, '')) LIKE '%repair%' OR LOWER(COALESCE($cond_col, '')) LIKE '%maintenance%' OR LOWER(COALESCE($cond_col, '')) LIKE '%out of order%') THEN 1 ELSE 0 END) as maint_cnt,
                SUM(CASE WHEN (LOWER(COALESCE($cond_col, '')) LIKE '%stock%' OR LOWER(COALESCE($cond_col, '')) LIKE '%idle%' OR LOWER(COALESCE($cond_col, '')) LIKE '%inactive%' OR LOWER(COALESCE($cond_col, '')) LIKE '%available%') THEN 1 ELSE 0 END) as inact_cnt
            FROM `$cat_slug` WHERE " . implode(" AND ", $w);
        $t_res = $pdo->query($t_sql)->fetch(PDO::FETCH_ASSOC);
        if ($t_res) {
            $table_total = (int)($t_res['total'] ?? 0);
            $table_active = (int)($t_res['active_cnt'] ?? 0);
            $table_maint = (int)($t_res['maint_cnt'] ?? 0);
            $table_inact = (int)($t_res['inact_cnt'] ?? 0);
        }
    } catch (Exception $e) {}

    // Stock_in counts
    $si_total = 0; $si_inact = 0;
    try {
        $si_stmt = $pdo->prepare("
            SELECT s.unique_id, s.purbani_serial_number, s.brand_model, s.present_status, p.category as prod_category, p.product_name
            FROM stock_in s
            LEFT JOIN stock_catalog p ON s.product_id = p.id
            WHERE (s.company_code = :cc OR s.consignee_company = :cc)
        ");
        $si_stmt->execute([':cc' => $req_company]);
        while ($si = $si_stmt->fetch(PDO::FETCH_ASSOC)) {
            $matched = false;
            $cat_short = $cat['short_name'] ?? '';
            if (!empty($cat_short) && (
                strcasecmp($si['unique_id'] ?? '', $cat_short) === 0 ||
                strpos($si['purbani_serial_number'] ?? '', '-' . $cat_short . '-') !== false
            )) {
                $matched = true;
            } elseif (!empty($si['brand_model']) && (strcasecmp($si['brand_model'], $cat['name']) === 0 || strcasecmp($si['brand_model'], $cat['slug']) === 0)) {
                $matched = true;
            } elseif (!empty($si['prod_category']) && (strcasecmp($si['prod_category'], $cat['name']) === 0 || strcasecmp($si['prod_category'], $cat['slug']) === 0)) {
                $matched = true;
            } elseif (!empty($si['product_name']) && strcasecmp($si['product_name'], $cat['name']) === 0) {
                $matched = true;
            }

            if ($matched) {
                $si_total++;
                if (strcasecmp(trim($si['present_status'] ?? ''), 'in stock') === 0) {
                    $si_inact++;
                }
            }
        }
    } catch (Exception $e) {}

    $final_total = max((int)($comp_stats['total'] ?? 0), $table_total, $si_total);
    $final_active = max((int)($comp_stats['active_cnt'] ?? 0), $table_active);
    $final_maint = max((int)($comp_stats['maint_cnt'] ?? 0), $table_maint);
    $final_inact = max((int)($comp_stats['inact_cnt'] ?? 0), $table_inact, $si_inact);

    // 2. Company breakdown across all companies
    $stmt_dist = $pdo->prepare("
        SELECT 
            COALESCE(c.company_name, a.company_code, 'Other') as comp_name,
            a.company_code,
            COUNT(*) as cnt
        FROM assets a
        LEFT JOIN companies c ON a.company_code = c.company_code
        WHERE a.category_id = :cat_id 
          AND (a.delete_flag = 0 OR a.delete_flag IS NULL)
          AND (a.scrap_flag = 0 OR a.scrap_flag IS NULL)
        GROUP BY a.company_code, c.company_name
        ORDER BY cnt DESC
    ");
    $stmt_dist->execute([':cat_id' => $cat_id]);
    $distribution = $stmt_dist->fetchAll(PDO::FETCH_ASSOC);
    
    $total_system = 0;
    foreach ($distribution as $d) {
        $total_system += (int)$d['cnt'];
    }
    
    echo json_encode([
        'success' => true,
        'category' => [
            'id' => $cat['id'],
            'name' => $cat['name'],
            'slug' => $cat['slug'],
            'icon' => $cat['icon_class']
        ],
        'current_company' => [
            'code' => $req_company,
            'name' => $factory_names[$req_company] ?? $req_company,
            'total' => $final_total,
            'active' => $final_active,
            'maintenance' => $final_maint,
            'inactive' => $final_inact
        ],
        'system_total' => max($total_system, $final_total),
        'distribution' => $distribution
    ]);
    exit();
    exit();
}

$msg = '';
$categoryRequestToast = static fn(string $text): string => '<div id="categoryRequestToast" class="toast position-fixed top-0 end-0 m-4 text-bg-success border-0 shadow" role="status" aria-live="polite" aria-atomic="true" style="z-index:2055;min-width:320px"><div class="d-flex"><div class="toast-body"><i class="fas fa-paper-plane me-2"></i>' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div></div>';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action_add_cat'])) {
    $cat_name = trim($_POST['name'] ?? '');
    $cat_slug = trim($_POST['slug'] ?? '');
    $cat_code = trim($_POST['unique_code'] ?? '');
    $cat_icon = trim($_POST['icon_class'] ?? 'fas fa-tags');
    $cat_status = 'active';

    if (!empty($cat_name)) {
        try {
            if (!($is_admin || $is_super_admin || is_company_admin())) throw new DomainException('Category management access is required.');
            if (!hash_equals($_SESSION['category_change_csrf'], (string)($_POST['category_change_csrf'] ?? ''))) throw new DomainException('Refresh the page and try again.');
            if (trim((string)($_POST['reason'] ?? '')) === '') throw new DomainException('Enter a reason for the category request.');
            $requestId=asset_category_change_request($pdo,'add',array_merge($_POST,['company'=>$short_code]));
            $msg = $categoryRequestToast("Category request sent to Super Admin for approval. It will be added after approval. Reference #$requestId.");
        } catch (Exception $e) {
            $msg = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-exclamation-circle me-1'></i> Error: " . htmlspecialchars($e->getMessage()) . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action_delete_cat'])) {
    $cat_id = (int)($_POST['category_id'] ?? 0);
    if ($cat_id > 0) {
        try {
            if (!($is_admin || $is_super_admin || is_company_admin())) throw new DomainException('Category management access is required.');
            if (!hash_equals($_SESSION['category_change_csrf'], (string)($_POST['category_change_csrf'] ?? ''))) throw new DomainException('Refresh the page and try again.');
            $requestId=asset_category_change_request($pdo,'delete',array_merge($_POST,['company'=>$short_code]));
            $msg = $categoryRequestToast("Delete request sent to Super Admin for approval. The category stays until approval. Reference #$requestId.");
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = "<div class='alert alert-danger alert-dismissible fade show' style='border-radius: 8px;'><i class='fas fa-exclamation-circle me-1.5'></i> Error deleting category: " . htmlspecialchars($e->getMessage()) . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    } else {
        $msg = "<div class='alert alert-warning alert-dismissible fade show' style='border-radius: 8px;'><i class='fas fa-exclamation-triangle me-1.5'></i> Please select a valid category to delete.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

/* ── Category mapping to Lucide icons & accent colors ──────── */
$category_meta = [
    'server'                 => ['icon' => 'server',           'color' => '#7c3aed'],
    'laptop'                 => ['icon' => 'laptop',           'color' => '#2563eb'],
    'desktop_pc'             => ['icon' => 'monitor',          'color' => '#16a34a'],
    'printer'                => ['icon' => 'printer',          'color' => '#d97706'],
    'scanner'                => ['icon' => 'scan-line',        'color' => '#7c3aed'],
    'router_and_ap'          => ['icon' => 'wifi',             'color' => '#0891b2'],
    'switch'                 => ['icon' => 'arrow-left-right', 'color' => '#2563eb'],
    'photocopier'            => ['icon' => 'copy',             'color' => '#0e7490'],
    'cctv'                   => ['icon' => 'cctv',             'color' => '#dc2626'],
    'dvr_nvr'                => ['icon' => 'video',            'color' => '#16a34a'],
    'projector'              => ['icon' => 'projector',        'color' => '#d97706'],
    'pabx'                   => ['icon' => 'phone',            'color' => '#7c3aed'],
    'attendance_device'      => ['icon' => 'fingerprint',      'color' => '#0891b2'],
    'accessories_and_others' => ['icon' => 'package',          'color' => '#64748b'],
];

/* ── Fetch active categories from database ────────────────── */
$overview_data_error = null;
try {
    $categories_stmt = $pdo->query("SELECT * FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
    $db_categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_categories = [];
    $overview_data_error = 'Inventory data could not be loaded.';
}

/* ── Search / table view ────────────────────────────────────── */
$search_value  = htmlspecialchars($_GET['search'] ?? '');
$search_table  = '';
$table_data    = [];
$paginated_data= [];

if (!empty($search_value)) {
    try {
        // Find matched category by name or slug
        $cat_stmt = $pdo->prepare("SELECT * FROM categories WHERE slug = :val OR name = :val");
        $cat_stmt->execute([':val' => $search_value]);
        $matched_cat = $cat_stmt->fetch(PDO::FETCH_ASSOC);
        if ($matched_cat) {
            $cat_id = $matched_cat['id'];
            $search_table = $matched_cat['slug'];
            // Fetch all assets for this category and company
            $stmt = $pdo->prepare("
                SELECT purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, comments, date_and_time
                FROM assets
                WHERE category_id = :cat_id
                  AND (((company_code = :cc AND delete_flag = 0 AND scrap_flag = 0 AND transfer_flag = 0)
                    OR (location = :cc AND delete_flag = 0 AND scrap_flag = 0)))
            ");
            $stmt->execute([':cat_id' => $cat_id, ':cc' => $short_code]);
            $table_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {}
}

$results_per_page = 12;
$total_results    = count($table_data);
$total_pages      = max(1, ceil($total_results / $results_per_page));
$page             = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
$start_row        = ($page - 1) * $results_per_page;
$paginated_data   = array_slice($table_data, $start_row, $results_per_page);

/* ── Real-Time Activity & Metric Calculation Across All Sources ───── */
if (!function_exists('format_realtime_activity')) {
    function format_realtime_activity($datetime) {
        if (!$datetime || $datetime === '0000-00-00 00:00:00' || $datetime === '1970-01-01 00:00:00') {
            return [
                'timestamp' => 0,
                'html' => '<span class="text-muted fst-italic" style="font-size: 0.78rem;"><i class="far fa-clock text-secondary opacity-50 me-1"></i>No activity yet</span>'
            ];
        }

        $time = strtotime($datetime);
        if ($time === false || $time <= 0) {
            return [
                'timestamp' => 0,
                'html' => '<span class="text-muted fst-italic" style="font-size: 0.78rem;"><i class="far fa-clock text-secondary opacity-50 me-1"></i>No activity yet</span>'
            ];
        }

        $now = time();
        $diff = max(0, $now - $time);
        $date_ymd = date('Y-m-d', $time);
        $today_ymd = date('Y-m-d', $now);
        $yesterday_ymd = date('Y-m-d', strtotime('-1 day', $now));

        $exact_iso = htmlspecialchars(date('Y-m-d h:i:s A', $time));

        if ($diff < 60) {
            $rel = 'Just now';
        } elseif ($diff < 3600) {
            $mins = max(1, floor($diff / 60));
            $rel = $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400 && $date_ymd === $today_ymd) {
            $hrs = max(1, floor($diff / 3600));
            $rel = $hrs . ' hr' . ($hrs > 1 ? 's' : '') . ' ago';
        } elseif ($date_ymd === $yesterday_ymd) {
            $rel = 'Yesterday';
        } else {
            $days = floor($diff / 86400);
            $rel = $days > 1 ? ($days . ' days ago') : ($days === 1 ? 'Yesterday' : date('M d, Y', $time));
        }

        if ($date_ymd === $today_ymd) {
            $html = '<div class="d-flex flex-column" title="Activity: ' . $exact_iso . '">
                <div class="d-flex align-items-center gap-1.5">
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-1.5 py-0.5 fw-bold" style="font-size: 0.68rem; letter-spacing: 0.02em;">
                        <i class="fas fa-circle text-success me-1" style="font-size: 0.42rem; vertical-align: middle;"></i>TODAY
                    </span>
                    <span class="fw-bold text-dark" style="font-size: 0.80rem;">' . date('h:i A', $time) . '</span>
                </div>
                <div class="text-muted small mt-0.5 ps-0.5 d-flex align-items-center gap-1" style="font-size: 0.70rem;">
                    <i class="far fa-clock text-success opacity-75" style="font-size: 0.68rem;"></i>
                    <span>' . $rel . '</span>
                </div>
            </div>';
        } elseif ($date_ymd === $yesterday_ymd) {
            $html = '<div class="d-flex flex-column" title="Activity: ' . $exact_iso . '">
                <div class="d-flex align-items-center gap-1.5">
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-1.5 py-0.5 fw-semibold" style="font-size: 0.68rem;">
                        YESTERDAY
                    </span>
                    <span class="fw-semibold text-dark" style="font-size: 0.79rem;">' . date('h:i A', $time) . '</span>
                </div>
                <div class="text-muted small mt-0.5 ps-0.5 d-flex align-items-center gap-1" style="font-size: 0.70rem;">
                    <i class="far fa-clock text-secondary opacity-75" style="font-size: 0.68rem;"></i>
                    <span>' . $rel . '</span>
                </div>
            </div>';
        } else {
            $html = '<div class="d-flex flex-column" title="Activity: ' . $exact_iso . '">
                <div class="d-flex align-items-center gap-1.5 text-dark" style="font-size: 0.79rem; font-weight: 500;">
                    <i class="far fa-calendar-alt text-secondary opacity-75" style="font-size: 0.72rem;"></i>
                    <span>' . date('d M Y', $time) . '</span>
                    <span class="text-muted small" style="font-size: 0.72rem;">' . date('h:i A', $time) . '</span>
                </div>
                <div class="text-muted small mt-0.5 ps-3" style="font-size: 0.70rem;">
                    ' . $rel . '
                </div>
            </div>';
        }

        return [
            'timestamp' => $time,
            'html' => $html
        ];
    }
}

$stats = [];
$cat_activities = [];
$registeredByCategory = [];

foreach ($db_categories as $cat) {
    $cat_activities[$cat['id']] = null;
}

$update_cat_act = function($cat_id, $ts) use (&$cat_activities) {
    if (!$ts || $ts === '0000-00-00 00:00:00' || $ts === '1970-01-01 00:00:00') return;
    if ($cat_activities[$cat_id] === null || $ts > $cat_activities[$cat_id]) {
        $cat_activities[$cat_id] = $ts;
    }
};

try {
    $assignedByCategory = asset_category_office_assignment_counts($pdo, $short_code);
    $stockSnapshot = main_stock_snapshot($pdo, [$short_code => $company_name], ensureIndexes: false);
    $stockByCategory = array_column($stockSnapshot['devices'], 'total', 'key');
    $stockCategories = inventory_stock_all_categories($pdo);

    // Also check assets for any recent activity even if moved/transferred
    $all_assets_act_stmt = $pdo->prepare("
        SELECT 
            category_id,
            SUM(CASE WHEN COALESCE(delete_flag, 0) = 0 AND COALESCE(scrap_flag, 0) = 0
                AND ((company_code = :cc AND COALESCE(transfer_flag, 0) = 0) OR location = :cc) THEN 1 ELSE 0 END) AS registered_here,
            MAX(GREATEST(
                COALESCE(updated_at, '1970-01-01 00:00:00'),
                COALESCE(date_and_time, '1970-01-01 00:00:00'),
                COALESCE(created_at, '1970-01-01 00:00:00')
            )) as latest_act
        FROM assets
        WHERE (company_code = :cc OR location = :cc)
        GROUP BY category_id
    ");
    $all_assets_act_stmt->execute([':cc' => $short_code]);
    while ($ar = $all_assets_act_stmt->fetch(PDO::FETCH_ASSOC)) {
        $registeredByCategory[$ar['category_id']] = (int)$ar['registered_here'];
        if (!empty($ar['latest_act']) && isset($cat_activities[$ar['category_id']])) {
            $update_cat_act($ar['category_id'], $ar['latest_act']);
        }
    }

    // New Stock In receipts also contribute to the category's last activity.
    $si_stmt = $pdo->prepare("
        SELECT s.*,
            p.category as prod_category,
            p.product_name as prod_name
        FROM stock_in s
        LEFT JOIN stock_catalog p ON s.product_id = p.id
        WHERE s.company_code = :cc OR s.consignee_company = :cc
    ");
    $si_stmt->execute([':cc' => $short_code]);
    $si_rows = $si_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($si_rows as $si) {
        $ts = !empty($si['created_at']) ? $si['created_at'] : (!empty($si['sr_date']) ? $si['sr_date'] . ' 00:00:00' : null);
        foreach ($db_categories as $cat) {
            $matched = false;
            $cat_short = $cat['short_name'] ?? '';
            if (!empty($cat_short) && (
                strcasecmp($si['unique_id'] ?? '', $cat_short) === 0 ||
                strpos($si['purbani_serial_number'] ?? '', '-' . $cat_short . '-') !== false
            )) {
                $matched = true;
            } elseif (!empty($si['brand_model']) && (strcasecmp($si['brand_model'], $cat['name']) === 0 || strcasecmp($si['brand_model'], $cat['slug']) === 0)) {
                $matched = true;
            } elseif (!empty($si['prod_category']) && (
                strcasecmp($si['prod_category'], $cat['name']) === 0 ||
                strcasecmp($si['prod_category'], $cat['slug']) === 0
            )) {
                $matched = true;
            } elseif (!empty($si['prod_name']) && strcasecmp($si['prod_name'], $cat['name']) === 0) {
                $matched = true;
            }

            if ($matched) {
                if ($ts) $update_cat_act($cat['id'], $ts);
                break;
            }
        }
    }

    // 3. Stock_out activity
    $so_stmt = $pdo->prepare("
        SELECT 
            s.created_at,
            s.out_date,
            p.category as prod_category,
            p.product_name as prod_name
        FROM stock_out s
        LEFT JOIN stock_catalog p ON s.product_id = p.id
        WHERE s.company_code = :cc
    ");
    $so_stmt->execute([':cc' => $short_code]);
    $so_rows = $so_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($so_rows as $so) {
        $ts = !empty($so['created_at']) ? $so['created_at'] : (!empty($so['out_date']) ? $so['out_date'] . ' 00:00:00' : null);
        if (!$ts) continue;

        foreach ($db_categories as $cat) {
            $matched = false;
            if (!empty($so['prod_category']) && (
                strcasecmp($so['prod_category'], $cat['name']) === 0 ||
                strcasecmp($so['prod_category'], $cat['slug']) === 0
            )) {
                $matched = true;
            } elseif (!empty($so['prod_name']) && strcasecmp($so['prod_name'], $cat['name']) === 0) {
                $matched = true;
            }

            if ($matched) {
                $update_cat_act($cat['id'], $ts);
                break;
            }
        }
    }

    // 4. Transfer history activity
    $th_stmt = $pdo->prepare("
        SELECT 
            category,
            purbani_serial_number,
            COALESCE(transfer_datetime, transfer_date) as t_time
        FROM transfer_history
        WHERE from_company_code = :cc OR to_location = :cc
    ");
    $th_stmt->execute([':cc' => $short_code]);
    $th_rows = $th_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($th_rows as $tr) {
        $ts = $tr['t_time'];
        if (!$ts) continue;

        foreach ($db_categories as $cat) {
            $matched = false;
            if (!empty($tr['category']) && (
                strcasecmp($tr['category'], $cat['slug']) === 0 ||
                strcasecmp($tr['category'], $cat['name']) === 0 ||
                strcasecmp($tr['category'], str_replace(' ', '_', strtolower($cat['name']))) === 0
            )) {
                $matched = true;
            } elseif (!empty($cat['short_name']) && !empty($tr['purbani_serial_number']) &&
                strpos($tr['purbani_serial_number'], '-' . $cat['short_name'] . '-') !== false
            ) {
                $matched = true;
            }

            if ($matched) {
                $update_cat_act($cat['id'], $ts);
                break;
            }
        }
    }

    // 5. Edit history activity
    $eh_stmt = $pdo->prepare("SELECT table_name, edited_at FROM edit_history WHERE company_code = :cc");
    $eh_stmt->execute([':cc' => $short_code]);
    while ($er = $eh_stmt->fetch(PDO::FETCH_ASSOC)) {
        foreach ($db_categories as $cat) {
            if (strcasecmp($er['table_name'], $cat['slug']) === 0 || strcasecmp($er['table_name'], $cat['name']) === 0) {
                $update_cat_act($cat['id'], $er['edited_at']);
                break;
            }
        }
    }

    // 6. Recycle bin activity
    $rb_stmt = $pdo->prepare("
        SELECT 
            unique_code,
            purbani_serial_number,
            item_name,
            COALESCE(updated_at, date_and_time, created_at) as rb_time
        FROM recycle_bin
        WHERE company_code = :cc
    ");
    $rb_stmt->execute([':cc' => $short_code]);
    while ($rb = $rb_stmt->fetch(PDO::FETCH_ASSOC)) {
        $ts = $rb['rb_time'];
        if (!$ts) continue;
        foreach ($db_categories as $cat) {
            $matched = false;
            if (!empty($cat['short_name']) && (
                strcasecmp($rb['unique_code'] ?? '', $cat['short_name']) === 0 ||
                strpos($rb['purbani_serial_number'] ?? '', '-' . $cat['short_name'] . '-') !== false
            )) {
                $matched = true;
            } elseif (!empty($rb['item_name']) && strcasecmp($rb['item_name'], $cat['name']) === 0) {
                $matched = true;
            }

            if ($matched) {
                $update_cat_act($cat['id'], $ts);
                break;
            }
        }
    }

    // Fetch counts across all companies for global deletion safety check
    $all_counts_stmt = $pdo->query("
        SELECT category_id, COUNT(*) as cnt 
        FROM assets 
        WHERE (delete_flag = 0 OR delete_flag IS NULL) AND (scrap_flag = 0 OR scrap_flag IS NULL)
        GROUP BY category_id
    ");
    $all_category_counts = $all_counts_stmt ? $all_counts_stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
} catch (PDOException $e) {
    $overview_data_error = 'Live inventory data is temporarily unavailable.';
    error_log('Inventory overview query failed: ' . $e->getMessage());
    $assignedByCategory = $assignedByCategory ?? [];
    $stockByCategory = $stockByCategory ?? [];
    $stockCategories = $stockCategories ?? [];
    $all_category_counts = $all_category_counts ?? [];
}

foreach ($db_categories as $cat) {
    $slug = $cat['slug'];
    $cat_id = $cat['id'];
    $meta = $category_meta[$slug] ?? ['icon' => 'package', 'color' => '#64748b'];
    
    $assigned_cnt = $assignedByCategory[$cat_id] ?? 0;
    $stockKey = inventory_stock_slug_category($slug, $stockCategories);
    $in_stock_cnt = $stockKey === null ? 0 : ($stockByCategory[$stockKey] ?? 0);
    $last_act_ts = $cat_activities[$cat_id] ?? null;

    $stats[$cat['name']] = [
        'id'           => $cat_id,
        'table'        => $slug,
        'slug'         => $slug,
        'name'         => $cat['name'],
        'icon'         => $meta['icon'],
        'icon_path'    => $cat['icon_path']??null,
        'icon_class'   => $cat['icon_class']??'fas fa-tags',
        'color'        => $meta['color'],
        'count'        => $assigned_cnt,
        'registered'   => $registeredByCategory[$cat_id] ?? 0,
        'in_stock'     => $in_stock_cnt,
        'last_updated' => $last_act_ts,
        'total_count'  => (int)($all_category_counts[$cat_id] ?? 0)
    ];
}


$max_count = 0;
$grand_total = 0;
foreach ($stats as $s) {
    if ($s['count'] > $max_count) $max_count = $s['count'];
    $grand_total += (int)$s['count'];
}

// Use the same database queries and row renderer for initial load and live refresh.
if ($is_live_overview) {
    header('Content-Type: application/json; charset=utf-8');
    if ($overview_data_error !== null) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => $overview_data_error]);
        exit;
    }
    ob_start();
    include __DIR__ . '/view_details_category_rows.php';
    $live_rows_html = ob_get_clean();
    echo json_encode([
        'success' => true,
        'company' => $short_code,
        'category_count' => count($stats),
        'assigned_total' => $grand_total,
        'refreshed_at' => date('c'),
        'signature' => hash('sha256', $live_rows_html),
        'rows_html' => $live_rows_html,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/* ── Current user display info ──────────────────────────────── */
$current_user_name = $_SESSION['name'] ?? 'User';
$current_user_role = $_SESSION['role'] ?? 'Employee';
$user_initials     = strtoupper(substr($current_user_name, 0, 1) . (strpos($current_user_name,' ')!==false ? substr($current_user_name, strpos($current_user_name,' ')+1, 1) : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($company_name) ?> | Inventory System</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
  <!-- DataTables Bootstrap 5 CSS -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
  <link rel="stylesheet" href="css/view_details.css">
  <link rel="stylesheet" href="css/company_directory_premium.css?v=20261227-1">
</head>
<body class="company-directory-premium">

<div id="wrapper">

  <?php include 'sidebar.php'; ?>

  <div id="page-content-wrapper">

    <!-- TOP NAVBAR -->
    <header class="vd-topbar">
      <div class="vd-topbar-left">
        <div class="vd-topbar-breadcrumb">
          <span class="vd-breadcrumb-company"><?= htmlspecialchars($company_name) ?></span>
          <span class="vd-breadcrumb-sep">/</span>
          <span class="vd-breadcrumb-page">Inventory</span>
        </div>
      </div>
      <div class="vd-topbar-right">
        <div class="vd-topbar-clock">
          <i data-lucide="clock" class="lucide-icon"></i>
          <span id="vd-live-date"><?= date('Y-M-d') ?></span>
          <span class="vd-clock-dot"></span>
          <span id="vd-live-time"><?= date('h:i A') ?></span>
        </div>
        <button class="vd-topbar-iconbtn" title="Notifications">
          <i data-lucide="bell" class="lucide-icon"></i>
        </button>
        <a href="profile.php" class="vd-topbar-user" style="text-decoration: none;" title="View My Profile">
          <div class="vd-user-avatar"><?= htmlspecialchars($user_initials ?: 'U') ?></div>
          <div class="vd-user-info">
            <span class="vd-user-name"><?= htmlspecialchars($current_user_name) ?></span>
            <span class="vd-user-role"><?= htmlspecialchars($current_user_role) ?></span>
          </div>
        </a>
      </div>
    </header>

    <!-- SCROLLABLE PAGE BODY -->
    <main class="vd-main">

      <!-- PAGE HEADER -->
      <div class="vd-header">
        <div class="vd-header-left">
          <span class="directory-eyebrow">COMPANY INVENTORY</span>
          <h1 class="vd-title">Asset overview</h1>
          <p class="vd-subtitle">Explore categories, availability and assigned assets.</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <button type="button" class="vd-header-action" style="background: #2563EB; color: #ffffff; border: 1px solid #2563EB; cursor: pointer;" data-bs-toggle="modal" data-bs-target="#quickAddCatModal">
            <i data-lucide="plus-circle" class="lucide-icon"></i>
            <span>+ Add New Category</span>
          </button>
          <button type="button" class="vd-header-action" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; cursor: pointer;" data-bs-toggle="modal" data-bs-target="#deleteCategoryModal">
            <i data-lucide="trash-2" class="lucide-icon" style="color: #dc2626;"></i>
            <span>Delete Category</span>
          </button>
          <a href="dashboard.php" class="vd-header-action">
            <i data-lucide="arrow-left" class="lucide-icon"></i>
            <span>Dashboard</span>
          </a>
        </div>
      </div>

      <?= $msg ?>
      <?php if ($overview_data_error !== null): ?>
        <div id="overviewDataWarning" class="alert alert-warning" role="status"><?= htmlspecialchars($overview_data_error) ?> Retrying automatically.</div>
      <?php endif; ?>

      <!-- COMPACT CATEGORY LIST / TABLE VIEW -->
      <div class="card directory-ledger border-0 shadow-sm rounded-3 mb-4" style="background: #ffffff; border: 1px solid #e2e8f0 !important;">
        <!-- Card Header with live stats and quick search bar -->
        <div class="card-header bg-white border-bottom py-2.5 px-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="d-flex align-items-center gap-2">
              <span class="p-2 rounded-2 bg-primary bg-opacity-10 text-primary d-inline-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                <i data-lucide="layers" class="lucide-icon" style="width: 17px; height: 17px;"></i>
              </span>
              <div>
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.92rem;">Category Directory</h6>
                <p class="text-muted small mb-0" style="font-size: 0.74rem;">Active product categories registered for <?= htmlspecialchars($company_name) ?></p>
              </div>
            </div>
            <div class="d-flex align-items-center gap-2 ms-md-3">
              <span class="badge bg-light text-secondary border px-2.5 py-1.5" style="font-size: 0.74rem; font-weight: 600;">
                <i class="fas fa-layer-group text-primary me-1"></i> <span id="overviewCategoryCount"><?= count($stats) ?></span> Categories
              </span>
              <span class="badge bg-light text-secondary border px-2.5 py-1.5" style="font-size: 0.74rem; font-weight: 600;">
                <i class="fas fa-user-check text-primary me-1"></i> <span id="overviewAssignedCount"><?= $overview_data_error === null ? number_format($grand_total) : '—' ?></span> Total Assigned Devices
              </span>
            </div>
          </div>

          <div class="d-flex align-items-center gap-2">
            <div class="position-relative" style="min-width: 240px;">
              <i class="fas fa-search position-absolute text-muted" style="left: 10px; top: 50%; transform: translateY(-50%); font-size: 0.78rem;"></i>
              <input type="text" id="categoryTableSearch" class="form-control form-control-sm ps-4" placeholder="Filter category..." style="height: 34px; font-size: 0.82rem; border-radius: 6px;">
            </div>
          </div>
        </div>

        <!-- Table Body -->
        <div class="card-body p-0">
          <div class="table-responsive" style="max-height: 65vh; overflow-y: auto;">
            <table id="categoryOverviewTable" data-company="<?= htmlspecialchars($short_code) ?>" data-overview-error="<?= $overview_data_error !== null ? '1' : '0' ?>" data-refreshed-at="<?= htmlspecialchars(date('c')) ?>" class="table table-hover align-middle mb-0" style="width: 100%;">
              <thead class="table-light sticky-top" style="z-index: 10; border-top: 1px solid #edf2f7; font-size: 0.74rem; text-transform: uppercase; color: #475569; letter-spacing: 0.03em;">
                <tr>
                  <th class="ps-3 py-2.5" style="width: 50px;">#</th>
                  <th class="py-2.5">Category Name</th>
                  <th class="py-2.5 text-center" style="width: 170px;">Total Assigned</th>
                  <th class="py-2.5 text-center" style="width: 160px;" title="Old Stock In plus New Stock In">In Stock</th>
                  <th class="py-2.5" style="width: 190px;">Last Activity</th>
                  <th class="pe-3 py-2.5 text-end" style="width: 220px;">Quick Actions</th>
                </tr>
              </thead>
              <tbody style="font-size: 0.84rem; color: #334155;">
                <?php if ($overview_data_error === null) { include __DIR__ . '/view_details_category_rows.php'; } ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </main>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>

<script>
lucide.createIcons();
const categoryRequestToastEl = document.getElementById('categoryRequestToast');
if (categoryRequestToastEl && window.bootstrap?.Toast) bootstrap.Toast.getOrCreateInstance(categoryRequestToastEl, {delay: 7000}).show();

$(document).ready(function() {
  if ($('#categoryOverviewTable').length) {
    var catTable = $('#categoryOverviewTable').DataTable({
      pageLength: 25,
      lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
      ordering: true,
      order: [[1, 'asc']], // Order by Category Name
      columnDefs: [
        { orderable: false, targets: [0, 5] } // Disable sorting on # and Quick Actions
      ],
      language: {
        search: "",
        searchPlaceholder: "Search categories...",
        emptyTable: "No categories available.",
        zeroRecords: "No matching categories found."
      },
      dom: "<'row px-3 pt-2'<'col-sm-12 col-md-6 d-flex align-items-center'l><'col-sm-12 col-md-6 d-none'f>>" +
           "<'row'<'col-sm-12'tr>>" +
           "<'row px-3 py-2 border-top bg-white'<'col-sm-12 col-md-5 d-flex align-items-center'i><'col-sm-12 col-md-7 d-flex justify-content-end'p>>"
    });

    // Connect custom search input
    $('#categoryTableSearch').on('keyup input', function() {
      catTable.search(this.value).draw();
    });

    // Re-render Lucide icons on draw
    catTable.on('draw', function() {
      if (typeof lucide !== 'undefined') {
        lucide.createIcons();
      }
    });
  }

  // Delegated handler for Delete Category trigger (works across all DataTables pages)
  $(document).on('click', '.btn-delete-cat-trigger', function(e) {
    var catId = $(this).data('cat-id') || $(this).attr('data-cat-id');
    var chk = document.getElementById('confirm_delete_cat');
    if (chk) chk.checked = false;
    if (typeof deleteCatSelect !== 'undefined' && deleteCatSelect && catId) {
      deleteCatSelect.value = catId;
      fetchLiveCategoryData(catId);
    }
  });
});

function updateClock() {
  const now = new Date();
  const mons = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  const d = String(now.getDate()).padStart(2,'0');
  const m = mons[now.getMonth()];
  const y = now.getFullYear();
  let h = now.getHours();
  const min = String(now.getMinutes()).padStart(2,'0');
  const ampm = h >= 12 ? 'PM' : 'AM';
  h = h % 12 || 12;
  document.getElementById('vd-live-date').textContent = `${y}-${m}-${d}`;
  document.getElementById('vd-live-time').textContent = `${String(h).padStart(2,'0')}:${min} ${ampm}`;
}
updateClock();
setInterval(updateClock, 60000);

document.querySelectorAll('.vd-dots-btn').forEach(btn => {
  btn.addEventListener('click', function(e) {
    e.stopPropagation();
    const dd = this.nextElementSibling;
    const card = this.closest('.vd-asset-card');
    if (dd) {
      document.querySelectorAll('.vd-dropdown.open').forEach(d => {
        if (d !== dd) {
          d.classList.remove('open');
          d.closest('.vd-asset-card')?.classList.remove('menu-open');
        }
      });
      const isOpen = dd.classList.toggle('open');
      if (card) card.classList.toggle('menu-open', isOpen);
    }
  });
});
document.addEventListener('click', () => {
  document.querySelectorAll('.vd-dropdown.open').forEach(d => d.classList.remove('open'));
  document.querySelectorAll('.vd-asset-card.menu-open').forEach(c => c.classList.remove('menu-open'));
});
</script>

<!-- Quick Add Category Modal -->
<div class="modal fade" id="quickAddCatModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered category-request-dialog category-request-dialog--add">
    <div class="modal-content category-request-modal">
      <div class="modal-header category-request-header">
        <h6 class="modal-title category-modal-title mb-0"><span class="category-modal-icon"><i class="fas fa-layer-group"></i></span> Add product category</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action_add_cat" value="1">
        <input type="hidden" name="category_change_csrf" value="<?= htmlspecialchars($_SESSION['category_change_csrf'], ENT_QUOTES) ?>">
        <input type="hidden" name="icon_class" value="fas fa-tags">
        <input type="hidden" name="slug" id="quick_cat_slug">
        <div class="modal-body category-request-body">
          <div class="category-request-note">
            <span class="category-request-note-icon"><i class="fas fa-info"></i></span>
            <div><strong>Approval required</strong><span>Your category will appear after the Super Admin approves this request.</span></div>
          </div>
          <div class="category-request-fields">
            <div class="category-request-field">
              <label class="category-field-label" for="quick_cat_name">Category name <span>*</span></label>
              <input type="text" name="name" id="quick_cat_name" class="form-control category-modal-input" placeholder="e.g. Laptop, Server, Scanner" maxlength="100" required>
            </div>
            <div class="category-request-field">
              <label class="category-field-label" for="quick_cat_reason">Why is this category needed? <span>*</span></label>
              <textarea id="quick_cat_reason" name="reason" class="form-control category-modal-input" rows="3" maxlength="500" required placeholder="Briefly describe the need."></textarea>
            </div>
            <div class="category-request-field">
              <label class="category-field-label" for="quick_cat_code">Short code <span class="optional-label">Optional</span></label>
              <input type="text" name="unique_code" id="quick_cat_code" class="form-control category-modal-input text-uppercase" placeholder="e.g. LP" maxlength="20">
              <div class="category-field-hint">Used in Purbani serial numbers, for example <strong>HO-LP-001</strong>.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer category-request-footer">
          <button type="button" class="btn category-modal-cancel" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn category-modal-submit"><i class="fas fa-paper-plane me-1"></i> Send for approval</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Delete Category Modal -->
<div class="modal fade" id="deleteCategoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered category-request-dialog category-request-dialog--delete">
    <div class="modal-content category-request-modal">
      <div class="modal-header category-request-header">
        <h6 class="modal-title category-modal-title mb-0"><span class="category-modal-icon category-modal-icon--danger"><i class="fas fa-trash-alt"></i></span> Request category removal</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="view_details.php?company=<?= htmlspecialchars($short_code) ?>" id="deleteCatForm">
        <input type="hidden" name="action_delete_cat" value="1">
        <input type="hidden" name="category_change_csrf" value="<?= htmlspecialchars($_SESSION['category_change_csrf'], ENT_QUOTES) ?>">
        <div class="modal-body category-request-body">
          <div class="category-request-note category-request-note--danger">
            <span class="category-request-note-icon"><i class="fas fa-info"></i></span>
            <div><strong>This sends an approval request</strong><span>The category stays in the system unless Super Admin approves. Categories with records cannot be removed.</span></div>
          </div>
          <div class="category-request-field">
            <label class="category-field-label" for="delete_cat_select">Choose a category <span>*</span></label>
            <select name="category_id" id="delete_cat_select" class="form-select category-modal-input" required>
              <option value="">Select the category you want removed</option>
              <?php foreach ($stats as $cat_label => $st): ?>
                <option value="<?= $st['id'] ?>" data-name="<?= htmlspecialchars($cat_label) ?>" data-count="<?= (int)$st['registered'] ?>" data-total-count="<?= (int)$st['total_count'] ?>">
                  <?= htmlspecialchars($cat_label) ?> (<?= (int)$st['registered'] ?> in <?= htmlspecialchars($company_name) ?> | <?= (int)$st['total_count'] ?> total in system)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div id="delete_cat_live_container" class="category-live-container d-none">
            <div id="delete_cat_loading" class="category-live-loading d-none" role="status">
              <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
              <span>Checking category usage…</span>
            </div>
            <div id="delete_cat_details_card"></div>
            <div id="delete_cat_alert_box" class="category-live-message" role="status"></div>
            <label class="category-request-confirm" for="confirm_delete_cat">
              <input class="form-check-input" type="checkbox" id="confirm_delete_cat" required>
              <span>I understand this is a request. Nothing is deleted until Super Admin approves it.</span>
            </label>
            <div class="category-request-field">
              <label for="delete_cat_reason" class="category-field-label">Why should it be removed? <span>*</span></label>
              <textarea id="delete_cat_reason" name="reason" class="form-control category-modal-input" rows="3" maxlength="500" required placeholder="Briefly explain the reason."></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer category-request-footer">
          <button type="button" class="btn category-modal-cancel" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn category-modal-submit category-modal-submit--danger" id="delete_cat_submit_btn"><i class="fas fa-paper-plane me-1"></i> Send for approval</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('quick_cat_name')?.addEventListener('input', function() {
  var s = this.value.toLowerCase().replace(/\s+/g, '_').replace(/[^\w\-]+/g, '').replace(/\-\-+/g, '_');
  document.getElementById('quick_cat_slug').value = s;
});

// 100% Real-time Dynamic Category Inspector Logic
const deleteCatSelect = document.getElementById('delete_cat_select');
const deleteLiveContainer = document.getElementById('delete_cat_live_container');
const deleteCatLoading = document.getElementById('delete_cat_loading');
const deleteCatDetailsCard = document.getElementById('delete_cat_details_card');
const deleteCatAlertBox = document.getElementById('delete_cat_alert_box');
const currentCompanyCode = <?= json_encode($short_code) ?>;
const currentCompanyName = <?= json_encode($company_name) ?>;

function fetchLiveCategoryData(catId) {
  if (!catId) {
    if (deleteLiveContainer) deleteLiveContainer.classList.add('d-none');
    return;
  }

  if (deleteLiveContainer) deleteLiveContainer.classList.remove('d-none');
  if (deleteCatLoading) deleteCatLoading.classList.remove('d-none');
  if (deleteCatDetailsCard) deleteCatDetailsCard.innerHTML = '';
  if (deleteCatAlertBox) {
    deleteCatAlertBox.innerHTML = '';
    deleteCatAlertBox.classList.add('d-none');
  }

  fetch(`view_details.php?ajax_category_info=1&cat_id=${encodeURIComponent(catId)}&company=${encodeURIComponent(currentCompanyCode || '')}`)
    .then(async res => {
      const body = await res.text();
      let data;
      try { data = JSON.parse(body); }
      catch (error) {
        console.error('Category usage endpoint returned a non-JSON response.', error);
        throw new Error('Usage details could not be loaded. Refresh and try again; Super Admin will verify before approval.');
      }
      if (!res.ok) throw new Error(data.message || 'Usage details could not be loaded.');
      return data;
    })
    .then(data => {
      if (deleteCatLoading) deleteCatLoading.classList.add('d-none');
      if (!data || !data.success) {
        showCategoryUsageMessage('warning', data.message || 'Could not load category usage details.');
        return;
      }
      renderLiveCategoryDetails(data);
    })
    .catch(err => {
      if (deleteCatLoading) deleteCatLoading.classList.add('d-none');
      showCategoryUsageMessage('warning', err.message || 'Usage details could not be loaded.');
    });
}

function showCategoryUsageMessage(level, message) {
  if (!deleteCatAlertBox) return;
  const icon = document.createElement('i');
  icon.className = level === 'danger' ? 'fas fa-circle-exclamation' : 'fas fa-circle-info';
  icon.setAttribute('aria-hidden', 'true');
  const text = document.createElement('span');
  text.textContent = message;
  deleteCatAlertBox.className = `category-live-message category-live-message--${level}`;
  deleteCatAlertBox.replaceChildren(icon, text);
}

function renderLiveCategoryDetails(data) {
  const cat = data.category;
  const curr = data.current_company;
  const sysTotal = data.system_total;
  const dist = data.distribution || [];

  // Distribution badges
  let distBadgesHtml = '';
  if (dist.length > 0) {
    distBadgesHtml = dist.map(d => {
      const isCurrent = d.company_code === curr.code;
      return `<span class="category-company-count ${isCurrent ? 'is-current' : ''}">
        ${escapeCatHtml(d.comp_name)} (${escapeCatHtml(d.company_code)}): <strong>${Number(d.cnt) || 0}</strong>
      </span>`;
    }).join(' ');
  } else {
      distBadgesHtml = `<span class="category-empty-count">No devices in any company</span>`;
  }

  // Live Stats Grid Card
  if (deleteCatDetailsCard) {
    deleteCatDetailsCard.innerHTML = `
      <div class="category-usage-card">
        <div class="category-usage-heading">
          <span class="category-usage-title">
            <i class="fas fa-tag" aria-hidden="true"></i> ${escapeCatHtml(cat.name)} <code>(${escapeCatHtml(cat.slug)})</code>
          </span>
          <span class="category-usage-id">ID ${Number(cat.id) || ''}</span>
        </div>
        <div class="category-usage-grid">
          <section class="category-usage-panel">
            <h3><i class="fas fa-building" aria-hidden="true"></i> ${escapeCatHtml(curr.name)} <span>${escapeCatHtml(curr.code)}</span></h3>
            <div class="category-usage-total">${Number(curr.total) || 0}<span>devices in this company</span></div>
            <div class="category-usage-breakdown">
              <span class="is-active">Active <strong>${Number(curr.active) || 0}</strong></span>
              <span class="is-idle">Inactive <strong>${Number(curr.inactive) || 0}</strong></span>
              <span class="is-repair">Repair <strong>${Number(curr.maintenance) || 0}</strong></span>
            </div>
          </section>
          <section class="category-usage-panel">
            <h3><i class="fas fa-globe" aria-hidden="true"></i> All companies</h3>
            <div class="category-usage-total">${Number(sysTotal) || 0}<span>devices in the system</span></div>
            <div class="category-usage-distribution"><strong>Company breakdown</strong><div>${distBadgesHtml}</div></div>
          </section>
        </div>
      </div>
    `;
  }

  // Dynamic Safety Alert Box
  if (deleteCatAlertBox) {
    if (sysTotal === 0) {
      showCategoryUsageMessage('success', 'No active devices appear in this overview. Super Admin will still check inventory and history before approval.');
    } else if (curr.total === 0 && sysTotal > 0) {
      showCategoryUsageMessage('warning', `This category has ${sysTotal} devices elsewhere in the system. Super Admin will review the request and check related records.`);
    } else {
      showCategoryUsageMessage('danger', `This category has ${sysTotal} active devices. It cannot be removed while inventory or history records depend on it.`);
    }
  }
}

function escapeCatHtml(text) {
  const div = document.createElement('div');
  div.textContent = text || '';
  return div.innerHTML;
}

if (deleteCatSelect) {
  deleteCatSelect.addEventListener('change', function() {
    const chk = document.getElementById('confirm_delete_cat');
    if (chk) chk.checked = false;
    fetchLiveCategoryData(this.value);
  });
}

// Delegated click for category delete modal trigger (works across DataTables pages)
$(document).on('click', '.btn-delete-cat-trigger', function(e) {
  const catId = this.getAttribute('data-cat-id');
  const chk = document.getElementById('confirm_delete_cat');
  if (chk) chk.checked = false;
  if (deleteCatSelect && catId) {
    deleteCatSelect.value = catId;
    fetchLiveCategoryData(catId);
  }
});
</script>
<script src="js/company_overview_live.js?v=20261028-1"></script>
</body>
</html>
