<?php
// Include the database connection
include('config.php');

session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];

$factory_names = [
  'HO' => 'Head Office',
  'STML' => 'Shohagpur Textiles Mills LTD.',
  'KSML' => 'Karim Spinning Mills LTD.',
  'KTL' => 'Karim Textile LTD.',
  'PFL' => 'Purbani Fabrics LTD.',
  'PYDL' => 'Purbani Yarn Dyeing LTD.',
  'PRSL' => 'Purbani Rotor Spinning LTD.',
  'PSSL' => 'Purbani Synthetic Spinning LTD.',
  'PFS' => 'Purbani Fashion LTD.',
];

// Get the company code from the request
$company_code = isset($_GET['company']) ? $_GET['company'] : '';
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";
$serialNo = 01; // Default starting serial number


// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default to 'entry' if no action is passed

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
$table_name = strtolower($category);

$short_names = [];
if ($category) {
  try {
    $stmt = $pdo->prepare("SELECT short_name FROM list WHERE item_name = :category");
    $stmt->bindParam(':category', $category);
    $stmt->execute();
    $short_names = $stmt->fetchAll(PDO::FETCH_COLUMN);
  } catch (Exception $e) {
    $message = "Error fetching short names: " . $e->getMessage();
    $alert_type = "danger";
  }
}

