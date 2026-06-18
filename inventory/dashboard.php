<?php
session_start();

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$message = "";
// Check if the user is an admin
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
$user_factory = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : '';

// Retrieve the emp_id from the session
$emp_id = isset($_SESSION['emp_id']) ? $_SESSION['emp_id'] : '';

// Define an associative array to map factory short names to full names
$factory_names = [
  'HO' => 'Head Office',
  'STML' => 'Shohagpur Textiles Mills LTD.',
  'KSML' => 'Karim Spinning Mills LTD.',
  'KTL' => 'Karim Textile LTD.',
  'PFL' => 'Purbani Fabrics LTD.',
  'PYDL' => 'Purbani Yarn Dyeing LTD.',
  'PRSL' => 'Purbani Rotor Spinning LTD.',
  'PSSL' => 'Purbani Synthetic Spinning LTD.',
  'PFS' => 'Purbani Fashion LTD.'
];

// Define the items dropdown options
$items = [
  'Server',
  'Laptop',
  'Desktop_PC',
  'Printer',
  'Scanner',
  'Router_and_AP',
  'Switch',
  'Photocopier',
  'DVR_NVR',
  'CCTV',
  'Projector',
  'PABX',
  'Attendance_Device',
  'Accessories_and_Others',
  'Scrap'
];

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
  <title>Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/dashboard.css">

  <script>
    setTimeout(() => {
      const flashMessage = document.getElementById("flashMessage");
      if (flashMessage) {
        flashMessage.style.transition = "opacity 0.5s";
        flashMessage.style.opacity = "0";
        setTimeout(() => flashMessage.remove(), 500);
      }
    }, 4000);

    // Pass PHP variable to JavaScript
    const isAdmin = <?php echo json_encode($is_admin); ?>;

    // Wait for DOM to load
    document.addEventListener("DOMContentLoaded", () => {
      if (!isAdmin) {
        // Disable Upload and All Data buttons
        const uploadBtn = document.getElementById("uploadBtn");
        uploadBtn.disabled = true;

        const allDataBtn = document.getElementById("allDataBtn");
        allDataBtn.disabled = true;

        // Disable Recycle Item link
        const recycleBtn = document.getElementById("recycleBtn");
        recycleBtn.classList.add("disabled");
        recycleBtn.setAttribute("tabindex", "-1");
        recycleBtn.setAttribute("aria-disabled", "true");
        recycleBtn.addEventListener("click", function(e) {
          e.preventDefault();
        });

      }

    });

    // Sidebar Toggle Logic (Push Effect)
    document.addEventListener("DOMContentLoaded", () => {
      const sidebarToggle = document.getElementById("sidebarToggle");
      const sidebarClose = document.getElementById("sidebarClose");
      const wrapper = document.getElementById("wrapper");

      if (sidebarToggle && wrapper) {
        sidebarToggle.addEventListener("click", (e) => {
          e.preventDefault();
          wrapper.classList.toggle("toggled");
        });
      }

      if (sidebarClose && wrapper) {
        sidebarClose.addEventListener("click", (e) => {
          e.preventDefault();
          wrapper.classList.add("toggled");
        });
      }
    });
  </script>
</head>

