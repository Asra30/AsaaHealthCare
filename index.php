<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ASAA Health Care - Professional Healthcare Services</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-teal: #207d87;
            --dark-teal: #15545c;
            --light-teal: #e0f2f4;
            --accent-gold: #55edbbff;
            --text-dark: #2d3748;
            --text-light: #f8f9fa;
            --gray: #f0f4f8;
        }

        * {
            font-family: 'Poppins', sans-serif;
        }

        body {
            overflow-x: hidden;
            color: var(--text-dark);
        }

        /* ===== NAVBAR ===== */
        .navbar {
            background: linear-gradient(135deg, var(--primary-teal) 0%, var(--dark-teal) 100%);
            padding: 1rem 0;
            box-shadow: 0 4px 20px rgba(32, 125, 135, 0.2);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
            color: white !important;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .navbar-brand i {
            font-size: 2rem;
            color: var(--accent-gold);
        }

        .nav-link {
            color: rgba(255, 255, 255, 0.9) !important;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
        }

        .nav-link:hover {
            color: var(--accent-gold) !important;
        }

        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--accent-gold);
            transition: width 0.3s ease;
        }

        .nav-link:hover::after {
            width: 100%;
        }

        .btn-login {
            background: var(--accent-gold);
            color: var(--primary-teal);
            font-weight: 700;
            border-radius: 25px;
            padding: 0.6rem 1.5rem;
            transition: all 0.3s ease;
            border: none;
        }

        .btn-login:hover {
            background: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(212, 175, 55, 0.3);
        }

        /* ===== HERO SECTION ===== */
        .hero-section {
            background: linear-gradient(135deg, var(--primary-teal) 0%, var(--dark-teal) 100%);
            color: white;
            padding: 5rem 0;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(212, 175, 55, 0.15) 0%, transparent 70%);
            border-radius: 50%;
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 800;
            margin-bottom: 1rem;
            line-height: 1.2;
        }

        .hero-subtitle {
            font-size: 1.3rem;
            opacity: 0.95;
            margin-bottom: 2rem;
            font-weight: 300;
        }

        .btn-cta {
            background: var(--accent-gold);
            color: var(--primary-teal);
            font-weight: 700;
            border-radius: 50px;
            padding: 1rem 2.5rem;
            font-size: 1rem;
            border: none;
            transition: all 0.3s ease;
            display: inline-block;
            text-decoration: none;
        }

        .btn-cta:hover {
            background: white;
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .hero-image {
            text-align: center;
            font-size: 5rem;
            color: var(--accent-gold);
            opacity: 0.9;
        }

        /* ===== SECTION STYLES ===== */
        section {
            padding: 4rem 0;
        }

        .section-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-teal);
            margin-bottom: 0.5rem;
            text-align: center;
        }

        .section-subtitle {
            font-size: 1.1rem;
            color: #718096;
            text-align: center;
            margin-bottom: 3rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .divider {
            width: 60px;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-teal), var(--accent-gold));
            margin: 1rem auto;
            border-radius: 2px;
        }

        /* ===== ABOUT SECTION ===== */
        .about-section {
            background: var(--gray);
        }

        .about-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 4px 20px rgba(32, 125, 135, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(32, 125, 135, 0.05);
        }

        .about-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 40px rgba(32, 125, 135, 0.15);
        }

        .about-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, var(--primary-teal), var(--dark-teal));
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            margin-bottom: 1.5rem;
        }

        /* ===== SERVICES SECTION ===== */
        .services-section {
            background: white;
        }

        .service-card {
            background: white;
            border-radius: 15px;
            padding: 2.5rem;
            box-shadow: 0 4px 20px rgba(32, 125, 135, 0.08);
            text-align: center;
            transition: all 0.3s ease;
            border: 2px solid var(--light-teal);
        }

        .service-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 15px 50px rgba(32, 125, 135, 0.2);
            border-color: var(--accent-gold);
        }

        .service-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--light-teal), #c8e6e9);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: var(--primary-teal);
            margin: 0 auto 1.5rem;
            transition: all 0.3s ease;
        }

        .service-card:hover .service-icon {
            background: linear-gradient(135deg, var(--primary-teal), var(--dark-teal));
            color: var(--accent-gold);
            transform: scale(1.1);
        }

        .service-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary-teal);
            margin-bottom: 1rem;
        }

        .service-description {
            color: #718096;
            line-height: 1.6;
            font-size: 0.95rem;
        }

        /* ===== FEATURES SECTION ===== */
        .features-section {
            background: var(--gray);
        }

        .feature-item {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 2rem;
            align-items: flex-start;
        }

        .feature-check {
            width: 50px;
            height: 50px;
            background: var(--primary-teal);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .feature-content h4 {
            color: var(--primary-teal);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .feature-content p {
            color: #718096;
            line-height: 1.6;
            margin: 0;
        }

        /* ===== CONTACT SECTION ===== */
        .contact-section {
            background: linear-gradient(135deg, var(--primary-teal) 0%, var(--dark-teal) 100%);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .contact-section::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -10%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(212, 175, 55, 0.1) 0%, transparent 70%);
            border-radius: 50%;
        }

        .contact-content {
            position: relative;
            z-index: 1;
        }

        .contact-info-box {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
        }

        .contact-info-box h5 {
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--accent-gold);
        }

        .contact-info-box p {
            margin: 0;
            opacity: 0.95;
        }

        /* ===== FOOTER ===== */
        footer {
            background: var(--dark-teal);
            color: white;
            padding: 2rem 0;
            text-align: center;
            border-top: 3px solid var(--accent-gold);
        }

        footer p {
            margin: 0;
            opacity: 0.9;
        }

        /* ===== ANIMATIONS ===== */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .fade-in-up {
            animation: fadeInUp 0.6s ease-out forwards;
        }

        .delay-1 { animation-delay: 0.1s; opacity: 0; }
        .delay-2 { animation-delay: 0.2s; opacity: 0; }
        .delay-3 { animation-delay: 0.3s; opacity: 0; }
        .delay-4 { animation-delay: 0.4s; opacity: 0; }
        .delay-5 { animation-delay: 0.5s; opacity: 0; }
        .delay-6 { animation-delay: 0.6s; opacity: 0; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }
            .hero-subtitle {
                font-size: 1.1rem;
            }
            .section-title {
                font-size: 2rem;
            }
            .navbar-brand {
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>

    <!-- ===== NAVBAR ===== -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="#home">
                <i class="fas fa-heartbeat"></i>
                ASAA Health Care
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#features">Features</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Contact</a>
                    </li>
                    <li class="nav-item ms-3">
                        <a class="btn btn-login" href="./views/auth/login.php">
                            <i class="fas fa-sign-in-alt me-2"></i>Login
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- ===== HERO SECTION ===== -->
    <section class="hero-section" id="home">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6 fade-in-up">
                    <div class="hero-content">
                        <h1 class="hero-title">Professional Healthcare at Your Fingertips</h1>
                        <p class="hero-subtitle">
                            Schedule appointments, manage your medical records, and receive expert care with ASAA Health Care's modern healthcare management system.
                        </p>
                        <a href="./views/auth/login.php" class="btn-cta">
                            <i class="fas fa-calendar-plus me-2"></i>Book Appointment Now
                        </a>
                    </div>
                </div>
                <div class="col-lg-6 fade-in-up delay-2">
                    <div class="hero-image">
                        <i class="fas fa-heartbeat"></i>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== ABOUT SECTION ===== -->
    <section class="about-section" id="about">
        <div class="container">
            <h2 class="section-title fade-in-up">About ASAA Health Care</h2>
            <div class="divider"></div>
            <p class="section-subtitle fade-in-up delay-1">
                We are committed to providing world-class healthcare services with cutting-edge technology and compassionate care.
            </p>

            <div class="row mt-5">
                <div class="col-md-4 mb-4 fade-in-up delay-2">
                    <div class="about-card">
                        <div class="about-icon">
                            <i class="fas fa-user-md"></i>
                        </div>
                        <h5 style="color: var(--primary-teal); font-weight: 700;">Expert Doctors</h5>
                        <p style="color: #718096; line-height: 1.6;">
                            Our team of experienced and certified medical professionals is dedicated to your health and wellbeing.
                        </p>
                    </div>
                </div>

                <div class="col-md-4 mb-4 fade-in-up delay-3">
                    <div class="about-card">
                        <div class="about-icon">
                            <i class="fas fa-clinic-medical"></i>
                        </div>
                        <h5 style="color: var(--primary-teal); font-weight: 700;">Modern Facilities</h5>
                        <p style="color: #718096; line-height: 1.6;">
                            State-of-the-art equipment and facilities ensure you receive the highest standard of care.
                        </p>
                    </div>
                </div>

                <div class="col-md-4 mb-4 fade-in-up delay-4">
                    <div class="about-card">
                        <div class="about-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h5 style="color: var(--primary-teal); font-weight: 700;">Patient Privacy</h5>
                        <p style="color: #718096; line-height: 1.6;">
                            Your privacy and security are our top priorities with encrypted data protection.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== SERVICES SECTION ===== -->
    <section class="services-section" id="services">
        <div class="container">
            <h2 class="section-title fade-in-up">Our Services</h2>
            <div class="divider"></div>
            <p class="section-subtitle fade-in-up delay-1">
                Comprehensive healthcare solutions designed for your convenience and wellness.
            </p>

            <div class="row mt-5">
                <div class="col-lg-3 col-md-6 mb-4 fade-in-up delay-2">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <h5 class="service-title">Appointment Booking</h5>
                        <p class="service-description">
                            Easily schedule appointments with your preferred doctors at convenient times.
                        </p>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6 mb-4 fade-in-up delay-3">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-file-medical-alt"></i>
                        </div>
                        <h5 class="service-title">Medical Records</h5>
                        <p class="service-description">
                            Access your complete medical history and records digitally anytime, anywhere.
                        </p>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6 mb-4 fade-in-up delay-4">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <h5 class="service-title">Online Payments</h5>
                        <p class="service-description">
                            Secure and convenient payment options for your healthcare services.
                        </p>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6 mb-4 fade-in-up delay-5">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-stethoscope"></i>
                        </div>
                        <h5 class="service-title">Consultations</h5>
                        <p class="service-description">
                            Get expert medical advice from our team of specialists.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== FEATURES SECTION ===== -->
    <section class="features-section" id="features">
        <div class="container">
            <h2 class="section-title fade-in-up">Why Choose Us</h2>
            <div class="divider"></div>
            <p class="section-subtitle fade-in-up delay-1">
                Experience healthcare excellence with our comprehensive platform.
            </p>

            <div class="row mt-5">
                <div class="col-lg-6">
                    <div class="feature-item fade-in-up delay-2">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>24/7 Availability</h4>
                            <p>Access your healthcare services anytime you need them, day or night.</p>
                        </div>
                    </div>

                    <div class="feature-item fade-in-up delay-3">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>Easy Scheduling</h4>
                            <p>Book appointments with just a few clicks without long waiting times.</p>
                        </div>
                    </div>

                    <div class="feature-item fade-in-up delay-4">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>Digital Records</h4>
                            <p>Keep all your medical records digitally organized and easily accessible.</p>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="feature-item fade-in-up delay-5">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>Secure Payments</h4>
                            <p>Multiple payment options with bank-level security and encryption.</p>
                        </div>
                    </div>

                    <div class="feature-item fade-in-up delay-6">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>Professional Support</h4>
                            <p>Our dedicated team is always ready to help you with any inquiries.</p>
                        </div>
                    </div>

                    <div class="feature-item fade-in-up delay-1" style="opacity: 0; animation-delay: 0.7s;">
                        <div class="feature-check">✓</div>
                        <div class="feature-content">
                            <h4>Privacy Assured</h4>
                            <p>Your personal health information is protected with industry-leading security.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== CONTACT SECTION ===== -->
    <section class="contact-section" id="contact">
        <div class="container">
            <div class="contact-content">
                <h2 class="section-title fade-in-up" style="color: white;">Get in Touch</h2>
                <div class="divider" style="background: var(--accent-gold); margin-left: auto; margin-right: auto;"></div>
                <p class="section-subtitle fade-in-up delay-1" style="color: rgba(255, 255, 255, 0.95);">
                    Have questions? We're here to help! Contact us today.
                </p>

                <div class="row mt-5">
                    <div class="col-md-4 fade-in-up delay-2">
                        <div class="contact-info-box">
                            <i class="fas fa-map-marker-alt" style="color: var(--accent-gold); font-size: 1.5rem; margin-bottom: 1rem;"></i>
                            <h5>Location</h5>
                            <p>Wellampitiya, WP<br>Sri Lanka</p>
                        </div>
                    </div>

                    <div class="col-md-4 fade-in-up delay-3">
                        <div class="contact-info-box">
                            <i class="fas fa-phone" style="color: var(--accent-gold); font-size: 1.5rem; margin-bottom: 1rem;"></i>
                            <h5>Phone</h5>
                            <p>+94 (0) XXX-XXX-XXXX<br>Available 24/7</p>
                        </div>
                    </div>

                    <div class="col-md-4 fade-in-up delay-4">
                        <div class="contact-info-box">
                            <i class="fas fa-envelope" style="color: var(--accent-gold); font-size: 1.5rem; margin-bottom: 1rem;"></i>
                            <h5>Email</h5>
                            <p>info@asaahealthcare.com<br>asaahealthcare@gmail.com</p>
                        </div>
                    </div>
                </div>

                <div class="text-center mt-5 fade-in-up delay-5">
                    <a href="./views/auth/login.php" class="btn-cta">
                        <i class="fas fa-arrow-right me-2"></i>Start Your Journey
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== FOOTER ===== -->
    <footer>
        <div class="container">
            <p>&copy; 2025 <strong>ASAA Health Care</strong>. All rights reserved.</p>
            <p style="margin-top: 0.5rem; font-size: 0.9rem;">Empowering Healthcare through Technology | Privacy & Security First</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Smooth scrolling
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add scroll effect to navbar
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 50) {
                navbar.style.boxShadow = '0 8px 30px rgba(32, 125, 135, 0.3)';
            } else {
                navbar.style.boxShadow = '0 4px 20px rgba(32, 125, 135, 0.2)';
            }
        });
    </script>
</body>
</html>