if ($action == 'entry') {
  if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data and process it
    $company_code = $_POST['company_code'];
    $unique_code = $_POST['unique_code'];
    $item_name = ucfirst(strtolower($category));
    $brand_model = $_POST['brand_model'];
    $specification = $_POST['specification'];
    $purchase_for = $_POST['purchase_for'];
    $existing_dept = $_POST['existing_dept'];
    $user_designation = $_POST['user_designation'];
    $installed_location = $_POST['installed_location'];
    $serial_number = $_POST['serial_number'];
    $purchase_from = $_POST['purchase_from'];
    $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];
    $warranty_period = $_POST['warranty_period'];
    $present_condition = $_POST['present_condition'];
    $comments = $_POST['comments'];
    $emp_id = $_SESSION['emp_id'];

    // Step 1: Query the database to get the last serial number
    $stmt = $pdo->prepare("SELECT MAX(serial_no) AS last_serial_no FROM scanner");
    $stmt->execute();
    $result = $stmt->fetch();

    if ($result['last_serial_no']) {
      $serialNo = $result['last_serial_no'] + 1;
    }

    // Step 2: Generate the Purbani Serial Number
    $purbani_serial_number = $company_code . '-' . $unique_code . '-' . $serialNo;

    // Step 3: Insert data
    $sql = "INSERT INTO scanner (company_code, unique_code, purbani_serial_number, item_name, 
                                    brand_model, specification, purchase_for, existing_dept, user_designation, 
                                    installed_location, serial_number, purchase_from, purchase_date, 
                                    warranty_period, present_condition, comments, serial_no, emp_id) 
            VALUES (:company_code, :unique_code, :purbani_serial_number, :item_name, 
                    :brand_model, :specification, :purchase_for, :existing_dept, :user_designation,
                    :installed_location, :serial_number, :purchase_from, :purchase_date, 
                    :warranty_period, :present_condition, :comments, :serial_no, :emp_id)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':company_code' => $company_code,
        ':unique_code' => $unique_code,
        ':purbani_serial_number' => $purbani_serial_number,
        ':item_name' => $item_name,
        ':brand_model' => $brand_model,
        ':specification' => $specification,
        ':purchase_for' => $purchase_for,
        ':existing_dept' => $existing_dept,
        ':user_designation' => $user_designation,
        ':installed_location' => $installed_location,
        ':serial_number' => $serial_number,
        ':purchase_from' => $purchase_from,
        ':purchase_date' => $purchase_date,
        ':warranty_period' => $warranty_period,
        ':present_condition' => $present_condition,
        ':comments' => $comments,
        ':serial_no' => $serialNo,
        ':emp_id' => $emp_id
    ]);

    $_SESSION['message'] = "New Record created successfully!";
    $_SESSION['alert_type'] = "success";
  }
} elseif ($action == 'edit' && isset($_GET['delete'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        unset($item['delete_flag'], $item['transfer_flag'], $item['location'], $item['scrap_flag']);
        $columns = array_keys($item);
        $placeholders = array_map(fn($col) => ":$col", $columns);
        $item = array_map(fn($value) => $value === null ? '' : $value, $item);
        $values = array_combine($placeholders, $item);

        $insert_query = "INSERT INTO recycle_bin (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $pdo->prepare($insert_query)->execute($values);

        $pdo->prepare("UPDATE $table_name SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number")->execute([':purbani_serial_number' => $purbani_serial_number]);

        $_SESSION['message'] = "Record moved to Recycle Bin!";
        $_SESSION['alert_type'] = "success";
      }
    } catch (Exception $e) {
      $_SESSION['message'] = "Error deleting record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    header("Location: scanner.php?action=edit&company=$company_code&category=$category");
    exit;
} elseif ($action == 'edit' && isset($_GET['scrap'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        unset($item['delete_flag'], $item['transfer_flag'], $item['scrap_flag']);
        if (empty($item['location'])) $item['location'] = $company_code;

        $columns = array_keys($item);
        $placeholders = array_map(fn($col) => ":$col", $columns);
        $values = array_combine($placeholders, $item);

        $pdo->prepare("INSERT INTO scrap (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")")->execute($values);
        $pdo->prepare("UPDATE $table_name SET scrap_flag = 1 WHERE purbani_serial_number = :purbani_serial_number")->execute([':purbani_serial_number' => $purbani_serial_number]);

        $_SESSION['message'] = "Record moved to Scrap!";
        $_SESSION['alert_type'] = "success";
      }
    } catch (Exception $e) {
      $_SESSION['message'] = "Error scrapping item: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    header("Location: scanner.php?action=edit&company=$company_code&category=$category");
    exit;
} elseif ($action == 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['transfer'])) {
    try {
      $purbani_serial_number = $_POST['purbani_serial_number'];
      $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];

      $sql = "UPDATE $table_name SET 
            item_name = :item_name, brand_model = :brand_model, specification = :specification,
            purchase_for = :purchase_for, existing_dept = :existing_dept, user_designation = :user_designation,
            installed_location = :installed_location, serial_number = :serial_number,
            purchase_from = :purchase_from, purchase_date = :purchase_date,
            warranty_period = :warranty_period, present_condition = :present_condition, comments = :comments
        WHERE purbani_serial_number = :purbani_serial_number";

      $stmt = $pdo->prepare($sql);
      $stmt->execute([
        ':item_name' => $_POST['item_name'], ':brand_model' => $_POST['brand_model'], ':specification' => $_POST['specification'],
        ':purchase_for' => $_POST['purchase_for'], ':existing_dept' => $_POST['existing_dept'], ':user_designation' => $_POST['user_designation'],
        ':installed_location' => $_POST['installed_location'], ':serial_number' => $_POST['serial_number'],
        ':purchase_from' => $_POST['purchase_from'], ':purchase_date' => $purchase_date,
        ':warranty_period' => $_POST['warranty_period'], ':present_condition' => $_POST['present_condition'],
        ':comments' => $_POST['comments'], ':purbani_serial_number' => $purbani_serial_number
      ]);

      $_SESSION['message'] = "Record updated successfully!";
      $_SESSION['alert_type'] = "success";
    } catch (Exception $e) {
      $_SESSION['message'] = "Error updating record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Scanner Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link rel="stylesheet" href="css/all.css">
  <style>
    .search-container-modern, .search-container {
      background: white !important;
      padding: 0.5rem 1rem !important;
      border-radius: 10px !important;
      margin-bottom: 0.25rem !important;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05) !important;
      display: flex !important;
      justify-content: space-between !important;
      align-items: center !important;
      flex-wrap: nowrap !important;
      gap: 1rem !important;
    }

    .view-table-container,
    .table-container,
    .edit-table-container,
    .editable-container {
      max-height: 60vh !important;
      width: 100% !important;
      display: block !important;
      overflow-x: auto !important;
      overflow-y: auto !important;
      margin-bottom: 2.5rem !important;
      border: 1px solid #edf2f7;
      border-radius: 15px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      -webkit-overflow-scrolling: touch !important;
      box-sizing: border-box !important;
    }

    .view-table,
    .table,
    .edit-table,
    .editable-table {
      width: 100% !important;
      min-width: max-content !important;
      border-collapse: separate !important;
      border-spacing: 0 !important;
    }

    .view-table th, .view-table td,
    .table th, .table td,
    .edit-table th, .edit-table td,
    .editable-table th, .editable-table td {
      white-space: normal !important;
    }

    .pagination {
      position: relative !important;
      z-index: 50 !important;
      margin-top: 0.25rem !important;
      margin-bottom: 0.25rem !important;
      display: flex;
      justify-content: center;
      flex-wrap: wrap;
      gap: 5px;
    }

    .text-center.mb-3 {
      margin-bottom: 0.25rem !important;
      font-size: 1.5rem !important;
    }

    .main-content-panel {
      background-color: white;
      border-radius: 15px;
      padding: 10px 20px 4px 20px;
    }

    .container, .container-fluid {
      padding-top: 0.5rem !important;
      padding-bottom: 0.25rem !important;
      max-width: 98% !important;
      width: 98% !important;
    }
  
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
  <script>
    function handleOtherOption() {
      const dropdown = document.getElementById("unique_code");
      const inputField = document.getElementById("unique_code_input");
      if (dropdown.value === "Other") {
        dropdown.classList.add("d-none"); inputField.classList.remove("d-none"); inputField.required = true;
        dropdown.removeAttribute("name"); inputField.setAttribute("name", "unique_code");
      } else {
        inputField.classList.add("d-none"); dropdown.classList.remove("d-none"); inputField.removeAttribute("required");
        inputField.removeAttribute("name"); dropdown.setAttribute("name", "unique_code");
      }
    }
    function downloadCSV() {
      const category = "<?= htmlspecialchars($category) ?>";
      const shortCode = "<?= htmlspecialchars($short_code) ?>";
      const searchQuery = "<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>";
      window.location.href = `download_csv.php?category=${category}&short_code=${shortCode}&search=${encodeURIComponent(searchQuery)}`;
    }
    function confirmDelete(purbaniSerialNo) {
      if (confirm('Are you sure?')) window.location.href = `scanner.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&delete=true`;
    }
    function confirmScrap(purbaniSerialNo) {
      if (confirm('Are you sure?')) window.location.href = `scanner.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&scrap=true`;
    }
    function openTransferModal(itemJson, company, category) {
      const item = JSON.parse(itemJson);
      document.getElementById('transferPurbaniSerialNo').value = item.purbani_serial_number;
      document.getElementById('transferCurrentLocation').value = item.installed_location;
      document.getElementById('transferForm').action = `scanner.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}`;
    }
  </script>
</head>
<body>
  <?php $container_class = ($action == 'view' || $action == 'edit') ? 'container-fluid px-4 py-4' : 'container py-2'; ?>
  <div class="<?= $container_class ?> main-content-panel">
    <?php if (isset($_SESSION['message'])): ?>
      <div class="alert alert-<?= $_SESSION['alert_type'] ?>"><?= $_SESSION['message'] ?></div>
      <?php unset($_SESSION['message'], $_SESSION['alert_type']); ?>
    <?php endif; ?>

    <h2 class="text-center mb-3"><?= $company_name ?> - <?= $category ?> - <?= ucfirst($action) ?> Report</h2>

    <?php if ($action == 'entry'): ?>
      <div class="item-entry-form-container">
        <form method="POST">
          <div class="row g-4">
            <div class="col-md-4"><div class="form-floating"><select class="form-select" name="company_code" required><option value="<?= htmlspecialchars($company_code) ?>"><?= htmlspecialchars($company_code) ?></option></select><label>Company Code</label></div></div>
            <div class="col-md-4"><div class="form-floating"><select id="unique_code" name="unique_code" class="form-select" onchange="handleOtherOption()" required><option value=""></option><?php foreach ($short_names as $sn): ?><option value="<?= $sn ?>"><?= $sn ?></option><?php endforeach; ?><option value="Other">Other</option></select><label>Unique Code</label></div><input type="text" class="form-control mt-2 d-none" id="unique_code_input" placeholder="Enter custom code"></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="brand_model"><label>Brand/Model</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="specification"><label>Specification</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="purchase_for"><label>Purchase for</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="existing_dept"><label>Existing User's Dept.</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="user_designation"><label>User Designation</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="installed_location"><label>Installed Location</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="serial_number" required><label>PRD Serial Number *</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="purchase_from"><label>Purchase from</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="date" class="form-control" name="purchase_date" required><label>Purchase Date *</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="warranty_period"><label>Warranty Period</label></div></div>
            <div class="col-md-4"><div class="form-floating"><input type="text" class="form-control" name="present_condition"><label>Present Condition</label></div></div>
            <div class="col-md-12"><div class="form-floating"><textarea class="form-control" name="comments" rows="4"></textarea><label>Comments</label></div></div>
          </div>
          <div class="btn-row mt-4"><a href="item.php?company=<?= $short_code ?>&action=entry" class="btn btn-secondary">Back</a><button type="submit" class="btn btn-primary">Save Item</button></div>
        </form>
      </div>

    <?php elseif ($action == 'view' || $action == 'edit'): ?>
      <?php
      $records_per_page = 20;
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;
      $search = isset($_GET['search']) ? trim($_GET['search']) : '';
      
      $base_where = "((company_code = :company_code AND delete_flag = 0 AND transfer_flag = 0 AND scrap_flag = 0) OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";
      
      if (!empty($search)) {
          $clean_search = $search;
          $search_where = "(serial_no = :exact_search OR serial_number = :exact_search OR brand_model = :exact_search OR purbani_serial_number = :exact_search OR existing_dept = :exact_search)";
          
          $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE ($search_where) AND ($base_where)");
          $stmt->execute([':exact_search' => $clean_search, ':company_code' => $company_code]);
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
          $total_items = count($items);
          $total_pages = 1;

          $summary_stmt = $pdo->prepare("SELECT existing_dept, COUNT(*) as count FROM $table_name WHERE ($search_where) AND ($base_where) GROUP BY existing_dept ORDER BY count DESC");
          $summary_stmt->execute([':exact_search' => $clean_search, ':company_code' => $company_code]);
          $dept_summary = $summary_stmt->fetchAll(PDO::FETCH_ASSOC);
      } else {
          $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM $table_name WHERE $base_where");
          $count_stmt->execute([':company_code' => $company_code]);
          $total_items = $count_stmt->fetchColumn();
          $total_pages = ceil($total_items / $records_per_page);

          $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE $base_where ORDER BY serial_no LIMIT :offset, :limit");
          $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
          $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
          $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
          $stmt->execute();
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
          $dept_summary = [];
      }
      ?>

      <div class="search-container search-container-modern mb-4">
        <form class="d-flex gap-2" method="GET">
          <input type="text" class="form-control" name="search" placeholder="Search" value="<?= htmlspecialchars($search ?? '') ?>" required>
          <input type="hidden" name="action" value="<?= htmlspecialchars($action ?? '') ?>">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code ?? '') ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category ?? '') ?>">
          <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i></button>
        </form>
        <h3 class="mt-3 text-success">Total <?= htmlspecialchars($category ?? '') ?>: <?= $total_items ?></h3>
        <button class="btn btn-secondary btn-sm mt-2" onclick="downloadCSV()"><i class="fa fa-file-csv"></i> Save as CSV</button>
      </div>

      <?php if (!empty($dept_summary)): ?>
        <div class="alert alert-info">
          <h4 class="alert-heading">Department Summary</h4>
          <div class="row row-cols-md-4 g-2">
            <?php foreach ($dept_summary as $sum): ?>
              <div class="col"><div class="p-2 border rounded bg-white d-flex justify-content-between"><span><?= htmlspecialchars($sum['existing_dept'] ?: 'N/A') ?></span><span class="badge bg-primary"><?= $sum['count'] ?></span></div></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="view-table-container table-container">
        <table class="view-table table table-bordered table-striped align-middle">
          <thead class="table-dark">
            <tr>
              <th>company code</th><th>unique code</th><th>serial no</th><th>purbani serial number</th><th>item name</th><th>brand model</th><th>specification</th><th>purchase for</th><th>existing dept</th><th>user designation</th><th>installed location</th><th>serial number</th><th>purchase from</th><th>purchase date</th><th>warranty period</th><th>present_condition</th><th>comments</th>
              <?php if ($action == 'edit'): ?><th>Actions</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <?php if ($action == 'view'): ?>
                  <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['specification'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_for'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['existing_dept'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['user_designation'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['installed_location'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['serial_number'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_from'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['purchase_date'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['warranty_period'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['present_condition'] ?? '') ?></td>
                  <td><?= htmlspecialchars($item['comments'] ?? '') ?></td>
                <?php else: ?>
                  <form method="POST">
                    <input type="hidden" name="purbani_serial_number" value="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>">
                    <input type="hidden" name="serial_no" value="<?= htmlspecialchars($item['serial_no'] ?? '') ?>">
                    <td><input type="text" class="form-control form-control-sm" name="company_code" value="<?= htmlspecialchars($item['company_code'] ?? '') ?>" readonly></td>
                    <td><input type="text" class="form-control form-control-sm" name="unique_code" value="<?= htmlspecialchars($item['unique_code'] ?? '') ?>" readonly></td>
                    <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
                    <td><input type="text" class="form-control form-control-sm" name="item_name" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="brand_model" value="<?= htmlspecialchars($item['brand_model'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="specification" value="<?= htmlspecialchars($item['specification'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="purchase_for" value="<?= htmlspecialchars($item['purchase_for'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="existing_dept" value="<?= htmlspecialchars($item['existing_dept'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="user_designation" value="<?= htmlspecialchars($item['user_designation'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="installed_location" value="<?= htmlspecialchars($item['installed_location'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="serial_number" value="<?= htmlspecialchars($item['serial_number'] ?? '') ?>" readonly></td>
                    <td><input type="text" class="form-control form-control-sm" name="purchase_from" value="<?= htmlspecialchars($item['purchase_from'] ?? '') ?>"></td>
                    <td><input type="date" class="form-control form-control-sm" name="purchase_date" value="<?= htmlspecialchars($item['purchase_date'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="warranty_period" value="<?= htmlspecialchars($item['warranty_period'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="present_condition" value="<?= htmlspecialchars($item['present_condition'] ?? '') ?>"></td>
                    <td><input type="text" class="form-control form-control-sm" name="comments" value="<?= htmlspecialchars($item['comments'] ?? '') ?>"></td>
                    <td>
                      <div class="d-flex gap-1">
                        <button type="submit" class="btn btn-success btn-sm">Save</button>
                        <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete('<?= htmlspecialchars($item['purbani_serial_number'] ?? '', ENT_QUOTES) ?>')">Del</button>
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#transferModal" onclick='openTransferModal(<?= json_encode($item) ?>, "<?= htmlspecialchars($company_code ?? '') ?>", "<?= htmlspecialchars($category ?? '') ?>")'>Trans</button>
                        <button type="button" class="btn btn-warning btn-sm" onclick="confirmScrap('<?= htmlspecialchars($item['purbani_serial_number'] ?? '', ENT_QUOTES) ?>')">Scrap</button>
                      </div>
                    </td>
                  </form>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <nav class="mt-4"><ul class="pagination justify-content-center">
        <?php for($i=1; $i<=$total_pages; $i++): ?>
          <li class="page-item <?= ($i==$page)?'active':'' ?>"><a class="page-link" href="?action=<?= $action ?>&company=<?= $company_code ?>&category=<?= $category ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
      </ul></nav>
    <?php endif; ?>
  </div>

  <!-- Transfer Modal -->
  <div class="modal fade" id="transferModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Transfer Item</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <form id="transferForm" method="POST"><div class="modal-body">
      <input type="hidden" name="purbani_serial_number" id="transferPurbaniSerialNo">
      <input type="hidden" name="transfer" value="true">
      <div class="mb-3"><label class="form-label">New Location</label><select class="form-select" name="new_location" required>
        <?php foreach ($factory_names as $sc => $fn) if($sc != $company_code) echo "<option value='$sc'>$fn ($sc)</option>"; ?>
      </select></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Transfer</button></div></form>
  </div></div></div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
