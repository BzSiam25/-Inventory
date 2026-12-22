<?php
// Include the database connection
include('config.php');
require_once __DIR__ . '/operation_audit_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}
$emp_id = $_SESSION['emp_id'];

$factory_names = get_factory_names();

$is_super_admin = is_super_admin();
$user_factory = get_user_company();

// Get the company code from the request
if (!$is_super_admin) {
    $_GET['company'] = $user_factory;
    $company_code = $user_factory;
} else {
    $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
}
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";
$serialNo = 1000;

// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'view';

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : 'scrap';
$table_name = strtolower($category);

// Master Product Category Definitions
$defined_categories = [
    'all' => [
        'name' => 'All Categories',
        'code' => '',
        'codes' => [],
        'icon' => 'fas fa-layer-group',
        'color' => '#2563eb'
    ],
    'laptop' => [
        'name' => 'Laptop',
        'code' => 'LP',
        'codes' => ['LP'],
        'icon' => 'fas fa-laptop',
        'color' => '#2563eb'
    ],
    'desktop_pc' => [
        'name' => 'Desktop-PC',
        'code' => 'DC',
        'codes' => ['DC'],
        'icon' => 'fas fa-desktop',
        'color' => '#16a34a'
    ],
    'server' => [
        'name' => 'Server',
        'code' => 'SVR',
        'codes' => ['SVR'],
        'icon' => 'fas fa-server',
        'color' => '#7c3aed'
    ],
    'printer' => [
        'name' => 'Printer',
        'code' => 'PRNT',
        'codes' => ['PRNT', 'PNTR'],
        'icon' => 'fas fa-print',
        'color' => '#d97706'
    ],
    'scanner' => [
        'name' => 'Scanner',
        'code' => 'SCN',
        'codes' => ['SCN'],
        'icon' => 'fas fa-qrcode',
        'color' => '#0284c7'
    ],
    'router_and_ap' => [
        'name' => 'Router and AP',
        'code' => 'RT',
        'codes' => ['RT'],
        'icon' => 'fas fa-wifi',
        'color' => '#0891b2'
    ],
    'switch' => [
        'name' => 'Switch',
        'code' => 'SW',
        'codes' => ['SW'],
        'icon' => 'fas fa-exchange-alt',
        'color' => '#4f46e5'
    ],
    'photocopier' => [
        'name' => 'Photocopier',
        'code' => 'PHTR',
        'codes' => ['PHTR'],
        'icon' => 'fas fa-copy',
        'color' => '#ea580c'
    ],
    'dvr_nvr' => [
        'name' => 'DVR / NVR',
        'code' => 'DVR',
        'codes' => ['DVR', 'NVR'],
        'icon' => 'fas fa-video',
        'color' => '#dc2626'
    ],
    'cctv' => [
        'name' => 'CCTV Camera',
        'code' => 'CCTV',
        'codes' => ['CCTV'],
        'icon' => 'fas fa-camera',
        'color' => '#be123c'
    ],
    'projector' => [
        'name' => 'Projector',
        'code' => 'PRJ',
        'codes' => ['PRJ'],
        'icon' => 'fas fa-film',
        'color' => '#8b5cf6'
    ],
    'pabx' => [
        'name' => 'PABX',
        'code' => 'PBX',
        'codes' => ['PBX'],
        'icon' => 'fas fa-phone',
        'color' => '#059669'
    ],
    'attendance_device' => [
        'name' => 'Attendance Device',
        'code' => 'ATT',
        'codes' => ['ATT'],
        'icon' => 'fas fa-fingerprint',
        'color' => '#475569'
    ],
    'accessories_and_others' => [
        'name' => 'Accessories & Others',
        'code' => 'OTH',
        'codes' => ['OTH'],
        'icon' => 'fas fa-tools',
        'color' => '#64748b'
    ],
    'general_scrap' => [
        'name' => 'General Scrap',
        'code' => 'SCRA',
        'codes' => ['SCRA'],
        'icon' => 'fas fa-recycle',
        'color' => '#15803d'
    ]
];

// Table mapping for original category tables
$table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
    'PNTR' => 'printer',
    'SCN' => 'scanner',
    'RT'  => 'router_and_ap',
    'SW'  => 'switch',
    'PHTR' => 'photocopier',
    'DVR' => 'dvr_nvr',
    'NVR' => 'dvr_nvr',
    'CCTV' => 'cctv',
    'PRJ' => 'projector',
    'PBX' => 'pabx',
    'ATT' => 'attendance_device',
    'OTH' => 'accessories_and_others'
];

asset_handle_column_label_post($pdo, $table_name, $company_code, $category, $action);

