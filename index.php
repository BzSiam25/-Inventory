<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

    :root {
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --bg-light: #f8fafc;
      --text-main: #0f172a;
      --text-muted: #64748b;
      --border-color: #e2e8f0;
      --card-bg: #ffffff;
    }

    body, html {
      font-family: 'Inter', sans-serif;
      background-color: var(--bg-light);
      color: var(--text-main);
      margin: 0;
      padding: 0;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }

    /* Background Pattern (Corporate Grid) */
    body::before {
      content: '';
      position: absolute;
      top: 0; left: 0; width: 100%; height: 100vh;
      background-image: linear-gradient(var(--border-color) 1px, transparent 1px),
                        linear-gradient(90deg, var(--border-color) 1px, transparent 1px);
      background-size: 40px 40px;
      opacity: 0.4;
      z-index: -1;
    }
    
    /* Top Navigation */
    .corporate-nav {
      background: rgba(255, 255, 255, 0.85);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border-bottom: 1px solid var(--border-color);
      padding: 1rem 5%;
      position: sticky;
      top: 0;
      z-index: 1000;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .brand {
      display: flex;
      align-items: center;
      text-decoration: none;
      gap: 12px;
    }

    .brand img {
      height: 36px;
      object-fit: contain;
    }

    .nav-actions {
      display: flex;
      gap: 1rem;
      align-items: center;
    }

    .btn-ghost {
      color: var(--text-main);
      font-weight: 500;
      text-decoration: none;
      padding: 0.5rem 1rem;
      border-radius: 6px;
      transition: all 0.2s;
    }

    .btn-ghost:hover {
      background: #f1f5f9;
      color: var(--primary);
    }

    .btn-solid {
      background: var(--primary);
      color: white;
      font-weight: 500;
      text-decoration: none;
      padding: 0.5rem 1.25rem;
      border-radius: 6px;
      transition: all 0.2s;
      box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.1), 0 2px 4px -1px rgba(37, 99, 235, 0.06);
    }

    .btn-solid:hover {
      background: var(--primary-hover);
      color: white;
      transform: translateY(-1px);
      box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.2), 0 4px 6px -2px rgba(37, 99, 235, 0.1);
    }

    /* Hero Section */
    .hero {
      position: relative;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: 8rem 2rem 6rem;
      background: linear-gradient(rgba(15, 23, 42, 0.8), rgba(15, 23, 42, 0.85)), url('img/server-room.png.png') no-repeat center center;
      background-size: cover;
      margin-bottom: 2rem;
    }

    .hero-content {
      position: relative;
      z-index: 2;
      max-width: 900px;
      margin: 0 auto;
    }

    .badge-corporate {
      background: rgba(255, 255, 255, 0.1);
      backdrop-filter: blur(8px);
      color: #93c5fd;
      padding: 0.4rem 1rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: 600;
      margin-bottom: 1.5rem;
      border: 1px solid rgba(147, 197, 253, 0.3);
      letter-spacing: 0.5px;
      text-transform: uppercase;
      display: inline-block;
    }

    .hero h1 {
      font-size: 4rem;
      font-weight: 800;
      letter-spacing: -1.5px;
      line-height: 1.1;
      color: #ffffff;
      margin-bottom: 1.5rem;
    }
    
    .hero h1 span {
      background: linear-gradient(to right, #60a5fa, #38bdf8);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    .hero p {
      font-size: 1.25rem;
      color: #cbd5e1;
      line-height: 1.6;
      margin-bottom: 2.5rem;
      max-width: 700px;
      margin-left: auto;
      margin-right: auto;
    }

    .hero-buttons {
      display: flex;
      gap: 1rem;
      justify-content: center;
    }

    .btn-large {
      padding: 0.8rem 2.5rem;
      font-size: 1.1rem;
      border-radius: 8px;
    }

    /* Features Grid */
    .features {
      padding: 2rem 2rem 6rem;
      max-width: 1200px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 2rem;
      width: 100%;
    }

    .feature-card {
      background: var(--card-bg);
      border: 1px solid var(--border-color);
      border-radius: 12px;
      padding: 2.5rem;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.02);
      transition: all 0.3s ease;
    }

    .feature-card:hover {
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
      transform: translateY(-5px);
      border-color: #cbd5e1;
    }

    .icon-wrapper {
      width: 56px;
      height: 56px;
      border-radius: 12px;
      background: #eff6ff;
      color: var(--primary);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.5rem;
      margin-bottom: 1.5rem;
    }

    .feature-card h3 {
      font-size: 1.25rem;
      font-weight: 600;
      margin-bottom: 0.75rem;
      color: var(--text-main);
    }

    .feature-card p {
      color: var(--text-muted);
      line-height: 1.6;
      font-size: 1rem;
      margin: 0;
    }

    /* Footer */
    footer {
      border-top: 1px solid var(--border-color);
      padding: 2rem 5%;
      text-align: center;
      color: var(--text-muted);
      font-size: 0.95rem;
      background: var(--card-bg);
      margin-top: auto;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .hero { padding: 6rem 1rem 4rem; }
      .hero h1 { font-size: 2.8rem; }
      .hero p { font-size: 1.1rem; }
      .hero-buttons { flex-direction: column; width: 100%; max-width: 300px; margin: 0 auto; }
      .nav-actions { gap: 0.5rem; }
      .btn-ghost { padding: 0.5rem; }
    }
  </style>
</head>
<body>

  <!-- Top Navigation (Glassmorphism) -->
  <nav class="corporate-nav">
    <a href="index.php" class="brand">
      <img src="img/logo.png" alt="Purbani Logo">
    </a>
    <div class="nav-actions">
      <a href="login.php" class="btn-ghost">Sign In</a>
      <a href="register.php" class="btn-solid">Sign Up</a>
    </div>
  </nav>

  <main>
    <!-- Hero Section -->
    <section class="hero">
      <div class="hero-content">
        <div class="badge-corporate">IT Asset Management</div>
        <h1>IT Inventory <br><span>Management System</span></h1>
        <p>Streamline your hardware lifecycle, enforce global security compliance, and optimize resource allocation with our enterprise-grade asset management platform.</p>
        
        <div class="hero-buttons">
          <a href="login.php" class="btn-solid btn-large">Access Platform <i class="fas fa-arrow-right ms-2"></i></a>
        </div>
      </div>
    </section>

    <!-- Features Section -->
    <section class="features">
      <div class="feature-card">
        <div class="icon-wrapper"><i class="fas fa-laptop-code"></i></div>
        <h3>Hardware Lifecycle</h3>
        <p>End-to-end visibility of your IT assets. Monitor deployment, maintenance, and retirement phases across all global branches seamlessly.</p>
      </div>
      
      <div class="feature-card">
        <div class="icon-wrapper"><i class="fas fa-shield-halved"></i></div>
        <h3>Compliance & Security</h3>
        <p>Enforce strict access controls and maintain compliance. Track who holds what asset, mitigating risks of data loss and unauthorized access.</p>
      </div>
      
      <div class="feature-card">
        <div class="icon-wrapper"><i class="fas fa-chart-pie"></i></div>
        <h3>Real-time Analytics</h3>
        <p>Make data-driven decisions with dynamic dashboards. Visualize asset distribution, maintenance costs, and hardware depreciation instantly.</p>
      </div>
    </section>
  </main>

  <footer>
    &copy; <?php echo date("Y"); ?> Purbani Group. All rights reserved. IT Asset Management System.
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
