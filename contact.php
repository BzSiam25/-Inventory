<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include('config.php');

$is_logged_in = !empty($_SESSION['logged_in']) && !empty($_SESSION['emp_id']);
$user_display_name = $_SESSION['name'] ?? ($_SESSION['user_name'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Contact Us — Purbani Group IT Asset Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        background-color: #f8fafc;
        color: #0f172a;
        margin: 0;
        font-size: 0.9rem;
        -webkit-font-smoothing: antialiased;
    }

    /* Modern Crisp Sticky Navbar */
    .contact-navbar {
        position: sticky;
        top: 0;
        z-index: 1050;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        padding: 9px 0;
    }
    .navbar-container {
        max-width: 1280px;
        margin: 0 auto;
        padding: 0 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .nav-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        text-decoration: none;
    }
    .nav-brand img {
        height: 32px;
        width: auto;
    }
    .nav-menu-links {
        display: flex;
        align-items: center;
        gap: 8px;
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .nav-menu-links a {
        text-decoration: none;
        color: #64748b;
        font-weight: 500;
        font-size: 0.88rem;
        padding: 7px 13px;
        border-radius: 8px;
        transition: all 0.2s ease;
    }
    .nav-menu-links a:hover {
        color: #2563eb;
        background: #f1f5f9;
    }
    .nav-menu-links a.active {
        color: #2563eb;
        background: #eff6ff;
        font-weight: 600;
    }
    .nav-action-btns {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .btn-nav-ghost {
        color: #334155;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.86rem;
        padding: 7px 13px;
        border-radius: 8px;
        transition: all 0.2s ease;
        border: 1px solid transparent;
    }
    .btn-nav-ghost:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
    .btn-nav-primary {
        background: #2563eb;
        color: #ffffff;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.86rem;
        padding: 7px 15px;
        border-radius: 8px;
        transition: all 0.2s ease;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
    }
    .btn-nav-primary:hover {
        background: #1d4ed8;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
    }
    .nav-mobile-toggle {
        display: none;
        background: none;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 6px 10px;
        color: #334155;
        font-size: 1.1rem;
    }

    /* Hero Banner */
    .contact-hero {
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        border-bottom: 1px solid #e2e8f0;
        padding: 38px 20px 30px;
        text-align: center;
    }
    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #eff6ff;
        color: #2563eb;
        border: 1px solid #bfdbfe;
        font-size: 0.7rem;
        font-weight: 700;
        padding: 4px 12px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 10px;
    }
    .contact-hero h1 {
        font-size: 2rem;
        font-weight: 800;
        color: #0f172a;
        margin-bottom: 8px;
        letter-spacing: -0.02em;
    }
    .contact-hero p {
        font-size: 0.94rem;
        color: #64748b;
        max-width: 620px;
        margin: 0 auto;
        line-height: 1.6;
    }

    /* Main Grid */
    .contact-main {
        max-width: 1280px;
        margin: 0 auto;
        padding: 34px 20px 56px;
    }
    .contact-main > .row { --bs-gutter-x: 1.25rem; --bs-gutter-y: 1.25rem; }
    .contact-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
        padding: 22px;
        height: 100%;
    }
    .contact-item-box {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid #f1f5f9;
    }
    .contact-item-box:last-child {
        border-bottom: none;
    }
    .ci-icon-box {
        width: 38px;
        height: 38px;
        border-radius: 9px;
        background: #eff6ff;
        color: #2563eb;
        display: grid;
        place-items: center;
        font-size: 0.95rem;
        flex-shrink: 0;
        border: 1px solid #dbeafe;
    }
    .ci-label {
        font-size: 0.72rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 3px;
    }
    .ci-val {
        font-size: 0.9rem;
        font-weight: 600;
        color: #0f172a;
        line-height: 1.45;
    }
    .ci-val a {
        color: #0f172a;
        text-decoration: none;
        transition: color 0.15s ease;
    }
    .ci-val a:hover {
        color: #2563eb;
    }

    /* Form Styles */
    .form-label {
        font-size: 0.82rem;
        font-weight: 600;
        color: #334155;
        margin-bottom: 6px;
    }
    .form-control {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 11px;
        font-size: 0.86rem;
        color: #0f172a;
        transition: all 0.2s ease;
    }
    .form-control:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        outline: none;
    }
    .btn-submit-contact {
        background: #2563eb;
        color: #ffffff;
        border: none;
        padding: 9px 22px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.88rem;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
    }
    .btn-submit-contact:hover {
        background: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
    }

    /* Footer */
    .contact-footer {
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        padding: 24px 0;
    }
    .footer-container {
        max-width: 1280px;
        margin: 0 auto;
        padding: 0 20px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        font-size: 0.82rem;
        color: #64748b;
    }

    @media (max-width: 991px) {
        .contact-hero { padding: 30px 18px 24px; }
        .contact-hero h1 { font-size: 1.8rem; }
        .contact-hero p { font-size: 0.9rem; max-width: 560px; }
        .contact-main { padding: 26px 18px 42px; }
        .contact-card { padding: 20px; }
        .nav-menu-links {
            display: none;
            flex-direction: column;
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 16px 24px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.06);
            gap: 4px;
        }
        .nav-menu-links.show {
            display: flex;
        }
        .nav-mobile-toggle {
            display: block;
        }
    }
    @media (max-width: 575px) {
        .navbar-container { padding: 0 16px; }
        .nav-brand img { height: 29px; }
        .contact-hero { padding: 24px 16px 20px; }
        .hero-badge { font-size: 0.62rem; padding: 4px 9px; margin-bottom: 8px; }
        .contact-hero h1 { font-size: 1.55rem; line-height: 1.25; margin-bottom: 7px; }
        .contact-hero p { font-size: 0.84rem; line-height: 1.5; }
        .contact-main { padding: 18px 14px 30px; }
        .contact-main > .row { --bs-gutter-x: 0; --bs-gutter-y: 0.85rem; }
        .contact-card { padding: 17px; border-radius: 10px; }
        .contact-item-box { gap: 10px; padding: 10px 0; }
        .ci-icon-box { width: 34px; height: 34px; font-size: 0.85rem; }
        .ci-val { font-size: 0.86rem; }
        .contact-footer { padding: 18px 0; }
        .footer-container { padding: 0 16px; gap: 8px; font-size: 0.74rem; }
    }
