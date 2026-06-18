<?php
// Include the database connection
include('config.php');

session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];
$message = "";


if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['purbani_serial_number']) && isset($_GET['unique_code'])) {
  $purbani_serial_number = htmlspecialchars($_GET['purbani_serial_number']);
  $unique_code = htmlspecialchars($_GET['unique_code']); // Updated to unique_code

  $table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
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

  // Check if the unique_code exists in the mapping
  if (isset($table_mapping[$unique_code])) {
    $table_name = $table_mapping[$unique_code]; // Get table name
  } else {
    $_SESSION['message'] = "Invalid unique_code provided.";
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }

  try {
    // Start a transaction to ensure both deletions happen together
    $pdo->beginTransaction();

    // Step 1: Delete the item from the target table (server, laptop, etc.)
    $delete_stmt = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
    $delete_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_stmt->execute();

    // Step 2: Delete the item from the recycle_bin table
    $delete_recycle_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number AND unique_code = :unique_code");
    $delete_recycle_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_recycle_stmt->bindValue(':unique_code', $unique_code);
    $delete_recycle_stmt->execute();

    // Commit the transaction if both deletions succeed
    $pdo->commit();

    // Step 3: Set success message and redirect
    $_SESSION['message'] = "Item has been successfully deleted!";
    $_SESSION['alert_type'] = "success";
    header('Location: recyclebin.php?status=deleted');
    exit;
  } catch (PDOException $e) {
    // Rollback in case of an error
    $pdo->rollBack();

    $_SESSION['message'] = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

if (isset($_GET['action']) && $_GET['action'] == 'restore' && isset($_GET['purbani_serial_number']) && isset($_GET['unique_code'])) {
  $purbani_serial_number = htmlspecialchars($_GET['purbani_serial_number']);
  $unique_code = htmlspecialchars($_GET['unique_code']);

  $table_mapping = [
    'SVR' => 'server',
    'LP'  => 'laptop',
    'DC'  => 'desktop_pc',
    'PRNT' => 'printer',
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

  // Check if the unique_code exists in the table mapping
  if (isset($table_mapping[$unique_code])) {
    $table_name = $table_mapping[$unique_code]; // Get the table name for the unique_code
  } else {
    $_SESSION['message'] = "Invalid unique_code provided.";
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error'); // Redirect to the recyclebin page with error status
    exit;
  }

  try {
    // Start a transaction to ensure atomic operations
    $pdo->beginTransaction();

    // Step 1: Update delete_flag in the target table
    $update_stmt = $pdo->prepare("UPDATE $table_name SET delete_flag = 0 WHERE purbani_serial_number = :purbani_serial_number");
    $update_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $update_stmt->execute();

    // Step 2: Delete the item from the recycle_bin table
    $delete_stmt = $pdo->prepare("DELETE FROM recycle_bin WHERE purbani_serial_number = :purbani_serial_number AND unique_code = :unique_code");
    $delete_stmt->bindValue(':purbani_serial_number', $purbani_serial_number);
    $delete_stmt->bindValue(':unique_code', $unique_code);
    $delete_stmt->execute();

    $pdo->commit();

    // Step 3: Set a success message and redirect to the recycle bin page
    $_SESSION['message'] = "Item has been successfully restored!";
    $_SESSION['alert_type'] = "success"; // Success alert
    header('Location: recyclebin.php?status=restored');
    exit;
  } catch (PDOException $e) {
    // Rollback the transaction in case of any error
    $pdo->rollBack();

    // Handle any errors
    $_SESSION['message'] = "Error: " . $e->getMessage();
    $_SESSION['alert_type'] = "danger"; // Error alert
    header('Location: recyclebin.php?status=error');
    exit;
  }
}

// Number of records per page
$records_per_page = 20;

// Get the current page number from the URL, default is 1
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

// Fetch the total number of rows in the table
$total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM recycle_bin");
$total_items_stmt->execute();
$total_items = $total_items_stmt->fetch()['total'];

// Calculate the total number of pages
$total_pages = ceil($total_items / $records_per_page);

// Prepare the SQL query to fetch the current page's data
$search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';
$unique_code_filter = isset($_GET['unique_code']) ? htmlspecialchars($_GET['unique_code']) : '';

// Fetch all unique codes for the dropdown
$unique_codes_stmt = $pdo->prepare("SELECT DISTINCT unique_code FROM recycle_bin");
$unique_codes_stmt->execute();
$unique_codes = $unique_codes_stmt->fetchAll(PDO::FETCH_COLUMN);

if ($search) {
  $stmt = $pdo->prepare("SELECT * FROM recycle_bin WHERE (serial_no LIKE :search OR serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search) AND (:unique_code = '' OR unique_code = :unique_code) LIMIT :offset, :limit");
  $stmt->bindValue(':search', "%$search%");
} else {
  $stmt = $pdo->prepare("SELECT * FROM recycle_bin WHERE (:unique_code = '' OR unique_code = :unique_code) LIMIT :offset, :limit");
}

$stmt->bindValue(':unique_code', $unique_code_filter);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recycle Bin</title>
  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/recycle.css">
</head>

<body>
  <div class="container">
    <?php
    // Check if there's a message in the session and display it
    if (isset($_SESSION['message'])):
      $alert_type = $_SESSION['alert_type']; // success, warning, danger
      $message = $_SESSION['message']; // Message to be displayed
    ?>
      <div id="flashMessage" class="flash-message-container">
        <div class="alert alert-<?= $alert_type ?> flash-message">
          <?= $message ?>
        </div>
      </div>
    <?php
      // Clear the session variables after displaying the message
      unset($_SESSION['message']);
      unset($_SESSION['alert_type']);
    endif; ?>

    <!-- Search Form and Dropdown -->
    <div class="search-container">
      <div class="search-form-container">

        <!-- Left: Back Button -->
        <div class="left-section">
          <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Back
          </a>
        </div>

        <!-- Center: Heading -->
        <div class="center-section">
          <h2 class="recycle-heading">Recycle Item</h2>
        </div>

        <!-- Right: Search -->
        <div class="right-section">
          <form class="search-form" action="recyclebin.php" method="GET">
            <div class="input-group">
              <input type="text" class="form-control" placeholder="Search by serial no, number or brand" name="search" value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
              <input type="hidden" name="action" value="view">
              <div class="input-group-append">
                <button type="submit" class="btn search-btn">
                  <i class="fas fa-search"></i> Search
                </button>
              </div>
            </div>
          </form>
        </div>

      </div>
    </div>


    <!-- Table Section -->
    <div class="table-container">
      <table class="table table-bordered table-striped" id="data-table">
        <thead>
          <tr>
            <th>Company Code</th>
            <th>Unique Code</th>
            <th>Serial No</th>
            <th>Purbani Serial No</th>
            <th>Item Name</th>
            <th>Brand Model</th>
            <th class="specification-column">Specification</th>
            <th>Purchase Date</th>
            <th>Warranty Period</th>
            <th>Present Condition</th>
            <th>Comments</th>
            <th>PRD Serial Number</th>
            <th>Used For</th>
            <th>Installed Location</th>
            <th>Purchase From</th>
            <th>Purchase From Vendor</th>
            <th>Processor</th>
            <th>RAM</th>
            <th>NVMe</th>
            <th>SSD</th>
            <th>HDD</th>
            <th>Display Size</th>
            <th>Existing User</th>
            <th>Existing User ID</th>
            <th>Existing User Designation</th>
            <th>Existing Dept</th>
            <th>Existing Company</th>
            <th>Purchased For User</th>
            <th>Purchased For User Designation</th>
            <th>Purchased For User ID</th>
            <th>Replacement Warranty</th>
            <th>Service Warranty</th>
            <th>Servicing Date</th>
            <th>H/W Replace History</th>
            <th>Motherboard</th>
            <th>Existing User Name</th>
            <th>Purchased For Dept</th>
            <th>Type</th>
            <th>Color/BW</th>
            <th>Toner Cartiage</th>
            <th>Purchase For</th>
            <th>Mode</th>
            <th>Quantity</th>
            <th>Assign Date</th>
            <th>User ID</th>
            <th>User Designation</th>
            <th>User Dept</th>
            <th>Emp ID</th>
            <th class="actions-column">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
              <td class="specification-column"><?= htmlspecialchars($item['specification'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['purchase_date'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['warranty_period'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['present_condition'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['comments'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['prd_serial_number'] ?? $item['serial_number'] ?? '') ?></td>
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
              <td><?= htmlspecialchars($item['servicing_date'] ?? '') ?></td>
              <td>
                <button class="btn btn-link" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? str_replace("\n", '<br>', htmlspecialchars($item['h_w_replace_history'])) : '' ?>">
                  View History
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
              <td><?= htmlspecialchars($item['assign_date'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['user_id'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['user_designation'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['user_dept'] ?? '') ?></td>
              <td><?= htmlspecialchars($item['emp_id'] ?? '') ?></td>
              <td class="actions-column">
                <div class="button-group">
                  <button type="button" class="btn btn-success" onclick="confirmRestore('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')">Restore</button>
                  <button type="button" class="btn btn-danger mt-1" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')">Delete</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination Controls -->
    <nav aria-label="Page navigation">
      <ul class="pagination justify-content-center">
        <!-- Previous Page Button -->
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link" href="?action=view&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
            <span aria-hidden="true">&laquo;</span>
          </a>
        </li>

        <?php
        $visible_pages = 3; // Number of visible pages at a time
        $start = max(1, $page - 1); // Start from current page - 1
        $end = min($total_pages, $start + $visible_pages - 1); // Show only 3 pages

        if ($start > 1) {
          echo '<li class="page-item"><a class="page-link" href="?action=view&page=1&search=' . urlencode($search) . '">1</a></li>';
          if ($start > 2) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
          }
        }

        for ($i = $start; $i <= $end; $i++): ?>
          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link" href="?action=view&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
          </li>
        <?php endfor;

        if ($end < $total_pages) {
          if ($end < $total_pages - 1) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
          }
          echo '<li class="page-item"><a class="page-link" href="?action=view&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
        }
        ?>

        <!-- Next Page Button -->
        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link" href="?action=view&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
            <span aria-hidden="true">&raquo;</span>
          </a>
        </li>
      </ul>
    </nav>
  </div>

  <!-- Modal -->
  <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="historyModalLabel">Hardware Replace History</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="modalHistoryContent">
          <!-- History will be dynamically loaded here -->
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap JS and dependencies -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    /* modal */
    document.addEventListener('DOMContentLoaded', function() {
      const historyModal = document.getElementById('historyModal');

      // Check if the modal exists on the page
      if (historyModal) {
        const modalHistoryContent = document.getElementById('modalHistoryContent');

        // Add event listener to the modal
        historyModal.addEventListener('show.bs.modal', function(event) {
          const button = event.relatedTarget; // Button that triggered the modal
          const history = button.getAttribute('data-history'); // Extract history data

          // Check if there is history content
          if (!history || history.trim() === '') {
            modalHistoryContent.innerHTML = 'No Hardware item changed yet'; // Show message if no history
          } else {
            modalHistoryContent.innerHTML = history.replace(/\n/g, '<br>'); // Update modal content
          }
        });
      }
    });

    function confirmRestore(purbaniSerialNumber, uniqueCode) {
      if (confirm('Are you sure you want to restore this item?')) {
        window.location.href = `recyclebin.php?action=restore&purbani_serial_number=${encodeURIComponent(purbaniSerialNumber)}&unique_code=${encodeURIComponent(uniqueCode)}`;
      }
    }

    function confirmDelete(purbaniSerialNumber, uniqueCode) {
      if (confirm("Are you sure you want to permanently delete this item? This action cannot be undone.")) {
        window.location.href = "recyclebin.php?action=delete&purbani_serial_number=" + encodeURIComponent(purbaniSerialNumber) + "&unique_code=" + encodeURIComponent(uniqueCode);
      }
    }

    setTimeout(function() {
      document.getElementById("flashMessage").style.display = "none";
    }, 3000); // 3000 milliseconds = 3 seconds
  </script>
</body>

</html>