<body>
  <div class="d-flex" id="wrapper">
    <!-- Sidebar -->
    <div id="sidebar-wrapper" class="bg-white border-end">
      <div class="sidebar-heading d-flex justify-content-between align-items-center p-3">
        <img src="img/logo.jpg" alt="Logo" class="img-fluid" style="max-height: 40px;">
        <button id="sidebarClose" class="btn btn-sm btn-light border-0 d-md-none">
          <i class="fas fa-times"></i>
        </button>
      </div>
      <hr class="sidebar-divider-light">
      <div class="list-group list-group-flush px-3">
        <button id="uploadBtn" class="btn btn-menu w-100 mb-3" data-bs-toggle="modal" data-bs-target="#uploadModal">
          <i class="fas fa-upload me-2"></i> Upload
        </button>
        <a id="recycleBtn" href="recyclebin.php" class="btn btn-menu w-100 mb-3 text-decoration-none">
          <i class="fas fa-trash-alt me-2"></i> Recycle Item
        </a>
        <button id="allDataBtn" class="btn btn-menu w-100 mb-3" data-bs-toggle="modal" data-bs-target="#allDataModal">
          <i class="fas fa-table me-2"></i> ALL Table Data
        </button>
        <a href="email_info.php" class="btn btn-menu w-100 mb-3 text-decoration-none">
          <i class="fas fa-envelope me-2"></i> Email Info
        </a>
        <a href="system_info.php" class="btn btn-menu w-100 mb-3 text-decoration-none">
          <i class="fas fa-desktop me-2"></i> System Info
        </a>
        <a href="resign.php" class="btn btn-menu w-100 mb-3 text-decoration-none">
          <i class="fas fa-user-shield me-2"></i> IT Clearance
        </a>
        <a href="user_history.php" class="btn btn-menu w-100 mb-3 text-decoration-none">
          <i class="fa fa-user-clock me-2"></i> User History
        </a>
        <a href="login.php" class="btn btn-danger w-100 mt-4 text-white">
          <i class="fas fa-sign-out-alt me-2"></i> Logout
        </a>
      </div>
    </div>

    <!-- Page Content -->
    <div id="page-content-wrapper" class="flex-grow-1">
      <nav class="navbar navbar-expand-lg navbar-light bg-transparent py-4 px-4">
        <div class="d-flex align-items-center">
          <button id="sidebarToggle" class="btn btn-light border">
            <i class="fas fa-bars"></i>
          </button>
        </div>
      </nav>

      <div class="container-fluid px-4">
        <!-- Flash Message Section -->
        <?php if (isset($_SESSION['message'])): ?>
          <div id="flashMessage" class="d-flex justify-content-center">
            <div class="alert alert-<?= $_SESSION['alert_type'] ?> flash-message text-center px-4 py-2">
              <?= $_SESSION['message'] ?>
            </div>
          </div>
          <?php
          // Clear message after displaying
          unset($_SESSION['message']);
          unset($_SESSION['alert_type']);
          ?>
        <?php endif; ?>

        <h2>Company Dashboard</h2>
        <div class="row g-4">
        <?php
        $factory_icons = [
          'HO' => 'fa-building',
          'STML' => 'fa-rug',
          'KSML' => 'fa-industry',
          'KTL' => 'fa-tshirt',
          'PFL' => 'bi-snow2',
          'PYDL' => 'fa-flask',
          'PRSL' => 'fa-cogs',
          'PSSL' => 'fa-recycle',
          'PFS' => 'fa-person-booth'
        ];

        foreach ($factory_names as $short_code => $full_name) {
          if (!$is_admin && $short_code != $user_factory) {
            continue;
          }
          $icon_class = $factory_icons[$short_code] ?? 'fa-building'; // Default icon
        ?>
          <div class="col-12 col-sm-6 col-md-4 col-lg-3">
            <div class="card factory-card text-center h-100">
              <div class="card-body p-4 d-flex flex-column justify-content-between">
                <div>
                  <?php if (strpos($icon_class, 'bi-') === 0) { ?>
                    <i class="bi <?= $icon_class ?> icon-soft"></i>
                  <?php } else { ?>
                    <i class="fas <?= $icon_class ?> icon-soft"></i>
                  <?php } ?>
                  <h5 class="card-title fw-bold"><?= $full_name ?></h5>
                </div>
                <a href="view_details.php?company=<?= $short_code ?>" class="btn btn-soft w-100 mt-3">
                  <i class="fas fa-eye me-2"></i> View Details
                </a>
              </div>
            </div>
          </div>
        <?php } ?>
      </div>

    </div>


    <!-- Upload Modal -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="uploadModalLabel">Upload Excel File</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form id="uploadForm" action="process_upload.php" method="POST" enctype="multipart/form-data">
              <div class="mb-3">
                <label for="itemSelect" class="form-label">Select Item</label>
                <select name="item" id="itemSelect" class="form-select" required>
                  <option value="" disabled selected>Select Item</option>
                  <?php foreach ($items as $item) : ?>
                    <option value="<?= strtolower($item) ?>"><?= strtolower($item) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label for="excelFile" class="form-label">Select Excel File</label>
                <input type="file" name="excelFile" id="excelFile" class="form-control" accept=".xls,.xlsx" required>
              </div>
              <button type="submit" class="btn btn-success">Submit</button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- All Data Modal -->
    <div class="modal fade" id="allDataModal" tabindex="-1" aria-labelledby="allDataModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="allDataModalLabel">View All Table Data</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <form id="allDataForm" action="all_data.php" method="GET">
              <div class="mb-3">
                <label for="allItemSelect" class="form-label">Select Item</label>
                <select name="item" id="allItemSelect" class="form-select" required>
                  <option value="" disabled selected>Select Item</option>
                  <?php foreach ($items as $item) : ?>
                    <option value="<?= strtolower($item) ?>"><?= strtolower($item) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button type="submit" class="btn btn-primary">View Data</button>
            </form>
          </div>
        </div>
      </div>
    </div>

  </div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>