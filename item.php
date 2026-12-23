<?php
include 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if emp_id is set in the session
if (!isset($_SESSION['emp_id'])) {
  // Redirect to login page if not logged in
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}

$emp_id = $_SESSION['emp_id']; // Retrieve emp_id from session
$factory_names = get_factory_names();

// Retrieve the company short code, category, and action from the query string
$is_super_admin = is_super_admin();
$user_factory = get_user_company();
if (!$is_super_admin) {
    $short_code = $user_factory;
} else {
    $short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : 'HO';
}
$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : ''; // Category from URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default action to 'entry'

if ($action === 'transfer') {
    $redir_url = "transfer_center.php";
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

// Fetch active categories from the database
try {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE status = 'active' ORDER BY id ASC");
    $stmt->execute();
    $db_categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Graceful fallback to static array if database table is not created yet
    $db_categories = [
        ['name' => 'Server', 'slug' => 'server', 'icon_class' => 'fas fa-server'],
        ['name' => 'Laptop', 'slug' => 'laptop', 'icon_class' => 'fas fa-laptop'],
        ['name' => 'Desktop-PC', 'slug' => 'desktop_pc', 'icon_class' => 'fas fa-desktop'],
        ['name' => 'Printer', 'slug' => 'printer', 'icon_class' => 'fas fa-print'],
        ['name' => 'Scanner', 'slug' => 'scanner', 'icon_class' => 'fas fa-qrcode'],
        ['name' => 'Router and AP', 'slug' => 'router_and_ap', 'icon_class' => 'fas fa-wifi'],
        ['name' => 'Switch', 'slug' => 'switch', 'icon_class' => 'fas fa-exchange-alt'],
        ['name' => 'Photocopier', 'slug' => 'photocopier', 'icon_class' => 'fas fa-copy'],
        ['name' => 'DVR-NVR', 'slug' => 'dvr_nvr', 'icon_class' => 'fas fa-video'],
        ['name' => 'CCTV Camera', 'slug' => 'cctv', 'icon_class' => 'fas fa-camera'],
        ['name' => 'Projector', 'slug' => 'projector', 'icon_class' => 'fas fa-film'],
        ['name' => 'PABX', 'slug' => 'pabx', 'icon_class' => 'fas fa-phone'],
        ['name' => 'Attendance Device', 'slug' => 'attendance_device', 'icon_class' => 'fas fa-fingerprint'],
        ['name' => 'Accessories and Others', 'slug' => 'accessories_and_others', 'icon_class' => 'fas fa-tools']
    ];
}

// Append special options: Scrap
$categories_list = $db_categories;
$categories_list[] = ['name' => 'Scrap', 'slug' => 'scrap', 'icon_class' => 'fas fa-recycle'];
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
  <link rel="stylesheet" href="css/item.css?v=<?= filemtime(__DIR__ . '/css/item.css') ?>">
  <link rel="stylesheet" href="css/item_topnav.css?v=20261129-2">
  <?php if ($action === 'view'): ?><link rel="stylesheet" href="css/item_view_premium.css?v=20261129-2"><?php endif; ?>
<style>
/* Strictly lock the outer scrollbar ONLY for the iframe wrapper page */
html, body {
height: 100vh !important;
max-height: 100vh !important;
overflow: hidden !important;
pointer-events: auto !important;
}
</style>
<?php require_once __DIR__ . '/partials/select_menu.php'; ?>
</head>

<body>
  <?php include 'toast.php'; ?>
  <div class="container-fluid p-0">
    <div class="row g-0">
      <div class="col-md-3 col-lg-2 sidebar-column">

        <div class="sidebar-logo-container">
          <a href="dashboard.php">
            <img src="img/logo_transparent.png" alt="Logo">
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
          foreach ($categories_list as $cat) {
            $cat_slug = $cat['slug'];
            $cat_name = $cat['name'];
            if ($cat_name === 'Scrap' && $action === 'entry') continue;
            if ($short_code !== 'HO' && $cat_name === 'List') continue;

            if ($category === $cat_slug) {
              $active_file = $cat_slug;
              break;
            }
          }
          if ($active_file === null) {
            foreach ($categories_list as $cat) {
              $cat_slug = $cat['slug'];
              $cat_name = $cat['name'];
              if ($cat_name === 'Scrap' && $action === 'entry') continue;
              if ($short_code !== 'HO' && $cat_name === 'List') continue;

              $active_file = $cat_slug;
              break;
            }
          }
          ?>

          <div class="row g-2">
              <?php
              $first_page = null;
              foreach ($categories_list as $cat) {
                $cat_name = $cat['name'];
                $cat_slug = $cat['slug'];
                $icon_class = $cat['icon_class'];

                if ($cat_name === 'Scrap' && $action === 'entry') continue;
                if ($short_code !== 'HO' && $cat_name === 'List') continue;

                $physical_file = "{$cat_slug}.php";
                $base_file = file_exists($physical_file) ? "{$cat_slug}.php" : "category_template.php";
                
                $target_page = "{$base_file}?action={$action}&company={$short_code}&category=" . urlencode($cat_slug);
                if (isset($_GET['tab'])) {
                    $target_page .= "&tab=" . urlencode($_GET['tab']);
                }
                if (isset($_GET['selected_cat'])) {
                    $target_page .= "&selected_cat=" . urlencode($_GET['selected_cat']);
                }
                if (isset($_GET['search'])) {
                    $target_page .= "&search=" . urlencode($_GET['search']);
                }

                $is_active = ($cat_slug === $active_file);
                if ($is_active) {
                    $first_page = $target_page;
                    if ($action === 'entry' && !empty($_GET['stock'])) $first_page .= '&stock=' . (int)$_GET['stock'];
                }

                echo '<div class="col-12">';
                echo '<a href="' . $target_page . '" class="card-button ' . ($is_active ? 'active' : '') . '" target="content-frame" onclick="setActive(this)" data-category="' . htmlspecialchars($cat_slug) . '" data-action="' . htmlspecialchars($action) . '" data-base-url="' . htmlspecialchars($base_file) . '">';
                echo category_icon_html($cat,20) . htmlspecialchars($cat_name) . '</a>';
                echo '</div>';
              }
              ?>
            </div>
        </div>
      </div>
      <div class="col-md-9 col-lg-10">
        <!-- ── Top Navigation Bar ── -->
        <div class="item-topnav" id="item-topnav">
          <div class="item-topnav-left">
            <a href="view_details.php?company=<?= urlencode($short_code) ?>" class="btn item-back-btn" title="Back to Company Details">
              <i class="fas fa-arrow-left"></i> Back
            </a>
            <span class="item-topnav-breadcrumb" id="topnav-breadcrumb">
              <i class="fas fa-building"></i>
              <span id="topnav-company-label"><?= htmlspecialchars($company_name) ?></span>
              <span class="topnav-sep">/</span>
              <span id="topnav-section-label">—</span>
            </span>
          </div>
          <div class="item-topnav-right">
            <div class="dropdown" id="company-switcher-dropdown">
              <button class="btn item-company-btn dropdown-toggle" type="button" id="companySwitcherBtn" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-building"></i>
                <span id="company-btn-label"><?= htmlspecialchars($short_code) ?> — <?= htmlspecialchars($company_name) ?></span>
                <i class="fas fa-chevron-down ms-1 dropdown-chevron"></i>
              </button>
              <ul class="dropdown-menu dropdown-menu-end company-dropdown-menu" aria-labelledby="companySwitcherBtn">
                <li class="dropdown-header-item"><i class="fas fa-sitemap"></i> Switch Company</li>
                <li><hr class="dropdown-divider"></li>
                <?php foreach ($factory_names as $code => $name): ?>
                <li>
                  <a class="dropdown-item company-option <?= ($code === $short_code) ? 'active-company' : '' ?>"
                     href="#"
                     data-code="<?= htmlspecialchars($code) ?>"
                     data-name="<?= htmlspecialchars($name) ?>">
                    <span class="company-badge"><?= htmlspecialchars($code) ?></span>
                    <span class="company-full-name"><?= htmlspecialchars($name) ?></span>
                    <?php if ($code === $short_code): ?><i class="fas fa-check ms-auto"></i><?php endif; ?>
                  </a>
                </li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        </div>
        <!-- ── Iframe Content ── -->
        <div class="content-frame-container">
          <iframe name="content-frame" id="content-frame" src="<?= ($first_page ? $first_page . '&t=' . time() : 'server.php?action=' . urlencode($action) . '&company=' . urlencode($short_code) . '&category=server&t=' . time()) ?>" frameborder="0"></iframe>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // ── Active category tracking ──────────────────────────────────────────
    let _currentCategory = '<?= $category ?>';
    let _currentAction   = '<?= $action ?>';
    let _currentCompany  = '<?= $short_code ?>';

    function setActive(element, shouldPushState = true) {
      document.querySelectorAll('.card-button').forEach(btn => btn.classList.remove('active'));
      element.classList.add('active');

      try {
        const href = element.getAttribute('href');
        if (href) {
          const params = new URLSearchParams(href.split('?')[1] || '');
          _currentCategory = params.get('category') || _currentCategory;
          _currentAction   = params.get('action')   || _currentAction;
          _currentCompany  = params.get('company')  || _currentCompany;
          const label = element.innerText.trim();

          // Update breadcrumb section label
          const sectionEl = document.getElementById('topnav-section-label');
          if (sectionEl) sectionEl.textContent = label;

          const newUrl = `item.php?company=${encodeURIComponent(_currentCompany)}&action=${encodeURIComponent(_currentAction)}&category=${encodeURIComponent(_currentCategory)}&section=${encodeURIComponent(label)}`;

          if (shouldPushState) {
            history.pushState({ category: _currentCategory, action: _currentAction, company: _currentCompany, label }, label, newUrl);
          } else {
            history.replaceState({ category: _currentCategory, action: _currentAction, company: _currentCompany, label }, label, newUrl);
          }

          document.title = label + ' — ' + document.getElementById('topnav-company-label').textContent;
        }
      } catch(e) {}
    }

    // On page load, set breadcrumb from active button
    window.addEventListener('DOMContentLoaded', () => {
      const firstActive = document.querySelector('.card-button.active');
      if (firstActive) {
        setActive(firstActive, false);
      }
    });

    // Synchronize iframe and sidebar with browser back/forward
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
          setActive(targetBtn, false);
          const iframe = document.getElementById('content-frame');
          if (iframe) iframe.src = targetBtn.getAttribute('href') + '&t=' + new Date().getTime();
        }
      }
    });

    // ── Company Switcher ─────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', () => {
      document.querySelectorAll('.company-option').forEach(item => {
        item.addEventListener('click', function(e) {
          e.preventDefault();
          const newCode = this.dataset.code;
          const newName = this.dataset.name;

          if (newCode === _currentCompany) return; // already selected

          // Update button label
          document.getElementById('company-btn-label').textContent = newCode + ' — ' + newName;
          document.getElementById('topnav-company-label').textContent = newName;
          document.title = document.getElementById('topnav-section-label').textContent + ' — ' + newName;

          // Mark active in dropdown
          document.querySelectorAll('.company-option').forEach(o => {
            o.classList.remove('active-company');
            const check = o.querySelector('.fa-check');
            if (check) check.remove();
          });
          this.classList.add('active-company');
          this.insertAdjacentHTML('beforeend', '<i class="fas fa-check ms-auto"></i>');

          // Rebuild all sidebar links for the new company
          _currentCompany = newCode;
          document.querySelectorAll('.card-button[data-category]').forEach(btn => {
            const cat    = btn.dataset.category;
            const action = btn.dataset.action || _currentAction;
            const baseUrl = btn.dataset.baseUrl || `${cat}.php`;
            btn.href = `${baseUrl}?action=${action}&company=${encodeURIComponent(newCode)}&category=${encodeURIComponent(cat)}`;
          });

          // Reload iframe with new company, same category
          const iframe = document.getElementById('content-frame');
          const activeBtn = document.querySelector('.card-button.active');
          if (iframe && activeBtn) {
            const baseUrl = activeBtn.dataset.baseUrl || `${_currentCategory}.php`;
            iframe.src = `${baseUrl}?action=${encodeURIComponent(_currentAction)}&company=${encodeURIComponent(newCode)}&category=${encodeURIComponent(_currentCategory)}&t=` + new Date().getTime();
          }

          // Push to history
          const label = document.getElementById('topnav-section-label').textContent;
          const newUrl = `item.php?company=${encodeURIComponent(newCode)}&action=${encodeURIComponent(_currentAction)}&category=${encodeURIComponent(_currentCategory)}&section=${encodeURIComponent(label)}`;
          history.pushState({ category: _currentCategory, action: _currentAction, company: newCode, label }, label, newUrl);
        });
      });
    });
  </script>
  
  <!-- Global Employee Autofill -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
  <script src="js/stock_in_autofill.js"></script>
</body>

</html>
