<?php
session_start();

if (isset($_GET['action']) && $_GET['action'] == 'get_available_assets') {
    header('Content-Type: application/json');
    require 'config.php';
    $product_id = (int)$_GET['product_id'];
    $company_code = trim($_GET['company_code'] ?? 'HO');
    
    $stmt = $pdo->prepare("SELECT tracking_type, category, product_name FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product && ($product['tracking_type'] ?? 'Quantity Only') === 'Serialized Asset') {
        $table = get_table_for_category($pdo, $product['category'] ?? '');
        if ($table) {
            $sql = "SELECT purbani_serial_number, prd_serial_number, brand_model, present_condition 
                    FROM `$table` 
                    WHERE company_code = :company_code 
                      AND (present_condition = 'In Stock' OR present_condition IS NULL OR present_condition = '') 
                      AND delete_flag = 0 
                      AND (product_id = :product_id OR product_id IS NULL)";
            
            $stmt_assets = $pdo->prepare($sql);
            $stmt_assets->execute([
                ':company_code' => $company_code,
                ':product_id' => $product_id
            ]);
            $assets = $stmt_assets->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'status' => 'success',
                'tracking_type' => 'Serialized Asset',
                'assets' => $assets
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No asset table mapped for this category']);
        }
    } else {
        echo json_encode([
            'status' => 'success',
            'tracking_type' => 'Quantity Only',
            'assets' => []
        ]);
    }
    exit;
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
$message = '';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// Silent Schema Update for multi-warehouse tracking on stock_out
try {
    $pdo->exec("ALTER TABLE stock_out ADD COLUMN IF NOT EXISTS company_code VARCHAR(100)");
} catch (PDOException $e) {}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_stock_out'])) {
    $product_id = $_POST['product_id'];
    $quantity = (int)$_POST['quantity'];
    $out_date = $_POST['out_date'];
    $emp_id = trim($_POST['emp_id']);
    $requisition_id = trim($_POST['requisition_id'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $company_code = $is_admin ? (trim($_POST['company_code'] ?? $user_branch)) : $user_branch;

    try {
        $pdo->beginTransaction();

        // Fetch product information
        $stmt_p = $pdo->prepare("SELECT tracking_type, category, product_name FROM products WHERE id = ?");
        $stmt_p->execute([$product_id]);
        $product_info = $stmt_p->fetch(PDO::FETCH_ASSOC);
        if (!$product_info) {
            throw new Exception("Master Product not found.");
        }
        $tracking_type = $product_info['tracking_type'] ?? 'Quantity Only';
        $category = $product_info['category'] ?? '';

        if ($tracking_type === 'Serialized Asset') {
            $selected_assets = $_POST['selected_assets'] ?? [];
            if (empty($selected_assets)) {
                throw new Exception("No assets selected for serialized product issue.");
            }
            $quantity = count($selected_assets);
            
            $table_name = get_table_for_category($pdo, $category);
            if (!$table_name) {
                throw new Exception("No asset table mapped for category: " . htmlspecialchars($category));
            }
            
            // Get employee info
            $stmt_emp = $pdo->prepare("SELECT name, designation, department, company FROM employee_info WHERE emp_id = ?");
            $stmt_emp->execute([$emp_id]);
            $emp_info = $stmt_emp->fetch(PDO::FETCH_ASSOC);
            if (!$emp_info) {
                $emp_info = [
                    'name' => 'Unknown (' . $emp_id . ')',
                    'designation' => 'N/A',
                    'department' => 'N/A',
                    'company' => $company_code
                ];
            }
        }

        // Check if sufficient stock exists at this specific branch
        $checkStmt = $pdo->prepare("SELECT current_stock FROM branch_stocks WHERE product_id = ? AND company_name = ? FOR UPDATE");
        $checkStmt->execute([$product_id, $company_code]);
        $branch_stock = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($branch_stock && $branch_stock['current_stock'] >= $quantity) {
            
            // 1. Insert into stock_out history with company tracking
            $stmt = $pdo->prepare("INSERT INTO stock_out (product_id, quantity, out_date, emp_id, remarks, company_code) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$product_id, $quantity, $out_date, $emp_id, $remarks, $company_code]);

            // 2. Deduct from specific branch stock
            $updateBranch = $pdo->prepare("UPDATE branch_stocks SET current_stock = current_stock - ? WHERE product_id = ? AND company_name = ?");
            $updateBranch->execute([$quantity, $product_id, $company_code]);

            // 3. Deduct from master overall stock
            $updateMaster = $pdo->prepare("UPDATE products SET current_stock = current_stock - ? WHERE id = ?");
            $updateMaster->execute([$quantity, $product_id]);

            // 4. Update serialized assets status and assignee
            if ($tracking_type === 'Serialized Asset') {
                if (!function_exists('assign_asset_to_employee')) {
                    function assign_asset_to_employee($pdo, $table, $serial, $emp_id, $emp_info) {
                        $stmt = $pdo->query("DESCRIBE `$table`");
                        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        $col_set = array_flip(array_map('strtolower', $columns));
                        
                        $has = function($col) use ($col_set) {
                            return isset($col_set[strtolower($col)]);
                        };
                        
                        $get_col = function($col) use ($columns) {
                            foreach ($columns as $c) {
                                if (strtolower($c) === strtolower($col)) return $c;
                            }
                            return $col;
                        };
                        
                        $updates = [];
                        $binds = [':serial' => $serial];
                        
                        if ($has('present_condition')) {
                            $updates[] = "`" . $get_col('present_condition') . "` = 'Assigned'";
                        }
                        
                        if ($has('existing_user_id')) {
                            $updates[] = "`" . $get_col('existing_user_id') . "` = :emp_id";
                            $binds[':emp_id'] = $emp_id;
                        }
                        
                        if ($has('existing_user')) {
                            $updates[] = "`" . $get_col('existing_user') . "` = :emp_name";
                            $binds[':emp_name'] = $emp_info['name'] ?? '';
                        } elseif ($has('existing_user_name')) {
                            $updates[] = "`" . $get_col('existing_user_name') . "` = :emp_name";
                            $binds[':emp_name'] = $emp_info['name'] ?? '';
                        }
                        
                        if ($has('existing_user_designation')) {
                            $updates[] = "`" . $get_col('existing_user_designation') . "` = :designation";
                            $binds[':designation'] = $emp_info['designation'] ?? '';
                        } elseif ($has('user_designation')) {
                            $updates[] = "`" . $get_col('user_designation') . "` = :designation";
                            $binds[':designation'] = $emp_info['designation'] ?? '';
                        }
                        
                        if ($has('existing_dept')) {
                            $updates[] = "`" . $get_col('existing_dept') . "` = :department";
                            $binds[':department'] = $emp_info['department'] ?? '';
                        } elseif ($has('user_dept')) {
                            $updates[] = "`" . $get_col('user_dept') . "` = :department";
                            $binds[':department'] = $emp_info['department'] ?? '';
                        }
                        
                        if ($has('existing_company')) {
                            $updates[] = "`" . $get_col('existing_company') . "` = :company";
                            $binds[':company'] = $emp_info['company'] ?? '';
                        }
                        
                        if (!empty($updates)) {
                            $sql = "UPDATE `$table` SET " . implode(', ', $updates) . " WHERE purbani_serial_number = :serial";
                            $stmt_up = $pdo->prepare($sql);
                            $stmt_up->execute($binds);
                        }
                    }
                }
                
                foreach ($selected_assets as $serial) {
                    assign_asset_to_employee($pdo, $table_name, $serial, $emp_id, $emp_info);
                }
            }

            $pdo->commit();

            require_once 'notification_helper.php';
            create_notification(
                $pdo,
                'Stock Out',
                'Stock Out / Dispatch Request',
                "Dispatched {$quantity} item(s) for {$company_code} (Requested for Emp ID: {$emp_id})",
                'Emp #' . $emp_id,
                'Stock Out',
                $product_id,
                $emp_id,
                'stock_out.php'
            );

            $message = "<div class='alert alert-success alert-dismissible fade show'><i class='fas fa-check-circle'></i> Product issued successfully from <b>" . htmlspecialchars($company_code) . "</b>! Stock has been updated.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        } else {
            $pdo->rollBack();
            $avail = $branch_stock ? $branch_stock['current_stock'] : 0;
            $message = "<div class='alert alert-warning alert-dismissible fade show'><i class='fas fa-exclamation-triangle'></i> Error: Insufficient stock at <b>" . htmlspecialchars($company_code) . "</b>! Available stock is " . $avail . ".<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $message = "<div class='alert alert-danger alert-dismissible fade show'><i class='fas fa-times-circle'></i> Error: " . $e->getMessage() . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// Fetch products logic depending on role
if ($is_admin) {
    // Admins see all products that have stock anywhere
    $prodStmt = $pdo->query("SELECT id, product_name, category, current_stock FROM products WHERE current_stock > 0 ORDER BY category ASC, product_name ASC");
    $products = $prodStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Normal users only see products in their branch
    $prodStmt = $pdo->prepare("
        SELECT p.id, p.product_name, p.category, b.current_stock 
        FROM products p 
        JOIN branch_stocks b ON p.id = b.product_id 
        WHERE b.company_name = ? AND b.current_stock > 0 
        ORDER BY p.category ASC, p.product_name ASC
    ");
    $prodStmt->execute([$user_branch]);
    $products = $prodStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch recent stock out history (RBAC aware)
$histQuery = "
    SELECT s.*, p.product_name, p.category 
    FROM stock_out s 
    JOIN products p ON s.product_id = p.id 
";
if (!$is_admin) {
    $histQuery .= " WHERE s.company_code = :branch ";
}
$histQuery .= " ORDER BY s.created_at DESC LIMIT 50 ";

$historyStmt = $pdo->prepare($histQuery);
if (!$is_admin) {
    $historyStmt->execute(['branch' => $user_branch]);
} else {
    $historyStmt->execute();
}
$stockHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Out / Issue Product</title>
    <!-- Bootstrap 5 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body { 
            background-color: #f6f9fc;
            font-family: 'Roboto', sans-serif; 
            color: #425466;
            min-height: 100vh;
        }
        h1, h2, h3, h4, h5, h6, .section-header {
            font-family: 'Roboto', sans-serif;
            color: #0a2540;
        }
        
        /* Compact SAAS Cards */
        .section-card {
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(50, 50, 93, 0.05), 0 2px 5px rgba(0, 0, 0, 0.05);
            margin-bottom: 12px;
            border: 1px solid #e6ebf1;
            overflow: hidden;
            transition: all 0.2s ease;
        }
        
        .section-header {
            background-color: #f8fafc;
            padding: 10px 15px 8px 15px;
            color: #0a2540; 
            font-weight: 700;
            font-size: 0.95rem;
            border-bottom: 1px solid #e6ebf1;
            display: flex;
            align-items: center;
        }
        .section-header i {
            color: #635bff;
            margin-right: 10px !important;
            font-size: 0.95rem;
        }
        .section-body {
            padding: 12px 15px;
        }
        
        /* Compact Form Elements */
        .form-label { 
            font-weight: 700; 
            color: #425466; 
            font-size: 0.7rem; 
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 3px;
        }
        .form-control, .form-select {
            border-radius: 4px;
            border: 1px solid #e6ebf1;
            padding: 5px 10px;
            font-size: 0.85rem;
            color: #0a2540;
            background-color: #ffffff;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(50,50,93,0.02);
            height: 32px;
        }
        .form-control::placeholder {
            color: #adbdcc;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: #635bff;
            color: #0a2540;
            box-shadow: 0 0 0 1px #635bff, 0 1px 3px rgba(50,50,93,0.1);
            outline: none;
        }
        
        /* Accents */
        .border-danger { border-color: #ff2c55 !important; }
        .text-danger { color: #ff2c55 !important; }
        .border-success { border-color: #00d924 !important; }
        .text-success { color: #00d924 !important; }
        .border-primary { border-color: #635bff !important; }
        .text-primary { color: #635bff !important; }
        
        /* Compact Corporate Button */
        .btn-submit { 
            background: #635bff; 
            color: white; 
            border: none; 
            border-radius: 4px;
            font-weight: 700;
            font-size: 0.85rem;
            padding: 8px 20px;
            transition: all 0.15s ease; 
            box-shadow: 0 2px 4px rgba(50, 50, 93, 0.1);
        }
        .btn-submit:hover { 
            background: #5469d4;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(50, 50, 93, 0.1); 
            color: white; 
        }

        /* Compact Table */
        .table-container { 
            background: #ffffff; 
            border-radius: 6px; 
            box-shadow: 0 5px 15px rgba(50, 50, 93, 0.05);
            padding: 0; 
            margin-bottom: 20px; 
            border: 1px solid #e6ebf1;
            overflow: auto;
        }
        .table { margin-bottom: 0; color: #425466; }
        .bg-light { background-color: #f6f9fc !important; }
        .table th { 
            background-color: #f6f9fc; 
            color: #0a2540; 
            font-size: 0.65rem; 
            font-weight: 700; 
            text-transform: uppercase; 
            letter-spacing: 0.3px;
            padding: 8px 12px; 
            border-bottom: 1px solid #e6ebf1; 
        }
        .table td { 
            padding: 6px 12px; 
            font-size: 0.8rem; 
            color: #425466; 
            vertical-align: middle; 
            border-bottom: 1px solid #e6ebf1; 
        }
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        
        /* Subtle Compact Badges */
        .badge {
            font-weight: 700;
            padding: 4px 6px;
            border-radius: 3px;
            font-size: 0.65rem;
            text-transform: uppercase;
        }
        .badge-qty { 
            background: #ffebe6; 
            color: #de350b;
        }
        .badge-company { 
            background: #e0e6fd; 
            color: #4c52f8;
        }

        /* Page Title */
        .page-title {
            color: #111827 !important;
            font-size: 1.5rem;
            font-weight: 700;
        }
        .page-title i {
            color: #2563eb;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #adbdcc; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #8898aa; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
            
            <h4 class="mb-4 page-title fw-bold"><i class="fas fa-truck-loading me-2 text-primary"></i> Stock Out (Issue Product)</h4>
            <?= $message ?>
            
            <form method="POST" action="">
                <!-- Section 1 -->
                <div class="section-card">
                    <div class="section-header"><i class="fas fa-box-open me-2"></i> 1. Product Selection & Quantities</div>
                    <div class="section-body">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <?php if($is_admin): ?>
                                    <label class="form-label text-danger">Company Code *</label>
                                    <select name="company_code" class="form-select border-danger" required>
                                        <option value="">-- Select Company --</option>
                                        <?php
                                        $companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS'];
                                        foreach($companies as $cmp) echo "<option value='$cmp'>$cmp</option>";
                                        ?>
                                    </select>
                                <?php else: ?>
                                    <label class="form-label text-success">Company Code (Auto)</label>
                                    <input type="text" class="form-control border-success" value="<?= htmlspecialchars($user_branch) ?>" disabled>
                                    <input type="hidden" name="company_code" value="<?= htmlspecialchars($user_branch) ?>">
                                <?php endif; ?>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-primary">Select Product to Issue *</label>
                                <select name="product_id" id="product_id" class="form-select border-primary" required>
                                    <option value="">-- Choose an Available Product --</option>
                                    <?php if (count($products) > 0): ?>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= $p['id'] ?>">
                                                <?= htmlspecialchars($p['product_name']) ?> (Available: <?= htmlspecialchars($p['current_stock']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>No products available in stock.</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-danger">Issue Quantity *</label>
                                <input type="number" name="quantity" id="quantity" class="form-control border-danger" min="1" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-primary">Issue Date *</label>
                                <input type="date" name="out_date" class="form-control border-primary" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Serialized Assets Selection Card -->
                <div class="section-card" id="assets-selection-card" style="display: none;">
                    <div class="section-header"><i class="fas fa-microchip me-2"></i> 2. Select Individual Devices to Issue</div>
                    <div class="section-body" id="assets-selection-body">
                        <!-- Dynamic Checklist of available assets will be rendered here -->
                    </div>
                </div>

                <!-- Section 2 -->
                <div class="section-card">
                    <div class="section-header"><i class="fas fa-id-badge me-2"></i> 2. Receiver & Authorization Details</div>
                    <div class="section-body">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label text-primary">Employee ID (Receiver) *</label>
                                <input type="text" name="emp_id" class="form-control border-primary" placeholder="e.g. 1045" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Remarks / Purpose</label>
                                <input type="text" name="remarks" class="form-control" placeholder="Any specific note">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row mt-3 mb-4">
                    <div class="col-12 text-end">
                        <input type="hidden" name="submit_stock_out" value="1">
                        <button type="submit" class="btn btn-submit px-4 py-2"><i class="fas fa-minus-circle"></i> Issue Product</button>
                    </div>
                </div>
            </form>

            <!-- History Table -->
            <h6 class="fw-bold mt-4 mb-2 text-secondary">Recent Stock Out History</h6>
            <div class="table-container">
                <table class="table table-borderless table-hover mb-0 text-center">
                    <thead class="bg-light">
                        <tr>
                            <th>Date</th>
                            <th>Company</th>
                            <th>Product Name</th>
                            <th>Issued Qty</th>
                            <th>Employee ID</th>
                            <th>Remarks / Asset & User Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($stockHistory) > 0): ?>
                        <?php foreach ($stockHistory as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('Y-M-d', strtotime($row['out_date']))) ?></td>
                            <td><span class="badge badge-company"><?= htmlspecialchars($row['company_code'] ?? '') ?></span></td>
                            <td class="text-start fw-bold text-primary"><?= htmlspecialchars($row['product_name']) ?></td>
                            <td><span class="badge badge-qty">-<?= htmlspecialchars($row['quantity']) ?></span></td>
                            <td><span class="badge badge-company"><?= htmlspecialchars($row['emp_id']) ?></span></td>
                            <td class="text-start small text-muted"><?= htmlspecialchars($row['remarks'] ?? $row['requisition_id'] ?? '-') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan='6' class='text-muted py-4'>No recent stock out records found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    function loadAvailableAssets() {
        var productId = $('#product_id').val();
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        
        if (!productId) {
            $('#assets-selection-card').hide();
            $('#quantity').prop('readonly', false).val('');
            return;
        }
        
        $.ajax({
            url: 'stock_out.php',
            type: 'GET',
            data: {
                action: 'get_available_assets',
                product_id: productId,
                company_code: companyCode
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    if (response.tracking_type === 'Serialized Asset') {
                        $('#assets-selection-card').show();
                        $('#quantity').prop('readonly', true).val(0); // quantity determined by selection
                        
                        var html = '';
                        if (response.assets.length === 0) {
                            html = '<div class="text-danger p-2"><i class="fas fa-exclamation-circle"></i> No available assets in stock for this product in ' + companyCode + '.</div>';
                        } else {
                            html = '<div class="table-responsive"><table class="table table-bordered table-sm align-middle text-center" style="font-size: 0.85rem;">' +
                                '<thead class="table-light"><tr>' +
                                '<th width="10%">Select</th>' +
                                '<th width="30%">Product Serial (Company Tag)</th>' +
                                '<th width="30%">Manufacturer Serial (Hardware S/N)</th>' +
                                '<th width="30%">Brand/Model</th>' +
                                '</tr></thead><tbody>';
                            
                            $.each(response.assets, function(index, asset) {
                                html += '<tr>' +
                                    '<td><input type="checkbox" name="selected_assets[]" class="asset-checkbox" value="' + asset.purbani_serial_number + '"></td>' +
                                    '<td class="fw-bold">' + asset.purbani_serial_number + '</td>' +
                                    '<td>' + (asset.prd_serial_number || 'N/A') + '</td>' +
                                    '<td>' + (asset.brand_model || 'N/A') + '</td>' +
                                    '</tr>';
                            });
                            
                            html += '</tbody></table></div>';
                        }
                        $('#assets-selection-body').html(html);
                    } else {
                        // Quantity Only
                        $('#assets-selection-card').hide();
                        $('#assets-selection-body').empty();
                        $('#quantity').prop('readonly', false).val('');
                    }
                }
            }
        });
    }
    
    // Listen for changes
    $('#product_id').on('change', loadAvailableAssets);
    $('select[name="company_code"]').on('change', loadAvailableAssets);
    
    // Dynamically update quantity based on checked assets
    $(document).on('change', '.asset-checkbox', function() {
        var count = $('.asset-checkbox:checked').length;
        $('#quantity').val(count);
    });
});
</script>
</body>
</html>
