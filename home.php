<?php
require_once __DIR__ . "/auth.php";
require_customer();

$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CargoConnect | Smart Logistics</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; }
        html, body { height: 100%; margin: 0; overflow-x: hidden; }
        body { font-family: 'Poppins', sans-serif; background-color: #f8f9fa; color: #000; overflow-y: auto; }
        .navbar-custom { background: rgba(0,0,0,0.9); backdrop-filter: blur(10px); padding: 15px 5%; position: fixed; width: 100%; top: 0; z-index: 1000; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .nav-links a { color: white; text-decoration: none; margin-left: 25px; font-weight: 400; transition: 0.3s; text-transform: uppercase; font-size: 0.85rem; }
        .nav-links a:hover, .nav-links a.active { color: var(--primary-gold); }
        .carousel-item { min-height: 500px; height: 80vh; max-height: 900px; background: #000; }
        .carousel-item img { height: 100%; object-fit: cover; opacity: 0.6; }
        .hero-text { position: absolute; top: 50%; left: 10%; transform: translateY(-50%); color: white; max-width: 650px; animation: fadeInUp 1s ease-out; }
        .hero-text h1 { font-size: 4rem; font-weight: 800; line-height: 1.1; margin-bottom: 20px; }
        .hero-text p { font-size: 1.1rem; border-left: 4px solid var(--primary-gold); padding-left: 15px; margin-bottom: 30px; }
        .services-section { padding: 100px 10%; background: white; text-align: center; }
        .services-section h1 { font-weight: 800; margin-bottom: 10px; color: var(--dark-bg); }
        .services-sub { color: #64748b; margin-bottom: 50px; }
        .services-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 30px; }
        .service-card { background: white; padding: 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); transition: all 0.3s ease; border: 1px solid #eee; border-bottom: 5px solid var(--dark-bg); }
        .service-card:hover { transform: translateY(-10px); border-color: var(--primary-gold); box-shadow: 0 20px 40px rgba(0,0,0,0.1); }
        .service-card h3 { font-weight: 700; margin-bottom: 15px; }
        .welcome-band { background: #000; color: white; padding: 35px 10%; border-bottom: 5px solid var(--primary-gold); }
        .welcome-band h2 { font-weight: 800; margin: 0; }
        .welcome-band span { color: var(--primary-gold); }
        .footer { background: var(--dark-bg); color: #94a3b8; padding: 60px 10% 20px; }
        .footer-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 40px; margin-bottom: 40px; }
        .footer h3 { color: white; font-size: 1.2rem; margin-bottom: 20px; }
        .footer a { color: #94a3b8; text-decoration: none; display: block; margin-bottom: 10px; }
        .footer a:hover { color: var(--primary-gold); }
        .footer-bottom { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px; text-align: center; font-size: 0.8rem; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(-50%); } }
        @media (max-width: 768px) { .navbar-custom { flex-direction: column; gap: 10px; } .nav-links { display: flex; flex-wrap: wrap; justify-content: center; } .nav-links a { margin: 6px 10px; } .hero-text h1 { font-size: 2.6rem; } }
    </style>
</head>
<body>

<nav class="navbar-custom">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">

    <div class="nav-links">
        <a href="home.php" class="active"><i class="fa-solid fa-house"></i> Home</a>
        <a href="tracking.php"><i class="fa-solid fa-location-dot"></i> Track</a>
        <a href="book.php"><i class="fa-solid fa-file-pen"></i> Book</a>
        <a href="profile.php"><i class="fa-solid fa-user"></i> Profile</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</nav>

<div id="carouselExample" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5000">
    <div class="carousel-inner">
        <div class="carousel-item active">
            <img src="https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?q=80&w=2070" class="d-block w-100" alt="Shipment">
            <div class="hero-text">
                <h1>TRACK YOUR<br><span style="color:var(--primary-gold)">SHIPMENT</span></h1>
                <p>Global logistics transparency in real-time. Fast. Reliable. Secure.</p>
                <a class="btn btn-warning px-4 py-2 fw-bold" href="tracking.php">START TRACKING</a>
            </div>
        </div>

        <div class="carousel-item">
            <img src="https://images.unsplash.com/photo-1578575437130-527eed3abbec?q=80&w=2070" class="d-block w-100" alt="Booking">
            <div class="hero-text">
                <h1>BOOK WITH<br><span style="color:var(--primary-gold)">EASE</span></h1>
                <p>Simplify your supply chain with our intuitive booking system.</p>
                <a class="btn btn-warning px-4 py-2 fw-bold" href="book.php">BOOK NOW</a>
            </div>
        </div>
    </div>
</div>

<section class="welcome-band">
    <h2>Welcome, <span><?= h($user["name"]) ?></span></h2>
    <p class="mb-0">Manage bookings, track shipments, and view your waybills from your CargoConnect account.</p>
</section>

<div class="services-section">
    <h1>OUR SERVICES</h1>
    <p class="services-sub">The backbone of your logistics workflow</p>

    <div class="services-container">
        <div class="service-card">
            <div style="font-size: 2rem; margin-bottom: 10px;">📍</div>
            <h3>Real-time Tracking</h3>
            <p>Know exactly where your cargo is with clear shipment status updates.</p>
        </div>

        <div class="service-card">
            <div style="font-size: 2rem; margin-bottom: 10px;">📦</div>
            <h3>Express Booking</h3>
            <p>Create shipments with route, cargo, service mode, payment, and waybill records.</p>
        </div>

        <div class="service-card">
            <div style="font-size: 2rem; margin-bottom: 10px;">🚚</div>
            <h3>Door-to-Door</h3>
            <p>Support hub arrival, out-for-delivery tracking, and final customer delivery.</p>
        </div>
    </div>
</div>

<footer class="footer">
    <div class="footer-container">
        <div>
            <h3>CargoConnect</h3>
            <p>Next-generation logistics tracking system designed for growth and reliability.</p>
        </div>

        <div>
            <h3>Quick Links</h3>
            <a href="tracking.php">Track Shipment</a>
            <a href="book.php">Book</a>
            <a href="profile.php">Profile</a>
        </div>

        <div>
            <h3>Contact Us</h3>
            <p>📍 Imus, Cavite, Philippines</p>
            <p>📧 support@cargoconnect.com</p>
        </div>
    </div>

    <div class="footer-bottom">
        &copy; 2026 CargoConnect Logistics Solutions. All Rights Reserved.
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
