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
                      AND delete_flag = 0";
            
            $stmt_assets = $pdo->prepare($sql);
            $stmt_assets->execute([':company_code' => $company_code]);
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

$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_branch = get_user_company();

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
    $company_code = $is_super_admin ? (trim($_POST['company_code'] ?? $user_branch)) : $user_branch;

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
if ($is_super_admin) {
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
if (!$is_super_admin) {
    $histQuery .= " WHERE s.company_code = :branch ";
}
$histQuery .= " ORDER BY s.created_at DESC LIMIT 50 ";

$historyStmt = $pdo->prepare($histQuery);
if (!$is_super_admin) {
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
    <title>Stock Out / Issue Product - IT Asset Management</title>
    <!-- Bootstrap 5 & FontAwesome & Inter Font -->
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
            --card-radius: 10px;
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

        /* Badges */
        .badge {
            font-weight: 600;
            padding: 3px 7px;
            border-radius: 4px;
            font-size: 0.7rem;
            letter-spacing: 0.2px;
        }
        .badge-qty { 
            background: #fee2e2; 
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .badge-company { 
            background: #e0e7ff; 
            color: #4338ca;
            border: 1px solid #c7d2fe;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-3" style="height: 100vh; overflow-y: auto;">
            
            <!-- Hero Header Banner -->
            <div class="page-header-banner d-flex justify-content-between align-items-center">
                <div>
                    <div class="breadcrumb-nav">
                        <a href="view_stock_in.php"><i class="fas fa-boxes-stacked me-1"></i> Inventory</a> / <span>Stock Out</span>
                    </div>
                    <h4 class="page-title">
                        <span class="page-title-icon"><i class="fas fa-truck-loading"></i></span>
                        Stock Out (Issue Product)
                    </h4>
                    <p class="page-subtitle">Allocate and dispatch serialized IT equipment & assets to employees</p>
                </div>
                <div>
                    <a href="stock_in.php" class="btn-secondary-outline me-2">
                        <i class="fas fa-box-open me-1"></i> Stock In
                    </a>
                </div>
            </div>

            <?= $message ?>
            
            <form method="POST" action="">
                <!-- Section 1 -->
                <div class="section-card">
                    <div class="section-header">
                        <div class="section-header-left">
                            <span class="section-header-icon"><i class="fas fa-box-open"></i></span>
                            <span>1. Product Selection & Quantities</span>
                        </div>
                    </div>
                    <div class="section-body">
                        <div class="row g-2">
                            <div class="col-md-3">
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
                                    <input type="text" class="form-control" value="<?= htmlspecialchars($user_branch) ?>" disabled>
                                    <input type="hidden" name="company_code" value="<?= htmlspecialchars($user_branch) ?>">
                                <?php endif; ?>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label required">Select Product to Issue</label>
                                <select name="product_id" id="product_id" class="form-select form-select-primary" required>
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
                                <label class="form-label required">Issue Quantity</label>
                                <input type="number" name="quantity" id="quantity" class="form-control" min="1" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label required">Issue Date</label>
                                <input type="date" name="out_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Serialized Assets Selection Card -->
                <div class="section-card" id="assets-selection-card" style="display: none;">
                    <div class="section-header">
                        <div class="section-header-left">
                            <span class="section-header-icon"><i class="fas fa-microchip"></i></span>
                            <span>2. Select Individual Devices to Issue</span>
                        </div>
                    </div>
                    <div class="section-body" id="assets-selection-body">
                        <!-- Dynamic Checklist of available assets will be rendered here -->
                    </div>
                </div>

                <!-- Section 2 -->
                <div class="section-card">
                    <div class="section-header">
                        <div class="section-header-left">
                            <span class="section-header-icon"><i class="fas fa-id-badge"></i></span>
                            <span>3. Receiver & Authorization Details</span>
                        </div>
                    </div>
                    <div class="section-body">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label required">Employee ID (Receiver)</label>
                                <input type="text" name="emp_id" class="form-control form-control-primary" placeholder="e.g. 1045" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Remarks / Purpose</label>
                                <input type="text" name="remarks" class="form-control" placeholder="Any specific note">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end align-items-center mt-2 mb-3">
                    <input type="hidden" name="submit_stock_out" value="1">
                    <button type="submit" class="btn-primary-action">
                        <i class="fas fa-minus-circle"></i> Issue Product
                    </button>
                </div>
            </form>

            <!-- History Table -->
            <div class="section-card mt-3">
                <div class="section-header">
                    <div class="section-header-left">
                        <span class="section-header-icon"><i class="fas fa-history"></i></span>
                        <span>Recent Stock Out History</span>
                    </div>
                </div>
                <div class="section-body p-0">
                    <div class="table-custom-wrapper border-0 rounded-0">
                        <table class="table table-hover mb-0 text-center">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Company</th>
                                    <th class="text-start">Product Name</th>
                                    <th>Issued Qty</th>
                                    <th>Employee ID</th>
                                    <th class="text-start">Remarks / Asset Details</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (count($stockHistory) > 0): ?>
                                <?php foreach ($stockHistory as $row): ?>
                                <tr>
                                    <td class="text-nowrap"><?= htmlspecialchars(date('Y-M-d', strtotime($row['out_date']))) ?></td>
                                    <td><span class="badge badge-company"><?= htmlspecialchars($row['company_code'] ?? '') ?></span></td>
                                    <td class="text-start fw-bold text-dark"><?= htmlspecialchars($row['product_name']) ?></td>
                                    <td><span class="badge badge-qty">-<?= htmlspecialchars($row['quantity']) ?></span></td>
                                    <td><span class="badge badge-company"><?= htmlspecialchars($row['emp_id']) ?></span></td>
                                    <td class="text-start text-secondary"><?= htmlspecialchars($row['remarks'] ?? $row['requisition_id'] ?? '-') ?></td>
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
                            html = '<div class="alert alert-warning py-2 px-3 mb-0 d-flex align-items-center font-monospace small"><i class="fas fa-exclamation-circle me-2 text-warning"></i> No available assets in stock for this product in ' + companyCode + '.</div>';
                        } else {
                            html = '<div class="table-custom-wrapper"><table class="table table-hover align-middle text-center mb-0">' +
                                '<thead><tr>' +
                                '<th width="10%">Select</th>' +
                                '<th width="30%" class="text-start">Product Serial (Company Tag)</th>' +
                                '<th width="30%" class="text-start">Manufacturer Serial (Hardware S/N)</th>' +
                                '<th width="30%" class="text-start">Brand/Model</th>' +
                                '</tr></thead><tbody>';
                            
                            $.each(response.assets, function(index, asset) {
                                html += '<tr>' +
                                    '<td><input type="checkbox" name="selected_assets[]" class="asset-checkbox form-check-input mt-0" value="' + asset.purbani_serial_number + '"></td>' +
                                    '<td class="text-start fw-bold text-dark">' + asset.purbani_serial_number + '</td>' +
                                    '<td class="text-start text-secondary">' + (asset.prd_serial_number || 'N/A') + '</td>' +
                                    '<td class="text-start text-secondary">' + (asset.brand_model || 'N/A') + '</td>' +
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
