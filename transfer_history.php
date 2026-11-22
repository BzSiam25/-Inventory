<?php
// Include the config.php file to get the database connection
include('config.php');

// Start the session to retrieve session data
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id'];

// Helper function to fetch asset details dynamically from the centralized assets repository
function get_asset_details($pdo, $category_or_history, $serial_no = null, $purbani_serial_number = null, $from_company_code = null, $to_location = null) {
    if (is_array($category_or_history)) {
        $history = $category_or_history;
        $category = $history['category'] ?? '';
        $serial_no = $history['serial_no'] ?? null;
        $purbani_serial_number = $history['purbani_serial_number'] ?? null;
        $from_company_code = $history['from_company_code'] ?? null;
        $to_location = $history['to_location'] ?? null;
        $row_id = $history['id'] ?? 0;
        $movement=json_decode($history['internal_transfer_details']??'{}',true)?:[];
        $exact_asset_id=(int)($movement['asset_id']??0);
    } else {
        $category = (string)$category_or_history;
        $row_id = 0;
    }

    $category_norm = strtolower(trim(str_replace([' ', '-'], '_', $category)));
    
    // Map category aliases to standard category table/slug names
    $table_map = [
        'desktop' => 'desktop_pc',
        'cctv_camera' => 'cctv',
        'accessories' => 'accessories_and_others',
        'attendance' => 'attendance_device'
    ];
    if (isset($table_map[$category_norm])) {
        $category_norm = $table_map[$category_norm];
    }
    $category_slug = str_replace('_', '-', $category_norm);

    static $asset_cache = [];
    $cache_key = "{$row_id}_{$category_norm}_{$serial_no}_{$purbani_serial_number}_{$to_location}";
    if (isset($asset_cache[$cache_key])) {
        return $asset_cache[$cache_key];
    }

    try {
        // Resolve category_id if available
        static $cat_ids = [];
        if (!array_key_exists($category_norm, $cat_ids)) {
            $cat_stmt = $pdo->prepare("
                SELECT id FROM categories 
                WHERE LOWER(slug) = :slug 
                   OR REPLACE(LOWER(slug), '-', '_') = :norm
                   OR LOWER(name) = :name 
                   OR REPLACE(LOWER(name), ' ', '_') = :norm
                LIMIT 1
            ");
            $cat_stmt->execute([
                ':slug' => $category_slug,
                ':norm' => $category_norm,
                ':name' => str_replace('_', ' ', $category_norm)
            ]);
            $cat_ids[$category_norm] = $cat_stmt->fetchColumn() ?: null;
        }
        $cat_id = $cat_ids[$category_norm];

        // Query assets table directly for the transferred item
        $sql = "SELECT id, category_id, company_code, unique_code, serial_no, 
                       purbani_serial_number, prd_serial_number, item_name, 
                       brand_model, custom_fields, comments, location, transfer_flag
                FROM assets
                WHERE 1=1";
        $params = [];

        if ($cat_id !== null) {
            $sql .= " AND category_id = :cat_id";
            $params[':cat_id'] = $cat_id;
        }

        $conditions = [];
        if (!empty($purbani_serial_number)) {
            $conditions[] = "purbani_serial_number = :old_psn";
            $params[':old_psn'] = $purbani_serial_number;
        }
        if (!empty($to_location) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "(company_code = :to_loc AND serial_no = :sn)";
            $params[':to_loc'] = $to_location;
            $params[':sn'] = $serial_no;

            $conditions[] = "purbani_serial_number LIKE :target_psn_pattern";
            $params[':target_psn_pattern'] = "{$to_location}-%-{$serial_no}";
        }
        if (!empty($from_company_code) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "(company_code = :from_code AND serial_no = :sn_from)";
            $params[':from_code'] = $from_company_code;
            $params[':sn_from'] = $serial_no;
        }
        if (empty($conditions) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "serial_no = :sn_only";
            $params[':sn_only'] = $serial_no;
        }

        if (!empty($conditions)) {
            $sql .= " AND (" . implode(' OR ', $conditions) . ")";
        }

        if (!empty($to_location)) {
            $sql .= " ORDER BY (company_code = :ord_to_loc) DESC, (transfer_flag = 1) DESC, id DESC LIMIT 1";
            $params[':ord_to_loc'] = $to_location;
        } else {
            $sql .= " ORDER BY (transfer_flag = 1) DESC, id DESC LIMIT 1";
        }

        if(!empty($exact_asset_id)){
            $stmt=$pdo->prepare('SELECT * FROM assets WHERE id=?');$stmt->execute([$exact_asset_id]);
        }else{$stmt=$pdo->prepare($sql);$stmt->execute($params);}
        $asset=$stmt->fetch(PDO::FETCH_ASSOC);

        if ($asset) {
            $custom = [];
            if (!empty($asset['custom_fields'])) {
                $decoded = json_decode($asset['custom_fields'], true);
                if (is_array($decoded)) {
                    $custom = $decoded;
                }
            }

            // Extract user
            $user = 'N/A';
            if (!empty($custom['existing_user'])) {
                $user = $custom['existing_user'];
            } elseif (!empty($custom['existing_user_name'])) {
                $user = $custom['existing_user_name'];
            } elseif (!empty($custom['purchased_for_user'])) {
                $user = $custom['purchased_for_user'];
            } elseif (!empty($custom['user'])) {
                $user = $custom['user'];
            }

            if(!empty($movement['to']))$user=$movement['to']['name']??$user;
            // Extract product serial number
            $prd_sn = $asset['prd_serial_number'];
            if (empty($prd_sn) || strtolower($prd_sn) === 'null' || strtolower($prd_sn) === 'n/a') {
                if (!empty($custom['prd_serial_number'])) {
                    $prd_sn = $custom['prd_serial_number'];
                } elseif (!empty($custom['serial_number'])) {
                    $prd_sn = $custom['serial_number'];
                } elseif (!empty($custom['machine_serial'])) {
                    $prd_sn = $custom['machine_serial'];
                } else {
                    $prd_sn = 'N/A';
                }
            }

            // Extract item name
            $fallback_item = ucwords(str_replace('_', ' ', $category));
            $item_name = !empty($asset['item_name']) ? $asset['item_name'] : $fallback_item;

            // Extract brand_model
            $brand_model = !empty($asset['brand_model']) ? $asset['brand_model'] : 'N/A';

            // New purbani serial
            $new_psn = $movement['new_asset_tag']??$asset['purbani_serial_number'];
            if (!empty($to_location) && (empty($new_psn) || strpos($new_psn, $to_location) !== 0)) {
                $code_part = !empty($asset['unique_code']) ? $asset['unique_code'] . '-' : '';
                $sn_part = $serial_no ?? $asset['serial_no'];
                $new_psn = "{$to_location}-{$code_part}{$sn_part}";
            }

            $res = [
                'item_name' => $item_name,
                'brand_model' => $brand_model,
                'prd_serial_number' => $prd_sn,
                'existing_user' => $user,
                'comments' => $asset['comments'] ?? '',
                'new_purbani_serial' => $new_psn,
                'unique_code' => $asset['unique_code'] ?? ''
            ];

            $asset_cache[$cache_key] = $res;
            return $res;
        }
    } catch (Exception $e) {
        // Safe fallback
    }

    return null;
}

// -----------------------------
// Calculate Summary Dashboard Cards Metrics
// -----------------------------
$is_super_admin = is_super_admin();
$user_company = get_user_company();

try {
    if (!$is_super_admin) {
        $t_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE from_company_code = ? OR to_location = ?");
        $t_stmt->execute([$user_company, $user_company]);
        $total_transfers = (int)$t_stmt->fetchColumn();

        $today_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE (from_company_code = ? OR to_location = ?) AND DATE(COALESCE(transfer_datetime, transfer_date)) = CURDATE()");
        $today_stmt->execute([$user_company, $user_company]);
        $today_transfers = (int)$today_stmt->fetchColumn();

        $month_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE (from_company_code = ? OR to_location = ?) AND MONTH(COALESCE(transfer_datetime, transfer_date)) = MONTH(CURDATE()) AND YEAR(COALESCE(transfer_datetime, transfer_date)) = YEAR(CURDATE())");
        $month_stmt->execute([$user_company, $user_company]);
        $month_transfers = (int)$month_stmt->fetchColumn();

        $active_companies_cnt = 1;
    } else {
        // Total Transfers
        $total_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history")->fetchColumn();
        
        // Today's Transfers
        $today_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE DATE(COALESCE(transfer_datetime, transfer_date)) = CURDATE()")->fetchColumn();
        
        // Transfers This Month
        $month_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE MONTH(COALESCE(transfer_datetime, transfer_date)) = MONTH(CURDATE()) AND YEAR(COALESCE(transfer_datetime, transfer_date)) = YEAR(CURDATE())")->fetchColumn();
        
        // Active Companies
        $active_companies_cnt = $pdo->query("SELECT COUNT(DISTINCT company) FROM (SELECT from_company_code AS company FROM transfer_history UNION SELECT to_location AS company FROM transfer_history) AS active_cos")->fetchColumn();
    }
} catch (Exception $e) {
    $total_transfers = $today_transfers = $month_transfers = $active_companies_cnt = 0;
}

// -----------------------------
// Parse Filter Parameters
// -----------------------------
$search_param = !empty($_GET['search']) ? trim($_GET['search']) : '';
$filter_company = $is_super_admin ? (!empty($_GET['company']) ? trim($_GET['company']) : '') : $user_company;
$filter_from = !empty($_GET['from_company']) ? trim($_GET['from_company']) : '';
$filter_to = !empty($_GET['to_company']) ? trim($_GET['to_company']) : '';
$filter_category = !empty($_GET['category']) ? trim($_GET['category']) : '';
$filter_date_range = !empty($_GET['date_range']) ? trim($_GET['date_range']) : '';
$filter_start_date = !empty($_GET['start_date']) ? trim($_GET['start_date']) : '';
$filter_end_date = !empty($_GET['end_date']) ? trim($_GET['end_date']) : '';
$filter_transferred_by = !empty($_GET['transferred_by']) ? trim($_GET['transferred_by']) : '';

// -----------------------------
// Build Database Query Conditions
// -----------------------------
$conditions = [];
$bindings = [];

if (!$is_super_admin) {
    $conditions[] = "(th.from_company_code = :user_scope_comp OR th.to_location = :user_scope_comp)";
    $bindings[':user_scope_comp'] = $user_company;
} elseif ($filter_company !== '') {
    $conditions[] = "(th.from_company_code = :fcompany OR th.to_location = :fcompany)";
    $bindings[':fcompany'] = $filter_company;
}

if ($filter_from !== '') {
    $conditions[] = "th.from_company_code = :from_co";
    $bindings[':from_co'] = $filter_from;
}

if ($filter_to !== '') {
    $conditions[] = "th.to_location = :to_co";
    $bindings[':to_co'] = $filter_to;
}

if ($filter_category !== '') {
    $conditions[] = "th.category = :category";
    $bindings[':category'] = $filter_category;
}

if ($filter_date_range !== '') {
    if ($filter_date_range === 'today') {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) = CURDATE()";
    } elseif ($filter_date_range === 'yesterday') {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) = SUBDATE(CURDATE(), 1)";
    } elseif ($filter_date_range === 'last_7') {
        $conditions[] = "COALESCE(th.transfer_datetime, th.transfer_date) >= SUBDATE(CURDATE(), 7)";
    } elseif ($filter_date_range === 'last_30') {
        $conditions[] = "COALESCE(th.transfer_datetime, th.transfer_date) >= SUBDATE(CURDATE(), 30)";
    } elseif ($filter_date_range === 'custom' && !empty($filter_start_date) && !empty($filter_end_date)) {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) BETWEEN :start_date AND :end_date";
        $bindings[':start_date'] = $filter_start_date;
        $bindings[':end_date'] = $filter_end_date;
    }
}

