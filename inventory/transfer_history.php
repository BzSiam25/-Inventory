<?php
// Include the config.php file to get the database connection
include('config.php');

// Start the session to retrieve session data
session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id'];

// Pagination setup
$records_per_page = 15;
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $records_per_page;

// Input filters
$search_param = !empty($_GET['search']) ? trim($_GET['search']) : '';
$filter_param = !empty($_GET['filter']) ? trim($_GET['filter']) : '';

// Building conditions
$conditions = [];
$bindings = [];

if ($search_param !== '') {
  $conditions[] = "purbani_serial_number LIKE :search";
  $bindings[':search'] = "%$search_param%";
}
if ($filter_param !== '') {
  $conditions[] = "from_company_code = :filter";
  $bindings[':filter'] = $filter_param;
}

$where_clause = '';
if (!empty($conditions)) {
  $where_clause = ' WHERE ' . implode(' AND ', $conditions);
}

// -----------------------------
// Get total record count
$total_query = "SELECT COUNT(*) AS total FROM transfer_history $where_clause";
$total_stmt = $pdo->prepare($total_query);

// Bind parameters
foreach ($bindings as $key => $val) {
  $total_stmt->bindValue($key, $val);
}

$total_stmt->execute();
$total_result = $total_stmt->fetch(PDO::FETCH_ASSOC);
$total_records = $total_result['total'];
$total_pages = ceil($total_records / $records_per_page);

// -----------------------------
// Get paginated data
$data_query = "SELECT th.*, 
         COALESCE(u.name, a.name) AS emp_name 
  FROM transfer_history th
  LEFT JOIN users u ON th.emp_id = u.emp_id
  LEFT JOIN admin a ON th.emp_id = a.emp_id
  $where_clause
  ORDER BY th.transfer_date DESC
  LIMIT :limit OFFSET :offset";

$data_stmt = $pdo->prepare($data_query);

// Bind dynamic filters
foreach ($bindings as $key => $val) {
  $data_stmt->bindValue($key, $val);
}
// Bind pagination
$data_stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$data_stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$data_stmt->execute();
$transfer_history = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

// -----------------------------
// CSV Export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
  $export_query = "SELECT th.transfer_date, th.from_company_code, th.to_location, th.category, 
         th.purbani_serial_number, th.serial_no, th.emp_id, 
         COALESCE(u.name, a.name) AS emp_name 
  FROM transfer_history th
  LEFT JOIN users u ON th.emp_id = u.emp_id
  LEFT JOIN admin a ON th.emp_id = a.emp_id
  $where_clause
  ORDER BY th.transfer_date DESC";
  $export_stmt = $pdo->prepare($export_query);

  // Bind filters again
  foreach ($bindings as $key => $val) {
    $export_stmt->bindValue($key, $val);
  }

  $export_stmt->execute();
  $rows = $export_stmt->fetchAll(PDO::FETCH_ASSOC);

  // Prepare CSV content
  $csvOutput = "Transfer Date,From Table,To Table,Category,Purbani Serial Number,New Serial Number,Employee ID,Employee Name\n";

  foreach ($rows as $row) {
    $row['transfer_date'] = date('d-m-Y', strtotime($row['transfer_date']));
    $csvOutput .= '"' . $row['transfer_date'] . '","' . $row['from_company_code'] . '","' .
      $row['to_location'] . '","' . $row['category'] . '","' .
      $row['purbani_serial_number'] . '","' . $row['serial_no'] . '","' .
      $row['emp_id'] . '","' . ($row['emp_name'] ?? '') . "\"\n";
  }


  // Output CSV
  header('Content-Type: text/csv');
  header('Content-Disposition: attachment;filename="transfer_history.csv"');
  echo $csvOutput;
  exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Transfer History</title>
  <!-- Link to Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/transfer.css">
  <script>
    // Automatically hide the message after 3 seconds
    setTimeout(function() {
      const messageDiv = document.getElementById('success-message');
      if (messageDiv) {
        messageDiv.style.display = 'none';
      }
    }, 3000);

    function downloadCSV() {
      const url = new URL(window.location.href);
      const searchQuery = url.searchParams.get('search') || '';
      const filterQuery = url.searchParams.get('filter') || '';

      // Construct full URL with both parameters
      const fetchUrl = `${url.pathname}?search=${encodeURIComponent(searchQuery)}&filter=${encodeURIComponent(filterQuery)}`;

      fetch(fetchUrl, {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        })
        .then(response => response.text())
        .then(csv => {
          const blob = new Blob([csv], {
            type: 'text/csv'
          });
          const link = document.createElement('a');
          link.href = URL.createObjectURL(blob);
          link.download = 'transfer_history.csv';
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
        })
        .catch(error => console.error('Error:', error));
    }
  </script>
</head>

