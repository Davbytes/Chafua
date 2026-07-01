<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>The Lunch-Line | University Cafeteria</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            line-height: 1.6;
            color: #333;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header */
        header {
            background: white;
            padding: 15px 0;
            border-bottom: 2px solid #ddd;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            color: #2c5aa0;
            text-decoration: none;
        }

        nav ul {
            display: flex;
            list-style: none;
            gap: 15px;
        }

        .btn {
            background-color: #2c5aa0;
            color: white;
            padding: 8px 16px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .btn:hover {
            background-color: #1e3d6f;
        }

        /* Hero Section */
        .hero {
            background: white;
            padding: 40px 0;
            text-align: center;
        }

        .hero h1 {
            font-size: 2.2rem;
            color: #333;
            margin-bottom: 15px;
        }

        .hero p {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 25px;
        }

        .hero-image {
            width: 100%;
            max-width: 600px;
            height: 250px;
            margin: 30px auto;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .hero-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Services Section */
        .section {
            padding: 40px 0;
            background: white;
            margin: 20px 0;
            border-radius: 8px;
        }

        .section-title {
            font-size: 1.8rem;
            text-align: center;
            margin-bottom: 30px;
            color: #333;
        }

        .services {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
        }

        .service-card {
            text-align: center;
            padding: 20px;
            border: 1px solid #eee;
            border-radius: 8px;
            background: #fafafa;
        }

        .service-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .service-card h3 {
            font-size: 1.2rem;
            margin-bottom: 10px;
            color: #333;
        }

        .service-card p {
            color: #666;
            font-size: 0.95rem;
        }

        /* Student Reviews */
        .reviews {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }

        .review-card {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #2c5aa0;
        }

        .review-text {
            font-style: italic;
            color: #555;
            margin-bottom: 15px;
        }

        .student-info {
            font-weight: bold;
            color: #333;
            font-size: 0.9rem;
        }

        /* Footer */
        footer {
            background: #333;
            color: white;
            text-align: center;
            padding: 25px 0;
            margin-top: 40px;
        }

        footer a {
            color: #ccc;
            text-decoration: none;
        }

        footer a:hover {
            color: white;
        }

        /* Mobile */
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }

            .hero h1 {
                font-size: 1.8rem;
            }

            .services {
                grid-template-columns: 1fr;
            }

            .reviews {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="header-content">
                <a href="#" class="logo">🍽️ The Lunch-Line</a>
                <nav>
                    <ul>
                        <li><a href="login.php" class="btn">Login</a></li>
                        <li><a href="register.php" class="btn">Sign Up</a></li>
                    </ul>
                </nav>
            </div>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="container">
                <h1>University Cafeteria</h1>
                <p>Quick, affordable meals for students and staff</p>
                <a href="menu.php" class="btn" style="font-size: 1.1rem; padding: 12px 24px;">View Today's Menu</a>

                <div class="hero-image">
                    <img src="https://images.unsplash.com/photo-1567521464027-f127ff144326?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="University cafeteria dining area">
                </div>
            </div>
        </section>

        <div class="container">
            <section class="section">
                <h2 class="section-title">How It Works</h2>
                <div class="services">
                    <div class="service-card">
                        <div class="service-icon">📱</div>
                        <h3>Order Online</h3>
                        <p>Browse menu and place your order from anywhere on campus</p>
                    </div>
                    <div class="service-card">
                        <div class="service-icon">⏰</div>
                        <h3>Quick Pickup</h3>
                        <p>Skip the line and collect your meal when ready</p>
                    </div>
                    <div class="service-card">
                        <div class="service-icon">💰</div>
                        <h3>Student Prices</h3>
                        <p>Affordable meals designed for student budgets</p>
                    </div>
                </div>
            </section>

            <section class="section">
                <h2 class="section-title">Student Reviews</h2>
                <div class="reviews">
                    <div class="review-card">
                        <p class="review-text">"Love being able to order between classes and just grab my food. Saves so much time!"</p>
                        <div class="student-info">- Sarah, 3rd Year Business</div>
                    </div>
                    <div class="review-card">
                        <p class="review-text">"Good variety and the prices are fair for students. The chicken rice is my favorite."</p>
                        <div class="student-info">- Mike, 2nd Year Engineering</div>
                    </div>
                    <div class="review-card">
                        <p class="review-text">"Finally no more long queues during lunch break. The app works great!"</p>
                        <div class="student-info">- Jane, 1st Year Medicine</div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; 2025 The Lunch-Line University Cafeteria | <a href="#">Contact Us</a> | <a href="#">Hours</a></p>
        </div>
    </footer>
</body>
</html>