if ($filter_transferred_by !== '') {
    $conditions[] = "(e.name LIKE :trans_by OR th.emp_id = :trans_by_id)";
    $bindings[':trans_by'] = "%$filter_transferred_by%";
    $bindings[':trans_by_id'] = $filter_transferred_by;
}

$where_clause = '';
if (!empty($conditions)) {
    $where_clause = ' WHERE ' . implode(' AND ', $conditions);
}

// -----------------------------
// Get Filtered Transfer History Records
// -----------------------------
$data_query = "SELECT th.*, e.name AS emp_name 
               FROM transfer_history th
               LEFT JOIN employee_info e ON th.emp_id = e.emp_id
               $where_clause
               ORDER BY COALESCE(th.transfer_datetime, th.transfer_date) DESC";

$data_stmt = $pdo->prepare($data_query);
foreach ($bindings as $key => $val) {
    $data_stmt->bindValue($key, $val);
}
$data_stmt->execute();
$all_records = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

// Resolve dynamic metadata for each transfer row
$transfer_history = [];
foreach ($all_records as $history) {
    $details = get_asset_details($pdo, $history);
    if ($details) {
        $history['item_name'] = !empty($details['item_name']) ? $details['item_name'] : 'Unknown ' . ucfirst($history['category']);
        $history['brand_model'] = !empty($details['brand_model']) ? $details['brand_model'] : 'N/A';
        $history['prd_serial_number'] = !empty($details['prd_serial_number']) ? $details['prd_serial_number'] : 'N/A';
        $history['existing_user'] = !empty($details['existing_user']) ? $details['existing_user'] : 'N/A';
        $history['comments'] = !empty($details['comments']) ? $details['comments'] : '';
        $history['new_purbani_serial'] = !empty($details['new_purbani_serial']) ? $details['new_purbani_serial'] : ($history['to_location'] . '-' . ($details['unique_code'] ? $details['unique_code'] . '-' : '') . $history['serial_no']);
    } else {
        $history['item_name'] = 'Unknown ' . ucfirst($history['category']);
        $history['brand_model'] = 'N/A';
        $history['prd_serial_number'] = 'N/A';
        $history['existing_user'] = 'N/A';
        $history['comments'] = '';
        $history['new_purbani_serial'] = $history['to_location'] . '-' . $history['serial_no'];
    }
    
    if (!empty($history['shared_transfer_details'])) {
        $shared_move=json_decode($history['shared_transfer_details'],true);
        if (is_array($shared_move) && isset($shared_move['from'],$shared_move['to'])) {
            $history['comments']='Shared transfer: '.implode(' / ',array_filter($shared_move['from'])).' → '.implode(' / ',array_filter($shared_move['to']));
        }
    }
    if (!empty($history['internal_transfer_details'])) {
        $handover=json_decode($history['internal_transfer_details'],true);
        if(is_array($handover)&&isset($handover['from'],$handover['to'])) {
            $history['comments']='Internal handover: '.($handover['from']['name']??'').' ('.($handover['from']['emp_id']??'').') → '.($handover['to']['name']??'').' ('.($handover['to']['emp_id']??'').')'.(!empty($handover['note'])?' | '.$handover['note']:'');
        }
    }
    // Parse Brand and Model from brand_model
    $parts = explode(' ', trim($history['brand_model']), 2);
    $history['brand'] = $parts[0];
    $history['model'] = isset($parts[1]) ? $parts[1] : 'N/A';
    
    $transfer_history[] = $history;
}

