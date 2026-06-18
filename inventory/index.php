<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Purbani IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/index.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700;800&display=swap');

    body, html {
      font-family: 'Outfit', sans-serif;
      margin: 0;
      padding: 0;
      width: 100%;
      height: 100vh;
      overflow: hidden;
      background-color: #000;
    }

    /* Glassmorphic Navbar */
    .premium-navbar {
      position: absolute;
      top: 30px;
      left: 50%;
      transform: translateX(-50%);
      width: 90%;
      max-width: 1400px;
      z-index: 1000;
      background: rgba(255, 255, 255, 0.1);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 20px;
      padding: 15px 40px;
      box-shadow: 0 15px 35px rgba(0,0,0,0.3);
      display: flex;
      justify-content: space-between;
      align-items: center;
      animation: fadeInDown 1s cubic-bezier(0.4, 0, 0.2, 1) forwards;
    }

    @keyframes fadeInDown {
      from { transform: translate(-50%, -40px); opacity: 0; }
      to { transform: translate(-50%, 0); opacity: 1; }
    }

    .premium-navbar img {
      max-height: 50px;
      width: auto;
      border-radius: 6px;
      filter: drop-shadow(0 4px 6px rgba(0,0,0,0.3));
    }

    /* Premium Login Button */
    .btn-login-premium {
      background: linear-gradient(135deg, #4f46e5, #8b5cf6);
      color: white;
      font-weight: 600;
      font-size: 1.1rem;
      padding: 12px 35px;
      border-radius: 50px;
      border: none;
      box-shadow: 0 8px 20px rgba(79, 70, 229, 0.4);
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 10px;
    }

    .btn-login-premium:hover {
      transform: translateY(-3px) scale(1.05);
      box-shadow: 0 12px 25px rgba(79, 70, 229, 0.6);
      color: white;
    }

    /* Full Screen Carousel overrides */
    .carousel, .carousel-inner, .carousel-item {
      height: 100vh !important;
      width: 100vw;
    }

    .carousel-image {
      object-fit: cover;
      height: 100vh !important;
      width: 100vw;
      filter: brightness(0.55) contrast(1.1); /* Darken to make text pop */
      animation: kenburns 25s infinite alternate ease-in-out;
    }

    /* Subtle Ken Burns Effect for dynamic, premium feel */
    @keyframes kenburns {
      0% { transform: scale(1); }
      100% { transform: scale(1.1); }
    }

    /* Hero Text Overlay */
    .hero-overlay {
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      z-index: 500;
      text-align: center;
      width: 100%;
      color: white;
      pointer-events: none;
    }

    .hero-overlay h1 {
      font-size: 5rem;
      font-weight: 800;
      letter-spacing: -1.5px;
      margin-bottom: 15px;
      text-shadow: 0 15px 40px rgba(0,0,0,0.6);
      background: linear-gradient(135deg, #ffffff 0%, #e2e8f0 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      animation: slideUp 1.2s cubic-bezier(0.4, 0, 0.2, 1) forwards;
    }

    .hero-overlay p {
      font-size: 1.6rem;
      font-weight: 300;
      opacity: 0.9;
      text-shadow: 0 8px 20px rgba(0,0,0,0.6);
      animation: slideUp 1.2s cubic-bezier(0.4, 0, 0.2, 1) 0.3s forwards;
      opacity: 0;
    }

    @keyframes slideUp {
      from { transform: translateY(40px); opacity: 0; }
      to { transform: translateY(0); opacity: 1; }
    }

    /* Custom Carousel Controls */
    .carousel-control-prev, .carousel-control-next {
      width: 8%;
      z-index: 1001;
      opacity: 0;
      transition: opacity 0.5s ease;
    }
    
    .carousel:hover .carousel-control-prev, 
    .carousel:hover .carousel-control-next {
      opacity: 0.8;
    }

    .carousel-indicators {
      z-index: 1001;
      margin-bottom: 40px;
    }

    .carousel-indicators button {
      width: 12px !important;
      height: 12px !important;
      border-radius: 50%;
      margin: 0 8px !important;
      background-color: rgba(255,255,255,0.4) !important;
      border: none !important;
      transition: all 0.4s ease;
    }

    .carousel-indicators button.active {
      background-color: #fff !important;
      transform: scale(1.4);
      box-shadow: 0 0 15px rgba(255,255,255,0.6);
    }
    
    /* Responsive adjustments */
    @media (max-width: 768px) {
      .hero-overlay h1 { font-size: 3rem; }
      .hero-overlay p { font-size: 1.2rem; }
      .premium-navbar { width: 95%; padding: 10px 20px; }
      .premium-navbar img { max-height: 40px; }
    }
  </style>
</head>

<body>
  <!-- Premium Glassmorphic Navbar -->
  <nav class="premium-navbar">
    <a href="index.php">
      <img src="img/logo.png" alt="Purbani Logo">
    </a>
    <a class="btn-login-premium" href="login.php">
      <span>Secure Login</span>
      <i class="fas fa-arrow-right"></i>
    </a>
  </nav>

  <!-- Hero Text -->
  <div class="hero-overlay">
    <h1>IT Asset Management</h1>
    <p>Empowering seamless tracking, security, and enterprise efficiency.</p>
  </div>

  <!-- Fullscreen Carousel -->
  <!-- Added 'carousel-fade' for smooth elegant transitions and faster interval -->
  <div id="carouselExampleIndicators" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-pause="false" data-bs-interval="4000">
    <div class="carousel-indicators">
      <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="0" class="active" aria-current="true" aria-label="Slide 1"></button>
      <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="1" aria-label="Slide 2"></button>
      <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="2" aria-label="Slide 3"></button>
    </div>
    
    <div class="carousel-inner">
      <div class="carousel-item active">
        <img src="img/c1.jpg" class="d-block w-100 carousel-image" alt="Slide 1">
      </div>
      <div class="carousel-item">
        <img src="img/c2.JPG" class="d-block w-100 carousel-image" alt="Slide 2">
      </div>
      <div class="carousel-item">
        <img src="img/c3.JPG" class="d-block w-100 carousel-image" alt="Slide 3">
      </div>
    </div>
    
    <button class="carousel-control-prev" type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide="prev">
      <span class="carousel-control-prev-icon" aria-hidden="true"></span>
      <span class="visually-hidden">Previous</span>
    </button>
    <button class="carousel-control-next" type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide="next">
      <span class="carousel-control-next-icon" aria-hidden="true"></span>
      <span class="visually-hidden">Next</span>
    </button>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
