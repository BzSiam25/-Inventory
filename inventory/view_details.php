<?php
include 'config.php'; // Include database configuration

// Start the session to retrieve session data
session_start();
// Check if emp_id is set in the session
if (!isset($_SESSION['emp_id'])) {
  // Redirect to login page if not logged in
  header("Location: login.php");
  exit(); // Stop further execution
}

// Store emp_id in a JavaScript variable for console.log
$emp_id = $_SESSION['emp_id'];

// Check if emp_id exists in users table
$is_user = false;

try {
  $query = "SELECT COUNT(*) FROM users WHERE emp_id = :emp_id";
  $stmt = $pdo->prepare($query);
  $stmt->execute(['emp_id' => $emp_id]);
  $is_user = $stmt->fetchColumn() > 0;
} catch (PDOException $e) {
  $is_user = false;
}
// Define the factory names array locally in view_details.php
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

// Retrieve the company short code from the query string
$short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;

// Get the full name of the company based on the short code
$company_name = isset($factory_names[$short_code]) ? $factory_names[$short_code] : 'Unknown Company';

// Define labels and table suffixes for different companies
$labels_tables = [
  'Total Server' => 'server',
  'Total Laptop' => 'laptop',
  'Total Desktop' => 'desktop_pc',
  'Total Printer' => 'printer',
  'Total Scanner' => 'scanner',
  'Total Router-AP' => 'router_and_ap',
  'Total Switch' => 'switch',
  'Total Photocopier' => 'photocopier',
  'Total DVR-NVR' => 'dvr_nvr',
  'Total CCTV' => 'cctv',
  'Total Projector' => 'projector',
  'Total PABX' => 'pabx',
  'Total Attendance Device' => 'attendance_device',
];

// Get user search input
$search_value = htmlspecialchars($_GET['search'] ?? '');
$search_table = '';
$table_data = [];
$paginated_data = [];
$error_message = '';

if (!empty($search_value)) {
  // Normalize search input (e.g., Laptop -> laptop)
  $normalized_search = strtolower(str_replace([' ', '-'], '_', $search_value));

  // Construct partial table name
  $search_table = $normalized_search;

  try {
    // Query to check if table exists
    $query = "SHOW TABLES LIKE :table_pattern";
    $stmt = $pdo->prepare($query);
    $stmt->execute([':table_pattern' => $search_table . '%']);
    $matched_table = $stmt->fetchColumn();

    if ($matched_table) {
      try {
        // Fetch column names excluding unwanted ones
        $query = "SHOW COLUMNS FROM `$matched_table`";
        $stmt = $pdo->prepare($query);
        $stmt->execute();
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Remove unwanted columns
        $excluded_columns = ['delete_flag', 'scrap_flag', 'location', 'created_at', 'updated_at', 'transfer_flag'];
        $selected_columns = array_diff($columns, $excluded_columns);

        if (!empty($selected_columns)) {
          $columns_list = implode(", ", array_map(fn($col) => "`$col`", $selected_columns));

          // Fetch only required columns from the table where company_code matches
          $query = "SELECT $columns_list FROM `$matched_table` WHERE (company_code = :company_code AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0) OR (transfer_flag = 1 AND location = :company_code AND delete_flag = 0 AND scrap_flag = 0)";
          $stmt = $pdo->prepare($query);
          $stmt->execute([':company_code' => $short_code]);
          $table_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
          $table_data = [];
        }
      } catch (PDOException $e) {
        $error_message = "Error: " . htmlspecialchars($e->getMessage());
      }
    } else {
      echo "<script>
                alert('No table found for \"$search_value\". Please try again.');
                window.location.href = 'http://localhost/inventory_system/view_details.php?company=" . htmlspecialchars($short_code) . "';
            </script>";
    }
  } catch (PDOException $e) {
    $error_message = "Error: " . htmlspecialchars($e->getMessage());
  }
}

// Pagination
$total_results = count($table_data);
$results_per_page = 12;
$total_pages = ceil($total_results / $results_per_page);
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, min($page, $total_pages));
$start_row = ($page - 1) * $results_per_page;

// Paginate data
$paginated_data = array_slice($table_data, $start_row, $results_per_page);


$data = [];



