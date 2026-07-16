<?php
include 'config.php';
session_start(); // Start session to access session data

// Check if emp_id is set in the session
if (!isset($_SESSION['emp_id'])) {
  // Redirect to login page if not logged in
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id']; // Retrieve emp_id from session
$factory_names = get_factory_names();

// Retrieve the company short code, category, and action from the query string
$short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;
$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : ''; // Category from URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default action to 'entry'

if ($action === 'transfer') {
    $redir_url = "transfer_history.php";
    $params = [];
    if ($short_code) $params['company'] = $short_code;
    if ($category) $params['category'] = $category;
    if (!empty($params)) {
        $redir_url .= "?" . http_build_query($params);
    }
    header("Location: $redir_url");
    exit();
}

// Get the full name of the company based on the short code
$company_name = isset($factory_names[$short_code]) ? $factory_names[$short_code] : 'Unknown Company';

// Define the buttons for Head Office (HO)
$ho_buttons = [
  ['Server', 'fas fa-server'],
  ['Laptop', 'fas fa-laptop'],
  ['Desktop-PC', 'fas fa-desktop'],
  ['Printer', 'fas fa-print'],
  ['Scanner', 'fas fa-qrcode'],
  ['Router and AP', 'fas fa-wifi'],
  ['Switch', 'fas fa-exchange-alt'],
  ['Photocopier', 'fas fa-copy'],
  ['DVR-NVR', 'fas fa-video'],
  ['CCTV', 'fas fa-camera'],
  ['Projector', 'fas fa-film'],
  ['PABX', 'fas fa-phone'],
  ['Attendance Device', 'fas fa-fingerprint'],
  ['Accessories and Others', 'fas fa-tools'],
  ['Scrap', 'fas fa-recycle'],
  ['List', 'fas fa-list']
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $company_name ?> Items</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/item.css">
<style>
/* Strictly lock the outer scrollbar ONLY for the iframe wrapper page */
html, body {
height: 100vh !important;
max-height: 100vh !important;
overflow: hidden !important;
pointer-events: auto !important;
}
</style>
</head>

<body>
  <div class="container-fluid p-0">
    <div class="row g-0">
      <div class="col-md-3 col-lg-2 sidebar-column">

        <div class="sidebar-logo-container">
          <a href="dashboard.php">
            <img src="img/logo.png" alt="Logo">
          </a>
        </div>

        <div class="sticky-top" style="top: 0;">
          <!-- Dashboard Button -->
          <div class="mb-3">
            <a href="dashboard.php" class="card-button">
              <i class="fas fa-th-large"></i> Dashboard
            </a>
          </div>
          <?php
          // Pre-determine which category button should be active on page load
          $active_file = null;
          foreach ($ho_buttons as $button) {
            $category_name = $button[0];
            if ($category_name === 'Scrap' && $action === 'entry') continue;
            if ($short_code !== 'HO' && $category_name === 'List') continue;

            $file_name = ($category_name === 'Router and AP') ? str_replace([' ', '-'], '_', strtolower($category_name)) : $category_name;
            $file_name = str_replace([' ', '-'], '_', strtolower($file_name));
            if ($category === $file_name) {
              $active_file = $file_name;
              break;
            }
          }
          if ($active_file === null) {
            foreach ($ho_buttons as $button) {
              $category_name = $button[0];
              if ($category_name === 'Scrap' && $action === 'entry') continue;
              if ($short_code !== 'HO' && $category_name === 'List') continue;

              $file_name = ($category_name === 'Router and AP') ? str_replace([' ', '-'], '_', strtolower($category_name)) : $category_name;
              $file_name = str_replace([' ', '-'], '_', strtolower($file_name));
              $active_file = $file_name;
              break;
            }
          }
          ?>

          <div class="row g-2">
              <?php
              $first_page = null;
              foreach ($ho_buttons as $button) {
                $category_name = $button[0];
                $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name));

                if ($category_name === 'Scrap' && $action === 'entry') continue;
                if ($short_code !== 'HO' && $category_name === 'List') continue;

                $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
                $file_name = str_replace([' ', '-'], '_', strtolower($file_name));
                $target_page = "{$file_name}.php?action={$action}&company={$short_code}&category=" . urlencode($file_name);
                if (isset($_GET['tab'])) {
                    $target_page .= "&tab=" . urlencode($_GET['tab']);
                }

                $is_active = ($file_name === $active_file);
                if ($is_active) $first_page = $target_page;

                $display_name = ($category_name === 'CCTV') ? 'CCTV Camera' : $category_name;
                echo '<div class="col-12">';
                echo '<a href="' . $target_page . '" class="card-button ' . ($is_active ? 'active' : '') . '" target="content-frame" onclick="setActive(this)">';
                echo '<i class="' . $button[1] . '"></i>' . $display_name . '</a>';
                echo '</div>';
              }
              ?>
            </div>
        </div>
      </div>
      <div class="col-md-9 col-lg-10">
        <div class="content-frame-container">
          <iframe name="content-frame" id="content-frame" src="<?= $first_page ?: 'server.php?action=' . urlencode($action) . '&company=' . urlencode($short_code) . '&category=server' ?>" frameborder="0"></iframe>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function setActive(element, shouldPushState = true) {
      document.querySelectorAll('.card-button').forEach(btn => btn.classList.remove('active'));
      element.classList.add('active');

      // Update browser URL to reflect the current section being viewed
      try {
        const href = element.getAttribute('href');
        if (href) {
          const params = new URLSearchParams(href.split('?')[1] || '');
          const category = params.get('category') || '';
          const action   = params.get('action')   || '<?= $action ?>';
          const company  = params.get('company')  || '<?= $short_code ?>';
          const label    = element.innerText.trim();

          // Build a clean URL for the address bar
          const newUrl = `item.php?company=${encodeURIComponent(company)}&action=${encodeURIComponent(action)}&category=${encodeURIComponent(category)}&section=${encodeURIComponent(label)}`;
          
          if (shouldPushState) {
            history.pushState({ category, action, company, label }, label, newUrl);
          } else {
            history.replaceState({ category, action, company, label }, label, newUrl);
          }

          // Update the page title too
          document.title = label + ' — ' + '<?= $company_name ?>';
        }
      } catch(e) {}
    }

    // On page load, also update URL to reflect the default active section
    window.addEventListener('DOMContentLoaded', () => {
      const firstActive = document.querySelector('.card-button.active');
      if (firstActive) setActive(firstActive, false);
    });

    // Synchronize iframe and sidebar button active status with browser back/forward buttons
    window.addEventListener('popstate', (event) => {
      if (event.state) {
        const { category } = event.state;
        const targetBtn = Array.from(document.querySelectorAll('.card-button')).find(btn => {
          const href = btn.getAttribute('href');
          if (href) {
            const params = new URLSearchParams(href.split('?')[1] || '');
            return params.get('category') === category;
          }
          return false;
        });

        if (targetBtn) {
          // Set active state on button without pushing new history entry
          setActive(targetBtn, false);
          // Load corresponding page in the iframe
          const iframe = document.getElementById('content-frame');
          if (iframe) {
            iframe.src = targetBtn.getAttribute('href');
          }
        }
      }
    });
  </script>
  
  <!-- Global Employee Autofill -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="js/employee_autofill.js"></script>
</body>

</html>
