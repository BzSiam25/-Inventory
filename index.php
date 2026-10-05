<?php
session_start();
include('config.php');
if(isset($_SESSION['user_id'])){header("Location: dashboard.php");exit();}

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
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--ac:#4F46E5;--bg:#F8FAFC;--cd:#fff;--bd:#E2E8F0;--mu:#64748B;--tx:#111827}
html{scroll-behavior:smooth}
body{font-family:Inter,system-ui,sans-serif;background:var(--bg);color:var(--tx);-webkit-font-smoothing:antialiased;overflow-x:hidden}
.nav{position:fixed;top:16px;left:50%;transform:translateX(-50%);width:calc(100% - 40px);max-width:1280px;height:72px;background:rgba(255,255,255,.95);backdrop-filter:blur(12px);border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.07);z-index:1050;display:flex;align-items:center;justify-content:space-between;padding:0 28px;border:1px solid rgba(226,232,240,.5);transition:all .3s}
.nav.scrolled{top:0;border-radius:0 0 16px 16px;box-shadow:0 8px 32px rgba(0,0,0,.1)}
.nav .brand{display:flex;align-items:center;gap:10px;text-decoration:none}
.nav .brand img{height:34px;width:auto}
.nav-links{display:flex;align-items:center;gap:2px;list-style:none;margin:0;padding:0}
.nav-links a{text-decoration:none;font-size:.875rem;font-weight:500;color:var(--mu);padding:8px 16px;border-radius:8px;transition:all .2s}
.nav-links a:hover,.nav-links a.active{color:var(--p);background:rgba(37,99,235,.06)}
.nav-actions{display:flex;align-items:center;gap:10px}
.btn-ghost{background:none;border:none;font-size:.875rem;font-weight:600;color:var(--tx);padding:9px 18px;border-radius:10px;text-decoration:none;cursor:pointer;transition:all .2s}
.btn-ghost:hover{background:rgba(37,99,235,.06);color:var(--p)}
.btn-primary-nav{background:var(--p);color:#fff;font-size:.875rem;font-weight:600;padding:9px 22px;border-radius:10px;text-decoration:none;transition:all .25s;box-shadow:0 4px 12px rgba(37,99,235,.2)}
.btn-primary-nav:hover{background:var(--pd);transform:translateY(-1px);box-shadow:0 6px 18px rgba(37,99,235,.3)}
.nav-toggle{display:none;background:none;border:none;font-size:1.3rem;color:var(--nv);cursor:pointer;padding:4px}
.hero{min-height:100vh;display:flex;align-items:center;position:relative;overflow:hidden;background:linear-gradient(135deg,#060D1F 0%,#0F1F3D 35%,#1A3464 65%,#0D1B3E 100%);padding:110px 0 80px}
.hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 60% 50% at 15% 60%,rgba(37,99,235,.12) 0%,transparent 70%),radial-gradient(ellipse 50% 40% at 85% 30%,rgba(79,70,229,.1) 0%,transparent 70%);pointer-events:none}
.hero-wrap{max-width:1280px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:1.1fr 1fr;gap:64px;align-items:center;position:relative;z-index:2;width:100%}
.hero-badge{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.07);border:1px solid rgba(147,197,253,.2);border-radius:100px;padding:7px 16px;font-size:.73rem;font-weight:700;color:#93C5FD;letter-spacing:.06em;text-transform:uppercase;margin-bottom:22px}
.hero h1{font-size:3.4rem;font-weight:900;line-height:1.08;letter-spacing:-1.5px;color:#fff;margin-bottom:18px}
.hero h1 .accent{background:linear-gradient(135deg,#60A5FA 0%,#818CF8 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.hero-sub{font-size:1.05rem;line-height:1.72;color:rgba(203,213,225,.8);max-width:520px;margin-bottom:36px}
.hero-btns{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:44px}
.btn-hero-p{background:var(--p);color:#fff;font-size:.95rem;font-weight:600;padding:13px 30px;border-radius:12px;text-decoration:none;transition:all .25s;box-shadow:0 4px 16px rgba(37,99,235,.35);display:inline-flex;align-items:center;gap:9px}
.btn-hero-p:hover{background:var(--pd);transform:translateY(-2px);box-shadow:0 8px 28px rgba(37,99,235,.45)}
.btn-hero-o{background:transparent;color:#fff;font-size:.95rem;font-weight:600;padding:13px 30px;border-radius:12px;text-decoration:none;border:1.5px solid rgba(255,255,255,.18);display:inline-flex;align-items:center;gap:9px;transition:all .25s}
.btn-hero-o:hover{background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.35);transform:translateY(-2px)}
.hero-trust{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.hero-trust span{font-size:.78rem;color:rgba(148,163,184,.7);font-weight:500}
.trust-badges{display:flex;gap:8px;flex-wrap:wrap}
.trust-badge{display:flex;align-items:center;gap:6px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08);border-radius:8px;padding:6px 12px;font-size:.72rem;font-weight:600;color:rgba(203,213,225,.75)}
.trust-badge i{font-size:.7rem;color:#60A5FA}
.hero-visual{position:relative;display:flex;align-items:center;justify-content:center}
.hero-panel{background:rgba(255,255,255,.05);backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:28px;width:100%;position:relative;overflow:hidden}
.hero-panel::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,rgba(96,165,250,.5),rgba(129,140,248,.5),transparent)}
.panel-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid rgba(255,255,255,.07)}
.panel-title{font-size:.82rem;font-weight:700;color:#fff;display:flex;align-items:center;gap:8px}
.panel-title i{color:#60A5FA}
.status-dot{width:8px;height:8px;border-radius:50%;background:#34D399;box-shadow:0 0 8px rgba(52,211,153,.5);animation:pdot 2s infinite}
@keyframes pdot{0%,100%{box-shadow:0 0 8px rgba(52,211,153,.5)}50%{box-shadow:0 0 14px rgba(52,211,153,.8)}}
.asset-rows{display:flex;flex-direction:column;gap:10px}
.asset-row{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:11px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.06);transition:all .25s}
.asset-row:hover{background:rgba(255,255,255,.08);border-color:rgba(96,165,250,.2)}
.a-icon{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.9rem;flex-shrink:0}
.a-name{flex:1;font-size:.8rem;font-weight:600;color:#fff}
.a-badge{font-size:.65rem;font-weight:700;padding:3px 9px;border-radius:6px}
.ic-blue{background:rgba(37,99,235,.2);color:#60A5FA}
.ic-indigo{background:rgba(79,70,229,.2);color:#818CF8}
.ic-green{background:rgba(16,185,129,.2);color:#34D399}
.ic-amber{background:rgba(245,158,11,.2);color:#FBBF24}
.ic-rose{background:rgba(244,63,94,.2);color:#FB7185}
.ic-cyan{background:rgba(6,182,212,.2);color:#22D3EE}
.badge-active{background:rgba(52,211,153,.12);color:#34D399}
.badge-tracked{background:rgba(96,165,250,.12);color:#60A5FA}
.badge-managed{background:rgba(167,139,250,.12);color:#A78BFA}
.stats-bar{background:#fff;border-top:1px solid var(--bd);border-bottom:1px solid var(--bd);padding:48px 0}
.stats-wrap{max-width:1280px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:repeat(4,1fr);gap:1px;background:var(--bd);border-radius:16px;overflow:hidden;border:1px solid var(--bd)}
.stat-box{background:#fff;padding:32px 24px;text-align:center;transition:all .3s}
.stat-box:hover{background:#F8FAFC;transform:translateY(-2px)}
.s-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;margin:0 auto 14px}
.s-num{font-size:2.2rem;font-weight:800;color:var(--nv);line-height:1;margin-bottom:6px;letter-spacing:-.5px}
.s-num .plus{color:var(--p);font-size:1.4rem}
.s-label{font-size:.82rem;font-weight:600;color:var(--mu)}
.s-note{font-size:.72rem;color:#94A3B8;margin-top:4px}
.section{padding:80px 0}
.section-inner{max-width:1280px;margin:0 auto;padding:0 32px}
.section-tag{font-size:.72rem;font-weight:700;color:var(--p);letter-spacing:.1em;text-transform:uppercase;margin-bottom:10px}
.section-title{font-size:2.2rem;font-weight:800;color:var(--nv);letter-spacing:-.5px;margin-bottom:14px}
.section-desc{font-size:.98rem;color:var(--mu);line-height:1.65;max-width:600px}
.section-bar{width:52px;height:4px;background:linear-gradient(90deg,var(--p),var(--ac));border-radius:4px;margin:16px 0 0}
.categories-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:14px;margin-top:48px}
.cat-card{background:#fff;border:1px solid var(--bd);border-radius:16px;padding:22px 14px 20px;text-align:center;transition:all .3s;position:relative;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center}
.cat-card::after{content:'';position:absolute;bottom:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--p),var(--ac));opacity:0;transition:opacity .3s}
.cat-card:hover{transform:translateY(-5px);box-shadow:0 16px 36px rgba(0,0,0,.07);border-color:rgba(37,99,235,.15)}
.cat-card:hover::after{opacity:1}
.c-icon{width:48px;height:48px;border-radius:12px;background:rgba(37,99,235,.07);color:var(--p);display:flex;align-items:center;justify-content:center;font-size:1.2rem;margin:0 auto 12px}
.c-name{font-size:.78rem;font-weight:700;color:var(--nv);line-height:1.3}
.modules-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:48px}
.mod-card{background:#fff;border:1px solid var(--bd);border-radius:18px;padding:32px 28px;transition:all .3s}
.mod-card:hover{transform:translateY(-5px);box-shadow:0 20px 44px rgba(0,0,0,.06)}
.m-icon{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;margin-bottom:18px}
.mod-card h3{font-size:1.1rem;font-weight:700;color:var(--nv);margin-bottom:10px}
.mod-card p{font-size:.88rem;color:var(--mu);line-height:1.65;margin-bottom:18px}
.mod-tags{display:flex;gap:6px;flex-wrap:wrap}
.mod-tag{font-size:.68rem;font-weight:600;padding:4px 10px;border-radius:6px;background:#F1F5F9;color:#475569}
.companies-section{background:var(--nv);padding:72px 0}
.companies-section .section-tag{color:#60A5FA}
.companies-section .section-title{color:#fff}
.companies-section .section-desc{color:rgba(203,213,225,.75)}
.companies-section .section-bar{background:linear-gradient(90deg,#60A5FA,#818CF8)}
.companies-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(100px,1fr));gap:12px;margin-top:44px}
.company-card{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:20px 8px;text-align:center;transition:all .3s}
.company-card:hover{background:rgba(255,255,255,.1);border-color:rgba(96,165,250,.3);transform:translateY(-3px)}
.co-abbr{font-size:1.1rem;font-weight:800;color:#fff;margin-bottom:6px}
.co-dot{width:6px;height:6px;border-radius:50%;background:#34D399;margin:0 auto;box-shadow:0 0 6px rgba(52,211,153,.5)}
.cta-section{background:linear-gradient(135deg,#0B1329 0%,#1E3A8A 50%,#172554 100%);padding:80px 0;text-align:center;position:relative;overflow:hidden}
.cta-section::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 60% 80% at 50% 50%,rgba(37,99,235,.1),transparent 70%);pointer-events:none}
.cta-inner{max-width:680px;margin:0 auto;padding:0 32px;position:relative;z-index:2}
.cta-section h2{font-size:2.3rem;font-weight:800;color:#fff;margin-bottom:16px;letter-spacing:-.5px}
.cta-section p{font-size:1rem;color:rgba(203,213,225,.8);margin-bottom:32px;line-height:1.65}
.cta-btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap}
.btn-cta-w{background:#fff;color:var(--nv);font-size:.95rem;font-weight:700;padding:13px 30px;border-radius:12px;text-decoration:none;transition:all .25s;display:inline-flex;align-items:center;gap:9px;box-shadow:0 4px 16px rgba(0,0,0,.12)}
.btn-cta-w:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.18)}
.btn-cta-o{background:transparent;color:#fff;font-size:.95rem;font-weight:600;padding:13px 30px;border-radius:12px;text-decoration:none;border:1.5px solid rgba(255,255,255,.2);display:inline-flex;align-items:center;gap:9px;transition:all .25s}
.btn-cta-o:hover{background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.4);transform:translateY(-2px)}
.footer{background:#060D1F;padding:52px 0 32px;border-top:1px solid rgba(255,255,255,.05)}
.footer-inner{max-width:1280px;margin:0 auto;padding:0 32px}
.footer-top{display:flex;align-items:flex-start;justify-content:space-between;gap:40px;margin-bottom:36px;flex-wrap:wrap}
.footer-brand img{max-height:60px;width:auto;object-fit:contain;margin-bottom:14px;mix-blend-mode:screen}
.footer-brand p{font-size:.83rem;color:rgba(148,163,184,.7);line-height:1.6;max-width:300px}
.footer-links-group h4{font-size:.75rem;font-weight:700;color:rgba(255,255,255,.4);letter-spacing:.08em;text-transform:uppercase;margin-bottom:14px}
.footer-links-group a{display:block;font-size:.83rem;color:rgba(148,163,184,.7);text-decoration:none;margin-bottom:9px;transition:color .2s}
.footer-links-group a:hover{color:#fff}
.footer-divider{height:1px;background:rgba(255,255,255,.06);margin-bottom:24px}
.footer-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}
.footer-copy{font-size:.8rem;color:rgba(148,163,184,.55)}
@media(max-width:1024px){.hero-wrap{grid-template-columns:1fr;gap:44px}.hero h1{font-size:2.6rem}.categories-grid{grid-template-columns:repeat(4,1fr)}.companies-grid{grid-template-columns:repeat(5,1fr)}.modules-grid{grid-template-columns:repeat(2,1fr)}.stats-wrap{grid-template-columns:repeat(2,1fr)}}
@media(max-width:768px){.nav{padding:0 12px;width:calc(100% - 16px);height:58px;top:8px;gap:6px}.nav .brand img{height:24px;width:auto;object-fit:contain}.nav-actions{gap:6px;flex-shrink:0}.btn-ghost{padding:5px 10px;font-size:.78rem}.btn-primary-nav{padding:5px 12px;font-size:.78rem;white-space:nowrap}.nav-links{display:none}.nav-links.open{display:flex;flex-direction:column;position:absolute;top:100%;left:0;right:0;background:rgba(255,255,255,.98);backdrop-filter:blur(18px);border-radius:0 0 16px 16px;padding:12px 16px;box-shadow:0 12px 32px rgba(0,0,0,.12);gap:2px;margin-top:4px;border:1px solid var(--bd)}.nav-links.open a{padding:10px 12px}.nav-toggle{display:block;padding:4px 8px}.hero{padding:100px 0 60px;min-height:auto}.hero h1{font-size:2.1rem}.hero-wrap{padding:0 20px}.hero-btns{flex-direction:column}.hero-btns a{justify-content:center}.hero-trust{flex-direction:column;align-items:flex-start;gap:10px}.section-inner{padding:0 20px}.categories-grid{grid-template-columns:repeat(3,1fr)}.companies-grid{grid-template-columns:repeat(3,1fr)}.modules-grid{grid-template-columns:1fr}.stats-wrap{grid-template-columns:1fr 1fr}.footer-top{flex-direction:column;gap:28px}.footer-bottom{flex-direction:column;text-align:center}}
@media(max-width:480px){.nav-actions .btn-ghost{display:none}.nav-actions .btn-primary-nav{padding:5px 9px;font-size:.74rem}.mobile-action-item{display:block !important}.hero h1{font-size:1.8rem}.categories-grid{grid-template-columns:repeat(2,1fr)}.companies-grid{grid-template-columns:repeat(3,1fr)}.cta-section h2{font-size:1.7rem}.section-title{font-size:1.75rem}}
</style>
</head>
<body>

<nav class="nav" id="navbar">
  <a href="index.php" class="brand"><img src="img/logo_purbani.png" alt="Purbani Group"></a>
  <ul class="nav-links" id="navLinks">
    <li><a href="#home" class="active">Home</a></li>
    <li><a href="#assets">Assets</a></li>
    <li><a href="#modules">Features</a></li>
    <li><a href="#companies">Companies</a></li>
    <li><a href="contact.php">Contact</a></li>
    <li class="mobile-action-item" style="display:none;"><a href="login.php" style="color:var(--p);font-weight:700;"><i class="fas fa-sign-in-alt me-1"></i> Sign In</a></li>
    <li class="mobile-action-item" style="display:none;"><a href="register.php" style="color:var(--p);font-weight:700;"><i class="fas fa-user-plus me-1"></i> Get Access</a></li>
  </ul>
  <div class="nav-actions">
    <a href="login.php" class="btn-ghost">Sign In</a>
    <a href="register.php" class="btn-primary-nav">Get Access</a>
    <button class="nav-toggle" onclick="document.getElementById('navLinks').classList.toggle('open')" aria-label="Menu"><i class="fas fa-bars"></i></button>
  </div>
</nav>

<section class="hero" id="home">
  <div class="hero-wrap">
    <div>
      <div class="hero-badge"><i class="fas fa-microchip"></i> Purbani Group &middot; IT Division</div>
      <h1>Centralized IT Asset<br><span class="accent">Management Platform</span></h1>
      <p class="hero-sub">One platform to track, manage, and maintain every IT asset across all Purbani Group companies &mdash; from procurement to retirement.</p>
      <div class="hero-btns">
        <a href="login.php" class="btn-hero-p"><i class="fas fa-sign-in-alt"></i> Sign In to Dashboard</a>
        <a href="#modules" class="btn-hero-o"><i class="fas fa-layer-group"></i> Explore Features</a>
      </div>
      <div class="hero-trust">
        <span>Trusted across</span>
        <div class="trust-badges">
          <span class="trust-badge"><i class="fas fa-building"></i> <?= $total_companies ?> Companies</span>
          <span class="trust-badge"><i class="fas fa-boxes"></i> <?= number_format($total_assets) ?>+ Assets</span>
          <span class="trust-badge"><i class="fas fa-users"></i> <?= number_format($total_employees) ?> Employees</span>
        </div>
      </div>
    </div>
    <div class="hero-visual">
      <div class="hero-panel">
        <div class="panel-header">
          <div class="panel-title"><i class="fas fa-circle-dot"></i> Live Asset Dashboard</div>
          <div class="status-dot" title="System Online"></div>
        </div>
        <div class="asset-rows">
          <div class="asset-row"><div class="a-icon ic-blue"><i class="fas fa-server"></i></div><div class="a-name">Servers &amp; Infrastructure</div><span class="a-badge badge-active">Active</span></div>
          <div class="asset-row"><div class="a-icon ic-indigo"><i class="fas fa-laptop"></i></div><div class="a-name">Laptops &amp; Desktops</div><span class="a-badge badge-tracked">Tracked</span></div>
          <div class="asset-row"><div class="a-icon ic-cyan"><i class="fas fa-network-wired"></i></div><div class="a-name">Network &mdash; Switch &amp; AP</div><span class="a-badge badge-active">Active</span></div>
          <div class="asset-row"><div class="a-icon ic-green"><i class="fas fa-print"></i></div><div class="a-name">Printers &amp; Scanners</div><span class="a-badge badge-tracked">Tracked</span></div>
          <div class="asset-row"><div class="a-icon ic-amber"><i class="fas fa-video"></i></div><div class="a-name">CCTV &amp; DVR/NVR</div><span class="a-badge badge-managed">Managed</span></div>
          <div class="asset-row"><div class="a-icon ic-rose"><i class="fas fa-fingerprint"></i></div><div class="a-name">Attendance Devices</div><span class="a-badge badge-managed">Managed</span></div>
        </div>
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
      <div class="s-label">Active Employees</div>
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
        <div class="mod-tags"><span class="mod-tag">Stock In</span><span class="mod-tag">Stock Out</span><span class="mod-tag">Product List</span></div>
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

<footer class="footer">
  <div class="footer-inner">
    <div class="footer-top">
      <div class="footer-brand">
        <img src="img/logo_footer.png" alt="Purbani Group">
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
window.addEventListener('scroll',function(){document.getElementById('navbar').classList.toggle('scrolled',window.scrollY>20);});
document.querySelectorAll('.nav-links a').forEach(function(a){a.addEventListener('click',function(){document.getElementById('navLinks').classList.remove('open');});});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
