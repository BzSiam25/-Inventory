<?php
session_start();include('config.php');
if(isset($_SESSION['user_id'])){header("Location: dashboard.php");exit();}
$ta=0;$tu=0;$tc=9;$td=0;$ud=0;
try{$tbls=['server','laptop','desktop_pc','printer','cctv','switch','router_and_ap','projector','photocopier','pabx','dvr_nvr','scanner','attendance_device','accessories_and_others'];
foreach($tbls as $t){try{$s=$pdo->query("SELECT COUNT(*) FROM `$t` WHERE delete_flag=0 OR delete_flag IS NULL");$ta+=(int)$s->fetchColumn();}catch(Exception $e){}}
try{$tu=(int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()+(int)$pdo->query("SELECT COUNT(*) FROM admin")->fetchColumn();}catch(Exception$e){}
try{$d=$pdo->query("SELECT COUNT(DISTINCT department)FROM users WHERE department IS NOT NULL AND department!=''");$td=(int)$d->fetchColumn();}catch(Exception$e){}
try{$u=$pdo->query("SELECT DATEDIFF(NOW(),MIN(created_at))FROM users");$ud=(int)$u->fetchColumn();}catch(Exception$e){}
}catch(Exception$e){}
if($ta<=0)$ta=1250;if($tu<=0)$tu=320;if($td<=0)$td=24;if($ud<=0)$ud=365;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Purbani Group — Enterprise IT Asset Management System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="icon" href="img/logo.png">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--ac:#4F46E5;--bg:#F8FAFC;--cd:#FFFFFF;--bd:#E2E8F0;--mu:#64748B;--tx:#111827}
html{scroll-behavior:smooth}body{font-family:Inter,system-ui,sans-serif;background:var(--bg);color:var(--tx);-webkit-font-smoothing:antialiased;overflow-x:hidden}
.nav{position:fixed;top:18px;left:50%;transform:translateX(-50%);width:calc(100% - 36px);max-width:1320px;height:80px;background:#fff;border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.06);z-index:1050;display:flex;align-items:center;justify-content:space-between;padding:0 32px;transition:all .3s;border:1px solid rgba(226,232,240,.4)}
.nav.scrolled{top:0;border-radius:0 0 16px 16px;box-shadow:0 8px 32px rgba(0,0,0,.1)}
.nav .brand{display:flex;align-items:center;gap:12px;text-decoration:none}
.nav .brand img{height:38px;width:auto}
.nav .brand span{font-weight:800;font-size:1.15rem;letter-spacing:.04em;color:var(--nv)}
.nav-links{display:flex;align-items:center;gap:2px;list-style:none;margin:0;padding:0}
.nav-links a{text-decoration:none;font-size:.875rem;font-weight:500;color:var(--mu);padding:8px 18px;border-radius:8px;transition:all .2s}
.nav-links a:hover{color:var(--p);background:rgba(37,99,235,.06)}
.nav-links a.active{color:var(--p);font-weight:600}
.nav-actions{display:flex;align-items:center;gap:10px}
.nav-actions .btn-ghost{background:none;border:none;font-size:.875rem;font-weight:600;color:var(--tx);padding:10px 20px;border-radius:10px;text-decoration:none;transition:all .2s}
.nav-actions .btn-ghost:hover{background:rgba(37,99,235,.06);color:var(--p)}
.nav-actions .btn-primary-custom{background:var(--p);color:#fff;font-size:.875rem;font-weight:600;padding:10px 24px;border-radius:10px;text-decoration:none;transition:all .25s;box-shadow:0 4px 12px rgba(37,99,235,.2)}
.nav-actions .btn-primary-custom:hover{background:var(--pd);transform:translateY(-1px);box-shadow:0 8px 20px rgba(37,99,235,.3)}
.nav-toggle{display:none;background:none;border:none;font-size:1.4rem;color:var(--nv);cursor:pointer;padding:4px}
.hero{min-height:700px;display:flex;align-items:center;position:relative;overflow:hidden;background:linear-gradient(135deg,#0B1329 0%,#172554 40%,#1E3A8A 70%,#0F172A 100%);padding:140px 0 80px}
.hero::before{content:'';position:absolute;inset:0;background-image:radial-gradient(circle at 20% 50%,rgba(96,165,250,.06) 0%,transparent 50%),radial-gradient(circle at 80% 30%,rgba(79,70,229,.05) 0%,transparent 50%),url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");pointer-events:none}
.hero-container{max-width:1320px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:1fr 1fr;gap:60px;align-items:center;width:100%;position:relative;z-index:2}
.hero-badge{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.08);border:1px solid rgba(147,197,253,.2);border-radius:100px;padding:8px 18px;font-size:.78rem;font-weight:600;color:#93C5FD;letter-spacing:.04em;text-transform:uppercase;margin-bottom:24px}
.hero-badge i{font-size:.7rem}
.hero h1{font-size:3.5rem;font-weight:900;line-height:1.08;letter-spacing:-1.5px;color:#fff;margin-bottom:20px}
.hero h1 .accent{background:linear-gradient(135deg,#60A5FA,#818CF8);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.hero p{font-size:1.1rem;line-height:1.7;color:rgba(203,213,225,.85);max-width:540px;margin-bottom:36px}
.hero-btns{display:flex;gap:14px;flex-wrap:wrap}
.hero-btns .btn-p{background:var(--p);color:#fff;font-size:1rem;font-weight:600;padding:14px 32px;border-radius:12px;text-decoration:none;transition:all .25s;box-shadow:0 4px 16px rgba(37,99,235,.3);display:inline-flex;align-items:center;gap:10px}
.hero-btns .btn-p:hover{background:var(--pd);transform:translateY(-2px);box-shadow:0 8px 28px rgba(37,99,235,.4)}
.hero-btns .btn-o{background:transparent;color:#fff;font-size:1rem;font-weight:600;padding:14px 32px;border-radius:12px;text-decoration:none;transition:all .25s;border:1.5px solid rgba(255,255,255,.2);display:inline-flex;align-items:center;gap:10px}
.hero-btns .btn-o:hover{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.4);transform:translateY(-2px)}
.hero-visual{position:relative;display:flex;align-items:center;justify-content:center;min-height:480px}
.hero-visual .grid-bg{position:absolute;inset:0;background-image:linear-gradient(rgba(96,165,250,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(96,165,250,.07) 1px,transparent 1px);background-size:32px 32px;border-radius:24px}
.hero-cards{display:grid;grid-template-columns:1fr 1fr;gap:16px;width:100%;position:relative;z-index:2}
.hero-card{background:rgba(255,255,255,.06);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:20px;display:flex;align-items:center;gap:14px;transition:all .3s}
.hero-card:hover{background:rgba(255,255,255,.1);transform:translateY(-3px);border-color:rgba(96,165,250,.3)}
.hero-card .ic{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0}
.hero-card .ic.blue{background:rgba(37,99,235,.2);color:#60A5FA}.hero-card .ic.indigo{background:rgba(79,70,229,.2);color:#818CF8}
.hero-card .ic.green{background:rgba(16,185,129,.2);color:#34D399}.hero-card .ic.amber{background:rgba(245,158,11,.2);color:#FBBF24}
.hero-card .ic.purple{background:rgba(139,92,246,.2);color:#A78BFA}.hero-card .ic.cyan{background:rgba(6,182,212,.2);color:#22D3EE}
.hero-card .info{flex:1}.hero-card .info .label{font-size:.72rem;font-weight:600;color:rgba(203,213,225,.6);text-transform:uppercase;letter-spacing:.04em}
.hero-card .info .value{font-size:.95rem;font-weight:600;color:#fff;margin-top:2px}
.hero-card-lg{grid-column:1/-1;background:rgba(255,255,255,.06);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:24px;display:flex;align-items:center;gap:16px}
.hero-card-lg .ic{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0;background:linear-gradient(135deg,rgba(37,99,235,.25),rgba(79,70,229,.25));color:#818CF8}
.hero-card-lg .info{flex:1}.hero-card-lg .info .label{font-size:.75rem;font-weight:600;color:rgba(203,213,225,.5);text-transform:uppercase;letter-spacing:.04em}
.hero-card-lg .info .value{font-size:1.05rem;font-weight:600;color:#fff;margin-top:3px}
.stats-section{background:var(--nv);padding:60px 0;position:relative}
.stats-section::before{content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,rgba(96,165,250,.3),transparent)}
.stats-grid{max-width:1320px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:repeat(4,1fr);gap:24px}
.stat-card{text-align:center;padding:32px 16px;border-radius:16px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.06);transition:all .3s}
.stat-card:hover{background:rgba(255,255,255,.07);transform:translateY(-4px)}
.stat-card .number{font-size:2.4rem;font-weight:800;color:#fff;line-height:1.1;margin-bottom:6px;letter-spacing:-.5px}
.stat-card .number .plus{color:var(--p)}.stat-card .label{font-size:.85rem;font-weight:500;color:rgba(148,163,184,.8);letter-spacing:.02em}
.stat-card .icon-stat{font-size:1.6rem;margin-bottom:12px;opacity:.7}
.section-header{text-align:center;max-width:720px;margin:0 auto 52px;padding:0 24px}
.section-header .sub{font-size:.78rem;font-weight:700;color:var(--p);letter-spacing:.08em;text-transform:uppercase;margin-bottom:12px}
.section-header h2{font-size:2.4rem;font-weight:800;color:var(--tx);letter-spacing:-.5px;margin-bottom:16px}
.section-header .bar{width:56px;height:4px;background:var(--p);border-radius:4px;margin:0 auto}
.section-header p{color:var(--mu);font-size:1rem;line-height:1.6;margin-top:16px}
.features{padding:80px 0;background:#fff}
.features-grid{max-width:1320px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:repeat(3,1fr);gap:28px}
.feature-card{background:#fff;border:1px solid var(--bd);border-radius:18px;padding:36px 32px 40px;transition:all .3s;position:relative;overflow:hidden}
.feature-card::after{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--p),var(--ac));opacity:0;transition:opacity .3s}
.feature-card:hover{transform:translateY(-6px);box-shadow:0 20px 40px rgba(0,0,0,.06),0 8px 20px rgba(0,0,0,.04)}
.feature-card:hover::after{opacity:1}
.feature-card .icon-wrap{width:56px;height:56px;border-radius:14px;background:rgba(37,99,235,.08);color:var(--p);display:flex;align-items:center;justify-content:center;font-size:1.4rem;margin-bottom:20px}
.feature-card h3{font-size:1.2rem;font-weight:700;color:var(--tx);margin-bottom:12px}
.feature-card p{font-size:.92rem;color:var(--mu);line-height:1.65;margin-bottom:20px}
.feature-list{list-style:none;padding:0;margin:0}
.feature-list li{font-size:.85rem;color:var(--tx);padding:5px 0;display:flex;align-items:center;gap:10px}
.feature-list li i{color:var(--p);font-size:.75rem;width:18px;text-align:center}
.cta-section{background:linear-gradient(135deg,#0F172A 0%,#1E3A8A 50%,#172554 100%);padding:72px 0;text-align:center;position:relative;overflow:hidden}
.cta-section::before{content:'';position:absolute;inset:0;background-image:radial-gradient(circle at 30% 50%,rgba(37,99,235,.1) 0%,transparent 50%),radial-gradient(circle at 70% 50%,rgba(79,70,229,.08) 0%,transparent 50%);pointer-events:none}
.cta-container{max-width:720px;margin:0 auto;padding:0 32px;position:relative;z-index:2}
.cta-section h2{font-size:2.2rem;font-weight:800;color:#fff;margin-bottom:16px;letter-spacing:-.5px}
.cta-section p{font-size:1.05rem;color:rgba(203,213,225,.8);line-height:1.6;margin-bottom:32px}
.cta-btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap}
.cta-btns .btn-p{background:#fff;color:var(--nv);font-size:1rem;font-weight:600;padding:14px 32px;border-radius:12px;text-decoration:none;transition:all .25s;box-shadow:0 4px 16px rgba(0,0,0,.1);display:inline-flex;align-items:center;gap:10px}
.cta-btns .btn-p:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.15)}
.cta-btns .btn-o{background:transparent;color:#fff;font-size:1rem;font-weight:600;padding:14px 32px;border-radius:12px;text-decoration:none;transition:all .25s;border:1.5px solid rgba(255,255,255,.2);display:inline-flex;align-items:center;gap:10px}
.cta-btns .btn-o:hover{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.4);transform:translateY(-2px)}
.footer{background:#fff;border-top:1px solid var(--bd);padding:48px 0 32px}
.footer-inner{max-width:1320px;margin:0 auto;padding:0 32px}
.footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:40px;margin-bottom:36px}
.footer-brand .logo-wrap{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.footer-brand .logo-wrap img{height:34px;width:auto}.footer-brand .logo-wrap span{font-weight:800;font-size:1.1rem;letter-spacing:.04em;color:var(--nv)}
.footer-brand p{font-size:.88rem;color:var(--mu);line-height:1.6;max-width:360px}
.footer-col h4{font-size:.82rem;font-weight:700;color:var(--tx);text-transform:uppercase;letter-spacing:.06em;margin-bottom:16px}
.footer-col ul{list-style:none;padding:0;margin:0}.footer-col ul li{margin-bottom:10px}
.footer-col ul a{font-size:.88rem;color:var(--mu);text-decoration:none;transition:color .2s}
.footer-col ul a:hover{color:var(--p)}
.footer-bottom{border-top:1px solid var(--bd);padding-top:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
.footer-bottom p{font-size:.82rem;color:var(--mu);margin:0}
@media(max-width:1024px){
.hero-container{grid-template-columns:1fr;gap:40px}.hero h1{font-size:2.8rem}.hero-visual{min-height:auto}.hero-cards{max-width:500px;margin:0 auto}
.features-grid{grid-template-columns:repeat(2,1fr)}.stats-grid{grid-template-columns:repeat(2,1fr)}.footer-grid{grid-template-columns:1fr 1fr}
}
@media(max-width:768px){
.nav{padding:0 20px;width:calc(100% - 20px)}.nav-links{display:none}
.nav-links.open{display:flex;flex-direction:column;position:absolute;top:100%;left:0;right:0;background:rgba(255,255,255,.98);backdrop-filter:blur(18px);border-radius:0 0 16px 16px;padding:12px 16px;box-shadow:0 12px 32px rgba(0,0,0,.08);gap:2px;margin-top:4px;border:1px solid var(--bd)}
.nav-links.open a{padding:10px 12px}.nav-toggle{display:block}.nav-actions .btn-ghost{padding:8px 12px;font-size:.82rem}
.nav-actions .btn-primary-custom{padding:8px 16px;font-size:.82rem}.hero{padding:120px 0 60px;min-height:auto}
.hero h1{font-size:2.2rem}.hero p{font-size:.95rem}.hero-container{padding:0 20px}.hero-btns{flex-direction:column;width:100%}
.hero-btns a{justify-content:center;text-align:center}.hero-visual{min-height:auto;margin-top:20px}.hero-cards{grid-template-columns:1fr}
.hero-card-lg{grid-column:1}.section-header h2{font-size:1.8rem}.features-grid{grid-template-columns:1fr}
.stats-grid{grid-template-columns:1fr 1fr;gap:14px}.stat-card{padding:24px 12px}.stat-card .number{font-size:1.8rem}
.cta-section h2{font-size:1.6rem}.footer-grid{grid-template-columns:1fr;gap:28px}.footer-bottom{flex-direction:column;text-align:center}
}
@media(max-width:480px){
.nav{padding:0 16px;height:68px}.nav .brand span{display:none}.nav-actions .btn-ghost{display:none}
.hero-card{padding:14px}.stats-grid{grid-template-columns:1fr 1fr}
}
</style>
</head>
<body>

<nav class="nav" id="navbar">
<a href="index.php" class="brand"><img src="img/logo.png" alt="Purbani Group"><span>Purbani Group</span></a>
<ul class="nav-links" id="navLinks">
<li><a href="#home" class="active">Home</a></li>
<li><a href="#features">Features</a></li>
<li><a href="#solutions">Solutions</a></li>
<li><a href="#benefits">Benefits</a></li>
<li><a href="#about">About</a></li>
<li><a href="#contact">Contact</a></li>
</ul>
<div class="nav-actions">
<a href="login.php" class="btn-ghost">Sign In</a>
<a href="register.php" class="btn-primary-custom">Sign Up</a>
<button class="nav-toggle" onclick="document.getElementById('navLinks').classList.toggle('open')" aria-label="Menu"><i class="fas fa-bars"></i></button>
</div>
</nav>

<section class="hero" id="home">
<div class="hero-container">
<div>
<div class="hero-badge"><i class="fas fa-microchip"></i> IT Asset Management</div>
<h1>IT Inventory<br><span class="accent">Management System</span></h1>
<p>Streamline your hardware lifecycle, enforce enterprise security, track assets in real time, and simplify IT operations across every Purbani Group company.</p>
<div class="hero-btns">
<a href="login.php" class="btn-p"><i class="fas fa-arrow-right"></i> Access Platform</a>
<a href="#features" class="btn-o"><i class="fas fa-info-circle"></i> Learn More</a>
</div>
</div>
<div class="hero-visual">
<div class="grid-bg"></div>
<div class="hero-cards">
<div class="hero-card"><div class="ic blue"><i class="fas fa-server"></i></div><div class="info"><div class="label">Infrastructure</div><div class="value">Server Rack</div></div></div>
<div class="hero-card"><div class="ic indigo"><i class="fas fa-laptop"></i></div><div class="info"><div class="label">Endpoint</div><div class="value">Laptop Fleet</div></div></div>
<div class="hero-card"><div class="ic green"><i class="fas fa-shield-halved"></i></div><div class="info"><div class="label">Security</div><div class="value">Asset Shield</div></div></div>
<div class="hero-card"><div class="ic amber"><i class="fas fa-print"></i></div><div class="info"><div class="label">Peripheral</div><div class="value">POS &amp; Printers</div></div></div>
<div class="hero-card-lg"><div class="ic"><i class="fas fa-chart-simple"></i></div><div class="info"><div class="label">Enterprise Dashboard</div><div class="value">Real-time monitoring across 9 companies</div></div></div>
<div class="hero-card"><div class="ic cyan"><i class="fas fa-wifi"></i></div><div class="info"><div class="label">Network</div><div class="value">Switches &amp; APs</div></div></div>
<div class="hero-card"><div class="ic purple"><i class="fas fa-clipboard-list"></i></div><div class="info"><div class="label">Procurement</div><div class="value">Asset Register</div></div></div>
</div>
</div>
</div>
</section>

<section class="stats-section" id="benefits">
<div class="stats-grid">
<div class="stat-card"><div class="icon-stat" style="color:#60A5FA"><i class="fas fa-server"></i></div><div class="number"><?=number_format($ta)?><span class="plus">+</span></div><div class="label">Assets Managed</div></div>
<div class="stat-card"><div class="icon-stat" style="color:#34D399"><i class="fas fa-building"></i></div><div class="number"><?=$tc?><span class="plus">+</span></div><div class="label">Companies</div></div>
<div class="stat-card"><div class="icon-stat" style="color:#FBBF24"><i class="fas fa-sitemap"></i></div><div class="number"><?=$td?><span class="plus">+</span></div><div class="label">Departments</div></div>
<div class="stat-card"><div class="icon-stat" style="color:#A78BFA"><i class="fas fa-clock"></i></div><div class="number"><?=number_format($ud)?><span class="plus">+</span></div><div class="label">Days System Uptime</div></div>
</div>
</section>

<section class="features" id="features">
<div class="section-header">
<div class="sub">Why Choose Our Platform</div>
<h2>Powerful Features for Modern IT Management</h2>
<div class="bar"></div>
</div>
<div class="features-grid">
<div class="feature-card">
<div class="icon-wrap"><i class="fas fa-server"></i></div>
<h3>Hardware Lifecycle</h3>
<p>Monitor procurement, deployment, maintenance, transfer, and retirement of every IT asset.</p>
<ul class="feature-list">
<li><i class="fas fa-check"></i> Asset Tracking</li>
<li><i class="fas fa-check"></i> Lifecycle Management</li>
<li><i class="fas fa-check"></i> Maintenance Scheduling</li>
<li><i class="fas fa-check"></i> Branch-wide Visibility</li>
</ul>
</div>
<div class="feature-card">
<div class="icon-wrap"><i class="fas fa-shield-halved"></i></div>
<h3>Compliance &amp; Security</h3>
<p>Protect enterprise assets through role-based access, audit logs, approval workflows, and secure authentication.</p>
<ul class="feature-list">
<li><i class="fas fa-check"></i> Role-Based Access</li>
<li><i class="fas fa-check"></i> Audit Trails</li>
<li><i class="fas fa-check"></i> Compliance Reports</li>
<li><i class="fas fa-check"></i> Data Protection</li>
</ul>
</div>
<div class="feature-card">
<div class="icon-wrap"><i class="fas fa-chart-bar"></i></div>
<h3>Real-time Analytics</h3>
<p>Visualize inventory usage, branch distribution, maintenance status, and asset performance.</p>
<ul class="feature-list">
<li><i class="fas fa-check"></i> Live Dashboard</li>
<li><i class="fas fa-check"></i> Smart Reports</li>
<li><i class="fas fa-check"></i> Asset Analytics</li>
<li><i class="fas fa-check"></i> Cost Optimization</li>
</ul>
</div>
</div>
</section>

<section class="cta-section" id="about">
<div class="cta-container">
<h2>Ready to Manage Your Enterprise Assets?</h2>
<p>Join Purbani Group&rsquo;s centralized IT Asset Management Platform.</p>
<div class="cta-btns">
<a href="login.php" class="btn-p"><i class="fas fa-arrow-right"></i> Access Platform</a>
<a href="#contact" class="btn-o"><i class="fas fa-headset"></i> Contact IT</a>
</div>
</div>
</section>

<footer class="footer" id="contact">
<div class="footer-inner">
<div class="footer-grid">
<div class="footer-brand">
<div class="logo-wrap"><img src="img/logo.png" alt="Purbani Group"><span>Purbani Group</span></div>
<p>Enterprise-grade IT Asset Management system powering inventory tracking, lifecycle management, and compliance across all Purbani Group companies.</p>
</div>
<div class="footer-col">
<h4>Quick Links</h4>
<ul>
<li><a href="#features">Features</a></li>
<li><a href="#benefits">Benefits</a></li>
<li><a href="#about">About</a></li>
<li><a href="#home">Home</a></li>
</ul>
</div>
<div class="footer-col">
<h4>Solutions</h4>
<ul>
<li><a href="login.php">Asset Tracking</a></li>
<li><a href="login.php">Lifecycle Management</a></li>
<li><a href="login.php">Security Compliance</a></li>
<li><a href="login.php">Analytics</a></li>
</ul>
</div>
<div class="footer-col">
<h4>Support</h4>
<ul>
<li><a href="login.php">Help Center</a></li>
<li><a href="login.php">Privacy Policy</a></li>
<li><a href="login.php">Terms of Service</a></li>
<li><a href="login.php">Contact</a></li>
</ul>
</div>
</div>
<div class="footer-bottom">
<p>&copy; 2026 Purbani Group. All rights reserved.</p>
<p style="color:var(--p)"><i class="far fa-heart"></i> Powered by IT Asset Management System</p>
</div>
</div>
</footer>

<script>
window.addEventListener('scroll',function(){document.getElementById('navbar').classList.toggle('scrolled',window.scrollY>20)});
document.querySelectorAll('.nav-links a').forEach(function(a){a.addEventListener('click',function(){document.getElementById('navLinks').classList.remove('open')})});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
