<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include('config.php');

$is_logged_in = !empty($_SESSION['logged_in']) && !empty($_SESSION['emp_id']);
$user_display_name = $_SESSION['name'] ?? ($_SESSION['user_name'] ?? 'User');

// --- Live Stats from DB ---
$total_assets     = 0;
$total_companies  = 0;
$total_employees  = 0;
$total_categories = 0;
$categories_list  = [];
$companies_list   = [];

// 1. Fetch active categories dynamically from categories table
try {
    $stmt_cat = $pdo->query("SELECT id, name, slug, icon_class, status FROM categories WHERE status = 'active' ORDER BY id ASC");
    $categories_list = $stmt_cat->fetchAll(PDO::FETCH_ASSOC);
    $total_categories = count($categories_list);
} catch(Exception $e) {
    $categories_list = [];
    $total_categories = 0;
}

// 2. Fetch active companies dynamically from companies table
try {
    $stmt_co = $pdo->query("SELECT company_code, company_name FROM companies WHERE is_active = 1 ORDER BY id ASC");
    $companies_list = $stmt_co->fetchAll(PDO::FETCH_ASSOC);
    $total_companies = count($companies_list);
} catch(Exception $e) {
    $companies_list = [];
    $total_companies = 0;
}

// 3. Total active employees from employee_info
try {
    $total_employees = (int)$pdo->query("SELECT COUNT(*) FROM employee_info")->fetchColumn();
} catch(Exception $e){ $total_employees = 0; }

// 4. Total assets across all categories from centralized assets table
try {
    $total_assets = (int)$pdo->query("SELECT COUNT(*) FROM assets WHERE delete_flag = 0 OR delete_flag IS NULL")->fetchColumn();
} catch(Exception $e){ $total_assets = 0; }

