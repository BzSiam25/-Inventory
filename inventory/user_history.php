<?php
include('config.php');
session_start();
if (!isset($_SESSION['emp_id'])) { header("Location: login.php"); exit(); }

$search_query = "";
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
    $stmt = $pdo->prepare("SELECT * FROM user_history WHERE emp_id LIKE :search OR emp_name LIKE :search OR purbani_serial_number LIKE :search ORDER BY clearance_date DESC");
    $stmt->execute([':search' => "%$search_query%"]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM user_history ORDER BY clearance_date DESC LIMIT 100");
    $stmt->execute();
}
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resigned User Device History</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        body { background-color: #f9fafb; font-family: 'Inter', sans-serif; }
        .container-fluid { padding: 2rem !important; max-width: 1300px; margin: auto; }
        .view-table-container { background: #ffffff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border: 1px solid #e5e7eb; overflow-y: auto; overflow-x: auto; max-height: 75vh; margin-top: 1rem; }
        .view-table { width: 100%; border-collapse: separate !important; border-spacing: 0 !important; min-width: max-content; }
        .view-table thead th { background-color: #3498db; color: white; font-weight: 700; font-size: 0.8rem; padding: 12px 20px; position: sticky; top: 0; z-index: 10; white-space: nowrap; }
        .view-table tbody td { font-size: 0.875rem; padding: 14px 20px; border-bottom: 1px solid #e5e7eb; vertical-align: middle; white-space: nowrap; }
        .search-container { background: white; padding: 1rem; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
    
/* Unified Table Header Styling - sticky + brand colour */
.view-table thead th, .table thead th, .edit-table thead th, table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #4a0e4e !important;
    background: #4a0e4e !important;
    color: #ffffff !important;
    border-bottom: none !important;
    box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
}



/* Unified Global Scrollbar - Support for all containers and directions */
::-webkit-scrollbar {
    width: 10px !important;
    height: 10px !important;
}
::-webkit-scrollbar-track {
    background: #f1f5f9 !important;
    border-radius: 5px !important;
}
::-webkit-scrollbar-thumb {
    background-color: #5a6268 !important;
    border-radius: 5px !important;
    border: 2px solid #f1f5f9 !important;
}
/* Firefox Support */
* {
    scrollbar-width: thin !important;
    scrollbar-color: #5a6268 #f1f5f9 !important;
}


/* Unified Search Button Styling */
.search-form button,
.search-container .btn,
.search-container form button,
.search-btn,
.search-btn-pill,
.search-btn-modern,
.search-container button,
.search-container .btn-primary {
    background-color: #5a6268 !important;
    background: #5a6268 !important;
    border-color: #5a6268 !important;
    color: #ffffff !important;
}

/* ===== GLOBAL TABLE LAYOUT RESET (authoritative override) ===== */
/* 1. Stop outer page from horizontally scrolling */
body, .main-content, .container-fluid {
  overflow-x: hidden !important;
}
/* 2. Strictly bound the table container and fix its scrollbars */
.view-table-container {
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: 75vh !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  display: block !important;
  padding: 0 !important;
  margin: 0 auto 1.5rem auto !important;
  box-sizing: border-box !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
}
/* 3. Force the table to behave normally inside the container */
.view-table, .table {
  width: 100% !important;
  min-width: max-content !important;
  margin: 0 !important;
  border-collapse: collapse !important;
  display: table !important;
  table-layout: auto !important;
}</style>
</head>
<body>
    <div class="container-fluid">
        <div class="d-flex align-items-center mb-4">
            <a href="dashboard.php" class="btn btn-light me-3 shadow-sm"><i class="fa fa-arrow-left"></i> Dashboard</a>
            <h2 class="m-0" style="font-weight: 700; color: #111827;">Resigned User Device History</h2>
        </div>
        <div class="search-container">
            <form action="user_history.php" method="GET" class="d-flex m-0">
                <input type="text" class="form-control" name="search" placeholder="Search ID, Name..." value="<?= htmlspecialchars($search_query) ?>" style="border-radius: 8px 0 0 8px; width: 300px;">
                <button type="submit" class="btn btn-primary" style="border-radius: 0 8px 8px 0;"><i class="fa fa-search"></i></button>
            </form>
            <span class="badge bg-secondary px-3 py-2">Total Records: <?= count($records) ?></span>
        </div>
        <div class="view-table-container">
            <table class="view-table">
                <thead><tr><th>Cleared Date</th><th>Emp ID</th><th>Name</th><th>Designation</th><th>Dept</th><th>Resign Date</th><th>Last Day</th><th>Device</th><th>Purbani Serial</th></tr></thead>
                <tbody>
                    <?php if (empty($records)): ?><tr><td colspan="9" class="text-center py-4 text-muted">No history found.</td></tr><?php else: ?>
                        <?php foreach ($records as $row): ?>
                            <tr>
                                <td><?= date('d M Y, h:i A', strtotime($row['clearance_date'])) ?></td>
                                <td><strong><?= htmlspecialchars($row['emp_id']) ?></strong></td>
                                <td><?= htmlspecialchars($row['emp_name']) ?></td>
                                <td><?= htmlspecialchars($row['designation']) ?></td>
                                <td><?= htmlspecialchars($row['department']) ?></td>
                                <td class="text-danger"><?= !empty($row['resign_date']) ? date('d M Y', strtotime($row['resign_date'])) : 'N/A' ?></td>
                                <td class="text-danger"><?= !empty($row['last_working_date']) ? date('d M Y', strtotime($row['last_working_date'])) : 'N/A' ?></td>
                                <td><span class="badge bg-info text-dark"><?= strtoupper(htmlspecialchars($row['device_category'])) ?></span></td>
                                <td class="text-primary fw-bold"><?= htmlspecialchars($row['purbani_serial_number']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