// -----------------------------
// Advanced Keyword Search Filter (PHP side)
// -----------------------------
if ($search_param !== '') {
    $search_term = strtolower($search_param);
    $filtered_results = [];
    foreach ($transfer_history as $row) {
        if (
            strpos(strtolower($row['purbani_serial_number']), $search_term) !== false ||
            strpos(strtolower($row['new_purbani_serial']), $search_term) !== false ||
            strpos(strtolower($row['prd_serial_number']), $search_term) !== false ||
            strpos(strtolower($row['brand']), $search_term) !== false ||
            strpos(strtolower($row['model']), $search_term) !== false ||
            strpos(strtolower($row['existing_user']), $search_term) !== false ||
            strpos(strtolower($row['item_name']), $search_term) !== false ||
            strpos(strtolower($row['comments']), $search_term) !== false ||
            strpos(strtolower($row['from_company_code']), $search_term) !== false ||
            strpos(strtolower($row['to_location']), $search_term) !== false ||
            strpos(strtolower($row['emp_name'] ?? ''), $search_term) !== false
        ) {
            $filtered_results[] = $row;
        }
    }
    $transfer_history = $filtered_results;
}

// -----------------------------
// Pagination handling (after filter)
// -----------------------------
$records_per_page = 15;
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$total_records = count($transfer_history);
$total_pages = ceil($total_records / $records_per_page);
$offset = ($current_page - 1) * $records_per_page;
$paginated_history = array_slice($transfer_history, $offset, $records_per_page);