</style>
</head>
<body>

<!-- Modern Sticky Header Navigation Bar -->
<nav class="contact-navbar">
    <div class="navbar-container">
        <a href="index.php" class="nav-brand">
            <img src="img/logo_purbani.png" alt="Purbani Group">
        </a>

        <ul class="nav-menu-links" id="contactNavMenu">
            <li><a href="index.php#home">Home</a></li>
            <li><a href="index.php#assets">Assets</a></li>
            <li><a href="index.php#modules">Features</a></li>
            <li><a href="index.php#companies">Companies</a></li>
            <li><a href="contact.php" class="active">Contact</a></li>
        </ul>

        <div class="nav-action-btns">
            <?php if ($is_logged_in): ?>
                <a href="profile.php" class="btn-nav-ghost">
                    <i class="fas fa-user-circle me-1 text-primary"></i> <?= htmlspecialchars($user_display_name) ?>
                </a>
                <a href="dashboard.php" class="btn-nav-primary">
                    <i class="fas fa-th-large me-1"></i> Dashboard
                </a>
            <?php else: ?>
                <a href="login.php" class="btn-nav-ghost">Sign In</a>
                <a href="register.php" class="btn-nav-primary">Sign Up</a>
            <?php endif; ?>
            <button class="nav-mobile-toggle" onclick="document.getElementById('contactNavMenu').classList.toggle('show')" aria-label="Toggle Navigation">
                <i class="fas fa-bars"></i>
            </button>
        </div>
    </div>
</nav>

<!-- Hero Banner -->
<header class="contact-hero">
    <div class="hero-badge">
        <i class="fas fa-headset"></i> Purbani Group IT Division &middot; Helpdesk
    </div>
    <h1>Get in Touch with Our IT Team</h1>
    <p>Have questions about the IT Inventory Management system, need technical support, or want to report equipment issues? We are here to help.</p>
</header>

