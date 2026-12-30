
<?php

session_start();

date_default_timezone_set('Africa/Cairo');

require_once 'config/database.php';

$isLoggedIn = isset($_SESSION['customer_id']);

if ($isLoggedIn && empty($_SESSION['customer_logout_csrf'])) {
    $_SESSION['customer_logout_csrf'] =
        bin2hex(random_bytes(32));
}

// Search filters

$filters = [];

foreach ([
    'brand',
    'model',
    'year',
    'color',
    'type',
    'min_price',
    'max_price',
    'office',
    'plate',
    'start_date',
    'end_date'
] as $key) {

    $value = $_GET[$key] ?? '';

    $filters[$key] =
        is_string($value) ? trim($value) : '';
}

// HTML protection

function filterEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Validate dates

function validSearchDate($value) {

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date &&
        $date->format('Y-m-d') === $value;
}

// Get car image

function getCarImage($image) {

    if (
        !is_string($image) ||
        !preg_match(
            '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/iD',
            $image
        )
    ) {
        return null;
    }

    $path = 'images/cars/' . $image;

    if (is_file(__DIR__ . '/' . $path)) {
        return $path;
    }

    return null;
}

$today = date('Y-m-d');

$start = $filters['start_date'];

$end = $filters['end_date'];

$error = '';

$hasDates = $start !== '' || $end !== '';

// Validate rental dates

if ($hasDates && (
    !validSearchDate($start) ||
    !validSearchDate($end) ||
    $start < $today ||
    $end <= $start
)) {

    $error = 'Select valid pickup and return dates.';

}

// Validate prices

foreach (['min_price', 'max_price'] as $key) {

    if ($filters[$key] !== '' && (
        !is_numeric($filters[$key]) ||
        (float)$filters[$key] < 0
    )) {

        $error = 'Enter valid non-negative prices.';
    }
}

if (
    $filters['min_price'] !== '' &&
    $filters['max_price'] !== '' &&
    (float)$filters['min_price'] >
    (float)$filters['max_price']
) {

    $error = 'Minimum price must not exceed maximum price.';
}

// Get offices

$offices = $conn->query(
    "SELECT office_id, office_name
     FROM offices
     ORDER BY office_name"
)->fetchAll(PDO::FETCH_ASSOC);

// Count available cars

$availableCount = (int)$conn->query(
    "SELECT COUNT(*)
     FROM cars
     WHERE status = 'available'"
)->fetchColumn();

// Get cars including images

$sql = "SELECT
            c.car_id,
            c.brand,
            c.model,
            c.manufacture_year,
            c.color,
            c.car_type,
            c.daily_price,
            c.plate_number,
            c.image,
            o.office_name

        FROM cars c

        JOIN offices o
        ON c.office_id = o.office_id

        WHERE c.status = 'available'";

$params = [];

// Search by specifications

foreach ([
    'brand' => 'brand',
    'model' => 'model',
    'color' => 'color',
    'type' => 'car_type',
    'plate' => 'plate_number'
] as $key => $column) {

    if ($filters[$key] !== '') {

        $sql .= " AND c.$column LIKE ?";

        $params[] =
            '%' . $filters[$key] . '%';
    }
}

// Search by year

if (
    $filters['year'] !== '' &&
    ctype_digit($filters['year'])
) {

    $sql .= " AND c.manufacture_year = ?";

    $params[] = $filters['year'];
}

// Search by office

if (
    $filters['office'] !== '' &&
    ctype_digit($filters['office'])
) {

    $sql .= " AND c.office_id = ?";

    $params[] = $filters['office'];
}

// Minimum price

if (
    $filters['min_price'] !== '' &&
    is_numeric($filters['min_price'])
) {

    $sql .= " AND c.daily_price >= ?";

    $params[] = $filters['min_price'];
}

// Maximum price

if (
    $filters['max_price'] !== '' &&
    is_numeric($filters['max_price'])
) {

    $sql .= " AND c.daily_price <= ?";

    $params[] = $filters['max_price'];
}

// Prevent overlapping reservations

if ($hasDates && $error === '') {

    $sql .= " AND NOT EXISTS (

        SELECT 1
        FROM reservations r

        WHERE r.car_id = c.car_id

        AND r.status IN (
            'pending',
            'confirmed',
            'active'
        )

        AND r.start_date < ?
        AND r.end_date > ?
    )";

    $params[] = $end;
    $params[] = $start;
}

$sql .= " ORDER BY c.car_id DESC";

$cars = [];