// Fetch counts for each label dynamically using PDO
foreach ($labels_tables as $label => $table_name) { // Table names are now direct (e.g., 'server', 'laptop')
  $query = "SELECT COUNT(*) as total FROM `$table_name` 
            WHERE ((company_code = :company_code AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0) 
            OR (transfer_flag = 1 AND location = :company_code AND delete_flag = 0 AND scrap_flag = 0))"; // Modified condition

  try {
    $stmt = $pdo->prepare($query);
    $stmt->execute([':company_code' => $short_code]); // Bind parameter to prevent SQL injection
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $data[] = [
      'label' => $label,
      'total' => $result ? $result['total'] : 0, // Default to 0 if no result
    ];
  } catch (PDOException $e) {
    $data[] = [
      'label' => $label,
      'total' => 0, // Default to 0 if query fails
    ];
  }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Details</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/view_details.css">
</head>

<body>

  <div class="container-fluid"> <!-- Changed to container for fixed-width -->
    <div class="company-header">
      <!-- Back Button -->
      <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> <!-- Left arrow icon -->
      </a>
      <!-- Company Name -->
      <h3><?= $company_name ?> Details</h3>
    </div>


    <div class="container-main">
      <!-- Left Container - 80% Area -->
      <div class="left-container">
        <div class="card card-custom">
          <div class="card-body">
            <div class="row justify-content-between">
              <!-- Ledger Entry and View/Edit buttons -->
              <div class="col-auto mt-3">
                <a href="item.php?company=<?= $short_code ?>&action=entry" class="btn btn-custom">Entry</a>
              </div>
              <div class="col-auto mt-3">
                <a href="item.php?company=<?= $short_code ?>&action=view" class="btn btn-custom">View</a>
              </div>
              <?php if (!$is_user): ?>
                <div class="col-auto mt-3">
                  <a href="item.php?company=<?= $short_code ?>&action=edit" class="btn btn-custom">Edit</a>
                </div>
              <?php endif; ?>
              <div class="col-auto mt-3">
                <a href="transfer_history.php" class="btn btn-custom">Transfer History</a>
              </div>

              <!-- Search Input and Button -->
              <div class="col-auto">
                <form method="GET" class="input-group">
                  <input type="hidden" name="company" value="<?= $short_code ?>">
                  <div class="form-outline">
                    <input type="text" id="search-input" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" class="form-control" placeholder="Search Table" />
                  </div>
                  <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                  </button>
                </form>
              </div>
            </div>

          </div>
        </div>

        <div class="content-list mt-3">
          <div class="table">
            <?php if ($search_table && !empty($paginated_data)): ?>
              <table>
                <thead>
                  <tr>
                    <?php foreach (array_keys($paginated_data[0]) as $column): ?>
                      <th><?= htmlspecialchars($column) ?></th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($paginated_data as $row): ?>
                    <tr>
                      <?php foreach ($row as $column => $value): ?>
                        <td>
                          <?php if ($column === 'h_w_replace_history'): ?>
                            <button class="view-details-btn" data-details="<?= htmlspecialchars($value) ?>" data-bs-toggle="modal" data-bs-target="#detailsModal">View Details</button>
                          <?php else: ?>
                            <?= isset($value) ? htmlspecialchars($value) : '' ?>
                          <?php endif; ?>
                        </td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php elseif ($search_table && empty($paginated_data)): ?>
              <p>No data found for table <strong><?= htmlspecialchars($search_table) ?></strong>.</p>
            <?php elseif (isset($error_message)): ?>
              <p class="text-danger"><?= $error_message ?></p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Modal -->
        <div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
          <div class="modal-dialog">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="detailsModalLabel">Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body" id="modalBodyContent">
                <!-- Details will be inserted here -->
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
              </div>
            </div>
          </div>
        </div>

        <nav aria-label="Page navigation">
          <ul class="pagination justify-content-center">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= max(1, $page - 1) ?>" aria-label="Previous">
                <span aria-hidden="true">&laquo;</span>
              </a>
            </li>

            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
              <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= $i ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= min($total_pages, $page + 1) ?>" aria-label="Next">
                <span aria-hidden="true">&raquo;</span>
              </a>
            </li>
          </ul>
        </nav>
      </div>

      <div class="right-container">
        <div class="inner-container"></div>
      </div>

    </div>

  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.addEventListener("DOMContentLoaded", function() {

      const innerContainer = document.querySelector(".right-container .inner-container");
      const items = <?= json_encode($data); ?>; // PHP data converted to JavaScript array
      const chunkSize = 8; // Number of items to display at a time
      let currentIndex = 0;

      // Function to update the inner container
      const updateInnerContainer = () => {
        // Clear the container
        innerContainer.innerHTML = "";

        // Display the next set of items (chunk of 8)
        const chunk = items.slice(currentIndex, currentIndex + chunkSize);

        chunk.forEach(item => {
          const div = document.createElement("div");
          div.className = "summary-info";
          div.innerHTML = `<h6>${item.label}:</h6><p>${item.total}</p>`; // Correctly accessing object properties
          innerContainer.appendChild(div);
        });

        // Update the index to the next chunk
        currentIndex += chunkSize;
        if (currentIndex >= items.length) {
          currentIndex = 0; // Reset to the start when reaching the end
        }
      };

      // Initial display
      updateInnerContainer();

      // Update every 8 seconds
      setInterval(updateInnerContainer, 8000);
    });

    document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll(".view-details-btn").forEach(button => {
      button.addEventListener("click", function() {
        const details = this.getAttribute("data-details");
        document.getElementById("modalBodyContent").innerText = details;
      });
    });
  });
  </script>
</body>

</html>