if ($action == 'edit') {
    if (isset($_GET['delete'])) {
        try {
            $purbani_serial_number = $_GET['purbani_serial_number'];
            $unique_code = $_GET['unique_code'];

            if (!isset($table_mapping[$unique_code])) {
                throw new Exception("Unknown type code: $unique_code");
            }

            $mapped_table = $table_mapping[$unique_code];

            // Delete from main scrap table
            $stmt1 = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
            $stmt1->execute([':purbani_serial_number' => $purbani_serial_number]);

            // Delete from mapped category table
            $stmt2 = $pdo->prepare("DELETE FROM `$mapped_table` WHERE unique_code = :unique_code AND purbani_serial_number = :purbani_serial_number");
            $stmt2->execute([
                ':unique_code' => $unique_code,
                ':purbani_serial_number' => $purbani_serial_number
            ]);

            $_SESSION['message'] = "Record deleted successfully!";
            $_SESSION['alert_type'] = "success";
        } catch (Exception $e) {
            $_SESSION['message'] = "Error deleting record: " . $e->getMessage();
            $_SESSION['alert_type'] = "danger";
        }
        header("Location: scrap.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category));
        exit;
    } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
        try {
            $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE location = :company_code OR company_code = :company_code");
            $stmt->execute([':company_code' => $company_code]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($items)) {
                $pdo->beginTransaction();
                foreach ($items as $item) {
                    $p_sn = $item['purbani_serial_number'];
                    $u_code = $item['unique_code'];

                    $stmt1 = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :psn");
                    $stmt1->execute([':psn' => $p_sn]);

                    if (isset($table_mapping[$u_code])) {
                        $mapped_table = $table_mapping[$u_code];
                        $stmt2 = $pdo->prepare("DELETE FROM `$mapped_table` WHERE unique_code = :uc AND purbani_serial_number = :psn");
                        $stmt2->execute([':uc' => $u_code, ':psn' => $p_sn]);
                    }
                }
                $pdo->commit();
                $_SESSION['message'] = "All scrap records for this company deleted successfully!";
                $_SESSION['alert_type'] = "success";
            } else {
                $_SESSION['message'] = "No scrap records found to delete!";
                $_SESSION['alert_type'] = "warning";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
            $_SESSION['alert_type'] = "danger";
        }
        header("Location: scrap.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category));
        exit;
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $purbani_serial_number = $_POST['purbani_serial_number'];

            $sql = "UPDATE $table_name SET 
                company_code = :company_code,
                unique_code = :unique_code,
                item_name = :item_name,
                brand_model = :brand_model,
                specification = :specification,
                purchase_date = :purchase_date,
                warranty_period = :warranty_period,
                present_condition = :present_condition,
                comments = :comments,
                serial_no = :serial_no,
                prd_serial_number = :prd_serial_number,
                used_for = :used_for,
                installed_location = :installed_location,
                purchase_from = :purchase_from,
                purchase_from_vendor = :purchase_from_vendor,
                processor = :processor,
                ram = :ram,
                nv = :nv,
                ssd = :ssd,
                hdd = :hdd,
                display_size = :display_size,
                existing_user = :existing_user,
                existing_user_id = :existing_user_id,
                existing_user_designation = :existing_user_designation,
                existing_dept = :existing_dept,
                existing_company = :existing_company,
                purchased_for_user = :purchased_for_user,
                purchased_for_user_designation = :purchased_for_user_designation,
                purchased_for_user_id = :purchased_for_user_id,
                replacement_warranty = :replacement_warranty,
                service_warranty = :service_warranty,
                servicing_date = :servicing_date,
                h_w_replace_history = :h_w_replace_history,
                motherboard = :motherboard,
                existing_user_name = :existing_user_name,
                purchased_for_dept = :purchased_for_dept,
                type = :type,
                color_bw = :color_bw,
                toner_cartiage = :toner_cartiage,
                purchase_for = :purchase_for,
                mode = :mode,
                quantity = :quantity,
                assign_date = :assign_date,
                user_id = :user_id,
                user_designation = :user_designation,
                user_dept = :user_dept
            WHERE purbani_serial_number = :purbani_serial_number";

            $stmt = $pdo->prepare($sql);

            $display_size = !empty($_POST['display_size']) ? $_POST['display_size'] : NULL;
            $existing_user_id = !empty($_POST['existing_user_id']) ? $_POST['existing_user_id'] : NULL;
            $purchased_for_user_id = !empty($_POST['purchased_for_user_id']) ? $_POST['purchased_for_user_id'] : NULL;
            $servicing_date = !empty($_POST['servicing_date']) ? $_POST['servicing_date'] : NULL;
            $quantity = !empty($_POST['quantity']) ? $_POST['quantity'] : NULL;
            $assign_date = !empty($_POST['assign_date']) ? $_POST['assign_date'] : NULL;
            $user_id = !empty($_POST['user_id']) ? $_POST['user_id'] : NULL;

            $stmt->bindParam(':company_code', $_POST['company_code']);
            $stmt->bindParam(':unique_code', $_POST['unique_code']);
            $stmt->bindParam(':item_name', $_POST['item_name']);
            $stmt->bindParam(':brand_model', $_POST['brand_model']);
            $stmt->bindParam(':specification', $_POST['specification']);
            $stmt->bindParam(':purchase_date', $_POST['purchase_date']);
            $stmt->bindParam(':warranty_period', $_POST['warranty_period']);
            $stmt->bindParam(':present_condition', $_POST['present_condition']);
            $stmt->bindParam(':comments', $_POST['comments']);
            $stmt->bindParam(':serial_no', $_POST['serial_no']);
            $stmt->bindParam(':prd_serial_number', $_POST['prd_serial_number']);
            $stmt->bindParam(':used_for', $_POST['used_for']);
            $stmt->bindParam(':installed_location', $_POST['installed_location']);
            $stmt->bindParam(':purchase_from', $_POST['purchase_from']);
            $stmt->bindParam(':purchase_from_vendor', $_POST['purchase_from_vendor']);
            $stmt->bindParam(':processor', $_POST['processor']);
            $stmt->bindParam(':ram', $_POST['ram']);
            $stmt->bindParam(':nv', $_POST['nv']);
            $stmt->bindParam(':ssd', $_POST['ssd']);
            $stmt->bindParam(':hdd', $_POST['hdd']);
            $stmt->bindParam(':display_size', $display_size);
            $stmt->bindParam(':existing_user', $_POST['existing_user']);
            $stmt->bindParam(':existing_user_id', $existing_user_id);
            $stmt->bindParam(':existing_user_designation', $_POST['existing_user_designation']);
            $stmt->bindParam(':existing_dept', $_POST['existing_dept']);
            $stmt->bindParam(':existing_company', $_POST['existing_company']);
            $stmt->bindParam(':purchased_for_user', $_POST['purchased_for_user']);
            $stmt->bindParam(':purchased_for_user_designation', $_POST['purchased_for_user_designation']);
            $stmt->bindParam(':purchased_for_user_id', $purchased_for_user_id);
            $stmt->bindParam(':replacement_warranty', $_POST['replacement_warranty']);
            $stmt->bindParam(':service_warranty', $_POST['service_warranty']);
            $stmt->bindParam(':servicing_date', $servicing_date);
            $stmt->bindParam(':h_w_replace_history', $_POST['h_w_replace_history']);
            $stmt->bindParam(':motherboard', $_POST['motherboard']);
            $stmt->bindParam(':existing_user_name', $_POST['existing_user_name']);
            $stmt->bindParam(':purchased_for_dept', $_POST['purchased_for_dept']);
            $stmt->bindParam(':type', $_POST['type']);
            $stmt->bindParam(':color_bw', $_POST['color_bw']);
            $stmt->bindParam(':toner_cartiage', $_POST['toner_cartiage']);
            $stmt->bindParam(':purchase_for', $_POST['purchase_for']);
            $stmt->bindParam(':mode', $_POST['mode']);
            $stmt->bindParam(':quantity', $quantity);
            $stmt->bindParam(':assign_date', $assign_date);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':user_designation', $_POST['user_designation']);
            $stmt->bindParam(':user_dept', $_POST['user_dept']);
            $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);

            if ($stmt->execute()) {
                $_SESSION['message'] = "Record updated successfully!";
                $_SESSION['alert_type'] = "success";
            }
            header("Location: scrap.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category));
            exit;
        } catch (Exception $e) {
            $_SESSION['message'] = "Error updating record: " . $e->getMessage();
            $_SESSION['alert_type'] = "danger";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Scrap Inventory — <?= htmlspecialchars($company_name) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/all.css?v=20261129-2">

  <style>
    body {
      overflow-x: hidden !important;
      overflow-y: auto !important;
      min-height: 100vh !important;
      width: 100% !important;
      max-width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      background-color: #ffffff;
      font-size: 0.84rem;
    }

    /* Flex layout: container fills iframe, table grows to fill space */
    body > div {
      height: 100% !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      box-sizing: border-box !important;
      overflow: auto !important;
    }

    body > div > * {
      flex-shrink: 0 !important;
    }

    .container, .container-fluid {
      padding-top: 0.5rem !important;
      padding-bottom: 0.5rem !important;
      max-width: 98% !important;
      width: 98% !important;
    }

    /* Unified Search Container matching laptop.php & desktop_pc.php */
    .search-container {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      padding: 12px 18px;
      background: linear-gradient(145deg, #f8f9fa, #ffffff);
      border-radius: 12px;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
      border: 1px solid #e2e8f0;
      gap: 10px;
    }

    .search-form {
      display: flex;
      align-items: center;
      max-width: 320px;
      width: 100%;
      margin: 0;
    }

    .search-form input[type="text"] {
      flex-grow: 1;
      padding: 7px 14px;
      border: 2px solid #dde2e8;
      border-radius: 20px 0 0 20px;
      font-size: 13.5px;
      transition: all 0.2s ease;
      height: 38px;
      background: #ffffff;
    }

    .search-form input[type="text"]:focus {
      border-color: #3498db;
      box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
      outline: none;
    }

    .search-form button {
      background: linear-gradient(145deg, #3498db, #2980b9);
      color: white;
      border: none;
      padding: 7px 16px;
      border-radius: 0 20px 20px 0;
      cursor: pointer;
      font-size: 13.5px;
      font-weight: 600;
      transition: all 0.2s ease;
      height: 38px;
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .search-form button:hover {
      background: linear-gradient(145deg, #2980b9, #1f618d);
      box-shadow: 0 2px 6px rgba(41, 128, 185, 0.3);
    }

    /* Total Items Title */
    .total-title-green {
      color: #16a34a !important;
      font-size: 1.05rem;
      font-weight: 700;
      margin: 0;
      display: flex;
      align-items: center;
      gap: 6px;
    }

    /* Buttons */
    .btn-secondary {
      background: #6c757d;
      border-color: #6c757d;
      color: #ffffff;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
      padding: 7px 14px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .btn-secondary:hover {
      background: #5a6268;
      border-color: #545b62;
      color: #ffffff;
    }

    .btn-danger {
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
      padding: 7px 14px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    /* ================================================================= */
    /* ALL CATEGORIES OVERVIEW GRID & PRODUCT CARDS                       */
    /* ================================================================= */
    .category-overview-section {
      margin-bottom: 16px;
    }
    .category-grid-title {
      font-size: 0.88rem;
      font-weight: 700;
      color: #334155;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .scrap-cat-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
      gap: 8px;
    }
    .scrap-cat-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 8px 12px;
      text-decoration: none;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      transition: all 0.18s ease;
      cursor: pointer;
      box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }
    .scrap-cat-card:hover:not(.active-cat) {
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
      border-color: #cbd5e1;
      background: #f8fafc;
    }
    .scrap-cat-card.active-cat {
      background: #2563eb !important;
      border-color: #2563eb !important;
      color: #ffffff !important;
      box-shadow: 0 3px 10px rgba(37,99,235,0.25) !important;
    }
    .scrap-cat-card.active-cat .cat-icon-box {
      background: rgba(255, 255, 255, 0.2) !important;
      color: #ffffff !important;
    }
    .scrap-cat-card.active-cat .cat-card-name {
      color: #ffffff !important;
    }
    .scrap-cat-card.active-cat .cat-card-sub {
      color: rgba(255, 255, 255, 0.85) !important;
    }
    .scrap-cat-card.active-cat .cat-count-badge {
      background: rgba(255, 255, 255, 0.25) !important;
      color: #ffffff !important;
      border: 1px solid rgba(255, 255, 255, 0.35) !important;
    }
    .cat-icon-box {
      width: 32px;
      height: 32px;
      border-radius: 7px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 13px;
      flex-shrink: 0;
    }
    .cat-card-info {
      flex: 1;
      min-width: 0;
    }
    .cat-card-name {
      font-size: 12.5px;
      font-weight: 700;
      color: #1e293b;
      margin: 0;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .cat-card-sub {
      font-size: 10.5px;
      color: #64748b;
      margin: 0;
    }
    .cat-count-badge {
      font-size: 11px;
      font-weight: 800;
      padding: 2px 7px;
      border-radius: 12px;
      background: #f1f5f9;
      color: #475569;
      border: 1px solid #e2e8f0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 24px;
    }
    .cat-count-badge.has-items {
      background: #eff6ff;
      color: #2563eb;
      border-color: #bfdbfe;
    }

    /* Active Filter Banner */
    .filter-active-banner {
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      border-left: 4px solid #2563eb;
      border-radius: 8px;
      padding: 8px 14px;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 10px;
    }

    /* Table Container matching laptop.php */
    .table-container,
    .view-table-container,
    .edit-table-container {
      width: 100% !important;
      max-width: 100% !important;
      overflow-x: auto !important;
      overflow-y: auto !important;
      max-height: 78vh !important;
      border: 1px solid #edf2f7;
      border-radius: 12px;
      background: #ffffff;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      margin-bottom: 15px;
    }

    .table, .view-table, .edit-table {
      width: 100% !important;
      min-width: max-content !important;
      margin-bottom: 0 !important;
      border-collapse: separate !important;
      border-spacing: 0 !important;
      font-size: 0.82rem;
    }

    .table thead th, .view-table thead th, .edit-table thead th {
      position: sticky !important;
      top: 0 !important;
      z-index: 100 !important;
      background-color: #0f172a !important;
      background: #0f172a !important;
      color: #ffffff !important;
      font-size: 0.76rem !important;
      font-weight: 700 !important;
      text-transform: uppercase !important;
      letter-spacing: 0.4px !important;
      padding: 10px 14px !important;
      border-bottom: none !important;
      box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
      white-space: nowrap !important;
    }

    .table tbody td, .view-table tbody td, .edit-table tbody td {
      font-size: 0.81rem !important;
      padding: 9px 14px !important;
      vertical-align: middle !important;
      border-bottom: 1px solid #f1f5f9 !important;
      color: #334155 !important;
      white-space: nowrap !important;
      background: #ffffff;
    }

    .table tbody tr:hover td, .view-table tbody tr:hover td, .edit-table tbody tr:hover td {
      background-color: #f8fafc !important;
    }

    .edit-table input[type="text"], 
    .edit-table input[type="date"] {
      padding: 4px 8px !important;
      font-size: 0.78rem !important;
      border: 1px solid #cbd5e1 !important;
      border-radius: 5px !important;
      background: #ffffff !important;
      color: #0f172a !important;
      min-width: 120px;
    }
    .edit-table input[readonly] {
      background-color: #f1f5f9 !important;
      color: #64748b !important;
    }

    /* Scrollbars */
    ::-webkit-scrollbar {
      width: 9px !important;
      height: 9px !important;
    }
    ::-webkit-scrollbar-track {
      background: #f1f5f9 !important;
      border-radius: 4px;
    }
    ::-webkit-scrollbar-thumb {
      background-color: #5a6268 !important;
      border-radius: 4px;
    }
  </style>
  <link rel="stylesheet" href="css/scrap_workspace.css?v=<?= time() ?>">

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const historyModal = document.getElementById('historyModal');
      if (historyModal) {
        const modalHistoryContent = document.getElementById('modalHistoryContent');
        historyModal.addEventListener('show.bs.modal', function(event) {
          const button = event.relatedTarget;
          const history = button.getAttribute('data-history');
          if (!history || history.trim() === '') {
            modalHistoryContent.innerHTML = '<span class="text-muted">No Hardware item changed yet</span>';
          } else {
            modalHistoryContent.innerHTML = history.replace(/\n/g, '<br>');
          }
        });
      }
    });

    function downloadCSV() {
      const category = "<?= htmlspecialchars($category) ?>";
      const shortCode = "<?= htmlspecialchars($short_code) ?>";
      const searchQuery = "<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>";
      let url = `download_csv.php?category=${category}&short_code=${shortCode}`;
      if (searchQuery) {
        url += `&search=${encodeURIComponent(searchQuery)}`;
      }
      window.location.href = url;
    }

    function confirmDelete(purbaniSerialNo, uniqueCode) {
      if (confirm('Are you sure you want to delete this scrap item?')) {
        const urlParams = new URLSearchParams(window.location.search);
        const company = urlParams.get('company') || '<?= htmlspecialchars($company_code) ?>';
        const category = urlParams.get('category') || '<?= htmlspecialchars($category) ?>';
        const deleteUrl = `scrap.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&unique_code=${encodeURIComponent(uniqueCode)}&delete=true`;
        window.location.href = deleteUrl;
      }
    }

    function confirmDeleteAll() {
      if (confirm('WARNING: Are you sure you want to delete ALL scrap items for this company?')) {
        window.location.href = `scrap.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&delete_all=true`;
      }
    }
  </script>
</head>

<body class="<?= $action === 'view' ? 'scrap-workspace' : '' ?>">
  <div class="container py-2">
    <?php include 'toast.php'; ?>

    <?php if ($action == 'view'): ?>
      <?php
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : 'scrap';
      $table_name = strtolower($category);

      $records_per_page = 20;
      $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
      $offset = ($page - 1) * $records_per_page;

      $columnLabels = asset_column_labels($pdo, $table_name, $company_code);
      $search = isset($_GET['search']) ? trim($_GET['search']) : '';
      $selected_cat_key = isset($_GET['selected_cat']) ? trim($_GET['selected_cat']) : (isset($_GET['unique_code']) ? trim($_GET['unique_code']) : 'all');

      // 1. Fetch Real-time dynamic counts per unique_code for the current company
      $raw_counts = [];
      $grand_total_company_scrap = 0;
      try {
          $where_company_c = !empty($company_code) ? "WHERE (company_code = :cc OR location = :cc)" : "";
          $stmt_cats = $pdo->prepare("SELECT unique_code, COUNT(*) as cnt FROM $table_name $where_company_c GROUP BY unique_code ORDER BY cnt DESC");
          if (!empty($company_code)) {
              $stmt_cats->execute([':cc' => $company_code]);
          } else {
              $stmt_cats->execute();
          }
          while ($row_c = $stmt_cats->fetch(PDO::FETCH_ASSOC)) {
              $code_k = !empty($row_c['unique_code']) ? strtoupper(trim($row_c['unique_code'])) : 'OTH';
              $cnt_val = (int)$row_c['cnt'];
              $grand_total_company_scrap += $cnt_val;
              $raw_counts[$code_k] = $cnt_val;
          }
      } catch (Exception $e) {}

      // Calculate counts for each defined product category
      foreach ($defined_categories as $key => &$cat_info) {
          if ($key === 'all') {
              $cat_info['count'] = $grand_total_company_scrap;
          } else {
              $sum = 0;
              foreach ($cat_info['codes'] as $c) {
                  $sum += (int)($raw_counts[$c] ?? 0);
              }
              $cat_info['count'] = $sum;
          }
      }
      unset($cat_info);

      // Find matching codes for the active category filter
      $filter_codes = [];
      $active_category_name = 'All Categories';
      if (!empty($selected_cat_key) && $selected_cat_key !== 'all') {
          if (isset($defined_categories[$selected_cat_key])) {
              $filter_codes = $defined_categories[$selected_cat_key]['codes'];
              $active_category_name = $defined_categories[$selected_cat_key]['name'];
          } else {
              // Direct unique_code fallback
              $filter_codes = [$selected_cat_key];
              $active_category_name = $selected_cat_key;
              foreach ($defined_categories as $d_cat) {
                  if (in_array($selected_cat_key, $d_cat['codes'])) {
                      $active_category_name = $d_cat['name'];
                      break;
                  }
              }
          }
      }

      // 2. Build WHERE conditions for counting and fetching
      $where_conditions = [];
      $params = [];

      if (!empty($company_code)) {
          $where_conditions[] = "(company_code = :company_code OR location = :company_code)";
          $params[':company_code'] = $company_code;
      }

      if (!empty($search)) {
          $employeeSearch = asset_employee_search($search, $params, $company_code);
          $where_conditions[] = "(serial_no LIKE :search OR purbani_serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search_like OR $employeeSearch)";
          $params[':search'] = "%$search%";
          $params[':search_like'] = "%$search%";
      }

      if (!empty($filter_codes)) {
          $in_placeholders = [];
          foreach ($filter_codes as $idx => $fc) {
              $ph = ":fc_" . $idx;
              $in_placeholders[] = $ph;
              $params[$ph] = $fc;
          }
          $where_conditions[] = "unique_code IN (" . implode(", ", $in_placeholders) . ")";
      }

      $where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";

      // 3. Total items count based on current filter
      $count_sql = "SELECT COUNT(*) AS total FROM $table_name $where_clause";
      $total_items_stmt = $pdo->prepare($count_sql);
      foreach ($params as $k => $v) {
          $total_items_stmt->bindValue($k, $v, PDO::PARAM_STR);
      }
      $total_items_stmt->execute();
      $total_items = (int)$total_items_stmt->fetchColumn();
      $total_pages = max(1, (int)ceil($total_items / $records_per_page));

      // 4. Fetch paginated records
      $fetch_sql = "SELECT * FROM $table_name $where_clause ORDER BY serial_no ASC LIMIT :offset, :limit";
      $stmt = $pdo->prepare($fetch_sql);
      foreach ($params as $k => $v) {
          $stmt->bindValue($k, $v, PDO::PARAM_STR);
      }
      $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int)$records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      ?>

      <header class="scrap-workspace-heading">
        <div class="scrap-heading-icon"><i class="fas fa-recycle" aria-hidden="true"></i></div>
        <div><span class="scrap-eyebrow">ASSET LIFECYCLE</span><h1>Scrap Item</h1></div>
        <div class="scrap-head-total"><strong><?=$grand_total_company_scrap?></strong><span>Total scrap assets</span></div>
      </header>
      <div class="scrap-register-layout">
      <aside class="scrap-category-panel" aria-label="Scrap categories">
      <!-- 2. Interactive Product Category Cards Grid (Real-Time Scrapped Quantities & Click-to-Filter) -->
      <div class="category-overview-section">
        <div class="category-grid-title">
          <span><i class="fas fa-cubes text-primary me-1"></i> Browse by category</span>
        </div>
        <div class="scrap-cat-grid">
          <?php foreach ($defined_categories as $ck => $cv):
              $is_card_active = ($selected_cat_key === $ck) || (empty($selected_cat_key) && $ck === 'all');
              $has_scrap = ($cv['count'] > 0);
              $card_url = "scrap.php?action=view&company=" . urlencode($company_code) . "&category=" . urlencode($category) . "&selected_cat=" . urlencode($ck) . (!empty($search) ? "&search=" . urlencode($search) : "");
          ?>
            <a href="<?= htmlspecialchars($card_url) ?>" class="scrap-cat-card <?= $is_card_active ? 'active-cat' : '' ?>" title="Click to filter <?= htmlspecialchars($cv['name']) ?> scrap history">
              <div class="cat-icon-box" style="background: <?= $cv['color'] ?>18; color: <?= $cv['color'] ?>;">
                <i class="<?= $cv['icon'] ?>"></i>
              </div>
              <div class="cat-card-info">
                <div class="cat-card-name"><?= htmlspecialchars($cv['name']) ?></div>
                <div class="cat-card-sub"><?= $has_scrap ? $cv['count'] . ' in scrap' : '0 in scrap' ?></div>
              </div>
              <div class="cat-count-badge <?= $has_scrap ? 'has-items' : '' ?>">
                <?= $cv['count'] ?>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      </aside>
      <section class="scrap-record-panel" aria-label="Scrap records">
      <div class="scrap-record-title"><div><h2><?=htmlspecialchars($active_category_name)?></h2><span><?=$total_items?> matching records</span></div><span class="scrap-company-label"><?=htmlspecialchars($company_code)?></span></div>
      <!-- 1. Search Container & Toolbar matching laptop.php & desktop_pc.php -->
      <div class="search-container search-container-modern">
        <!-- Search Input Form -->
        <form class="search-form" action="scrap.php" method="GET">
          <input type="text" placeholder="Asset or employee name / ID" name="search" value="<?= htmlspecialchars($search) ?>">
          <input type="hidden" name="action" value="view">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <?php if (!empty($selected_cat_key) && $selected_cat_key !== 'all'): ?>
            <input type="hidden" name="selected_cat" value="<?= htmlspecialchars($selected_cat_key) ?>">
          <?php endif; ?>
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>

        <!-- Total Count Display -->
        <h3 class="total-title-green">
          Total <?= htmlspecialchars($active_category_name) ?> for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?>
        </h3>

        <!-- Action Buttons -->
        <div class="d-flex align-items-center gap-2">
          <?php if (!empty($search) || ($selected_cat_key !== 'all' && !empty($selected_cat_key))): ?>
            <a href="scrap.php?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" class="btn btn-outline-secondary btn-sm" title="Clear all filters">
              <i class="fas fa-times"></i> Clear Filter
            </a>
          <?php endif; ?>
          <?php if ($total_items > 0): ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="confirmDeleteAll()">
              <i class="fa fa-trash-alt"></i> Delete All
            </button>
          <?php endif; ?>
          <button type="button" class="btn btn-secondary btn-sm" onclick="downloadCSV()">
            <i class="fa fa-file-csv"></i> Save as CSV
          </button>
        </div>
      </div>

      <!-- 3. Active Category Banner (If Filtered) -->
      <?php if (!empty($selected_cat_key) && $selected_cat_key !== 'all'): ?>
        <div class="filter-active-banner">
          <div>
            <span class="fw-bold text-dark"><i class="fas fa-filter text-primary me-1"></i> Showing Scrap History for:</span>
            <span class="badge bg-primary px-2.5 py-1.5 ms-1"><?= htmlspecialchars($active_category_name) ?></span>
            <span class="text-muted ms-2" style="font-size:0.78rem;">(Found <?= $total_items ?> <?= $total_items === 1 ? 'item' : 'items' ?> in scrap)</span>
          </div>
          <a href="scrap.php?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" class="btn btn-sm btn-outline-primary" style="font-size:0.76rem; padding:3px 9px;">
            <i class="fas fa-layer-group me-1"></i> Show All Categories (<?= $grand_total_company_scrap ?>)
          </a>
        </div>
      <?php endif; ?>

      <!-- 4. Detailed Scrap History Table Section -->
      <div class="table-container view-table-container">
        <table class="table table-hover align-middle" id="data-table">
          <thead>
            <tr>
              <th data-asset-field="company_code"><?= asset_column_label_html($columnLabels, 'company_code', 'Company Code') ?></th>
              <th data-asset-field="unique_code"><?= asset_column_label_html($columnLabels, 'unique_code', 'Category') ?></th>
              <th data-asset-field="serial_no"><?= asset_column_label_html($columnLabels, 'serial_no', 'Serial No') ?></th>
              <th data-asset-field="purbani_serial_number"><?= asset_column_label_html($columnLabels, 'purbani_serial_number', 'Purbani Serial No') ?></th>
              <th data-asset-field="item_name"><?= asset_column_label_html($columnLabels, 'item_name', 'Item Name') ?></th>
              <th data-asset-field="brand_model"><?= asset_column_label_html($columnLabels, 'brand_model', 'Brand Model') ?></th>
              <th data-asset-field="specification"><?= asset_column_label_html($columnLabels, 'specification', 'Specification') ?></th>
              <th data-asset-field="purchase_date"><?= asset_column_label_html($columnLabels, 'purchase_date', 'Purchase Date') ?></th>
              <th data-asset-field="warranty_period"><?= asset_column_label_html($columnLabels, 'warranty_period', 'Warranty Period') ?></th>
              <th data-asset-field="present_condition"><?= asset_column_label_html($columnLabels, 'present_condition', 'Present Condition') ?></th>
              <th data-asset-field="comments"><?= asset_column_label_html($columnLabels, 'comments', 'Comments') ?></th>
              <th data-asset-field="prd_serial_number"><?= asset_column_label_html($columnLabels, 'prd_serial_number', 'PRD Serial Number') ?></th>
              <th data-asset-field="used_for"><?= asset_column_label_html($columnLabels, 'used_for', 'Used For') ?></th>
              <th data-asset-field="installed_location"><?= asset_column_label_html($columnLabels, 'installed_location', 'Installed Location') ?></th>
              <th data-asset-field="purchase_from"><?= asset_column_label_html($columnLabels, 'purchase_from', 'Purchase From') ?></th>
              <th data-asset-field="purchase_from_vendor"><?= asset_column_label_html($columnLabels, 'purchase_from_vendor', 'Purchase From Vendor') ?></th>
              <th data-asset-field="processor"><?= asset_column_label_html($columnLabels, 'processor', 'Processor') ?></th>
              <th data-asset-field="ram"><?= asset_column_label_html($columnLabels, 'ram', 'RAM') ?></th>
              <th data-asset-field="nv"><?= asset_column_label_html($columnLabels, 'nv', 'NVMe') ?></th>
              <th data-asset-field="ssd"><?= asset_column_label_html($columnLabels, 'ssd', 'SSD') ?></th>
              <th data-asset-field="hdd"><?= asset_column_label_html($columnLabels, 'hdd', 'HDD') ?></th>
              <th data-asset-field="display_size"><?= asset_column_label_html($columnLabels, 'display_size', 'Display Size') ?></th>
              <th data-asset-field="existing_user"><?= asset_column_label_html($columnLabels, 'existing_user', 'Existing User') ?></th>
              <th data-asset-field="existing_user_id"><?= asset_column_label_html($columnLabels, 'existing_user_id', 'Existing User ID') ?></th>
              <th data-asset-field="existing_user_designation"><?= asset_column_label_html($columnLabels, 'existing_user_designation', 'Existing User Designation') ?></th>
              <th data-asset-field="existing_dept"><?= asset_column_label_html($columnLabels, 'existing_dept', 'Existing Dept') ?></th>
              <th data-asset-field="existing_company"><?= asset_column_label_html($columnLabels, 'existing_company', 'Existing Company') ?></th>
              <th data-asset-field="purchased_for_user"><?= asset_column_label_html($columnLabels, 'purchased_for_user', 'Purchased For User') ?></th>
              <th data-asset-field="purchased_for_user_designation"><?= asset_column_label_html($columnLabels, 'purchased_for_user_designation', 'Purchased For User Designation') ?></th>
              <th data-asset-field="purchased_for_user_id"><?= asset_column_label_html($columnLabels, 'purchased_for_user_id', 'Purchased For User ID') ?></th>
              <th data-asset-field="replacement_warranty"><?= asset_column_label_html($columnLabels, 'replacement_warranty', 'Replacement Warranty') ?></th>
              <th data-asset-field="service_warranty"><?= asset_column_label_html($columnLabels, 'service_warranty', 'Service Warranty') ?></th>
              <th data-asset-field="servicing_date"><?= asset_column_label_html($columnLabels, 'servicing_date', 'Servicing Date') ?></th>
              <th data-asset-field="h_w_replace_history"><?= asset_column_label_html($columnLabels, 'h_w_replace_history', 'H/W Replace History') ?></th>
              <th data-asset-field="motherboard"><?= asset_column_label_html($columnLabels, 'motherboard', 'Motherboard') ?></th>
              <th data-asset-field="existing_user_name"><?= asset_column_label_html($columnLabels, 'existing_user_name', 'Existing User Name') ?></th>
              <th data-asset-field="purchased_for_dept"><?= asset_column_label_html($columnLabels, 'purchased_for_dept', 'Purchased For Dept') ?></th>
              <th data-asset-field="type"><?= asset_column_label_html($columnLabels, 'type', 'Type') ?></th>
              <th data-asset-field="color_bw"><?= asset_column_label_html($columnLabels, 'color_bw', 'Color/BW') ?></th>
              <th data-asset-field="toner_cartiage"><?= asset_column_label_html($columnLabels, 'toner_cartiage', 'Toner Cartridge') ?></th>
              <th data-asset-field="purchase_for"><?= asset_column_label_html($columnLabels, 'purchase_for', 'Purchase For') ?></th>
              <th data-asset-field="mode"><?= asset_column_label_html($columnLabels, 'mode', 'Mode') ?></th>
              <th data-asset-field="quantity"><?= asset_column_label_html($columnLabels, 'quantity', 'Quantity') ?></th>
              <th data-asset-field="assign_date"><?= asset_column_label_html($columnLabels, 'assign_date', 'Assign Date') ?></th>
              <th data-asset-field="user_id"><?= asset_column_label_html($columnLabels, 'user_id', 'User ID') ?></th>
              <th data-asset-field="user_designation"><?= asset_column_label_html($columnLabels, 'user_designation', 'User Designation') ?></th>
              <th data-asset-field="user_dept"><?= asset_column_label_html($columnLabels, 'user_dept', 'User Dept') ?></th>
              <th data-asset-field="emp_id"><?= asset_column_label_html($columnLabels, 'emp_id', 'Emp ID') ?></th>
              <th data-asset-field="scrapped_by">Scrapped By</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($items)): ?>
              <tr>
                <td colspan="49" class="text-center py-4 text-muted">
                  <i class="fas fa-inbox fa-2x d-block mb-2 text-secondary"></i>
                  No scrap records found for <strong><?= htmlspecialchars($active_category_name) ?></strong> in Company: <strong><?= htmlspecialchars($company_code) ?></strong>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($items as $item): 
                  $u_code = $item['unique_code'] ?? '';
                  $badge_label = $u_code;
                  foreach ($defined_categories as $dc) {
                      if (in_array($u_code, $dc['codes'])) {
                          $badge_label = $dc['name'];
                          break;
                      }
                  }
              ?>
                <tr>
                  <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
                  <td><span class="badge bg-secondary-subtle text-secondary border"><?= htmlspecialchars($badge_label) ?></span></td>
                  <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                  <td><strong><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></strong></td>
                  <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['specification'] ?? '') ?></td>
                  <td><?= !empty($item['purchase_date']) ? htmlspecialchars(fmt_date($item['purchase_date'])) : '' ?></td>
                  <td><?= htmlspecialchars($item['warranty_period'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['present_condition'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['comments'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['prd_serial_number'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['used_for'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['installed_location'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_from'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_from_vendor'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['processor'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['ram'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['nv'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['ssd'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['hdd'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['display_size'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_user'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_user_id'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_user_designation'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_dept'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_company'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchased_for_user'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchased_for_user_designation'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchased_for_user_id'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['replacement_warranty'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['service_warranty'] ?? '') ?></td>
                  <td><?= !empty($item['servicing_date']) ? htmlspecialchars(fmt_date($item['servicing_date'])) : '' ?></td>
                  <td>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? htmlspecialchars($item['h_w_replace_history']) : '' ?>">
                      <i class="fas fa-history"></i> History
                    </button>
                  </td>
                  <td><?= htmlspecialchars($item['motherboard'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_user_name'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchased_for_dept'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['type'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['color_bw'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['toner_cartiage'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_for'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['mode'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['quantity'] ?? '') ?></td>
                  <td><?= !empty($item['assign_date']) ? htmlspecialchars(fmt_date($item['assign_date'])) : '' ?></td>
                  <td><?= htmlspecialchars($item['user_id'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['user_designation'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['user_dept'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['emp_id'] ?? '') ?></td>
                  <td><?= htmlspecialchars(inventory_format_operator(['emp_id' => $item['scrapped_by'] ?? '', 'name' => $item['scrapped_by_name'] ?? ''])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination Controls -->
      <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-2">
          <ul class="pagination pagination-sm justify-content-center">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&selected_cat=<?= urlencode($selected_cat_key) ?>" aria-label="Previous">
                <span aria-hidden="true">&laquo;</span>
              </a>
            </li>

            <?php
            $visible_pages = 5;
            $start = max(1, $page - 2);
            $end = min($total_pages, $start + $visible_pages - 1);
            if ($end - $start < 4) {
                $start = max(1, $end - 4);
            }

            if ($start > 1) {
              echo '<li class="page-item"><a class="page-link" href="?action=view&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=1&search=' . urlencode($search) . '&selected_cat=' . urlencode($selected_cat_key) . '">1</a></li>';
              if ($start > 2) {
                echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
              }
            }

            for ($i = $start; $i <= $end; $i++): ?>
              <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>&selected_cat=<?= urlencode($selected_cat_key) ?>"><?= $i ?></a>
              </li>
            <?php endfor;

            if ($end < $total_pages) {
              if ($end < $total_pages - 1) {
                echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
              }
              echo '<li class="page-item"><a class="page-link" href="?action=view&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=' . $total_pages . '&search=' . urlencode($search) . '&selected_cat=' . urlencode($selected_cat_key) . '">' . $total_pages . '</a></li>';
            }
            ?>

            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&selected_cat=<?= urlencode($selected_cat_key) ?>" aria-label="Next">
                <span aria-hidden="true">&raquo;</span>
              </a>
            </li>
          </ul>
        </nav>
      <?php endif; ?>

      <footer class="scrap-record-footer"><span>Showing <?=count($items)?' '.($offset+1).'–'.($offset+count($items)):'0'?> of <?=$total_items?> records</span><span><i class="fas fa-arrows-alt-h" aria-hidden="true"></i> Scroll across to see all asset fields</span></footer>
      </section>
      </div>
      <!-- History Modal -->
      <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
        <div class="modal-dialog">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="historyModalLabel"><i class="fas fa-history text-primary me-2"></i>Hardware Replace History</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="modalHistoryContent">
              <!-- Dynamically populated -->
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($action == 'edit'): ?>

      <?php
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : 'scrap';
      $table_name = strtolower($category);

      $records_per_page = 20;
      $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
      $offset = ($page - 1) * $records_per_page;

      $search = isset($_GET['search']) ? trim($_GET['search']) : '';

      $where_conditions = [];
      $params = [];

      if (!empty($company_code)) {
          $where_conditions[] = "(company_code = :company_code OR location = :company_code)";
          $params[':company_code'] = $company_code;
      }

      if (!empty($search)) {
          $where_conditions[] = "(serial_no LIKE :search OR purbani_serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search_like)";
          $params[':search'] = "%$search%";
          $params[':search_like'] = "%$search%";
      }

      $where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";

      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name $where_clause");
      foreach ($params as $k => $v) {
          $total_items_stmt->bindValue($k, $v, PDO::PARAM_STR);
      }
      $total_items_stmt->execute();
      $total_items = (int)$total_items_stmt->fetchColumn();
      $total_pages = max(1, (int)ceil($total_items / $records_per_page));

      $query = "SELECT * FROM $table_name $where_clause ORDER BY serial_no ASC LIMIT :offset, :limit";
      $stmt = $pdo->prepare($query);
      foreach ($params as $k => $v) {
          $stmt->bindValue($k, $v, PDO::PARAM_STR);
      }
      $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int)$records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      ?>

      <!-- Search Container matching other pages -->
      <div class="search-container search-container-modern">
        <form class="search-form" action="scrap.php" method="GET">
          <input type="text" placeholder="Search by Serial / PRD / Brand..." name="search" value="<?= htmlspecialchars($search) ?>">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>

        <h3 class="total-title-green">
          Total Scrap (Edit) for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?>
        </h3>

        <div class="d-flex align-items-center gap-2">
          <?php if (!empty($search)): ?>
            <a href="scrap.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" class="btn btn-outline-secondary btn-sm">
              <i class="fas fa-times"></i> Clear Filter
            </a>
          <?php endif; ?>
          <?php
          $columnLabels = asset_column_labels($pdo, $table_name, $company_code);
          $renameColumns = asset_edit_column_fields('scrap');
          $renameCustomColumns = [];
          include __DIR__ . '/partials/rename_asset_column.php';
          ?>
          <?php if ($total_items > 0): ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="confirmDeleteAll()">
              <i class="fa fa-trash-alt"></i> Delete All
            </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Table Section -->
      <div class="edit-table-container view-table-container">
        <table class="edit-table table table-hover align-middle">
          <thead>
            <tr>
              <th data-asset-field="company_code"><?= asset_column_label_html($columnLabels, 'company_code', 'Company Code') ?></th>
              <th data-asset-field="unique_code"><?= asset_column_label_html($columnLabels, 'unique_code', 'Unique Code') ?></th>
              <th data-asset-field="serial_no"><?= asset_column_label_html($columnLabels, 'serial_no', 'Serial No') ?></th>
              <th data-asset-field="purbani_serial_number"><?= asset_column_label_html($columnLabels, 'purbani_serial_number', 'Purbani Serial No') ?></th>
              <th data-asset-field="item_name"><?= asset_column_label_html($columnLabels, 'item_name', 'Item Name') ?></th>
              <th data-asset-field="brand_model"><?= asset_column_label_html($columnLabels, 'brand_model', 'Brand Model') ?></th>
              <th data-asset-field="specification"><?= asset_column_label_html($columnLabels, 'specification', 'Specification') ?></th>
              <th data-asset-field="purchase_date"><?= asset_column_label_html($columnLabels, 'purchase_date', 'Purchase Date') ?></th>
              <th data-asset-field="warranty_period"><?= asset_column_label_html($columnLabels, 'warranty_period', 'Warranty Period') ?></th>
              <th data-asset-field="present_condition"><?= asset_column_label_html($columnLabels, 'present_condition', 'Present Condition') ?></th>
              <th data-asset-field="comments"><?= asset_column_label_html($columnLabels, 'comments', 'Comments') ?></th>
              <th data-asset-field="prd_serial_number"><?= asset_column_label_html($columnLabels, 'prd_serial_number', 'PRD Serial Number') ?></th>
              <th data-asset-field="used_for"><?= asset_column_label_html($columnLabels, 'used_for', 'Used For') ?></th>
              <th data-asset-field="installed_location"><?= asset_column_label_html($columnLabels, 'installed_location', 'Installed Location') ?></th>
              <th data-asset-field="purchase_from"><?= asset_column_label_html($columnLabels, 'purchase_from', 'Purchase From') ?></th>
              <th data-asset-field="purchase_from_vendor"><?= asset_column_label_html($columnLabels, 'purchase_from_vendor', 'Purchase From Vendor') ?></th>
              <th data-asset-field="processor"><?= asset_column_label_html($columnLabels, 'processor', 'Processor') ?></th>
              <th data-asset-field="ram"><?= asset_column_label_html($columnLabels, 'ram', 'RAM') ?></th>
              <th data-asset-field="nv"><?= asset_column_label_html($columnLabels, 'nv', 'NVMe') ?></th>
              <th data-asset-field="ssd"><?= asset_column_label_html($columnLabels, 'ssd', 'SSD') ?></th>
              <th data-asset-field="hdd"><?= asset_column_label_html($columnLabels, 'hdd', 'HDD') ?></th>
              <th data-asset-field="display_size"><?= asset_column_label_html($columnLabels, 'display_size', 'Display Size') ?></th>
              <th data-asset-field="existing_user"><?= asset_column_label_html($columnLabels, 'existing_user', 'Existing User') ?></th>
              <th data-asset-field="existing_user_id"><?= asset_column_label_html($columnLabels, 'existing_user_id', 'Existing User ID') ?></th>
              <th data-asset-field="existing_user_designation"><?= asset_column_label_html($columnLabels, 'existing_user_designation', 'Existing User Designation') ?></th>
              <th data-asset-field="existing_dept"><?= asset_column_label_html($columnLabels, 'existing_dept', 'Existing Dept') ?></th>
              <th data-asset-field="existing_company"><?= asset_column_label_html($columnLabels, 'existing_company', 'Existing Company') ?></th>
              <th data-asset-field="purchased_for_user"><?= asset_column_label_html($columnLabels, 'purchased_for_user', 'Purchased For User') ?></th>
              <th data-asset-field="purchased_for_user_designation"><?= asset_column_label_html($columnLabels, 'purchased_for_user_designation', 'Purchased For User Designation') ?></th>
              <th data-asset-field="purchased_for_user_id"><?= asset_column_label_html($columnLabels, 'purchased_for_user_id', 'Purchased For User ID') ?></th>
              <th data-asset-field="replacement_warranty"><?= asset_column_label_html($columnLabels, 'replacement_warranty', 'Replacement Warranty') ?></th>
              <th data-asset-field="service_warranty"><?= asset_column_label_html($columnLabels, 'service_warranty', 'Service Warranty') ?></th>
              <th data-asset-field="servicing_date"><?= asset_column_label_html($columnLabels, 'servicing_date', 'Servicing Date') ?></th>
              <th data-asset-field="h_w_replace_history"><?= asset_column_label_html($columnLabels, 'h_w_replace_history', 'H/W Replace History') ?></th>
              <th data-asset-field="motherboard"><?= asset_column_label_html($columnLabels, 'motherboard', 'Motherboard') ?></th>
              <th data-asset-field="existing_user_name"><?= asset_column_label_html($columnLabels, 'existing_user_name', 'Existing User Name') ?></th>
              <th data-asset-field="purchased_for_dept"><?= asset_column_label_html($columnLabels, 'purchased_for_dept', 'Purchased For Dept') ?></th>
              <th data-asset-field="type"><?= asset_column_label_html($columnLabels, 'type', 'Type') ?></th>
              <th data-asset-field="color_bw"><?= asset_column_label_html($columnLabels, 'color_bw', 'Color/BW') ?></th>
              <th data-asset-field="toner_cartiage"><?= asset_column_label_html($columnLabels, 'toner_cartiage', 'Toner Cartridge') ?></th>
              <th data-asset-field="purchase_for"><?= asset_column_label_html($columnLabels, 'purchase_for', 'Purchase For') ?></th>
              <th data-asset-field="mode"><?= asset_column_label_html($columnLabels, 'mode', 'Mode') ?></th>
              <th data-asset-field="quantity"><?= asset_column_label_html($columnLabels, 'quantity', 'Quantity') ?></th>
              <th data-asset-field="assign_date"><?= asset_column_label_html($columnLabels, 'assign_date', 'Assign Date') ?></th>
              <th data-asset-field="user_id"><?= asset_column_label_html($columnLabels, 'user_id', 'User ID') ?></th>
              <th data-asset-field="user_designation"><?= asset_column_label_html($columnLabels, 'user_designation', 'User Designation') ?></th>
              <th data-asset-field="user_dept"><?= asset_column_label_html($columnLabels, 'user_dept', 'User Dept') ?></th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($items)): ?>
              <tr>
                <td colspan="48" class="text-center py-4 text-muted">
                  <i class="fas fa-inbox fa-2x d-block mb-2 text-secondary"></i>
                  No scrap records available to edit for Company: <strong><?= htmlspecialchars($company_code) ?></strong>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($items as $item): ?>
                <tr>
                  <form action="scrap.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
                    <td><input type="text" name="company_code" value="<?= htmlspecialchars($item['company_code'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="unique_code" value="<?= htmlspecialchars($item['unique_code'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="serial_no" value="<?= htmlspecialchars($item['serial_no'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="purbani_serial_number" value="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="item_name" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>"></td>
                    <td><input type="text" name="brand_model" value="<?= htmlspecialchars($item['brand_model'] ?? '') ?>"></td>
                    <td><input type="text" name="specification" value="<?= htmlspecialchars($item['specification'] ?? '') ?>"></td>
                    <td><input type="date" name="purchase_date" value="<?= htmlspecialchars($item['purchase_date'] ?? '') ?>"></td>
                    <td><input type="text" name="warranty_period" value="<?= htmlspecialchars($item['warranty_period'] ?? '') ?>"></td>
                    <td><input type="text" name="present_condition" value="<?= htmlspecialchars($item['present_condition'] ?? '') ?>"></td>
                    <td><input type="text" name="comments" value="<?= htmlspecialchars($item['comments'] ?? '') ?>"></td>
                    <td><input type="text" name="prd_serial_number" value="<?= htmlspecialchars($item['prd_serial_number'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="used_for" value="<?= htmlspecialchars($item['used_for'] ?? '') ?>"></td>
                    <td><input type="text" name="installed_location" value="<?= htmlspecialchars($item['installed_location'] ?? '') ?>"></td>
                    <td><input type="text" name="purchase_from" value="<?= htmlspecialchars($item['purchase_from'] ?? '') ?>"></td>
                    <td><input type="text" name="purchase_from_vendor" value="<?= htmlspecialchars($item['purchase_from_vendor'] ?? '') ?>"></td>
                    <td><input type="text" name="processor" value="<?= htmlspecialchars($item['processor'] ?? '') ?>"></td>
                    <td><input type="text" name="ram" value="<?= htmlspecialchars($item['ram'] ?? '') ?>"></td>
                    <td><input type="text" name="nv" value="<?= htmlspecialchars($item['nv'] ?? '') ?>"></td>
                    <td><input type="text" name="ssd" value="<?= htmlspecialchars($item['ssd'] ?? '') ?>"></td>
                    <td><input type="text" name="hdd" value="<?= htmlspecialchars($item['hdd'] ?? '') ?>"></td>
                    <td><input type="text" name="display_size" value="<?= htmlspecialchars($item['display_size'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_user" value="<?= htmlspecialchars($item['existing_user'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_user_id" value="<?= htmlspecialchars($item['existing_user_id'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_user_designation" value="<?= htmlspecialchars($item['existing_user_designation'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_dept" value="<?= htmlspecialchars($item['existing_dept'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_company" value="<?= htmlspecialchars($item['existing_company'] ?? '') ?>"></td>
                    <td><input type="text" name="purchased_for_user" value="<?= htmlspecialchars($item['purchased_for_user'] ?? '') ?>"></td>
                    <td><input type="text" name="purchased_for_user_designation" value="<?= htmlspecialchars($item['purchased_for_user_designation'] ?? '') ?>"></td>
                    <td><input type="text" name="purchased_for_user_id" value="<?= htmlspecialchars($item['purchased_for_user_id'] ?? '') ?>"></td>
                    <td><input type="text" name="replacement_warranty" value="<?= htmlspecialchars($item['replacement_warranty'] ?? '') ?>"></td>
                    <td><input type="text" name="service_warranty" value="<?= htmlspecialchars($item['service_warranty'] ?? '') ?>"></td>
                    <td><input type="text" name="servicing_date" value="<?= htmlspecialchars($item['servicing_date'] ?? '') ?>"></td>
                    <td><input type="text" name="h_w_replace_history" value="<?= htmlspecialchars($item['h_w_replace_history'] ?? '') ?>" readonly></td>
                    <td><input type="text" name="motherboard" value="<?= htmlspecialchars($item['motherboard'] ?? '') ?>"></td>
                    <td><input type="text" name="existing_user_name" value="<?= htmlspecialchars($item['existing_user_name'] ?? '') ?>"></td>
                    <td><input type="text" name="purchased_for_dept" value="<?= htmlspecialchars($item['purchased_for_dept'] ?? '') ?>"></td>
                    <td><input type="text" name="type" value="<?= htmlspecialchars($item['type'] ?? '') ?>"></td>
                    <td><input type="text" name="color_bw" value="<?= htmlspecialchars($item['color_bw'] ?? '') ?>"></td>
                    <td><input type="text" name="toner_cartiage" value="<?= htmlspecialchars($item['toner_cartiage'] ?? '') ?>"></td>
                    <td><input type="text" name="purchase_for" value="<?= htmlspecialchars($item['purchase_for'] ?? '') ?>"></td>
                    <td><input type="text" name="mode" value="<?= htmlspecialchars($item['mode'] ?? '') ?>"></td>
                    <td><input type="text" name="quantity" value="<?= htmlspecialchars($item['quantity'] ?? '') ?>"></td>
                    <td><input type="date" name="assign_date" value="<?= htmlspecialchars($item['assign_date'] ?? '') ?>"></td>
                    <td><input type="text" name="user_id" value="<?= htmlspecialchars($item['user_id'] ?? '') ?>"></td>
                    <td><input type="text" name="user_designation" value="<?= htmlspecialchars($item['user_designation'] ?? '') ?>"></td>
                    <td><input type="text" name="user_dept" value="<?= htmlspecialchars($item['user_dept'] ?? '') ?>"></td>
                    <td>
                      <div class="btn-group btn-group-sm">
                        <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save"></i> Save</button>
                        <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')"><i class="fas fa-trash"></i></button>
                      </div>
                    </td>
                  </form>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination Controls -->
      <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-2">
          <ul class="pagination pagination-sm justify-content-center">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
                <span aria-hidden="true">&laquo;</span>
              </a>
            </li>

            <?php
            $visible_pages = 5;
            $start = max(1, $page - 2);
            $end = min($total_pages, $start + $visible_pages - 1);
            if ($end - $start < 4) {
                $start = max(1, $end - 4);
            }

            if ($start > 1) {
              echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=1&search=' . urlencode($search) . '">1</a></li>';
              if ($start > 2) {
                echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
              }
            }

            for ($i = $start; $i <= $end; $i++): ?>
              <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
              </li>
            <?php endfor;

            if ($end < $total_pages) {
              if ($end < $total_pages - 1) {
                echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
              }
              echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
            }
            ?>

            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
                <span aria-hidden="true">&raquo;</span>
              </a>
            </li>
          </ul>
        </nav>
      <?php endif; ?>

    <?php endif; ?>
  </div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<?php include 'asset_profiles_view.php'; ?>
</body>
</html>
