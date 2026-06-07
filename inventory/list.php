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
//$company = $_GET['company']; // 'HO' in this case
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";

// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default to 'entry' if no action is passed

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
$table_name = strtolower($category);

if ($action == 'entry') {
  if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data
    $item_name = $_POST['item_name'];
    $short_name = $_POST['short_name'];

    // Step 1: Get the last ID
    $last_id_stmt = $pdo->prepare("SELECT MAX(id) AS last_id FROM $table_name");
    $last_id_stmt->execute();
    $last_id_row = $last_id_stmt->fetch(PDO::FETCH_ASSOC);
    $new_id = ($last_id_row['last_id'] ?? 0) + 1;

    // Step 2: Insert new record with new ID
    $sql = "INSERT INTO $table_name (id, item_name, short_name) 
            VALUES (:id, :item_name, :short_name)";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $new_id, PDO::PARAM_INT);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':short_name', $short_name);

    if ($stmt->execute()) {
      $_SESSION['message'] = "New record created successfully with ID: $new_id.";
      $_SESSION['alert_type'] = "success";
    } else {
      $_SESSION['message'] = "Error: " . $stmt->errorInfo()[2];
      $_SESSION['alert_type'] = "danger";
    }
  }
} else {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {

      // Extract serial_no from POST data
      $item_name = $_POST['item_name'];

      // Step 1: Prepare SQL to update data in the database
      $sql = "UPDATE $table_name SET 
short_name = :short_name
WHERE item_name = :item_name"; // Update based on id (unique field)

      // Step 2: Prepare the statement
      $stmt = $pdo->prepare($sql);

      // Step 3: Bind parameters from POST data
      $stmt->bindParam(':short_name', $_POST['short_name']);
      $stmt->bindParam(':item_name', $_POST['item_name']); // WHERE condition

      // Step 4: Execute the query
      if ($stmt->execute()) {
        $_SESSION['message'] = "Record updated successfully.";
        $_SESSION['alert_type'] = "success";
      }
    } catch (Exception $e) {
      $_SESSION['message'] = "Error updating record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    // Fetch records again after updating (for display purposes)
    try {
      // Check if a search term is provided
      $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

      // Prepare the query based on whether a search term exists
      if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name 
       WHERE serial_no LIKE :search 
       OR serial_number LIKE :search 
       OR brand_model LIKE :search");
        $stmt->bindValue(':search', "%$search%");
      } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name");
      }

      // Execute the query
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC); // Fetch all records
    } catch (Exception $e) {
      $_SESSION['message'] = "Error fetching items: " . $e->getMessage();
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
  <title>Item Entry Form</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/all.css">
  <script>
    document.addEventListener("DOMContentLoaded", () => {
      const flashMessage = document.getElementById("flashMessage");
      if (flashMessage) {
        setTimeout(() => {
          flashMessage.style.display = "none";
          var action = "<?php echo $action; ?>";
          const companyCode = "<?php echo $short_code; ?>";
          if (action == 'edit') {
            window.location.href = "item.php?company=" + companyCode + "&action=edit";
          }
        }, 3000);
      }
    });
  </script>
</head>

<body>
  <div class="container py-5">
    <!-- Flash Message Section -->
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

    <!-- Form Heading -->
    <h2 class="text-center mb-3"><?= $company_name ?> - <?= $category ?> - <?= ucfirst($action) ?> Report</h2>

    <?php if ($action == 'entry'): ?>
      <div class="item-entry-form-container">
        <form action="list.php?action=entry&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
          <div class="row g-4">
            <div class="col-md-6">
              <div class="form-floating">
                <input type="text" class="form-control" id="item_name" name="item_name" placeholder="Item Name" required>
                <label for="item_name">Item Name</label>
              </div>
            </div>

            <div class="col-md-6">
              <div class="form-floating">
                <input type="text" class="form-control" id="short_name" name="short_name" placeholder="Short Name" required>
                <label for="short_name">Short Name</label>
              </div>
            </div>
          </div>

          <div class="btn-row">
            <a href="item.php?company=<?= $short_code ?>&action=entry" class="btn btn-secondary">Back</a>
            <button type="submit" class="btn btn-primary">Save Item</button>
          </div>
        </form>
      </div>

    <?php elseif ($action == 'view'): ?>

      <?php
      // Ensure company is set
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
      $table_name = strtolower($category);

      // Number of records per page
      $records_per_page = 15;

      // Get the current page number from the URL, default is 1
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Fetch the total number of rows in the table
      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name");
      $total_items_stmt->execute();
      $total_items = $total_items_stmt->fetch()['total'];

      // Calculate the total number of pages
      $total_pages = ceil($total_items / $records_per_page);

      // Prepare the SQL query to fetch the current page's data
      $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

      if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE item_name LIKE :search
       OR short_name LIKE :search  
       LIMIT :offset, :limit");
        $stmt->bindValue(':search', "%$search%");
      } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name LIMIT :offset, :limit");
      }

      $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      ?>
      <!-- Your HTML code remains the same, below is where the company code is printed in the page -->
      <div class="search-container">
        <form class="search-form" action="list.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="view">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="margin-right: 80px; color: green;">Total <?= htmlspecialchars($category) ?>: <?= $total_items ?></h3>
      </div>

      <!-- Table Section -->
      <div class="table-container">
        <table class="table">
          <thead>
            <tr>
              <th>Item Name</th>
              <th>Short Name</th>

            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><?= htmlspecialchars($item['item_name']) ?></td>
                <td><?= htmlspecialchars($item['short_name']) ?></td>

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

    <?php elseif ($action == 'edit'): ?>

      <?php
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
      $table_name = strtolower($category);

      // Number of records per page
      $records_per_page = 15;

      // Get the current page number from the URL, default is 1
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Fetch the total number of rows in the table
      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name");
      $total_items_stmt->execute();
      $total_items = $total_items_stmt->fetch()['total'];

      // Calculate the total number of pages
      $total_pages = ceil($total_items / $records_per_page);

      // Prepare the SQL query to fetch the current page's data
      $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

      if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE item_name LIKE :search
 OR short_name LIKE :search  
 LIMIT :offset, :limit");
        $stmt->bindValue(':search', "%$search%");
      } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name LIMIT :offset, :limit");
      }

      $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      ?>
      <!-- Search Form -->
      <div class="edit_search-container">
        <form class="search-form" action="list.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="margin-right: 80px; color: green;">Total <?= htmlspecialchars($category) ?>: <?= $total_items ?></h3>
      </div>

      <!-- Table Section -->
      <div class="editable-container">
        <table class="editable-table">
          <thead>
            <tr>
              <th>Item Name</th>
              <th>Short Name</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <form action="list.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
                  <td><input type="text" name="item_name" value="<?= htmlspecialchars($item['item_name']) ?>" readonly></td>
                  <td><input type="text" name="short_name" value="<?= htmlspecialchars($item['short_name']) ?>" required></td>
                  <td>
                    <button type="submit" class="save-button">Save</button>
                  </td>
                </form>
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
            <a class="page-link" href="?action=edit&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
              <span aria-hidden="true">&laquo;</span>
            </a>
          </li>

          <!-- Page Numbers -->
          <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
              <a class="page-link" href="?action=edit&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            </li>
          <?php endfor; ?>

          <!-- Next Page Button -->
          <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=edit&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
              <span aria-hidden="true">&raquo;</span>
            </a>
          </li>
        </ul>
      </nav>

    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>