if ($error === '') {

    $stmt = $conn->prepare($sql);

    $stmt->execute($params);

    $cars = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>DriveEase | Premium Car Rental</title>

    <link rel="stylesheet"
          href="css/style.css?v=20261208034531">

    <style>

        /* Car Image Container */

        .car-photo {

            position: relative;

            width: 100%;
            aspect-ratio: 16 / 10;

            margin-bottom: 20px;

            overflow: hidden;

            border-radius: 16px;

            border: 1px solid #3f3f46;

            background: linear-gradient(
                145deg,
                #27272a,
                #111113
            );
        }

        /* Car Image */

        .car-photo img {

            display: block;

            width: 100%;
            height: 100%;

            object-fit: cover;
            object-position: center;

            transition: transform 0.5s ease;
        }

        /* Image Hover Effect */

        .car-card:hover .car-photo img {

            transform: scale(1.06);
        }

        /* Available Status */

        .car-availability {

            position: absolute;

            top: 12px;
            right: 12px;

            padding: 6px 12px;

            color: #b4ed75;

            background: rgba(9, 9, 11, 0.85);

            border: 1px solid rgba(180, 237, 117,0.3);

            border-radius: 30px;

            font-size: 11px;
            font-weight: bold;

            backdrop-filter: blur(10px);
        }

        /* Missing Image */

        .car-placeholder {

            width: 100%;
            height: 100%;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 65px;

            background: radial-gradient(
                ellipse at center,
                #3f3f46,
                #111113
            );
        }

        /* Purple Glow */

        .car-card:hover .car-photo {

            border-color: #ff6571;

            box-shadow:
                0 0 20px rgba(201, 28, 48,0.25);
        }

        @media (prefers-reduced-motion: reduce) {

            .car-photo img {
                transition: none;
            }

            .car-card:hover .car-photo img {
                transform: none;
            }
        }

    </style>

<!-- DRIVEEASE_TOAST_LINK -->

<link rel="stylesheet"
      href="css/toast.css?v=20261208032832">

<script src="js/toast.js?v=20261208032832"
        defer></script>

</head>

<body>

<!-- NAVBAR -->

<header class="site-header">

    <nav class="navbar">

        <a href="index.php" class="logo">
            Drive<span>Ease</span>
        </a>

        <ul class="nav-links">

            <li>
                <a href="index.php">Home</a>
            </li>

            <li>
                <a href="#cars">Our Cars</a>
            </li>

            <li>
                <a href="#features">Why DriveEase</a>
            </li>

            <?php if ($isLoggedIn): ?>

                <li>
                    <a href="customer/dashboard.php">
                        My Dashboard
                    </a>
                </li>

                <li>

                    <form method="POST"
                          action="auth/logout.php"
                          style="margin:0;">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= filterEscape(
                                $_SESSION['customer_logout_csrf']
                            ) ?>"
                        >

                        <button
                            type="submit"
                            class="btn btn-primary"
                            style="cursor:pointer;">

                            Logout

                        </button>

                    </form>

                </li>

            <?php else: ?>

                <li>
                    <a href="auth/login.php">Login</a>
                </li>

                <li>
                    <a href="auth/register.php"
                       class="btn btn-primary">

                        Get Started

                    </a>
                </li>

            <?php endif; ?>

        </ul>

    </nav>

</header>

<main>

<!-- HERO SECTION -->


<section class="hero racing-split-hero" dir="ltr">

    <div class="racing-hero-image-box">

        <img
            src="images/driveease-hero-car.jpg"
            alt="Black Chevrolet Camaro with red headlights"
            class="racing-hero-image"
            fetchpriority="high"
        >

    </div>


    <div class="hero-content">

        <div class="hero-tag">
            PREMIUM CAR RENTAL EXPERIENCE
        </div>

        <h1>

            Your Journey.<br>
            Your Rules.<br>
            <span>Your Drive.</span>

        </h1>

        <p>

            Discover a better way to travel.
            Find the perfect car for your next adventure
            with a smooth, simple, and premium rental experience.

        </p>

        <div class="hero-buttons">

            <a href="#cars" class="btn btn-primary">
                Explore Our Cars →
            </a>

            <?php if ($isLoggedIn): ?>

                <a href="customer/dashboard.php"
                   class="btn btn-outline">

                    My Dashboard

                </a>

            <?php else: ?>

                <a href="auth/register.php"
                   class="btn btn-outline">

                    Create Account

                </a>

            <?php endif; ?>

        </div>

        <div class="hero-stats">

            <div class="hero-stat">

                <strong><?= $availableCount ?></strong>

                <span>Available Cars</span>

            </div>

            <div class="hero-stat">

                <strong>Easy</strong>

                <span>Booking Process</span>

            </div>

            <div class="hero-stat">

                <strong>Reliable</strong>

                <span>Customer Support</span>

            </div>

        </div>

    </div>

    <div class="hero-overlay"></div>

</section>

<!-- CAR COLLECTION -->

<section class="section" id="cars">

    <div class="section-heading">

        <span class="section-label">
            OUR COLLECTION
        </span>

        <h2>
            Find Your Perfect <span>Drive</span>
        </h2>

        <p>

            Explore our available vehicles and choose
            the one that suits your journey and budget.

        </p>

    </div>

    <!-- SEARCH FORM -->

    <form method="GET"
          action="index.php#cars"
          class="feature-card"
          style="margin-bottom:24px;text-align:left;">

        <h3>Search &amp; Filter Cars</h3>

        <div style="
            display:grid;
            grid-template-columns:repeat(
                auto-fit,
                minmax(min(100%,180px),1fr)
            );
            gap:0 16px;
            margin-top:16px;
        ">

            <div class="form-group">

                <label for="filter_brand">Brand</label>

                <input
                    type="text"
                    id="filter_brand"
                    name="brand"
                    placeholder="e.g. BMW"
                    value="<?= filterEscape($filters['brand']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_model">Model</label>

                <input
                    type="text"
                    id="filter_model"
                    name="model"
                    placeholder="e.g. X5"
                    value="<?= filterEscape($filters['model']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_plate">
                    Plate Number
                </label>

                <input
                    type="text"
                    id="filter_plate"
                    name="plate"
                    maxlength="20"
                    placeholder="e.g. ABC-105"
                    value="<?= filterEscape($filters['plate']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_start">
                    Pickup Date
                </label>

                <input
                    type="date"
                    id="filter_start"
                    name="start_date"
                    min="<?= filterEscape($today) ?>"
                    value="<?= filterEscape($start) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_end">
                    Return Date
                </label>

                <input
                    type="date"
                    id="filter_end"
                    name="end_date"
                    min="<?= filterEscape(
                        date('Y-m-d', strtotime('+1 day'))
                    ) ?>"
                    value="<?= filterEscape($end) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_year">Year</label>

                <input
                    type="number"
                    id="filter_year"
                    name="year"
                    min="1"
                    step="1"
                    placeholder="e.g. 2024"
                    value="<?= filterEscape($filters['year']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_color">Color</label>

                <input
                    type="text"
                    id="filter_color"
                    name="color"
                    placeholder="e.g. Black"
                    value="<?= filterEscape($filters['color']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_type">
                    Car Type
                </label>

                <input
                    type="text"
                    id="filter_type"
                    name="type"
                    placeholder="e.g. SUV"
                    value="<?= filterEscape($filters['type']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_min_price">
                    Min Price (EGP/day)
                </label>

                <input
                    type="number"
                    id="filter_min_price"
                    name="min_price"
                    min="0"
                    step="0.01"
                    value="<?= filterEscape($filters['min_price']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_max_price">
                    Max Price (EGP/day)
                </label>

                <input
                    type="number"
                    id="filter_max_price"
                    name="max_price"
                    min="0"
                    step="0.01"
                    value="<?= filterEscape($filters['max_price']) ?>"
                >

            </div>

            <div class="form-group">

                <label for="filter_office">
                    Office
                </label>

                <select name="office" id="filter_office">

                    <option value="">
                        All Offices
                    </option>

                    <?php foreach ($offices as $office): ?>

                        <option
                            value="<?= (int)$office['office_id'] ?>"

                            <?= $filters['office'] ===
                                (string)$office['office_id']
                                ? 'selected'
                                : '' ?>
                        >

                            <?= filterEscape($office['office_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

        <div style="display:flex;flex-wrap:wrap;gap:12px;">

            <button type="submit" class="btn btn-primary">

                Search Cars

            </button>

            <a href="index.php#cars"
               class="btn btn-outline">

                Reset Filters

            </a>

        </div>

    </form>

    <!-- ERROR MESSAGE -->

    <?php if ($error !== ''): ?>

        <p role="alert"
           style="color:#ffb4bc;margin-bottom:16px;">

            <?= filterEscape($error) ?>

        </p>

    <?php endif; ?>

    <!-- SEARCH RESULTS -->

    <p style="margin-bottom:16px;color:var(--muted);"
       role="status">

        <?= count($cars) ?> car(s) found.

    </p>

    <!-- CAR CARDS -->

    <div class="features-grid">

        <?php if (!empty($cars)): ?>

            <?php foreach ($cars as $car): ?>

                <?php

                $carImage = getCarImage(
                    $car['image'] ?? null
                );

                $carName =
                    $car['brand'] . ' ' . $car['model'];

                ?>

                <article class="feature-card car-card">

                    <!-- CAR IMAGE -->

                    <div class="car-photo">

                        <?php if ($carImage !== null): ?>

                            <img

                                src="<?= filterEscape($carImage) ?>"

                                alt="<?= filterEscape($carName) ?>"

                                loading="lazy"

                                decoding="async"

                            >

                        <?php else: ?>

                            <div class="car-placeholder"
                                 aria-label="No car photo available">

                                🚘

                            </div>

                        <?php endif; ?>

                        <span class="car-availability">

                            Available

                        </span>

                    </div>

                    <!-- CAR TYPE -->

                    <span class="section-label">

                        <?= filterEscape($car['car_type']) ?>

                    </span>

                    <!-- CAR NAME -->

                    <h3>

                        <?= filterEscape($carName) ?>

                    </h3>

                    <p>

                        <strong>Year:</strong>

                        <?= filterEscape(
                            $car['manufacture_year']
                        ) ?>

                    </p>

                    <p>

                        <strong>Color:</strong>

                        <?= filterEscape($car['color']) ?>

                    </p>

                    <p>

                        <strong>Plate Number:</strong>

                        <?= filterEscape($car['plate_number']) ?>

                    </p>

                    <p>

                        <strong>Office:</strong>

                        <?= filterEscape($car['office_name']) ?>

                    </p>

                    <!-- PRICE -->

                    <div class="car-price">

                        <?= number_format(
                            (float)$car['daily_price'],
                            2
                        ) ?>

                        <span>EGP / day</span>

                    </div>

                    <!-- BOOKING BUTTON -->

                    <?php if ($isLoggedIn): ?>

                        <a href="book.php?car_id=<?= (int)$car['car_id'] ?>"
                           class="btn btn-primary">

                            Book This Car

                        </a>

                    <?php else: ?>

                        <a href="auth/login.php"
                           class="btn btn-primary">

                            Login to Book

                        </a>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        <?php elseif ($error === ''): ?>

            <p>

                No cars match your search.
                Try changing or resetting the filters.

            </p>

        <?php endif; ?>

    </div>

</section>

<!-- WHY DRIVEEASE -->

<section class="section" id="features">

    <div class="section-heading">

        <span class="section-label">
            WHY DRIVE EASE
        </span>

        <h2>

            More Than Just a <span>Ride</span>

        </h2>

        <p>

            Everything you need for a comfortable
            and convenient car rental experience.

        </p>

    </div>

    <div class="features-grid">

        <article class="feature-card">

            <div class="feature-icon">🚘</div>

            <h3>Quality Vehicles</h3>

            <p>

                Choose a vehicle that fits
                your needs and budget.

            </p>

        </article>

        <article class="feature-card">

            <div class="feature-icon">⚡</div>

            <h3>Easy Booking</h3>

            <p>

                Enjoy a simple and convenient
                rental experience.

            </p>

        </article>

        <article class="feature-card">

            <div class="feature-icon">🛡️</div>

            <h3>Reliable Service</h3>

            <p>

                Keep your reservation
                information organized.

            </p>

        </article>

    </div>

</section>

<!-- CALL TO ACTION -->

<section class="cta-section">

    <span class="section-label">
        READY TO HIT THE ROAD?
    </span>

    <h2>

        Your Next Journey <span>Starts Here.</span>

    </h2>

    <p>

        Create your account and get started
        with DriveEase.

    </p>

    <?php if ($isLoggedIn): ?>

        <a href="customer/dashboard.php"
           class="btn btn-primary">

            Open My Dashboard →

        </a>

    <?php else: ?>

        <a href="auth/register.php"
           class="btn btn-primary">

            Create Your Account →

        </a>

    <?php endif; ?>

</section>

</main>

<!-- FOOTER -->

<footer class="site-footer">

    <a href="index.php" class="footer-logo">

        Drive<span>Ease</span>

    </a>

    <p>

        Premium car rental, made simple.

    </p>

    <p class="copyright">

        &copy; <?= date('Y') ?> DriveEase.
        All rights reserved.

    </p>

</footer>

</body>

</html>