<body>
  <div class="container py-5">
    <?php
    if (isset($_GET['message'])) {
      echo "
    <div id='success-message' 
         style='padding: 10px; background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; 
         border-radius: 5px; margin-bottom: 15px; text-align: center; position: relative;'>
        " . htmlspecialchars($_GET['message']) . "
    </div>";
    }
    ?>
    <!-- Header Section with Back Button and Title -->
    <div class="header-container">
      <div class="d-flex justify-content-center align-items-center position-relative py-4">
        <!-- Back Button (Left Aligned) -->
        <a href="dashboard.php" class="back-btn">
          <i class="fas fa-arrow-left me-1"></i> Back
        </a>

        <!-- Centered Title -->
        <h2 class="page-title">Transfer History</h2>
      </div>
    </div>

    <!-- Search Form with CSV Export Button -->
    <div class="search-export-container">
      <form method="GET" action="" class="w-100">
        <div class="row align-items-center">
          <!-- Search bar -->
          <div class="col-md-4">
            <div class="search-wrapper">
              <div class="input-group">
                <input type="text" name="search" class="form-control search-input" placeholder="Search By Purbani Serial Number" value="<?= htmlspecialchars($search_param) ?>">
                <button class="btn search-btn" type="submit">
                  <i class="fas fa-search me-1"></i> Search
                </button>
              </div>
            </div>
          </div>

          <!-- Filter dropdown -->
          <div class="col-md-3">
            <select class="form-select filter-select" name="filter" onchange="this.form.submit()">
              <option value="">All</option>
              <?php
              // Fetch distinct from_company_code values from database
              $company_query = "SELECT DISTINCT from_company_code FROM transfer_history ORDER BY from_company_code";
              $company_stmt = $pdo->query($company_query);
              $companies = $company_stmt->fetchAll(PDO::FETCH_COLUMN);

              foreach ($companies as $company) {
                $selected = (isset($_GET['filter']) && $_GET['filter'] === $company) ? 'selected' : '';
                echo "<option value=\"" . htmlspecialchars($company) . "\" $selected>" . htmlspecialchars($company) . "</option>";
              }
              ?>
            </select>
          </div>


          <!-- CSV button -->
          <div class="col-md-5 text-md-end">
            <button type="button" class="btn export-btn" onclick="downloadCSV()">
              <i class="fas fa-file-download me-1"></i> Save to CSV
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Transfer History Table -->
    <div class="card shadow-sm">
      <div class="card-body">
        <table class="table table-striped table-hover table-bordered">
          <thead class="table-dark">
            <tr>
              <th class="text-center">Transfer Date</th>
              <th class="text-center">From</th>
              <th class="text-center">To</th>
              <th class="text-center">Purbani Serial Number</th>
              <th class="text-center">Serial Number</th>
              <th class="text-center">Employee</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($transfer_history): ?>
              <?php foreach ($transfer_history as $history): ?>
                <tr>
                  <td class="text-center"><?= date('d-m-Y', strtotime($history['transfer_date'])) ?></td>
                  <td class="text-center"><?= $history['from_company_code'] ?></td>
                  <td class="text-center"><?= $history['to_location'] ?></td>
                  <td class="text-center"><?= $history['purbani_serial_number'] ?></td>
                  <td class="text-center"><?= $history['serial_no'] ?></td>
                  <td class="text-center">
                    <?= $history['emp_id'] ?>
                    <?php if (!empty($history['emp_name'])): ?>
                      - <?= htmlspecialchars($history['emp_name']) ?>
                    <?php endif; ?>
                  </td>

                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" class="text-center">No transfer history available.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Pagination Controls -->
  <nav aria-label="Page navigation">
    <ul class="pagination justify-content-center">
      <?php
      $visible_pages = 3;
      $start_page = max(1, $current_page - 1);
      $end_page = min($total_pages, $start_page + $visible_pages - 1);

      // Preserve search and filter parameters
      $search = isset($_GET['search']) ? urlencode($_GET['search']) : '';
      $filter = isset($_GET['filter']) ? urlencode($_GET['filter']) : '';

      function buildPageLink($page, $search, $filter)
      {
        $params = ['page' => $page];
        if ($search !== '') $params['search'] = $search;
        if ($filter !== '') $params['filter'] = $filter;
        return '?' . http_build_query($params);
      }
      ?>

      <!-- Previous Page -->
      <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
        <a class="page-link" href="<?= buildPageLink(max(1, $current_page - 1), $search, $filter) ?>" aria-label="Previous">
          <span aria-hidden="true">&laquo;</span>
        </a>
      </li>

      <!-- Page Numbers -->
      <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
        <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
          <a class="page-link" href="<?= buildPageLink($i, $search, $filter) ?>"><?= $i ?></a>
        </li>
      <?php endfor; ?>

      <!-- Next Page -->
      <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
        <a class="page-link" href="<?= buildPageLink(min($total_pages, $current_page + 1), $search, $filter) ?>" aria-label="Next">
          <span aria-hidden="true">&raquo;</span>
        </a>
      </li>
    </ul>
  </nav>


  <!-- Footer -->
  <div class="text-center mt-4">
    <p>&copy; <?= date('Y') ?> Purbani Group All Rights Reserved.</p>
  </div>

  <!-- Link to Bootstrap 5 JS and Popper.js -->
  <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.min.js"></script>
</body>

</html>