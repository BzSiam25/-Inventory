<?php
session_start();include('config.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Contact Us | Purbani Group IT Asset Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--ac:#4F46E5;--bg:#F8FAFC;--cd:#FFFFFF;--bd:#E2E8F0;--mu:#64748B;--tx:#111827}
html{scroll-behavior:smooth}body{font-family:Inter,system-ui,sans-serif;background:var(--bg);color:var(--tx);-webkit-font-smoothing:antialiased;overflow-x:hidden}
.nav{position:fixed;top:18px;left:50%;transform:translateX(-50%);width:calc(100% - 36px);max-width:1320px;height:80px;background:#fff;border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.06);z-index:1050;display:flex;align-items:center;justify-content:space-between;padding:0 32px;transition:all .3s;border:1px solid rgba(226,232,240,.4)}
.nav.scrolled{top:0;border-radius:0 0 16px 16px;box-shadow:0 8px 32px rgba(0,0,0,.1)}
.nav .brand{display:flex;align-items:center;gap:12px;text-decoration:none}
.nav .brand img{height:30px;width:auto}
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
.contact{min-height:100vh;padding:150px 0 80px;background:#fff}
.contact-grid{max-width:1320px;margin:0 auto;padding:0 32px;display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start}
.contact-info h3{font-size:1.3rem;font-weight:700;color:var(--tx);margin-bottom:24px}
.contact-item{display:flex;align-items:flex-start;gap:16px;padding:18px 0;border-bottom:1px solid var(--bd)}
.contact-item:last-child{border-bottom:none}
.contact-item .ci-icon{width:48px;height:48px;border-radius:12px;background:rgba(37,99,235,.08);color:var(--p);display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0}
.contact-item .ci-label{font-size:.75rem;font-weight:700;color:var(--mu);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px}
.contact-item .ci-value{font-size:1rem;font-weight:600;color:var(--tx);line-height:1.5}
.contact-item .ci-value a{color:var(--tx);text-decoration:none;transition:color .2s}
.contact-item .ci-value a:hover{color:var(--p)}
.contact-form-wrap{background:#fff;border:1px solid var(--bd);border-radius:18px;padding:36px;box-shadow:0 20px 40px rgba(0,0,0,.05)}
.contact-form-wrap h3{font-size:1.25rem;font-weight:700;color:var(--tx);margin-bottom:6px}
.contact-form-wrap .form-sub{font-size:.9rem;color:var(--mu);margin-bottom:24px}
.contact-form-wrap .form-label{font-size:.82rem;font-weight:600;color:var(--tx);margin-bottom:6px}
.contact-form-wrap .form-control{border:1px solid var(--bd);border-radius:10px;padding:12px 14px;font-size:.92rem;color:var(--tx);transition:border-color .2s,box-shadow .2s}
.contact-form-wrap .form-control:focus{border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.contact-form-wrap .btn-send{background:var(--p);color:#fff;font-size:.95rem;font-weight:600;padding:13px 32px;border-radius:10px;border:none;transition:all .25s;box-shadow:0 4px 14px rgba(37,99,235,.25)}
.contact-form-wrap .btn-send:hover{background:var(--pd);transform:translateY(-1px);box-shadow:0 8px 24px rgba(37,99,235,.35)}
.footer{background:#fff;border-top:1px solid var(--bd);padding:48px 0 32px}
.footer-inner{max-width:1320px;margin:0 auto;padding:0 32px}
.footer-brand .logo-wrap{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.footer-brand .logo-wrap img{height:26px;width:auto}
.footer-brand p{font-size:.88rem;color:var(--mu);line-height:1.6;max-width:360px}
.footer-bottom{border-top:1px solid var(--bd);padding-top:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
.footer-bottom p{font-size:.82rem;color:var(--mu);margin:0}
@media(max-width:1024px){.contact-grid{grid-template-columns:1fr;gap:40px}}
@media(max-width:768px){
.nav{padding:0 20px;width:calc(100% - 20px)}.nav-links{display:none}
.nav-links.open{display:flex;flex-direction:column;position:absolute;top:100%;left:0;right:0;background:rgba(255,255,255,.98);backdrop-filter:blur(18px);border-radius:0 0 16px 16px;padding:12px 16px;box-shadow:0 12px 32px rgba(0,0,0,.08);gap:2px;margin-top:4px;border:1px solid var(--bd)}
.nav-toggle{display:block}.nav-actions .btn-ghost{padding:8px 12px;font-size:.82rem}
.nav-actions .btn-primary-custom{padding:8px 16px;font-size:.82rem}.contact-page{padding:130px 0 60px;min-height:auto}
}
@media(max-width:480px){
.nav{padding:0 16px;height:68px}.nav .brand span{display:none}.nav-actions .btn-ghost{display:none}
}
</style>
</head>
<body>

<nav class="nav" id="navbar">
<a href="index.php" class="brand"><img src="img/logo_purbani.png" alt="Purbani Group"></a>
<ul class="nav-links" id="navLinks">
<li><a href="index.php#features">Features</a></li>
<li><a href="index.php#about">About</a></li>
<li><a href="contact.php" class="active">Contact</a></li>
</ul>
<div class="nav-actions">
<a href="login.php" class="btn-ghost">Sign In</a>
<a href="register.php" class="btn-primary-custom">Sign Up</a>
<button class="nav-toggle" onclick="document.getElementById('navLinks').classList.toggle('open')" aria-label="Menu"><i class="fas fa-bars"></i></button>
</div>
</nav>

<section class="contact-page">
<div class="section-header" style="text-align:center;max-width:720px;margin:0 auto 52px;padding:0 24px;">
<div class="sub" style="font-size:.78rem;font-weight:700;color:var(--p);letter-spacing:.08em;text-transform:uppercase;margin-bottom:12px;">Get In Touch</div>
<h2 style="font-size:2.4rem;font-weight:800;color:var(--tx);letter-spacing:-.5px;margin-bottom:16px;">Contact Us</h2>
<div style="width:56px;height:4px;background:var(--p);border-radius:4px;margin:0 auto 16px;"></div>
<p style="color:var(--mu);font-size:1rem;line-height:1.6;margin-top:12px;">Have a question about the platform or need assistance from the IT team? Reach out to us anytime.</p>
</div>
<div class="contact-grid">
<div class="contact-info">
<h3><i class="fas fa-building me-2" style="color:var(--p)"></i>Purbani Group — Head Office</h3>
<div class="contact-item">
<div class="ci-icon"><i class="fas fa-map-marker-alt"></i></div>
<div>
<div class="ci-label">Head Office</div>
<div class="ci-value">Purbani Group, Dhaka, Bangladesh</div>
</div>
</div>
<div class="contact-item">
<div class="ci-icon"><i class="fas fa-phone-alt"></i></div>
<div>
<div class="ci-label">Phone / Hotline</div>
<div class="ci-value"><a href="tel:+880255000000">+880 2 5500 0000</a></div>
</div>
</div>
<div class="contact-item">
<div class="ci-icon"><i class="fas fa-envelope"></i></div>
<div>
<div class="ci-label">Email</div>
<div class="ci-value"><a href="mailto:info@purbanigroup.com">info@purbanigroup.com</a></div>
</div>
</div>
<div class="contact-item">
<div class="ci-icon"><i class="fas fa-headset"></i></div>
<div>
<div class="ci-label">IT Helpdesk</div>
<div class="ci-value"><a href="mailto:helpdesk@purbanigroup.com">helpdesk@purbanigroup.com</a></div>
</div>
</div>
<div class="contact-item">
<div class="ci-icon"><i class="fas fa-clock"></i></div>
<div>
<div class="ci-label">Office Hours</div>
<div class="ci-value">Sat: 10:00 - 14:00<br>Sun - Thu: 9:30 - 17:30<br>Friday: Closed</div>
</div>
</div>
</div>
<div class="contact-form-wrap">
<h3>Send a Message</h3>
<p class="form-sub">Fill in the form and the IT team will get back to you.</p>
<form id="contactForm" method="POST" action="contact.php#contact">
<input type="hidden" name="contact_submit" value="1">
<div class="mb-3">
<label class="form-label" for="cname">Full Name</label>
<input type="text" class="form-control" id="cname" name="cname" required>
</div>
<div class="mb-3">
<label class="form-label" for="cemail">Email</label>
<input type="email" class="form-control" id="cemail" name="cemail" required>
</div>
<div class="mb-3">
<label class="form-label" for="csubject">Subject</label>
<input type="text" class="form-control" id="csubject" name="csubject" required>
</div>
<div class="mb-3">
<label class="form-label" for="cmessage">Message</label>
<textarea class="form-control" id="cmessage" name="cmessage" rows="5" required></textarea>
</div>
<?php if (isset($_POST['contact_submit'])): ?>
<div id="contactAlert" style="background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.3);color:#065F46;border-radius:10px;padding:12px 16px;font-size:.9rem;margin-bottom:16px;">
<i class="fas fa-check-circle me-1"></i> Thank you! Your message has been submitted to the Purbani Group IT team.
</div>
<?php endif; ?>
<button type="submit" class="btn-send"><i class="fas fa-paper-plane me-2"></i>Send Message</button>
</form>
</div>
</div>
</section>

<footer class="footer">
<div class="footer-inner">
<div class="footer-brand">
<div class="logo-wrap"><img src="img/logo_purbani.png" alt="Purbani Group"></div>
<p>Enterprise-grade IT Asset Management system powering inventory tracking, lifecycle management, and compliance across all companies.</p>
</div>
<div class="footer-bottom" style="border-top:1px solid var(--bd);padding-top:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-top:32px;">
<p style="font-size:.82rem;color:var(--mu);margin:0;">&copy; 2026 Purbani Group. All rights reserved.</p>
<p style="font-size:.82rem;color:var(--mu);margin:0;"><i class="far fa-heart"></i> Powered by IT Asset Management System</p>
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