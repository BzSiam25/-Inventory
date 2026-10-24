<?php
include 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit();
}

$emp_id  = $_SESSION['emp_id'];
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

$is_user = false;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE emp_id = :emp_id");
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
            LEFT JOIN products p ON s.product_id = p.id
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
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action_add_cat'])) {
    $cat_name = trim($_POST['name'] ?? '');
    $cat_slug = trim($_POST['slug'] ?? '');
    $cat_code = trim($_POST['unique_code'] ?? '');
    $cat_icon = trim($_POST['icon_class'] ?? 'fas fa-tags');
    $cat_status = 'active';

    if (!empty($cat_name)) {
        if (empty($cat_slug)) {
            $cat_slug = strtolower(str_replace(' ', '_', $cat_name));
        }
        $cat_slug = strtolower(str_replace('-', '_', $cat_slug));
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ? OR slug = ?");
            $check->execute([$cat_slug, str_replace('_', '-', $cat_slug)]);
            if ($check->fetchColumn() == 0) {
                $stmt = $pdo->prepare("INSERT INTO categories (name, slug, icon_class, status) VALUES (?, ?, ?, ?)");
                $stmt->execute([$cat_name, $cat_slug, $cat_icon, $cat_status]);
            }
            if (!empty($cat_code)) {
                // Update short_name directly in categories (list table removed)
                $stmt_l = $pdo->prepare("UPDATE categories SET short_name = ? WHERE name = ? OR slug = ?");
                $stmt_l->execute([$cat_code, $cat_name, strtolower(str_replace(' ', '_', $cat_name))]);
            }
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            
            // Auto provision table after transaction commit
            ensure_category_table_exists($pdo, $cat_slug);

            require_once 'notification_helper.php';
            create_notification($pdo, 'System', 'New Master Item Added', "Added new master item {$cat_name}", $_SESSION['emp_id'], 'Category', null, $cat_name, 'manage_categories.php');
            $msg = "<div class='alert alert-success alert-dismissible fade show'><i class='fas fa-check-circle me-1'></i> Category '{$cat_name}' added successfully!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-exclamation-circle me-1'></i> Error: " . htmlspecialchars($e->getMessage()) . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action_delete_cat'])) {
    $cat_id = (int)($_POST['category_id'] ?? 0);
    if ($cat_id > 0) {
        try {
            $cat_stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
            $cat_stmt->execute([$cat_id]);
            $category_to_delete = $cat_stmt->fetch(PDO::FETCH_ASSOC);

            if ($category_to_delete) {
                $cat_name = $category_to_delete['name'];
                $cat_slug = $category_to_delete['slug'];

                $pdo->beginTransaction();

                // Delete from categories
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$cat_id]);

                // short_name cleared automatically when category row is deleted (list table removed)

                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }

                require_once 'notification_helper.php';
                create_notification(
                    $pdo,
                    'System',
                    'Master Category Deleted',
                    "Deleted master category '{$cat_name}'",
                    $_SESSION['emp_id'],
                    'Category',
                    null,
                    $cat_name,
                    'view_details.php' . ($short_code ? "?company={$short_code}" : '')
                );

                $msg = "<div class='alert alert-success alert-dismissible fade show' style='border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.05);'><i class='fas fa-check-circle me-1.5'></i> Category '<strong>" . htmlspecialchars($cat_name) . "</strong>' was deleted successfully!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $msg = "<div class='alert alert-warning alert-dismissible fade show' style='border-radius: 8px;'><i class='fas fa-exclamation-triangle me-1.5'></i> Category not found.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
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
try {
    $categories_stmt = $pdo->query("SELECT * FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
    $db_categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_categories = [];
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
$stock_in_in_stock = [];

foreach ($db_categories as $cat) {
    $cat_activities[$cat['id']] = null;
    $stock_in_in_stock[$cat['id']] = 0;
}

$update_cat_act = function($cat_id, $ts) use (&$cat_activities) {
    if (!$ts || $ts === '0000-00-00 00:00:00' || $ts === '1970-01-01 00:00:00') return;
    if ($cat_activities[$cat_id] === null || $ts > $cat_activities[$cat_id]) {
        $cat_activities[$cat_id] = $ts;
    }
};

try {
    // 1. Assets metrics and activity (including any update, creation, or state change)
    $counts_stmt = $pdo->prepare("
        SELECT 
            category_id, 
            COUNT(*) as total_registered,
            SUM(CASE WHEN LOWER(COALESCE(present_condition, '')) NOT LIKE '%in stock%' AND LOWER(COALESCE(present_condition, '')) != 'idle' AND LOWER(COALESCE(present_condition, '')) != 'available' THEN 1 ELSE 0 END) as cnt,
            SUM(CASE WHEN LOWER(COALESCE(present_condition, '')) LIKE '%in stock%' OR LOWER(COALESCE(present_condition, '')) LIKE '%stock%' OR LOWER(COALESCE(present_condition, '')) = 'idle' OR LOWER(COALESCE(present_condition, '')) = 'available' THEN 1 ELSE 0 END) as in_stock_cnt,
            MAX(date_and_time) as last_updated,
            MAX(GREATEST(
                COALESCE(updated_at, '1970-01-01 00:00:00'),
                COALESCE(date_and_time, '1970-01-01 00:00:00'),
                COALESCE(created_at, '1970-01-01 00:00:00')
            )) as latest_asset_act
        FROM assets
        WHERE (company_code = :cc OR location = :cc)
          AND (delete_flag = 0 OR delete_flag IS NULL)
          AND (scrap_flag = 0 OR scrap_flag IS NULL)
        GROUP BY category_id
    ");
    $counts_stmt->execute([':cc' => $short_code]);
    $category_metrics = [];
    while ($row = $counts_stmt->fetch(PDO::FETCH_ASSOC)) {
        $category_metrics[$row['category_id']] = [
            'total'        => (int)$row['total_registered'],
            'count'        => (int)$row['cnt'],
            'in_stock'     => (int)$row['in_stock_cnt'],
            'last_updated' => $row['last_updated']
        ];
        if (!empty($row['latest_asset_act'])) {
            $update_cat_act($row['category_id'], $row['latest_asset_act']);
        }
    }

    // 1B. Individual category tables count
    $table_metrics = [];
    foreach ($db_categories as $cat) {
        $slug = strtolower(str_replace('-', '_', $cat['slug']));
        $c_id = $cat['id'];
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM `$slug`")->fetchAll(PDO::FETCH_COLUMN);
            $w = ["(delete_flag = 0 OR delete_flag IS NULL)", "(scrap_flag = 0 OR scrap_flag IS NULL)"];
            if (in_array('company_code', $cols) && in_array('location', $cols)) {
                $w[] = "(company_code = '$short_code' OR location = '$short_code')";
            } elseif (in_array('company_code', $cols)) {
                $w[] = "company_code = '$short_code'";
            } elseif (in_array('location', $cols)) {
                $w[] = "location = '$short_code'";
            }

            $cond_col = in_array('present_condition', $cols) ? "present_condition" : "NULL";
            $emp_col  = in_array('emp_id', $cols) ? "emp_id" : (in_array('existing_user_id', $cols) ? "existing_user_id" : "NULL");
            $user_col = in_array('existing_user', $cols) ? "existing_user" : (in_array('purchased_for_user', $cols) ? "purchased_for_user" : "NULL");
            $t_sql = "
                SELECT 
                    COUNT(*) as total_cnt,
                    SUM(CASE WHEN (
                        (LOWER(COALESCE($cond_col, '')) NOT LIKE '%in stock%' AND LOWER(COALESCE($cond_col, '')) != 'idle' AND LOWER(COALESCE($cond_col, '')) != 'available' AND LOWER(COALESCE($cond_col, '')) != 'scrap' AND LOWER(COALESCE($cond_col, '')) != 'inactive')
                        OR ($emp_col IS NOT NULL AND $emp_col != '' AND $emp_col != 'N/A' AND $emp_col != '0')
                        OR ($user_col IS NOT NULL AND $user_col != '' AND $user_col != 'N/A')
                    ) THEN 1 ELSE 0 END) as assigned_cnt,
                    SUM(CASE WHEN (LOWER(COALESCE($cond_col, '')) LIKE '%in stock%' OR LOWER(COALESCE($cond_col, '')) LIKE '%stock%' OR LOWER(COALESCE($cond_col, '')) = 'idle' OR LOWER(COALESCE($cond_col, '')) = 'available') THEN 1 ELSE 0 END) as in_stock_cnt
                FROM `$slug` WHERE " . implode(" AND ", $w);
            $t_res = $pdo->query($t_sql)->fetch(PDO::FETCH_ASSOC);
            if ($t_res) {
                $table_metrics[$c_id] = [
                    'total'    => (int)($t_res['total_cnt'] ?? 0),
                    'assigned' => (int)($t_res['assigned_cnt'] ?? 0),
                    'in_stock' => (int)($t_res['in_stock_cnt'] ?? 0)
                ];
            }
        } catch (Exception $e) {}
    }

    // Also check assets for any recent activity even if moved/transferred
    $all_assets_act_stmt = $pdo->prepare("
        SELECT 
            category_id,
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
        if (!empty($ar['latest_act']) && isset($cat_activities[$ar['category_id']])) {
            $update_cat_act($ar['category_id'], $ar['latest_act']);
        }
    }

    // 2. Stock_in activity & in-stock counts for this company
    $si_stmt = $pdo->prepare("
        SELECT 
            s.unique_id,
            s.purbani_serial_number,
            s.brand_model,
            s.present_status,
            s.quantity,
            s.company_code,
            s.created_at,
            s.sr_date,
            p.category as prod_category,
            p.product_name as prod_name
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE s.company_code = :cc OR s.consignee_company = :cc
    ");
    $si_stmt->execute([':cc' => $short_code]);
    $si_rows = $si_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($si_rows as $si) {
        $ts = !empty($si['created_at']) ? $si['created_at'] : (!empty($si['sr_date']) ? $si['sr_date'] . ' 00:00:00' : null);
        // Same rules as stock_in.php: owned by this company (consignee only when company_code is empty)
        // and status 'In Stock' or blank, counted by quantity.
        $si_status = trim($si['present_status'] ?? '');
        $si_owned = trim($si['company_code'] ?? '') === '' || strcasecmp(trim($si['company_code']), $short_code) === 0;
        $is_in_stock = $si_owned && ($si_status === '' || strcasecmp($si_status, 'in stock') === 0);
        $si_qty = max(1, (int)($si['quantity'] ?? 1));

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
                if ($is_in_stock) $stock_in_in_stock[$cat['id']] = ($stock_in_in_stock[$cat['id']] ?? 0) + $si_qty;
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
        LEFT JOIN products p ON s.product_id = p.id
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
    $category_metrics = [];
    $table_metrics = [];
    $all_category_counts = [];
}

foreach ($db_categories as $cat) {
    $slug = $cat['slug'];
    $cat_id = $cat['id'];
    $meta = $category_meta[$slug] ?? ['icon' => 'package', 'color' => '#64748b'];
    
    $m = $category_metrics[$cat_id] ?? ['total' => 0, 'count' => 0, 'in_stock' => 0, 'last_updated' => null];
    $tm = $table_metrics[$cat_id] ?? ['total' => 0, 'in_stock' => 0];
    $cat_stock_in = (int)($stock_in_in_stock[$cat_id] ?? 0);

    // Calculate real-time dynamic assigned, registered & in-stock totals across all data sources
    $assigned_cnt = max((int)($m['count'] ?? 0), (int)($tm['assigned'] ?? 0));
    $registered_total = max((int)$m['total'], (int)$tm['total'], $cat_stock_in);
    // In Stock comes only from the stock_in table (requisition receive / manual Stock In).
    // Ledger uploads into assets/category tables are not stock, even if their condition says "In Stock".
    $in_stock_cnt = $cat_stock_in;
    $last_act_ts = $cat_activities[$cat_id] ?? $m['last_updated'];

    $stats[$cat['name']] = [
        'id'           => $cat_id,
        'table'        => $slug,
        'slug'         => $slug,
        'name'         => $cat['name'],
        'icon'         => $meta['icon'],
        'color'        => $meta['color'],
        'count'        => $assigned_cnt,
        'registered'   => $registered_total,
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
</head>
<body>

<div id="wrapper">

  <?php include 'sidebar.php'; ?>

  <div id="page-content-wrapper">

    <!-- TOP NAVBAR -->
    <header class="vd-topbar">
      <div class="vd-topbar-left">
        <button class="vd-topbar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
          <i data-lucide="menu" class="lucide-icon"></i>
        </button>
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
        <div class="vd-topbar-user">
          <div class="vd-user-avatar"><?= htmlspecialchars($user_initials ?: 'U') ?></div>
          <div class="vd-user-info">
            <span class="vd-user-name"><?= htmlspecialchars($current_user_name) ?></span>
            <span class="vd-user-role"><?= htmlspecialchars($current_user_role) ?></span>
          </div>
        </div>
      </div>
    </header>

    <!-- SCROLLABLE PAGE BODY -->
    <main class="vd-main">

      <!-- PAGE HEADER -->
      <div class="vd-header">
        <div class="vd-header-left">
          <h1 class="vd-title">Asset Overview</h1>
          <p class="vd-subtitle">Click on any asset category to manage or view details</p>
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
          <a href="manage_categories.php" class="vd-header-action" style="background: #f8fafc;">
            <i data-lucide="settings" class="lucide-icon"></i>
            <span>Manage All Categories</span>
          </a>
          <a href="dashboard.php" class="vd-header-action">
            <i data-lucide="arrow-left" class="lucide-icon"></i>
            <span>Dashboard</span>
          </a>
        </div>
      </div>

      <?= $msg ?>

      <!-- COMPACT CATEGORY LIST / TABLE VIEW -->
      <div class="card border-0 shadow-sm rounded-3 mb-4" style="background: #ffffff; border: 1px solid #e2e8f0 !important;">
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
                <i class="fas fa-layer-group text-primary me-1"></i> <?= count($stats) ?> Categories
              </span>
              <span class="badge bg-light text-secondary border px-2.5 py-1.5" style="font-size: 0.74rem; font-weight: 600;">
                <i class="fas fa-user-check text-primary me-1"></i> <?= number_format($grand_total) ?> Total Assigned Devices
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
            <table id="categoryOverviewTable" class="table table-hover align-middle mb-0" style="width: 100%;">
              <thead class="table-light sticky-top" style="z-index: 10; border-top: 1px solid #edf2f7; font-size: 0.74rem; text-transform: uppercase; color: #475569; letter-spacing: 0.03em;">
                <tr>
                  <th class="ps-3 py-2.5" style="width: 50px;">#</th>
                  <th class="py-2.5">Category Name</th>
                  <th class="py-2.5 text-center" style="width: 170px;">Total Assigned</th>
                  <th class="py-2.5 text-center" style="width: 160px;">In Stock</th>
                  <th class="py-2.5" style="width: 190px;">Last Activity</th>
                  <th class="pe-3 py-2.5 text-end" style="width: 220px;">Quick Actions</th>
                </tr>
              </thead>
              <tbody style="font-size: 0.84rem; color: #334155;">
                <?php 
                $row_idx = 1;
                foreach ($stats as $label => $s):
                  $hex      = $s['color'];
                  $count    = $s['count'];
                  $in_stock = $s['in_stock'] ?? 0;
                  $icon     = $s['icon'];
                  $table    = $s['table'];
                  $last_upd = $s['last_updated'] ?? null;
                  $pct      = $max_count > 0 ? round($count / $max_count * 100) : 0;
                ?>
                <tr>
                  <td class="ps-3 text-muted fw-semibold" style="font-size: 0.78rem;"><?= $row_idx++ ?></td>
                  <td>
                    <div class="d-flex align-items-center cat-cell-wrapper" style="gap: 12px;">
                      <div class="cat-icon-box" style="background: <?= $hex ?>15; color: <?= $hex ?>; border: 1px solid <?= $hex ?>30;">
                        <i data-lucide="<?= $icon ?>" class="lucide-icon"></i>
                      </div>
                      <div>
                        <a href="item.php?company=<?= urlencode($short_code) ?>&action=view&category=<?= urlencode($table) ?>" class="fw-bold text-dark text-decoration-none cat-title-link">
                          <?= htmlspecialchars($label) ?>
                        </a>
                        <div class="text-muted small" style="font-size: 0.72rem;">
                          <code><?= htmlspecialchars($table) ?></code>
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="text-center">
                    <div class="d-inline-flex flex-column align-items-center">
                      <span class="badge <?= $count > 0 ? 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25' : 'bg-light text-muted border' ?> px-2 py-1 fw-bold" style="font-size: 0.82rem; min-width: 48px;" title="Assigned to users">
                        <i class="fas fa-user-check me-1" style="font-size: 0.68rem;"></i><?= number_format($count) ?> Assigned
                      </span>
                      <?php if ($count > 0 && $max_count > 0): ?>
                      <div class="progress mt-1" style="height: 3px; width: 60px; background-color: #e2e8f0;" title="<?= $pct ?>% of highest category">
                        <div class="progress-bar" role="progressbar" style="width: <?= $pct ?>%; background-color: <?= $hex ?>;"></div>
                      </div>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="text-center">
                    <?php if ($in_stock > 0): ?>
                      <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1 fw-bold" style="font-size: 0.80rem;">
                        <i class="fas fa-check-circle me-1" style="font-size: 0.68rem;"></i><?= number_format($in_stock) ?> In Stock
                      </span>
                    <?php elseif ($count > 0): ?>
                      <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2 py-1 fw-normal" style="font-size: 0.76rem;">
                        0 Available
                      </span>
                    <?php else: ?>
                      <span class="text-muted small" style="font-size: 0.78rem;">—</span>
                    <?php endif; ?>
                  </td>
                  <?php $act_info = format_realtime_activity($last_upd); ?>
                  <td data-order="<?= $act_info['timestamp'] ?>">
                    <?= $act_info['html'] ?>
                  </td>
                  <td class="pe-3 text-end">
                    <div class="d-inline-flex align-items-center gap-1">
                      <a href="item.php?company=<?= urlencode($short_code) ?>&action=view&category=<?= urlencode($table) ?>" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.76rem; font-weight: 500;" title="View records">
                        <i class="fas fa-eye me-1"></i> View
                      </a>
                      <a href="item.php?company=<?= urlencode($short_code) ?>&action=entry&category=<?= urlencode($table) ?>" class="btn btn-sm btn-outline-success py-1 px-2" style="font-size: 0.76rem; font-weight: 500;" title="Add new asset">
                        <i class="fas fa-plus me-1"></i> Add
                      </a>
                      <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-light border py-1 px-2 text-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.76rem;">
                          <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px;">
                          <li>
                            <a class="dropdown-item py-1.5" href="item.php?company=<?= urlencode($short_code) ?>&action=edit&category=<?= urlencode($table) ?>">
                              <i class="fas fa-pencil-alt text-muted me-2" style="width: 14px;"></i> Edit Table
                            </a>
                          </li>
                          <li>
                            <a class="dropdown-item py-1.5" href="transfer_center.php?company=<?= urlencode($short_code) ?>&category=<?= urlencode($table) ?>">
                              <i class="fas fa-exchange-alt text-muted me-2" style="width: 14px;"></i> Transfer Center
                            </a>
                          </li>
                          <li>
                            <a class="dropdown-item py-1.5" href="transfer_history.php?company=<?= urlencode($short_code) ?>">
                              <i class="fas fa-history text-muted me-2" style="width: 14px;"></i> Transfer History
                            </a>
                          </li>
                          <li><hr class="dropdown-divider my-1"></li>
                          <li>
                            <button type="button" class="dropdown-item py-1.5 text-danger btn-delete-cat-trigger" 
                                    data-cat-id="<?= $s['id'] ?>" 
                                    data-cat-name="<?= htmlspecialchars($label) ?>" 
                                    data-cat-count="<?= (int)$count ?>"
                                    data-cat-total-count="<?= (int)$s['total_count'] ?>"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#deleteCategoryModal">
                              <i class="fas fa-trash-alt me-2" style="width: 14px;"></i> Delete Category
                            </button>
                          </li>
                        </ul>
                      </div>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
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

document.getElementById('sidebarToggle')?.addEventListener('click', function() {
  document.getElementById('wrapper').classList.toggle('toggled');
});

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
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
      <div class="modal-header py-2.5 px-3 bg-light border-bottom">
        <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.92rem;"><i class="fas fa-plus-circle text-primary me-1.5"></i> Add New Category / Master Item</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action_add_cat" value="1">
        <div class="modal-body p-3" style="font-size: 0.84rem;">
          <div class="row g-2">
            <div class="col-md-12 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Category / Item Name *</label>
              <input type="text" name="name" id="quick_cat_name" class="form-control" style="height: 36px; font-size: 0.84rem;" placeholder="e.g. Smart TV, Server, Scanner..." required>
            </div>
            <div class="col-md-6 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">URL Slug</label>
              <input type="text" name="slug" id="quick_cat_slug" class="form-control bg-light" style="height: 36px; font-size: 0.84rem;" placeholder="auto-generated" readonly>
            </div>
            <div class="col-md-6 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Unique Code</label>
              <input type="text" name="unique_code" class="form-control" style="height: 36px; font-size: 0.84rem; text-transform: uppercase;" placeholder="e.g. TV, SRV, SC">
            </div>
            <div class="col-md-12 mb-2">
              <label class="form-label fw-semibold" style="font-size: 0.74rem; text-transform: uppercase;">Icon Class</label>
              <input type="text" name="icon_class" class="form-control" style="height: 36px; font-size: 0.84rem;" value="fas fa-tags">
            </div>
          </div>
        </div>
        <div class="modal-footer py-2 px-3 bg-light border-top">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fas fa-save me-1"></i> Save &amp; Create Category</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Delete Category Modal -->
<div class="modal fade" id="deleteCategoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="border-radius: 12px; border: 1px solid #fee2e2; box-shadow: 0 10px 30px rgba(220,38,38,0.15);">
      <div class="modal-header py-2.5 px-3 bg-danger-subtle border-bottom border-danger-subtle">
        <h6 class="modal-title fw-bold text-danger mb-0" style="font-size: 0.95rem;">
          <i class="fas fa-trash-alt me-1.5"></i> Delete Category / Master Item
        </h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="view_details.php?company=<?= htmlspecialchars($short_code) ?>" id="deleteCatForm">
        <input type="hidden" name="action_delete_cat" value="1">
        <div class="modal-body p-3" style="font-size: 0.84rem;">
          
          <div class="mb-3">
            <label class="form-label fw-semibold text-dark mb-1" style="font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">
              Select Category to Inspect &amp; Delete *
            </label>
            <select name="category_id" id="delete_cat_select" class="form-select" style="font-size: 0.88rem; height: 40px; font-weight: 500;" required>
              <option value="">-- Choose a category to inspect live database records --</option>
              <?php foreach ($stats as $cat_label => $st): ?>
                <option value="<?= $st['id'] ?>" data-name="<?= htmlspecialchars($cat_label) ?>" data-count="<?= (int)$st['count'] ?>" data-total-count="<?= (int)$st['total_count'] ?>">
                  <?= htmlspecialchars($cat_label) ?> (<?= (int)$st['count'] ?> in <?= htmlspecialchars($company_name) ?> | <?= (int)$st['total_count'] ?> total in system)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Dynamic Live Inspector Container -->
          <div id="delete_cat_live_container" class="d-none">
            
            <!-- Real-time Loading Spinner -->
            <div id="delete_cat_loading" class="text-center py-3 d-none">
              <div class="spinner-border spinner-border-sm text-danger me-2" role="status"></div>
              <span class="text-muted fw-semibold">Querying live database records...</span>
            </div>

            <!-- Dynamic Live Stats Cards -->
            <div id="delete_cat_details_card"></div>

            <!-- Dynamic Alert / Notice Box -->
            <div id="delete_cat_alert_box" class="p-3 rounded-3 mb-3 border"></div>

            <div class="form-check p-2.5 rounded-2 bg-light border mb-2">
              <input class="form-check-input ms-0 me-2" type="checkbox" id="confirm_delete_cat" required style="cursor: pointer;">
              <label class="form-check-label text-dark fw-semibold" for="confirm_delete_cat" style="font-size: 0.8rem; cursor: pointer;">
                I understand the impact and confirm that I want to permanently delete this category.
              </label>
            </div>

          </div>

        </div>
        <div class="modal-footer py-2.5 px-3 bg-light border-top d-flex justify-content-between">
          <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-sm btn-danger fw-semibold px-3" id="delete_cat_submit_btn">
            <i class="fas fa-trash-alt me-1.5"></i> Permanently Delete Category
          </button>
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
  if (deleteCatAlertBox) deleteCatAlertBox.innerHTML = '';

  fetch(`view_details.php?ajax_category_info=1&cat_id=${encodeURIComponent(catId)}&company=${encodeURIComponent(currentCompanyCode || '')}`)
    .then(res => res.json())
    .then(data => {
      if (deleteCatLoading) deleteCatLoading.classList.add('d-none');
      if (!data || !data.success) {
        if (deleteCatAlertBox) {
          deleteCatAlertBox.className = 'p-3 rounded-3 mb-3 border bg-warning-subtle text-warning border-warning-subtle';
          deleteCatAlertBox.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> ${data.message || 'Could not fetch category details.'}`;
        }
        return;
      }
      renderLiveCategoryDetails(data);
    })
    .catch(err => {
      if (deleteCatLoading) deleteCatLoading.classList.add('d-none');
      if (deleteCatAlertBox) {
        deleteCatAlertBox.className = 'p-3 rounded-3 mb-3 border bg-danger-subtle text-danger border-danger-subtle';
        deleteCatAlertBox.innerHTML = `<i class="fas fa-times-circle me-1"></i> Error loading live data: ${err.message}`;
      }
    });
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
      return `<span class="badge ${isCurrent ? 'bg-primary' : 'bg-light text-dark'} border me-1 mb-1" style="font-weight:500;">
        ${escapeCatHtml(d.comp_name)} (${d.company_code}): <strong>${d.cnt}</strong>
      </span>`;
    }).join(' ');
  } else {
    distBadgesHtml = `<span class="text-muted small fst-italic">No devices in any company</span>`;
  }

  // Live Stats Grid Card
  if (deleteCatDetailsCard) {
    deleteCatDetailsCard.innerHTML = `
      <div class="card border mb-3" style="background: #ffffff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <div class="card-header py-2 px-3 bg-light border-bottom d-flex justify-content-between align-items-center">
          <span class="fw-bold text-dark" style="font-size: 0.88rem;">
            <i class="fas fa-tag text-primary me-1.5"></i> Category: ${escapeCatHtml(cat.name)} <code class="text-muted small ms-1">(${escapeCatHtml(cat.slug)})</code>
          </span>
          <span class="badge bg-secondary-subtle text-dark border">ID: ${cat.id}</span>
        </div>
        <div class="card-body p-3">
          <div class="row g-2">
            
            <!-- Current Company Live Box -->
            <div class="col-md-6">
              <div class="p-2.5 rounded-3 border h-100" style="background: #f8fafc;">
                <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">
                  <i class="fas fa-building me-1 text-primary"></i> ${escapeCatHtml(curr.name)} (${escapeCatHtml(curr.code)})
                </div>
                <div class="d-flex align-items-baseline gap-2 my-1">
                  <span class="fs-4 fw-bold ${curr.total > 0 ? 'text-danger' : 'text-success'}">${curr.total}</span>
                  <span class="text-muted small">Live Devices in this Company</span>
                </div>
                <div class="d-flex gap-1.5 flex-wrap mt-2" style="font-size: 0.72rem;">
                  <span class="badge bg-success-subtle text-success border border-success-subtle">Active: ${curr.active}</span>
                  <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Inactive: ${curr.inactive}</span>
                  <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Maintenance: ${curr.maintenance}</span>
                </div>
              </div>
            </div>

            <!-- Entire System Live Box -->
            <div class="col-md-6">
              <div class="p-2.5 rounded-3 border h-100" style="background: #f8fafc;">
                <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">
                  <i class="fas fa-globe me-1 text-secondary"></i> All Companies Total
                </div>
                <div class="d-flex align-items-baseline gap-2 my-1">
                  <span class="fs-4 fw-bold ${sysTotal > 0 ? 'text-danger' : 'text-success'}">${sysTotal}</span>
                  <span class="text-muted small">Total in Entire Database</span>
                </div>
                <div class="mt-2" style="font-size: 0.72rem;">
                  <div class="text-muted small mb-1 fw-semibold">Company Distribution:</div>
                  <div class="d-flex flex-wrap gap-1">${distBadgesHtml}</div>
                </div>
              </div>
            </div>

          </div>
        </div>
      </div>
    `;
  }

  // Dynamic Safety Alert Box
  if (deleteCatAlertBox) {
    if (sysTotal === 0) {
      deleteCatAlertBox.className = 'p-3 rounded-3 mb-3 border bg-success-subtle text-success border-success-subtle';
      deleteCatAlertBox.innerHTML = `
        <div class="d-flex align-items-start gap-2">
          <i class="fas fa-check-circle fs-5 mt-0.5 text-success"></i>
          <div>
            <div class="fw-bold">100% Safe to Delete</div>
            <div style="font-size: 0.8rem; margin-top: 2px;">
              There are <strong>0 devices</strong> recorded under <strong>${escapeCatHtml(cat.name)}</strong> in <strong>${escapeCatHtml(curr.name)}</strong> and across all companies. Deleting will cleanly remove this category from the database.
            </div>
          </div>
        </div>
      `;
    } else if (curr.total === 0 && sysTotal > 0) {
      deleteCatAlertBox.className = 'p-3 rounded-3 mb-3 border bg-warning-subtle text-dark border-warning-subtle';
      deleteCatAlertBox.innerHTML = `
        <div class="d-flex align-items-start gap-2">
          <i class="fas fa-exclamation-triangle fs-5 mt-0.5 text-warning"></i>
          <div>
            <div class="fw-bold text-dark">Notice: Category has 0 devices in ${escapeCatHtml(curr.name)}, but ${sysTotal} devices in other companies</div>
            <div style="font-size: 0.8rem; margin-top: 2px;" class="text-dark">
              <strong>${escapeCatHtml(curr.name)}</strong> currently has <strong>0 devices</strong> for this category. However, this is a master category shared across all companies, and there are <strong>${sysTotal} devices</strong> registered in other locations (e.g., Head Office). Deleting it will delete this category master record for the entire system.
            </div>
          </div>
        </div>
      `;
    } else {
      deleteCatAlertBox.className = 'p-3 rounded-3 mb-3 border bg-danger-subtle text-danger border-danger-subtle';
      deleteCatAlertBox.innerHTML = `
        <div class="d-flex align-items-start gap-2">
          <i class="fas fa-exclamation-circle fs-5 mt-0.5 text-danger"></i>
          <div>
            <div class="fw-bold text-danger">Critical Warning: ${curr.total} active devices exist in ${escapeCatHtml(curr.name)}</div>
            <div style="font-size: 0.8rem; margin-top: 2px;">
              There are <strong>${curr.total} devices</strong> in <strong>${escapeCatHtml(curr.name)}</strong> and <strong>${sysTotal} total across the system</strong> under <strong>${escapeCatHtml(cat.name)}</strong>. Deleting this category will permanently remove the category and all associated device records!
            </div>
          </div>
        </div>
      `;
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
</body>
</html>