// -----------------------------
// AJAX CSV Export Handler
// -----------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename="transfer_history.csv"');
    
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Date', 'Time', 'Category', 'Purbani Serial', 'Product Serial', 
        'Item Name', 'Brand', 'Model', 'From Company', 'To Company', 
        'Previous User', 'New User', 'Transfer By', 'Remarks'
    ]);
    
    foreach ($transfer_history as $row) {
        $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
        fputcsv($out, [
            date('Y-M-d', strtotime($row_dt)),
            date('h:i A', strtotime($row_dt)),
            ucfirst($row['category']),
            $row['new_purbani_serial'] . ' (Old: ' . $row['purbani_serial_number'] . ')',
            $row['prd_serial_number'],
            $row['item_name'],
            $row['brand'],
            $row['model'],
            $row['from_company_code'],
            $row['to_location'],
            $row['existing_user'],
            $row['existing_user'],
            ($row['emp_name'] ?? 'System') . ' (ID: ' . $row['emp_id'] . ')',
            $row['comments']
        ]);
    }
    fclose($out);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Transfer History — IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link rel="stylesheet" href="css/transfer.css">
  <link rel="stylesheet" href="css/transfer_workspace.css?v=20261028-3">
</head>
<body class="transfer-workspace transfer-workspace-history">
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- Sidebar Menu -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="col-md-9 col-lg-10 main-content">
      
      <!-- Compact Page Header -->
      <div class="dashboard-header">
        <div class="header-title-group">
          <div class="header-icon-badge">
            <i class="fas fa-history"></i>
          </div>
          <div>
            <span class="transfer-eyebrow">ASSET MOVEMENT / AUDIT TRAIL</span>
            <h1 class="dashboard-title">Transfer History</h1>
            <p class="dashboard-subtitle">Track and audit asset location transfers across all companies</p>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-database me-1"></i><?= number_format($total_records) ?> Logs
          </span>
          <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-check-circle me-1"></i>Live Sync
          </span>
        </div>
      </div>

      <!-- Compact 4 KPI Cards -->
      <div class="row g-2 mb-2">
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #3B82F6 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(59,130,246,0.1); color: #3B82F6;">
                <i class="fas fa-exchange-alt fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Total Transfers</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($total_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #10B981 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(16,185,129,0.1); color: #10B981;">
                <i class="fas fa-calendar-day fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Today's Transfers</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($today_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #8B5CF6 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(139,92,246,0.1); color: #8B5CF6;">
                <i class="fas fa-calendar-alt fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">This Month</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($month_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #F59E0B !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(245,158,11,0.1); color: #F59E0B;">
                <i class="fas fa-building fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Active Companies</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($active_companies_cnt) ?></div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Compact Advanced Search & Filter Panel -->
      <div class="filter-card">
        <form method="GET" action="" id="searchForm">
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="search-box-compact flex-grow-1" style="min-width: 180px;">
              <i class="fas fa-search"></i>
              <input type="text" name="search" class="form-control form-control-sm" placeholder="Search serial, user, operator..." value="<?= htmlspecialchars($search_param) ?>">
            </div>

            <?php if ($is_super_admin): ?>
            <select name="company" id="company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 130px;" onchange="this.form.submit()">
              <option value="">All Companies</option>
              <?php
              $factory_names = get_factory_names();
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_company === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
              }
              ?>
            </select>
            <?php else: ?>
            <span class="badge bg-light text-dark border p-2" style="font-size: 0.78rem;">
              <i class="fas fa-building text-primary me-1"></i> <?= htmlspecialchars($user_company) ?>
            </span>
            <?php endif; ?>

            <select name="from_company" id="from_company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="this.form.submit()">
              <option value="">From: Any</option>
              <?php
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_from === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>From {$code}</option>";
              }
              ?>
            </select>

            <select name="to_company" id="to_company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="this.form.submit()">
              <option value="">To: Any</option>
              <?php
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_to === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>To {$code}</option>";
              }
              ?>
            </select>

            <select name="category" id="category" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 130px;" onchange="this.form.submit()">
              <option value="">All Categories</option>
              <?php
              try {
                  $cat_hist_stmt = $pdo->query("SELECT name, slug FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
                  $hist_cats = $cat_hist_stmt->fetchAll(PDO::FETCH_ASSOC);
                  foreach ($hist_cats as $hcat) {
                      $hslug = str_replace('-', '_', $hcat['slug']);
                      $sel = ($filter_category === $hslug || $filter_category === $hcat['slug']) ? 'selected' : '';
                      echo "<option value='" . htmlspecialchars($hslug) . "' $sel>" . htmlspecialchars($hcat['name']) . "</option>";
                  }
              } catch (Exception $e) {
                  // Fallback
              }
              ?>
            </select>

            <select name="date_range" id="date_range" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="toggleCustomDates(this.value); this.form.submit();">
              <option value="">Any Date</option>
              <option value="today" <?= $filter_date_range === 'today' ? 'selected' : '' ?>>Today</option>
              <option value="yesterday" <?= $filter_date_range === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
              <option value="last_7" <?= $filter_date_range === 'last_7' ? 'selected' : '' ?>>Last 7 Days</option>
              <option value="last_30" <?= $filter_date_range === 'last_30' ? 'selected' : '' ?>>Last 30 Days</option>
              <option value="custom" <?= $filter_date_range === 'custom' ? 'selected' : '' ?>>Custom...</option>
            </select>

            <button type="submit" class="btn btn-primary btn-filter-action"><i class="fas fa-search"></i> Filter</button>
            <a href="transfer_history.php" class="btn btn-light border btn-filter-action text-secondary"><i class="fas fa-sync-alt"></i> Reset</a>
          </div>

          <div class="gap-2 mt-2" id="customDateRow" style="display: <?= $filter_date_range === 'custom' ? 'flex' : 'none' ?> !important;">
            <div id="customStartDateItem">
              <input type="date" name="start_date" id="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_start_date) ?>" onchange="this.form.submit()">
            </div>
            <div id="customEndDateItem">
              <input type="date" name="end_date" id="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_end_date) ?>" onchange="this.form.submit()">
            </div>
          </div>
        </form>
      </div>

      <!-- Compact Table Section -->
      <div class="table-card-compact mb-4">
        <div class="table-card-header">
          <h5><i class="fas fa-list-check text-primary"></i> Transferred Asset Records</h5>
          <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-success py-1 px-2.5 rounded-2" style="font-size: 0.78rem;" onclick="downloadCSV()"><i class="fas fa-file-csv me-1"></i> Export CSV</button>
            <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2.5 rounded-2" style="font-size: 0.78rem;" onclick="window.print()"><i class="fas fa-print me-1"></i> Print</button>
          </div>
        </div>

        <div class="table-container-compact">
          <table class="table table-hover asset-table-compact align-middle" id="historyTable" style="min-width: 1400px;">
            <thead>
              <tr>
                <th onclick="sortTable(0)" style="cursor:pointer;">Date <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(1)" style="cursor:pointer;">Time <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(2)" style="cursor:pointer;">Category <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(3)" style="cursor:pointer;">Purbani Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(4)" style="cursor:pointer;">Product Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(5)" style="cursor:pointer;">Item Name <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(6)" style="cursor:pointer;">Brand / Model <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(7)" style="cursor:pointer;">From ➔ To <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(8)" style="cursor:pointer;">User <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(9)" style="cursor:pointer;">Transfer By <i class="fas fa-sort text-muted ms-1"></i></th>
                <th>Remarks</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($paginated_history)): ?>
                <?php foreach ($paginated_history as $row): 
                  $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
                ?>
                  <tr>
                    <td><span class="text-dark fw-semibold"><?= date('d M, Y', strtotime($row_dt)) ?></span></td>
                    <td><span class="text-muted small"><?= date('h:i A', strtotime($row_dt)) ?></span></td>
                    <td><span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', $row['category'])) ?></span></td>
                    <td>
                      <span class="code-badge-primary"><?= htmlspecialchars($row['new_purbani_serial']) ?></span>
                      <br><small class="text-muted" style="font-size: 0.7rem;">Old: <?= htmlspecialchars($row['purbani_serial_number']) ?></small>
                    </td>
                    <td><span class="code-badge-subtle"><?= htmlspecialchars($row['prd_serial_number']) ?></span></td>
                    <td><strong class="text-dark"><?= htmlspecialchars($row['item_name']) ?></strong></td>
                    <td><span class="text-secondary small"><?= htmlspecialchars($row['brand']) ?> <?= htmlspecialchars($row['model'] !== 'N/A' ? $row['model'] : '') ?></span></td>
                    <td>
                      <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($row['from_company_code']) ?></span>
                      <i class="fas fa-arrow-right text-primary mx-1" style="font-size: 0.7rem;"></i>
                      <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle font-monospace"><?= htmlspecialchars($row['to_location']) ?></span>
                    </td>
                    <td><span class="text-dark small"><i class="far fa-user text-muted me-1"></i><?= htmlspecialchars($row['existing_user']) ?></span></td>
                    <td>
                      <span class="fw-semibold text-dark small"><?= htmlspecialchars($row['emp_name'] ?: 'System') ?></span>
                      <br><small class="text-muted" style="font-size: 0.7rem;">ID: <?= $row['emp_id'] ?></small>
                    </td>
                    <td style="font-size: 0.78rem; max-width: 200px; white-space: normal; color: #64748B;"><?= htmlspecialchars($row['comments'] ?: '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="11" class="text-center py-5 text-muted">
                    <div class="mx-auto mb-2" style="width: 52px; height: 52px; border-radius: 50%; background: #F1F5F9; color: #94A3B8; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                      <i class="fas fa-inbox"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">There is no data in this table.</h6>
                    <p class="small text-muted mb-0">No transferred asset records found matching your filters.</p>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Compact Pagination -->
        <?php if ($total_pages > 1): ?>
          <div class="p-2.5 border-top bg-white d-flex justify-content-center">
            <nav aria-label="Page navigation">
              <ul class="pagination pagination-sm mb-0">
                <?php
                $visible_pages = 5;
                $start_page = max(1, $current_page - 2);
                $end_page = min($total_pages, $start_page + $visible_pages - 1);
                if ($end_page - $start_page < $visible_pages - 1) {
                    $start_page = max(1, $end_page - $visible_pages + 1);
                }
                
                $query_params = $_GET;
                ?>
                
                <!-- Previous Page -->
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = max(1, $current_page - 1); ?>
                  <a class="page-link rounded-start-pill" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-left" style="font-size: 0.7rem;"></i></a>
                </li>

                <!-- Pages Numbers -->
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                  <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                    <?php $query_params['page'] = $i; ?>
                    <a class="page-link" href="?<?= http_build_query($query_params) ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>

                <!-- Next Page -->
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = min($total_pages, $current_page + 1); ?>
                  <a class="page-link rounded-end-pill" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-right" style="font-size: 0.7rem;"></i></a>
                </li>
              </ul>
            </nav>
          </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.min.js"></script>

<script>
// Toggle Custom Date range pickers visibility
function toggleCustomDates(value) {
    const startItem = document.getElementById('customStartDateItem');
    const endItem = document.getElementById('customEndDateItem');
    if (value === 'custom') {
        startItem.style.display = 'block';
        endItem.style.display = 'block';
    } else {
        startItem.style.display = 'none';
        endItem.style.display = 'none';
        document.getElementById('start_date').value = '';
        document.getElementById('end_date').value = '';
    }
}

// Client-side Column Filtering
function filterTable() {
    const inputs = document.querySelectorAll(".column-filter");
    const table = document.getElementById("historyTable");
    const tr = table.getElementsByTagName("tr");

    // Start iteration from index 2 to bypass both the header row and filter input row
    for (let i = 2; i < tr.length; i++) {
        let showRow = true;
        for (let j = 0; j < inputs.length; j++) {
            const filterValue = inputs[j].value.toLowerCase();
            if (filterValue) {
                const td = tr[i].getElementsByTagName("td")[j];
                if (td) {
                    const text = td.innerText.toLowerCase();
                    if (text.indexOf(filterValue) === -1) {
                        showRow = false;
                        break;
                    }
                }
            }
        }
        if (tr[i].cells.length > 1) {
            tr[i].style.display = showRow ? "" : "none";
        }
    }
}

// Client-side Table Column Sorting
let sortDirections = {};
function sortTable(n) {
    const table = document.getElementById("historyTable");
    let rows, switching, i, x, y, shouldSwitch, dir;
    switching = true;
    
    // Toggle sort direction
    dir = sortDirections[n] === 'asc' ? 'desc' : 'asc';
    sortDirections[n] = dir;

    // Reset indicator icons on headers
    const headers = table.getElementsByTagName("th");
    for(let h=0; h<headers.length; h++) {
        const icon = headers[h].querySelector("i");
        if(icon) {
            icon.className = "fas fa-sort text-muted ms-1";
        }
    }
    
    // Update active header indicator icon
    const activeIcon = headers[n].querySelector("i");
    if(activeIcon) {
        activeIcon.className = dir === 'asc' ? "fas fa-sort-up text-primary ms-1" : "fas fa-sort-down text-primary ms-1";
    }

    while (switching) {
        switching = false;
        rows = table.rows;
        // Start loop at index 1 (after single thead row)
        for (i = 1; i < (rows.length - 1); i++) {
            shouldSwitch = false;
            x = rows[i].getElementsByTagName("td")[n];
            y = rows[i + 1].getElementsByTagName("td")[n];
            
            if (x && y) {
                const xVal = x.innerText.toLowerCase();
                const yVal = y.innerText.toLowerCase();
                if (dir === "asc") {
                    if (xVal > yVal) {
                        shouldSwitch = true;
                        break;
                    }
                } else if (dir === "desc") {
                    if (xVal < yVal) {
                        shouldSwitch = true;
                        break;
                    }
                }
            }
        }
        if (shouldSwitch) {
            rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
            switching = true;
        }
    }
}

// Download Filtered CSV via AJAX
function downloadCSV() {
    const urlParams = new URLSearchParams(window.location.search);
    
    fetch(window.location.pathname + '?' + urlParams.toString(), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.blob())
    .then(blob => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'transfer_history_report_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    })
    .catch(error => console.error('Error exporting CSV: ', error));
}
</script>
</body>
</html>
