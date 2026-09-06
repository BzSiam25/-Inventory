<?php
require_once 'config.php';
session_start();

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
    $product_id = (int)$_GET['product_id'];
    $company_code = trim($_GET['company_code'] ?? 'HO');
    
    $stmt = $pdo->prepare("SELECT tracking_type, category FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product) {
        $category = $product['category'] ?? '';
        $tracking_type = $product['tracking_type'] ?? 'Quantity Only';
        $table = get_table_for_category($pdo, $category);
        $short_name = get_shortname_for_category($pdo, $category);
        
        $next_serial = 1;
        try {
            // Find dynamic category ID
            $cat_stmt = $pdo->prepare("SELECT id FROM categories WHERE slug = ? OR slug = ? OR name = ?");
            $cat_stmt->execute([$category, str_replace('_', '-', $category), $category]);
            $cat_id = $cat_stmt->fetchColumn();

            if ($cat_id) {
                $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM assets WHERE category_id = ? AND company_code = ?");
                $stmt_s->execute([$cat_id, $company_code]);
                $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
                $next_serial = ($res['max_s'] ?? 0) + 1;
            } elseif ($table) {
                $stmt_s = $pdo->prepare("SELECT MAX(serial_no) AS max_s FROM `$table` WHERE company_code = ?");
                $stmt_s->execute([$company_code]);
                $res = $stmt_s->fetch(PDO::FETCH_ASSOC);
                $next_serial = ($res['max_s'] ?? 0) + 1;
            }
        } catch (Exception $e) {
            $next_serial = 1;
        }
        
        echo json_encode([
            'status' => 'success',
            'tracking_type' => $tracking_type,
            'category' => $category,
            'table' => $table,
            'short_name' => $short_name,
            'next_serial' => $next_serial
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Product not found']);
    }
    exit;
}

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// 1. DATABASE MIGRATION (Silent Execution)
$new_columns = [
    "company_code VARCHAR(100)", "unique_id VARCHAR(100)", "sl_no VARCHAR(100)",
    "purbani_serial_number VARCHAR(150)", "product_prd_serial_number VARCHAR(150)",
    "brand_model VARCHAR(150)", "specification TEXT",
    "prd_serial_number VARCHAR(150)", "sr_date DATE", "consignee_company VARCHAR(150)",
    "challan_no VARCHAR(100)", "purchase_from VARCHAR(150)", "replacement_warranty VARCHAR(100)",
    "service_warranty VARCHAR(100)", "purchase_for_user VARCHAR(150)", "purchased_for_user_id VARCHAR(100)",
    "purchased_user_designation VARCHAR(150)", "purchased_user_dept VARCHAR(150)",
    "existing_user_company VARCHAR(150)", "present_status VARCHAR(100)", "comments TEXT"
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

$message = '';

// 2. HANDLE NEW FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_stock_in'])) {
    $company_code = $is_admin ? trim($_POST['company_code'] ?? '') : $user_branch;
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

        // Fetch product information
        $stmt_p = $pdo->prepare("SELECT tracking_type, category, product_name FROM products WHERE id = ?");
        $stmt_p->execute([$product_id]);
        $product_info = $stmt_p->fetch(PDO::FETCH_ASSOC);
        if (!$product_info) {
            throw new Exception("Master Product not found.");
        }
        $tracking_type = $product_info['tracking_type'] ?? 'Quantity Only';
        $category = $product_info['category'] ?? '';
        $product_name = $product_info['product_name'] ?? '';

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
            
            $first_prd_serial_tag = '';

            for ($i = 0; $i < $quantity; $i++) {
                $unique_id = trim($_POST['serial_unique_id'][$i] ?? $_POST['unique_id'] ?? '');
                $sl_no = (int)($_POST['serial_sl_no'][$i] ?? 0);
                $product_prd_serial_number = trim($_POST['serial_purbani_serial_number'][$i] ?? $_POST['serial_product_prd_serial_number'][$i] ?? '');
                $mfg_serial = trim($_POST['prd_serial_number'][$i] ?? '');
                
                if (empty($mfg_serial)) {
                    throw new Exception("Manufacturer Serial Number is required for item #" . ($i + 1));
                }

                if ($i === 0) {
                    $first_prd_serial_tag = $product_prd_serial_number;
                }

                // Insert into category asset table (CentralizedPDOWrapper handles routing to assets table)
                $asset_data = [
                    'company_code' => $company_code,
                    'unique_id' => $unique_id,
                    'unique_code' => $unique_id,
                    'sl_no' => $sl_no,
                    'serial_no' => $sl_no,
                    'product_prd_serial_number' => $product_prd_serial_number,
                    'purbani_serial_number' => $product_prd_serial_number,
                    'prd_serial_number' => $mfg_serial,
                    'product_id' => $product_id,
                    'item_name' => $product_name,
                    'brand_model' => $brand_model,
                    'specification' => $specification,
                    'purchase_from' => $purchase_from,
                    'purchase_from_vendor' => $purchase_from,
                    'purchase_date' => $sr_date,
                    'sr_date' => $sr_date,
                    'warranty_period' => $service_warranty ?: $replacement_warranty,
                    'replacement_warranty' => $replacement_warranty,
                    'service_warranty' => $service_warranty,
                    'purchase_for_user' => $purchase_for_user,
                    'purchased_for_user' => $purchase_for_user,
                    'purchased_for_user_id' => $purchased_for_user_id,
                    'purchased_user_designation' => $purchased_user_designation,
                    'purchased_for_user_designation' => $purchased_user_designation,
                    'purchased_user_dept' => $purchased_user_dept,
                    'purchased_for_dept' => $purchased_user_dept,
                    'purchased_user_section' => $purchased_user_section,
                    'purchased_for_user_section' => $purchased_user_section,
                    'consignee_company' => $consignee_company,
                    'purchased_for_user_company' => $consignee_company,
                    'existing_user' => $purchase_for_user,
                    'existing_user_name' => $purchase_for_user,
                    'existing_user_id' => $purchased_for_user_id,
                    'existing_user_designation' => $purchased_user_designation,
                    'existing_dept' => $purchased_user_dept,
                    'existing_section' => $purchased_user_section,
                    'existing_company' => $consignee_company,
                    'present_status' => $present_status,
                    'present_condition' => $present_status,
                    'item_condition' => $present_status,
                    'comments' => $comments,
                    'emp_id' => !empty($purchased_for_user_id) ? (int)$purchased_for_user_id : null
                ];

                $extra_spec_keys = ['processor', 'ram', 'ssd', 'hdd', 'nv', 'display_size', 'motherboard', 'casing', 'psu', 'graphics_card', 'color_bw', 'toner_cartiage', 'mode', 'channel', 'port_count', 'camera_type'];
                foreach ($extra_spec_keys as $k) {
                    if (isset($_POST[$k])) {
                        $asset_data[$k] = trim($_POST[$k]);
                    }
                }

                insert_asset_record($pdo, $table_name, $asset_data, $asset_data['emp_id']);
            }

            // Insert master transaction into stock_in
            $sql_in = "INSERT INTO stock_in (
                product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                brand_model, specification, prd_serial_number, sr_date, consignee_company,
                challan_no, purchase_from, replacement_warranty, service_warranty,
                purchase_for_user, purchased_for_user_id, purchased_user_designation,
                purchased_user_dept, purchased_user_section, existing_user_company,
                present_status, comments
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?
            )";

            $stmt_in = $pdo->prepare($sql_in);
            $stock_in_comments = ($quantity > 1) 
                ? "[Multi-Asset Stock In of $quantity items. First item shown here. All assets created in $table_name] " . $comments 
                : $comments;

            $stmt_in->execute([
                $product_id, $quantity, $company_code, $_POST['unique_id'] ?? '', $_POST['serial_sl_no'][0] ?? null,
                $first_prd_serial_tag, $first_prd_serial_tag, $brand_model, $specification, $_POST['prd_serial_number'][0] ?? '',
                $sr_date, $consignee_company, $challan_no, $purchase_from, $replacement_warranty,
                $service_warranty, $purchase_for_user, $purchased_for_user_id, $purchased_user_designation,
                $purchased_user_dept, $purchased_user_section, $existing_user_company,
                $present_status, $stock_in_comments
            ]);
            $stock_in_id = $pdo->lastInsertId();

        } else {
            // Quantity Only Asset
            $unique_id = trim($_POST['unique_id'] ?? '');

            $sql_in = "INSERT INTO stock_in (
                product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
                brand_model, specification, prd_serial_number, sr_date, consignee_company,
                challan_no, purchase_from, replacement_warranty, service_warranty,
                purchase_for_user, purchased_for_user_id, purchased_user_designation,
                purchased_user_dept, purchased_user_section, existing_user_company,
                present_status, comments
            ) VALUES (
                ?, ?, ?, ?, NULL, '', '',
                ?, ?, '', ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?
            )";

            $stmt_in = $pdo->prepare($sql_in);
            $stmt_in->execute([
                $product_id, $quantity, $company_code, $unique_id,
                $brand_model, $specification,
                $sr_date, $consignee_company, $challan_no, $purchase_from, $replacement_warranty,
                $service_warranty, $purchase_for_user, $purchased_for_user_id, $purchased_user_designation,
                $purchased_user_dept, $purchased_user_section, $existing_user_company,
                $present_status, $comments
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

                $sql_doc = "INSERT INTO stock_in_documents (
                    stock_in_id, document_type, original_file_name, stored_file_name,
                    file_extension, mime_type, file_size, file_path,
                    uploaded_by, status, remarks
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?
                )";
                $stmt_doc = $pdo->prepare($sql_doc);
                $stmt_doc->execute([
                    $stock_in_id, $doc_type, $original_name_clean, $stored_name,
                    $file_ext, $real_mime, $file_size, $rel_path . $stored_name,
                    $_SESSION['emp_id'] ?? 'unknown', $remarks
                ]);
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
            'product_list.php'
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

// Fetch dynamic category counts for the bottom dashboard
$dash_counts = [];
try {
    $dash_query = $pdo->query("SELECT category, SUM(current_stock) as total_stock FROM products GROUP BY category");
    if ($dash_query) {
        while ($row = $dash_query->fetch(PDO::FETCH_ASSOC)) {
            $cat = strtoupper(trim($row['category']));
            $dash_counts[$cat] = $row['total_stock'] ?? 0;
        }
    }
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
            padding: 20px 28px;
            margin-bottom: 24px;
            border-radius: 14px;
            box-shadow: var(--card-shadow);
        }
        .breadcrumb-nav {
            font-size: 0.8rem;
            color: var(--slate-400);
            margin-bottom: 6px;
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
            font-size: 1.4rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin: 0;
            display: flex;
            align-items: center;
        }
        .page-title-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            margin-right: 12px;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
        }
        .page-subtitle {
            font-size: 0.86rem;
            color: var(--slate-600);
            margin-top: 4px;
            margin-bottom: 0;
        }

        /* Modern Enterprise Section Cards */
        .section-card {
            background: #ffffff;
            border-radius: var(--card-radius);
            box-shadow: var(--card-shadow);
            margin-bottom: 16px;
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
            padding: 12px 20px;
            color: var(--dark-slate); 
            font-weight: 700;
            font-size: 0.92rem;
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
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: var(--primary-soft);
            color: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            margin-right: 10px;
        }
        .section-body {
            padding: 18px 20px;
        }

        /* Modern Typography & Form Controls */
        .form-label { 
            font-weight: 600; 
            color: var(--slate-700); 
            font-size: 0.75rem; 
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 5px;
            display: block;
        }
        .form-label.required::after {
            content: " *";
            color: var(--rose);
            font-weight: 700;
        }
        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid var(--slate-200);
            padding: 7px 12px;
            font-size: 0.875rem;
            color: var(--dark-slate);
            background-color: #ffffff;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02);
            height: 38px;
        }
        .form-control::placeholder {
            color: var(--slate-400);
            font-size: 0.83rem;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: var(--primary);
            color: var(--dark-slate);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        /* Highlighted Controls */
        .form-control-primary, .form-select-primary {
            border-color: #bfdbfe;
            background-color: #fafcff;
        }
        .form-control-primary:focus, .form-select-primary:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        /* Buttons */
        .btn-primary-action {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.9rem;
            letter-spacing: 0.3px;
            padding: 10px 28px;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-primary-action:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.35);
            color: #ffffff;
        }
        .btn-secondary-outline {
            background: #ffffff;
            color: var(--dark-slate);
            border: 1px solid var(--slate-200);
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            padding: 10px 22px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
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
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 6px 16px;
            transition: all 0.15s ease;
        }
        .btn-add-doc:hover {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }

        /* Modern Tables */
        .table-custom-wrapper {
            background: #ffffff;
            border-radius: 10px;
            border: 1px solid var(--slate-200);
            overflow: hidden;
        }
        .table-custom-wrapper .table {
            margin-bottom: 0;
        }
        .table-custom-wrapper .table th {
            background: var(--slate-50);
            color: var(--slate-700);
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 10px 14px;
            border-bottom: 1px solid var(--slate-200);
        }
        .table-custom-wrapper .table td {
            padding: 10px 14px;
            font-size: 0.85rem;
            color: var(--slate-700);
            vertical-align: middle;
            border-bottom: 1px solid var(--slate-100);
        }

        /* Dynamic Category Badge */
        .spec-badge {
            font-size: 0.72rem;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 6px;
            letter-spacing: 0.4px;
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
            font-size: 0.92rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 32px;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
        }
        .stock-kpi-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 12px;
            padding: 16px;
            box-shadow: var(--card-shadow);
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .stock-kpi-card:hover {
            transform: translateY(-3px);
            border-color: #cbd5e1;
            box-shadow: var(--card-hover-shadow);
        }
        .kpi-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .kpi-title {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--slate-600);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .kpi-icon-circle {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.88rem;
        }
        .kpi-count {
            font-size: 1.55rem;
            font-weight: 800;
            color: var(--dark-slate);
            letter-spacing: -0.02em;
            line-height: 1.1;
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
        .kpi-projector { background: #fff1f2; color: #e11d48; }
        .kpi-pabx { background: #fff7ed; color: #ea580c; }
        .kpi-attendance { background: #f5f3ff; color: #6d28d9; }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
    
    <!-- Hero Header & Breadcrumb -->
    <div class="page-header-banner d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="breadcrumb-nav">
                <a href="dashboard.php"><i class="fas fa-home me-1"></i> Dashboard</a>
                <span class="mx-1">/</span>
                <a href="product_list.php">Inventory</a>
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
            <a href="view_stock_in.php" class="btn btn-secondary-outline">
                <i class="fas fa-list-check text-primary"></i> View Stock In Records
            </a>
        </div>
    </div>

    <?= $message ?>
    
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
                <div class="row g-3">
                    <div class="col-md-3">
                        <?php if($is_admin): ?>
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
                    <div class="col-md-4">
                        <label class="form-label required">Master Product</label>
                        <select name="product_id" id="product_id" class="form-select form-select-primary" required>
                            <option value="">Select Product...</option>
                            <?php
                            $products_stmt = $pdo->query("SELECT id, product_name, current_stock, tracking_type, category FROM products ORDER BY product_name ASC");
                            while ($row = $products_stmt->fetch(PDO::FETCH_ASSOC)): 
                            ?>
                                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['product_name']) ?> (Available Stock: <?= $row['current_stock'] ?>)</option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Unique Code (Prefix)</label>
                        <select name="unique_id" id="unique_id" class="form-select form-select-primary fw-semibold" required>
                            <option value="">Select Code...</option>
                            <?php
                            $list_stmt = $pdo->query("SELECT item_name, short_name FROM list ORDER BY short_name ASC");
                            while ($l_row = $list_stmt->fetch(PDO::FETCH_ASSOC)):
                            ?>
                                <option value="<?= htmlspecialchars($l_row['short_name']) ?>"><?= htmlspecialchars($l_row['short_name']) ?> — <?= htmlspecialchars($l_row['item_name']) ?></option>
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
                <div class="row g-3" id="dynamic-spec-container">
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
                <div class="row g-3">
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
                    <div class="col-md-6">
                        <label class="form-label">Replacement Warranty</label>
                        <input type="text" name="replacement_warranty" class="form-control" placeholder="e.g. 1 Year Replacement">
                    </div>
                    <div class="col-md-6">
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
                <div class="row g-3">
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
        <div class="section-card">
            <div class="section-header">
                <div class="section-header-left">
                    <span class="section-header-icon"><i class="fas fa-file-invoice"></i></span>
                    <span>5. Procurement Documents</span>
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
                                        <input type="file" name="document_file[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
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
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-3 mt-4 mb-5">
            <a href="view_stock_in.php" class="btn btn-secondary-outline">
                <i class="fas fa-table-list"></i> View Stock In
            </a>
            <button type="submit" name="submit_stock_in" class="btn btn-primary-action">
                <i class="fas fa-floppy-disk"></i> Save Stock In Entry
            </button>
        </div>
    </form>

    <!-- Bottom Real-Time Stock Overview -->
    <div class="stock-overview-header">
        <i class="fas fa-chart-pie text-primary me-2"></i> Real-Time Live Stock Overview
    </div>
    
    <div class="row g-3 mb-5">
    <?php
    $categories_meta = [
        'SERVER' => ['icon' => 'fa-server', 'class' => 'kpi-server'],
        'LAPTOP' => ['icon' => 'fa-laptop', 'class' => 'kpi-laptop'],
        'DESKTOP' => ['icon' => 'fa-desktop', 'class' => 'kpi-desktop'],
        'PRINTER' => ['icon' => 'fa-print', 'class' => 'kpi-printer'],
        'SCANNER' => ['icon' => 'fa-qrcode', 'class' => 'kpi-scanner'],
        'ROUTER-AP' => ['icon' => 'fa-wifi', 'class' => 'kpi-router'],
        'SWITCH' => ['icon' => 'fa-network-wired', 'class' => 'kpi-switch'],
        'CCTV' => ['icon' => 'fa-video', 'class' => 'kpi-cctv'],
        'DVR-NVR' => ['icon' => 'fa-hard-drive', 'class' => 'kpi-dvr'],
        'PROJECTOR' => ['icon' => 'fa-film', 'class' => 'kpi-projector'],
        'PABX' => ['icon' => 'fa-phone-volume', 'class' => 'kpi-pabx'],
        'ATTENDANCE' => ['icon' => 'fa-fingerprint', 'class' => 'kpi-attendance']
    ];
    foreach($categories_meta as $cat_name => $meta):
        $count = isset($dash_counts[$cat_name]) ? $dash_counts[$cat_name] : 0;
    ?>
    <div class="col-xl-2 col-lg-3 col-md-4 col-sm-6 col-6">
        <div class="stock-kpi-card">
            <div class="kpi-top-row">
                <span class="kpi-title"><?= htmlspecialchars($cat_name) ?></span>
                <span class="kpi-icon-circle <?= $meta['class'] ?>">
                    <i class="fas <?= $meta['icon'] ?>"></i>
                </span>
            </div>
            <div class="kpi-count"><?= number_format($count) ?></div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>

</div>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    function updateSerialFields() {
        var productId = $('#product_id').val();
        var quantity = parseInt($('#quantity').val()) || 1;
        var companyCode = $('select[name="company_code"]').val() || $('input[name="company_code"]').val() || 'HO';
        
        if (!productId) {
            $('#serial-section-card').hide();
            return;
        }
        
        $.ajax({
            url: 'stock_in.php',
            type: 'GET',
            data: {
                action: 'get_tracking_info',
                product_id: productId,
                company_code: companyCode
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    var shortName = response.short_name || '';
                    var currentProduct = $('#product_id').val();
                    if (!$('#unique_id').val() || $('#product_id').data('prev_product') !== currentProduct) {
                        $('#unique_id').val(shortName);
                    }
                    $('#product_id').data('prev_product', currentProduct);
                    
                    var activeUniqueCode = $('#unique_id').val() || shortName;

                    if (response.tracking_type === 'Serialized Asset') {
                        $('#serial-section-card').show();
                        var html = '<div class="table-custom-wrapper"><div class="table-responsive"><table class="table align-middle text-center">' +
                            '<thead><tr>' +
                            '<th width="6%">#</th>' +
                            '<th width="20%">Unique ID (Code)</th>' +
                            '<th width="15%">SL No</th>' +
                            '<th width="29%">Company Tag (Auto)</th>' +
                            '<th width="30%">Hardware Serial Number (S/N) *</th>' +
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
                                '<td><input type="text" name="prd_serial_number[]" class="form-control form-control-sm mfg-serial-input" placeholder="Enter hardware S/N" required></td>' +
                                '</tr>';
                        }
                        
                        html += '</tbody></table></div></div>';
                        $('#serial-section-body').html(html);
                    } else {
                        // Quantity Only
                        $('#serial-section-card').hide();
                        $('#serial-section-body').empty();
                    }
                }
            }
        });
    }
    
    // Listen for changes
    function updateCategorySpecFields() {
        var productId = $('#product_id').val();
        var uniqueId = $('#unique_id').val();
        
        if (!productId && !uniqueId) return;

        $.ajax({
            url: 'get_category_spec_fields.php',
            type: 'GET',
            data: {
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
                }
            }
        });
    }

    $('#product_id').on('change', function() {
        updateSerialFields();
        updateCategorySpecFields();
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
            '<input type="file" name="document_file[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>' +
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
            row.find('input[type="file"]').val('');
            row.find('input[type="text"]').val('');
        }
    });
});
</script>
</body>
</html>