// Category icon fallback map for items with default/generic icon
$category_icon_fallback = [
    'server'                 => 'fas fa-server',
    'laptop'                 => 'fas fa-laptop',
    'desktop_pc'             => 'fas fa-desktop',
    'desktop-pc'             => 'fas fa-desktop',
    'printer'                => 'fas fa-print',
    'scanner'                => 'fas fa-barcode',
    'router_and_ap'          => 'fas fa-wifi',
    'router-and-ap'          => 'fas fa-wifi',
    'switch'                 => 'fas fa-network-wired',
    'photocopier'            => 'fas fa-copy',
    'dvr_nvr'                => 'fas fa-hdd',
    'dvr-nvr'                => 'fas fa-hdd',
    'cctv'                   => 'fas fa-video',
    'projector'              => 'fas fa-film',
    'pabx'                   => 'fas fa-phone',
    'attendance_device'      => 'fas fa-fingerprint',
    'attendance-device'      => 'fas fa-fingerprint',
    'accessories_and_others' => 'fas fa-tools',
    'accessories-and-others' => 'fas fa-tools',
    'smart_tv'               => 'fas fa-tv',
    'smart-tv'               => 'fas fa-tv',
    'starlink_device'        => 'fas fa-satellite-dish',
    'starlink-device'        => 'fas fa-satellite-dish',
    'firewall'               => 'fas fa-shield-alt',
    'sensor'                 => 'fas fa-microchip',
    'rf_laptop'              => 'fas fa-laptop',
    'rf-laptop'              => 'fas fa-laptop',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>IT Asset Management — Purbani Group</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<link rel="stylesheet" href="css/index.css?v=20261027-4">
<link rel="stylesheet" href="css/home_navigation.css?v=20261119-1">
</head>
<body class="homepage">

<nav class="nav" id="navbar">
  <a href="index.php" class="brand"><img src="img/logo_purbani.png" alt="Purbani Group"></a>
  <ul class="nav-links" id="navLinks">
    <li><a href="#home" class="active">Home</a></li>
    <li><a href="#assets">Assets</a></li>
    <li><a href="#modules">Features</a></li>
    <li><a href="#companies">Companies</a></li>
    <li><a href="contact.php">Contact</a></li>
    <?php if ($is_logged_in): ?>
    <li class="mobile-action-item" style="display:none;"><a href="dashboard.php" style="color:var(--p);font-weight:700;"><i class="fas fa-th-large me-1"></i> Dashboard</a></li>
    <li class="mobile-action-item" style="display:none;"><a href="profile.php" style="color:var(--p);font-weight:700;"><i class="fas fa-user-circle me-1"></i> My Profile</a></li>
    <?php else: ?>
    <li class="mobile-action-item" style="display:none;"><a href="login.php" style="color:var(--p);font-weight:700;"><i class="fas fa-sign-in-alt me-1"></i> Sign In</a></li>
    <li class="mobile-action-item" style="display:none;"><a href="register.php" style="color:var(--p);font-weight:700;"><i class="fas fa-user-plus me-1"></i> Get Access</a></li>
    <?php endif; ?>
  </ul>
  <div class="nav-actions">
    <?php if ($is_logged_in): ?>
    <a href="profile.php" class="btn-ghost home-user-link" title="<?= htmlspecialchars($user_display_name) ?>"><i class="fas fa-user-circle" aria-hidden="true"></i><span><?= htmlspecialchars($user_display_name) ?></span></a>
    <a href="dashboard.php" class="btn-primary-nav"><i class="fas fa-th-large me-1"></i> Dashboard</a>
    <?php else: ?>
    <a href="login.php" class="btn-ghost">Sign In</a>
    <a href="register.php" class="btn-primary-nav">Get Access</a>
    <?php endif; ?>
    <button class="nav-toggle" id="navToggle" aria-controls="navLinks" aria-expanded="false" aria-label="Open menu"><i class="fas fa-bars"></i></button>
  </div>
</nav>

<section class="hero" id="home">
  <div class="hero-wrap">
    <div>
      <div class="hero-badge"><i class="fas fa-microchip"></i> Purbani Group &middot; IT Division</div>
      <h1>Centralized IT Asset<br><span class="accent">Management Platform</span></h1>
      <p class="hero-sub">One platform to track, manage, and maintain every IT asset across all Purbani Group companies &mdash; from procurement to retirement.</p>
      <div class="hero-btns">
        <?php if ($is_logged_in): ?>
        <a href="dashboard.php" class="btn-hero-p"><i class="fas fa-th-large"></i> Go to Dashboard</a>
        <a href="profile.php" class="btn-hero-o"><i class="fas fa-user-circle"></i> View My Profile</a>
        <?php else: ?>
        <a href="login.php" class="btn-hero-p"><i class="fas fa-sign-in-alt"></i> Sign In to Dashboard</a>
        <a href="#modules" class="btn-hero-o"><i class="fas fa-layer-group"></i> Explore Features</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="hero-visual">
      <div class="hero-panel">
        <div class="panel-header">
          <div class="panel-title"><i class="fas fa-boxes-stacked" aria-hidden="true"></i> Asset overview</div>
          <span class="panel-note"><?= $total_categories ?> categories</span>
        </div>
        <div class="asset-rows">
          <?php foreach (array_slice($categories_list, 0, 5) as $preview_cat):
            $preview_slug = strtolower(trim($preview_cat['slug'] ?? ''));
            $preview_icon = $preview_cat['icon_class'] ?: ($category_icon_fallback[$preview_slug] ?? 'fas fa-tags');
          ?>
          <div class="asset-row">
            <div class="a-icon"><i class="<?= htmlspecialchars($preview_icon) ?>" aria-hidden="true"></i></div>
            <div class="a-name"><?= htmlspecialchars($preview_cat['name']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="panel-more">View all categories and records after signing in.</p>
      </div>
    </div>
  </div>
</section>

<section class="stats-bar">
  <div class="stats-wrap">
    <div class="stat-box">
      <div class="s-icon" style="background:rgba(37,99,235,.08);color:var(--p)"><i class="fas fa-boxes-stacked"></i></div>
      <div class="s-num"><?= number_format($total_assets) ?><span class="plus">+</span></div>
      <div class="s-label">Total IT Assets</div>
      <div class="s-note">Across all categories</div>
    </div>
    <div class="stat-box">
      <div class="s-icon" style="background:rgba(16,185,129,.08);color:#059669"><i class="fas fa-building"></i></div>
      <div class="s-num"><?= $total_companies ?></div>
      <div class="s-label">Registered Companies</div>
      <div class="s-note">HO + all factories</div>
    </div>
    <div class="stat-box">
      <div class="s-icon" style="background:rgba(245,158,11,.08);color:#D97706"><i class="fas fa-users"></i></div>
      <div class="s-num"><?= number_format($total_employees) ?><span class="plus">+</span></div>
      <div class="s-label">Employee Records</div>
      <div class="s-note">System-wide</div>
    </div>
    <div class="stat-box">
      <div class="s-icon" style="background:rgba(139,92,246,.08);color:#7C3AED"><i class="fas fa-tags"></i></div>
      <div class="s-num"><?= $total_categories ?></div>
      <div class="s-label">Asset Categories</div>
      <div class="s-note">Fully managed types</div>
    </div>
  </div>
</section>

<section class="section" id="assets" style="background:#fff;">
  <div class="section-inner">
    <div>
      <div class="section-tag">What We Manage</div>
      <div class="section-title"><?= $total_categories ?> IT Asset Categories</div>
      <div class="section-desc">Every piece of IT equipment across Purbani Group is tracked, assigned, and managed within a single unified system.</div>
      <div class="section-bar"></div>
    </div>
    <div class="categories-grid">
      <?php foreach($categories_list as $cat): 
        $slug = strtolower(trim($cat['slug'] ?? ''));
        $norm_slug = str_replace('-', '_', $slug);
        $icon = (!empty($cat['icon_class']) && $cat['icon_class'] !== 'fas fa-tags') 
                  ? $cat['icon_class'] 
                  : ($category_icon_fallback[$slug] ?? ($category_icon_fallback[$norm_slug] ?? (!empty($cat['icon_class']) ? $cat['icon_class'] : 'fas fa-tags')));
      ?>
      <div class="cat-card">
        <div class="c-icon"><i class="<?= htmlspecialchars($icon) ?>"></i></div>
        <div class="c-name"><?= htmlspecialchars($cat['name']) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" id="modules" style="background:var(--bg);">
  <div class="section-inner">
    <div style="text-align:center;max-width:640px;margin:0 auto">
      <div class="section-tag">Platform Capabilities</div>
      <div class="section-title">Everything IT Needs</div>
      <div class="section-desc" style="margin:0 auto">From asset tracking to employee clearance &mdash; every IT workflow is managed in one place.</div>
      <div class="section-bar" style="margin:16px auto 0"></div>
    </div>
    <div class="modules-grid">
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(37,99,235,.08);color:var(--p)"><i class="fas fa-exchange-alt"></i></div>
        <h3>Transfer Center</h3>
        <p>Move assets between companies and departments with full traceability. Every transfer is logged with timestamps and approvals.</p>
        <div class="mod-tags"><span class="mod-tag">Asset Transfer</span><span class="mod-tag">Transfer History</span><span class="mod-tag">Multi-company</span></div>
      </div>
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(16,185,129,.08);color:#059669"><i class="fas fa-boxes"></i></div>
        <h3>Product Tracking</h3>
        <p>Manage the complete stock lifecycle &mdash; from stock-in upon receipt to stock-out when issued to an employee or department.</p>
        <div class="mod-tags"><span class="mod-tag">New Stock In</span><span class="mod-tag">Main Stock In</span><span class="mod-tag">Stock Out</span><span class="mod-tag">Product List</span></div>
      </div>
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(245,158,11,.08);color:#D97706"><i class="fas fa-clipboard-list"></i></div>
        <h3>Requisition Management</h3>
        <p>Submit, approve, and track product and email requisitions. Maintain a complete history of all IT requests across branches.</p>
        <div class="mod-tags"><span class="mod-tag">Product Req.</span><span class="mod-tag">Email Req.</span><span class="mod-tag">Req. History</span></div>
      </div>
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(239,68,68,.08);color:#DC2626"><i class="fas fa-wrench"></i></div>
        <h3>Repair &amp; Maintenance</h3>
        <p>Log and track repair jobs for faulty equipment. Monitor maintenance status and service history for every managed asset.</p>
        <div class="mod-tags"><span class="mod-tag">Repair Logs</span><span class="mod-tag">Maintenance</span><span class="mod-tag">Status Tracking</span></div>
      </div>
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(79,70,229,.08);color:var(--ac)"><i class="fas fa-user-times"></i></div>
        <h3>IT Clearance</h3>
        <p>Handle full IT asset clearance when an employee resigns. Recover all assigned equipment and update asset records instantly.</p>
        <div class="mod-tags"><span class="mod-tag">Employee Exit</span><span class="mod-tag">Asset Recovery</span><span class="mod-tag">Clearance History</span></div>
      </div>
      <div class="mod-card">
        <div class="m-icon" style="background:rgba(6,182,212,.08);color:#0891B2"><i class="fas fa-users-cog"></i></div>
        <h3>Employee &amp; Category Management</h3>
        <p>Manage employee records across all factories, and configure custom asset categories and specification fields as needed.</p>
        <div class="mod-tags"><span class="mod-tag">Employee Records</span><span class="mod-tag">Departments</span><span class="mod-tag">Categories</span></div>
      </div>
    </div>
  </div>
</section>

<section class="companies-section" id="companies">
  <div class="section-inner">
    <div style="text-align:center;max-width:580px;margin:0 auto">
      <div class="section-tag">Group Coverage</div>
      <div class="section-title">Serving All <?= $total_companies ?> Companies</div>
      <div class="section-desc" style="margin:0 auto">A single system managing IT assets for every entity within the Purbani Group, from Head Office to all production units.</div>
      <div class="section-bar" style="margin:16px auto 0"></div>
    </div>
    <div class="companies-grid">
      <?php foreach($companies_list as $co): ?>
      <div class="company-card" title="<?= htmlspecialchars($co['company_name'] ?? $co['company_code']) ?>">
        <div class="co-abbr"><?= htmlspecialchars($co['company_code']) ?></div>
        <div class="co-dot"></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if (!$is_logged_in): ?>
<section class="cta-section">
  <div class="cta-inner">
    <h2>Ready to Access the System?</h2>
    <p>Sign in with your employee credentials to manage IT assets for your company. Contact the IT department if you need access.</p>
    <div class="cta-btns">
      <a href="login.php" class="btn-cta-w"><i class="fas fa-sign-in-alt"></i> Sign In Now</a>
      <a href="contact.php" class="btn-cta-o"><i class="fas fa-headset"></i> Contact IT Support</a>
    </div>
  </div>
</section>
<?php endif; ?>

<footer class="footer">
  <div class="footer-inner">
    <div class="footer-top">
      <div class="footer-brand">
        <img src="img/logo_purbani.png" alt="Purbani Group">
        <p>Enterprise IT Asset Management System &mdash; tracking, managing, and securing every IT asset across the Purbani Group.</p>
      </div>
      <div class="footer-links-group">
        <h4>Platform</h4>
        <a href="login.php">Sign In</a>
        <a href="register.php">Create Account</a>
        <a href="contact.php">Contact IT</a>
      </div>
      <div class="footer-links-group">
        <h4>Asset Categories</h4>
        <a href="login.php">Servers &amp; Laptops</a>
        <a href="login.php">Network Devices</a>
        <a href="login.php">CCTV &amp; Security</a>
        <a href="login.php">Printers &amp; Scanners</a>
      </div>
      <div class="footer-links-group">
        <h4>Modules</h4>
        <a href="login.php">Transfer Center</a>
        <a href="login.php">Requisition</a>
        <a href="login.php">Repair &amp; Maintenance</a>
        <a href="login.php">IT Clearance</a>
      </div>
    </div>
    <div class="footer-divider"></div>
    <div class="footer-bottom">
      <p class="footer-copy">&copy; <?= date('Y') ?> Purbani Group. All rights reserved.</p>
      <p class="footer-copy">IT Asset Management System &mdash; Internal Use Only</p>
    </div>
  </div>
</footer>

<script>
const menuButton = document.getElementById('navToggle');
const menuLinks = document.getElementById('navLinks');
function closeMenu() {
  menuLinks.classList.remove('open');
  menuButton.setAttribute('aria-expanded', 'false');
  menuButton.setAttribute('aria-label', 'Open menu');
}
menuButton.addEventListener('click', function () {
  const open = menuLinks.classList.toggle('open');
  menuButton.setAttribute('aria-expanded', String(open));
  menuButton.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
});
menuLinks.querySelectorAll('a').forEach(function (link) { link.addEventListener('click', closeMenu); });
document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape' && menuLinks.classList.contains('open')) { closeMenu(); menuButton.focus(); }
});

// Content stays visible without JavaScript or when reduced motion is requested.
if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
  const revealObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        revealObserver.unobserve(entry.target);
        // Restore regular hover transitions after the entrance finishes.
        window.setTimeout(function () {
          entry.target.classList.remove('reveal-ready', 'is-visible');
          entry.target.style.removeProperty('--reveal-delay');
        }, 800);
      }
    });
  }, { threshold: 0.08 });
  document.querySelectorAll('.stats-wrap, .categories-grid, .modules-grid, .companies-grid').forEach(function (group) {
    Array.from(group.children).forEach(function (card, index) {
      card.style.setProperty('--reveal-delay', (index % 4) * 65 + 'ms');
      card.classList.add('reveal-ready');
      revealObserver.observe(card);
    });
  });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