<!-- Main Contact Section -->
<main class="contact-main">
    <div class="row g-4">
        <!-- Left: Official Contact Channels -->
        <div class="col-lg-5">
            <div class="contact-card">
                <h4 class="fw-bold mb-1 text-dark" style="font-size:1.15rem;">
                    <i class="fas fa-building text-primary me-2"></i>Head Office &amp; Helpdesk
                </h4>
                <p class="text-muted small mb-4">Direct contact information for the Central IT Department.</p>

                <div class="contact-item-box">
                    <div class="ci-icon-box">
                        <i class="fas fa-location-dot"></i>
                    </div>
                    <div>
                        <div class="ci-label">Corporate Office</div>
                        <div class="ci-val">Purbani Group, Dhaka, Bangladesh</div>
                    </div>
                </div>

                <div class="contact-item-box">
                    <div class="ci-icon-box">
                        <i class="fas fa-phone"></i>
                    </div>
                    <div>
                        <div class="ci-label">Hotline &amp; Telephone</div>
                        <div class="ci-val"><a href="tel:+880255000000">+880 2 5500 0000</a></div>
                    </div>
                </div>

                <div class="contact-item-box">
                    <div class="ci-icon-box">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div>
                        <div class="ci-label">Official Email</div>
                        <div class="ci-val"><a href="mailto:info@purbanigroup.com">info@purbanigroup.com</a></div>
                    </div>
                </div>

                <div class="contact-item-box">
                    <div class="ci-icon-box">
                        <i class="fas fa-screwdriver-wrench"></i>
                    </div>
                    <div>
                        <div class="ci-label">IT Support Desk</div>
                        <div class="ci-val"><a href="mailto:helpdesk@purbanigroup.com">helpdesk@purbanigroup.com</a></div>
                    </div>
                </div>

                <div class="contact-item-box">
                    <div class="ci-icon-box">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div>
                        <div class="ci-label">Operating Hours</div>
                        <div class="ci-val">
                            Saturday: 10:00 AM &ndash; 2:00 PM<br>
                            Sunday &ndash; Thursday: 9:30 AM &ndash; 5:30 PM<br>
                            <span class="text-danger small fw-semibold">Friday: Closed</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Message Form -->
        <div class="col-lg-7">
            <div class="contact-card">
                <h4 class="fw-bold mb-1 text-dark" style="font-size:1.15rem;">
                    <i class="fas fa-paper-plane text-primary me-2"></i>Send an Inquiry
                </h4>
                <p class="text-muted small mb-4">Complete the form below and an IT representative will respond promptly.</p>

                <?php if (isset($_POST['contact_submit'])): ?>
                <div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="alert">
                    <i class="fas fa-check-circle fs-5"></i>
                    <div>Thank you! Your message has been received by the IT support team.</div>
                </div>
                <?php endif; ?>

                <form method="POST" action="contact.php" autocomplete="off">
                    <input type="hidden" name="contact_submit" value="1">
                    
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="cname">Full Name *</label>
                            <input type="text" class="form-control" id="cname" name="cname" required placeholder="Your full name">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="cemail">Email Address *</label>
                            <input type="email" class="form-control" id="cemail" name="cemail" required placeholder="name@purbanigroup.com">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="csubject">Subject / Department *</label>
                        <input type="text" class="form-control" id="csubject" name="csubject" required placeholder="e.g. Asset Inquiries, Requisition Assistance">
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="cmessage">Message *</label>
                        <textarea class="form-control" id="cmessage" name="cmessage" rows="5" required placeholder="Describe your question or technical support request in detail..."></textarea>
                    </div>

                    <button type="submit" class="btn-submit-contact">
                        <i class="fas fa-paper-plane"></i> Send Message
                    </button>
                </form>
            </div>
        </div>
    </div>
</main>

<!-- Modern Footer -->
<footer class="contact-footer">
    <div class="footer-container">
        <div>
            <img src="img/logo_purbani.png" alt="Purbani Group" style="height: 24px; opacity: 0.85;" class="me-2">
            <span>&copy; <?= date('Y') ?> Purbani Group. All rights reserved.</span>
        </div>
        <div>
            <i class="fas fa-shield-alt text-primary me-1"></i> Centralized IT Asset Management System
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
