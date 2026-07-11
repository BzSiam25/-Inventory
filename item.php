<?php
session_start(); // Start session to access session data

// Check if emp_id is set in the session
if (!isset($_SESSION['emp_id'])) {
  // Redirect to login page if not logged in
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id']; // Retrieve emp_id from session
// Define the factory names array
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

// Retrieve the company short code, category, and action from the query string
$short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;
$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : ''; // Category from URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default action to 'entry'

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
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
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
    <div class="row g-0" style="padding-top: 15px;">
      <div class="col-md-3 col-lg-2 sidebar-column ps-2">

        <!-- Logo: inside sidebar, does NOT scroll with menu -->
        <div class="sidebar-logo-container" style="text-align: center; padding-bottom: 15px; margin-bottom: 15px; border-bottom: 1px solid rgba(0,0,0,0.05);">
          <a href="dashboard.php">
            <img src="img/logo.png" alt="Purbani Logo" class="img-fluid" style="max-height: 50px; object-fit: contain;">
          </a>
        </div>

        <div class="sticky-top" style="top: 10px; max-height: 82vh; overflow-y: auto; padding-right: 5px;">
          <!-- Dashboard Button -->
          <div class="mb-3">
            <a href="dashboard.php" class="card-button" style="background: white; color: #0f172a;">
              <i class="fas fa-th-large me-2"></i> Dashboard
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

          <?php if ($action == 'entry'): ?>
            <!-- Buttons for Item Selection (Linking to company_category.php page for entry) -->
            <div class="row g-2">
              <?php
              $first_page = null;
              // Loop through the buttons and create a link for each (entry page)
              foreach ($ho_buttons as $button) {
                $category_name = $button[0]; // Get category name
                $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name));

                if ($category_name === 'Scrap' && $action === 'entry') continue;
                if ($short_code !== 'HO' && $category_name === 'List') continue;

                $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
                $file_name = str_replace([' ', '-'], '_', strtolower($file_name));
                $target_page = "{$file_name}.php?action={$action}&company={$short_code}&category=" . urlencode($file_name);
                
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
          <?php elseif ($action == 'view'): ?>
            <!-- Buttons for Item Selection (Linking to server.php for view) -->
            <div class="row g-2">
              <?php
              $first_page = null;
              // Loop through the buttons and create a link for each (view action)
              foreach ($ho_buttons as $button) {
                $category_name = $button[0];
                $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name));

                $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
                $file_name = str_replace([' ', '-'], '_', strtolower($file_name));
                $encoded_category = urlencode($file_name);
                $target_page = "{$file_name}.php?action=view&company={$short_code}&category={$encoded_category}";
                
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
          <?php elseif ($action == 'edit'): ?>
            <!-- Buttons for Item Selection (Linking to server.php for edit) -->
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
                $encoded_category = urlencode($file_name);
                $target_page = "{$file_name}.php?action=edit&company={$short_code}&category={$encoded_category}";
                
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
          <?php endif; ?>
        </div>
      </div>
      <div class="col-md-9 col-lg-10 pe-2">
        <div class="content-frame-container shadow-sm rounded-4 overflow-hidden bg-white" style="height: 80vh; border: 1px solid #dee2e6; pointer-events: auto !important; z-index: 5 !important; position: relative !important;">
          <iframe name="content-frame" id="content-frame" src="<?= $first_page ?>" frameborder="0" style="width: 100%; height: 100%; pointer-events: auto !important; z-index: 10 !important; position: relative !important;"></iframe>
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
