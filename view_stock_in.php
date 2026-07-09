<?php
require 'config.php';
session_start();

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

$whereClause = "WHERE 1=1";
$params = [];
if (!$is_admin) {
    // Branch users can only see their own company's stock
    $whereClause .= " AND s.company_code = :company_code";
    $params[':company_code'] = $user_branch;
}

try {
    $sql = "SELECT s.*, p.product_name 
            FROM stock_in s 
            LEFT JOIN products p ON s.product_id = p.id 
            $whereClause 
            ORDER BY s.id DESC";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $stock_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enterprise Asset Grid | Stock In</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body { 
            background-color: #f0f2f5;
            font-family: 'Roboto', sans-serif; 
            overflow-x: hidden;
            margin: 0;
            padding: 0;
        }
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 15px 25px;
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fc 100%);
            border: 1px solid #e6ebf1;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border-radius: 12px;
        }
        
        /* Premium Data Grid Styles */
        .table-responsive {
            max-height: 75vh; 
            overflow-x: auto; 
            overflow-y: auto; 
            white-space: nowrap;
            margin: 0 20px 20px 20px;
            background: #ffffff;
            border: 1px solid #e6ebf1;
            border-radius: 10px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.06);
        }
        
        .excel-table {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
            font-size: 0.8rem;
            color: #425466;
            margin-bottom: 0;
        }
        
        .excel-table th, .excel-table td {
            border-bottom: 1px solid #edf2f7;
            border-right: 1px solid #edf2f7;
            padding: 10px 15px;
            vertical-align: middle;
            transition: background-color 0.2s ease;
        }
        
        .excel-table td:last-child, .excel-table th:last-child {
            border-right: none;
        }
        
        .excel-table thead th {
            position: sticky; 
            top: 0; 
            z-index: 10; 
            background: linear-gradient(180deg, #0f172a 0%, #360a38 100%); 
            color: #ffffff; 
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.75rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.15); 
            border-bottom: none;
        }

        .excel-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        
        .excel-table tbody tr:hover td {
            background-color: #f3e5f5;
            color: #0f172a;
        }

        /* Glassmorphism scrollbars */
        ::-webkit-scrollbar { width: 10px; height: 10px; }
        ::-webkit-scrollbar-track { background: #f8fafc; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; border: 2px solid #f8fafc; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        .btn-premium {
            background: linear-gradient(135deg, #0f172a, #6a1b9a);
            color: white;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            padding: 8px 16px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.2);
        }
        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(15, 23, 42, 0.3);
            color: white;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        
        <div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow: hidden; display: flex; flex-direction: column;">
            
            <div class="page-header mx-4 mt-4">
                <h4 class="mb-0 fw-bold" style="color: #0f172a;"><i class="fas fa-table text-primary me-2"></i> Enterprise Stock In Grid</h4>
                <a href="stock_in.php" class="btn btn-premium btn-sm px-4"><i class="fas fa-arrow-left me-2"></i> Back to Stock In</a>
            </div>

            <div class="table-responsive mx-3 mb-3">
                <table class="excel-table table-borderless">
                    <thead>
                        <tr>
                            <th>Company Code</th>
                            <th>Unique ID</th>
                            <th>Serial No. (SL)</th>
                            <th>Product Serial Number</th>
                            <th>Product Name</th>
                            <th>Brand/Model</th>
                            <th>Specification</th>
                            <th>Serial Number</th>
                            <th>Quantity</th>
                            <th>SR Date</th>
                            <th>Consignee Company</th>
                            <th>Challan No.</th>
                            <th>Purchase from</th>
                            <th>Replacement Warranty</th>
                            <th>Service Warranty</th>
                            <th>Purchase for User</th>
                            <th>Purchased for User ID</th>
                            <th>Purchased User Designation</th>
                            <th>Purchased User's Dept.</th>
                            <th>Existing User's Company</th>
                            <th>Present Status</th>
                            <th>Comments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($stock_data) > 0): ?>
                            <?php foreach($stock_data as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['company_code'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['unique_id'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['sl_no'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['product_serial_number'] ?? '') ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($row['product_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['brand_model'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['specification'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['serial_number'] ?? '') ?></td>
                                <td class="text-center fw-bold"><?= htmlspecialchars($row['quantity'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['sr_date'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['consignee_company'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['challan_no'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['purchase_from'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['replacement_warranty'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['service_warranty'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['purchase_for_user'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['purchased_for_user_id'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['purchased_user_designation'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['purchased_user_dept'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['existing_user_company'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['present_status'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['comments'] ?? '') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="22" class="text-center py-4 text-muted">No stock in records found in the database.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
