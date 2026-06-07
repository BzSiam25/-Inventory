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
  <link href="https://fonts.googleapis.com/css2?family=Josefin+Sans:ital,wght@0,100..700;1,100..700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/item.css">
</head>

<body>
  <div class="container py-5">
    <!-- Company Header with Back Button -->
    <div class="company-header d-flex align-items-center mb-4">
      <a href="view_details.php?company=<?= $short_code ?>" class="back-button me-3">
        <i class="fas fa-arrow-left"></i> <!-- Left arrow icon -->
      </a>
      <!-- <h2><?= $company_name ?> Items</h2> -->
      <h2><?= ucfirst($company_name) ?> <?= ucfirst($action) ?> Items</h2>
    </div>


    <?php if ($action == 'entry'): ?>
      <!-- Buttons for Item Selection (Linking to company_category.php page for entry) -->
      <div class="row g-4">
        <?php
        // Loop through the buttons and create a link for each (entry page)
        foreach ($ho_buttons as $button) {
          $category_name = $button[0]; // Get category name
          $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name)); // Convert to lowercase and replace spaces/hyphens with underscores

          // Skip the 'Scrap' button during 'entry' action
          if ($category_name === 'Scrap' && $action === 'entry') {
            continue;
          }

          // Check if short_code is not 'HO' and the button is 'List'
          if ($short_code !== 'HO' && $category_name === 'List') {
            continue;
          }

          // Special case: use formatted_category as filename if category is 'Router and AP'
          $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
          $file_name = str_replace([' ', '-'], '_', strtolower($file_name)); // Ensure it's formatted

          // Generate the dynamic link
          $target_page = "{$file_name}.php?action={$action}&company={$short_code}&category=" . urlencode($file_name);

          $display_name = ($category_name === 'CCTV') ? 'CCTV Camera' : $category_name;
          echo '<div class="col-md-4 col-lg-3 col-sm-6">';
          echo '<a href="' . $target_page . '" class="card-button">';
          echo '<i class="' . $button[1] . '"></i>' . $display_name . '</a>';
          echo '</div>';
        }
        ?>
      </div>
    <?php elseif ($action == 'view'): ?>
      <!-- Buttons for Item Selection (Linking to server.php for view) -->
      <div class="row g-4">
        <?php
        // Loop through the buttons and create a link for each (view action)
        foreach ($ho_buttons as $button) {
          $category_name = $button[0]; // Get the category name
          $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name));

          // Special case: use formatted_category as filename if category is 'Router and AP'
          $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
          $file_name = str_replace([' ', '-'], '_', strtolower($file_name)); // Ensure it's formatted

          $encoded_category = urlencode($file_name); // URL encode the category name
          // Generate the dynamic link
          $target_page = "{$file_name}.php?action=view&company={$short_code}&category={$encoded_category}";

          $display_name = ($category_name === 'CCTV') ? 'CCTV Camera' : $category_name;
          echo '<div class="col-md-4 col-lg-3 col-sm-6">';
          echo '<a href="' . $target_page . '" class="card-button">';
          echo '<i class="' . $button[1] . '"></i>' . $display_name . '</a>';
          echo '</div>';
        }
        ?>
      </div>

    <?php elseif ($action == 'edit'): ?>
      <!-- Buttons for Item Selection (Linking to server.php for edit) -->
      <div class="row g-4">
        <?php
        // Loop through the buttons and create a link for each (edit action)
        foreach ($ho_buttons as $button) {
          $category_name = $button[0]; // Get the category name
          $formatted_category = str_replace([' ', '-'], '_', strtolower($category_name));

          // Skip the 'Scrap' button during 'entry' action
          if ($category_name === 'Scrap' && $action === 'entry') {
            continue; // Skip this button
          }

          // Check if short_code is not 'HO' and the button is 'List'
          if ($short_code !== 'HO' && $category_name === 'List') {
            continue; // Skip this button
          }

          // Special case: use formatted_category as filename if category is 'Router and AP'
          $file_name = ($category_name === 'Router and AP') ? $formatted_category : $category_name;
          $file_name = str_replace([' ', '-'], '_', strtolower($file_name)); // Ensure it's formatted

          $encoded_category = urlencode($file_name); // URL encode the category name

          // Generate the dynamic link
          $target_page = "{$file_name}.php?action=edit&company={$short_code}&category={$encoded_category}";

          $display_name = ($category_name === 'CCTV') ? 'CCTV Camera' : $category_name;
          echo '<div class="col-md-4 col-lg-3 col-sm-6">';
          echo '<a href="' . $target_page . '" class="card-button">';
          echo '<i class="' . $button[1] . '"></i>' . $display_name . '</a>';
          echo '</div>';
        }
        ?>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>