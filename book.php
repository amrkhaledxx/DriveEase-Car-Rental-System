
<?php

session_start();

date_default_timezone_set('Africa/Cairo');

require_once __DIR__ . '/config/database.php';

// Check customer authentication

if (!isset($_SESSION['customer_id'])) {
    header("Location: auth/login.php");
    exit;
}

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// CSRF Protection

if (empty($_SESSION['customer_logout_csrf'])) {

    $_SESSION['customer_logout_csrf'] =
        bin2hex(random_bytes(32));
}

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

// Escape HTML

function e($value) {

    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Validate rental dates

function validDate($value) {

    if (
        !is_string($value) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
    ) {

        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date &&
        $date->format('Y-m-d') === $value;
}

// Convert price into integer cents

function toCents($price) {

    $price = (string)$price;

    if (!preg_match(
        '/^\d{1,8}(\.\d{1,2})?$/D',
        $price
    )) {

        return 0;
    }

    $parts = explode('.', $price, 2);

    return ((int)$parts[0] * 100) +
        (int)str_pad(
            $parts[1] ?? '',
            2,
            '0'
        );
}

// Convert integer cents to decimal price

function decimalPrice($cents) {

    return intdiv($cents, 100) . '.' .
        str_pad(
            (string)($cents % 100),
            2,
            '0',
            STR_PAD_LEFT
        );
}

// Calculate total rental price

function calculateTotal($days, $dailyPrice) {

    $dailyCents = toCents($dailyPrice);

    // Maximum value of DECIMAL(10,2)

    $maxCents = 9999999999;

    if (
        $days < 1 ||
        $dailyCents < 1 ||
        $days > intdiv($maxCents, $dailyCents)
    ) {

        throw new RuntimeException(
            'Unable to calculate a valid rental price.'
        );
    }

    return $days * $dailyCents;
}

// Check overlapping reservations

function hasOverlap(
    $conn,
    $carId,
    $startDate,
    $endDate
) {

    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM reservations
         WHERE car_id = ?

         AND status IN (
             'pending',
             'confirmed',
             'active'
         )

         AND start_date < ?
         AND end_date > ?"
    );

    $stmt->execute([
        $carId,
        $endDate,
        $startDate
    ]);

    return (int)$stmt->fetchColumn() > 0;
}

// Default values

$error = '';

$success = '';

$today = date('Y-m-d');

$tomorrow = date(
    'Y-m-d',
    strtotime('+1 day')
);

$start_date = '';

$end_date = '';

$totalCents = 0;

$days = 0;

$car = null;

// Get car ID

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

$car_id = filter_input(
    $isPost ? INPUT_POST : INPUT_GET,
    'car_id',
    FILTER_VALIDATE_INT
);

// Get available car

if ($car_id && $car_id > 0) {

    $stmt = $conn->prepare(
        "SELECT
            car_id,
            brand,
            model,
            manufacture_year,
            plate_number,
            color,
            car_type,
            image,
            daily_price

         FROM cars

         WHERE car_id = ?

         AND status = 'available'"
    );

    $stmt->execute([$car_id]);

    $car = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$car) {

    $error = 'Car not found or currently unavailable.';
}

// ==========================================
// HANDLE BOOKING FORM
// ==========================================

if ($isPost && $car) {

    $submittedToken = $_POST['csrf_token'] ?? '';

    $startInput = $_POST['start_date'] ?? '';

    $endInput = $_POST['end_date'] ?? '';

    $start_date = is_string($startInput)
        ? $startInput
        : '';

    $end_date = is_string($endInput)
        ? $endInput
        : '';

    // Validate CSRF token

    if (
        !is_string($submittedToken) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $submittedToken
        )
    ) {

        $error = 'Invalid request. Please refresh the page and try again.';

    } elseif (
        !validDate($start_date) ||
        !validDate($end_date)
    ) {

        $error = 'Please select valid rental dates.';

    } elseif ($start_date < $today) {

        $error = 'The pickup date cannot be in the past.';

    } elseif ($end_date <= $start_date) {

        $error = 'The return date must be after the pickup date.';

    } else {

        try {

            $start = new DateTimeImmutable(
                $start_date
            );

            $end = new DateTimeImmutable(
                $end_date
            );

            // Calculate rental duration

            $days = (int)$start->diff($end)->days;

            // Calculate price on server

            $totalCents = calculateTotal(
                $days,
                $car['daily_price']
            );

            // Check overlapping bookings

            if (hasOverlap(
                $conn,
                $car_id,
                $start_date,
                $end_date
            )) {

                throw new RuntimeException(
                    'This car is already booked for the selected dates.'
                );
            }

            // ==========================================
            // CONFIRM BOOKING
            // ==========================================

            if (isset($_POST['confirm_booking'])) {

                $conn->beginTransaction();

                // Lock car to prevent concurrent bookings

                $stmt = $conn->prepare(
                    "SELECT car_id, daily_price, status

                     FROM cars

                     WHERE car_id = ?

                     FOR UPDATE"
                );

                $stmt->execute([$car_id]);

                $lockedCar = $stmt->fetch(
                    PDO::FETCH_ASSOC
                );

                // Recheck car availability

                if (
                    !$lockedCar ||
                    $lockedCar['status'] !== 'available'
                ) {

                    throw new RuntimeException(
                        'This car is no longer available.'
                    );
                }

                // Recheck booking date

                if ($start_date < date('Y-m-d')) {

                    throw new RuntimeException(
                        'The pickup date cannot be in the past.'
                    );
                }

                // Recheck overlapping bookings

                if (hasOverlap(
                    $conn,
                    $car_id,
                    $start_date,
                    $end_date
                )) {

                    throw new RuntimeException(
                        'This car is no longer available for the selected dates.'
                    );
                }

                // Recalculate using current database price

                $totalCents = calculateTotal(
                    $days,
                    $lockedCar['daily_price']
                );

                $totalPrice = decimalPrice(
                    $totalCents
                );

                // Insert reservation

                $stmt = $conn->prepare(
                    "INSERT INTO reservations
                    (
                        customer_id,
                        car_id,
                        start_date,
                        end_date,
                        total_price,
                        status
                    )

                    VALUES (
                        ?, ?, ?, ?, ?, 'pending'
                    )"
                );

                $stmt->execute([

                    $_SESSION['customer_id'],

                    $car_id,

                    $start_date,

                    $end_date,

                    $totalPrice

                ]);

                $conn->commit();

                $success =
                    'Your booking request has been submitted successfully!';

                // Generate new token to prevent
                // duplicate form submission

                $_SESSION['csrf_token'] =
                    bin2hex(random_bytes(32));
            }

        } catch (PDOException $exception) {

            if ($conn->inTransaction()) {

                $conn->rollBack();
            }

            error_log(
                'Booking error: ' .
                $exception->getMessage()
            );

            $error =
                'Unable to complete the booking. Please try again.';

        } catch (RuntimeException $exception) {

            if ($conn->inTransaction()) {

                $conn->rollBack();
            }

            $error = $exception->getMessage();
        }
    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Book a Car | DriveEase</title>

    <link rel="stylesheet"
          href="css/style.css?v=20261208033320">

    <style>

        .booking-page {

            min-height: 100vh;
            padding: 60px 20px;
            background: #09090b;
            color: #fafafa;
        }

        .booking-container {

            max-width: 650px;
            margin: 0 auto;
            padding: 35px;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 16px;
        }

        .booking-container h1 {

            margin-bottom: 10px;
            color: #ff6571;
        }

        .booking-car-info {

            padding: 20px;
            margin: 25px 0;
            background: #18181b;
            border-radius: 10px;
        }

        .booking-car-info p {

            margin: 10px 0;
        }

        .booking-form label {

            display: block;
            margin: 18px 0 8px;
        }

        .booking-form input {

            width: 100%;
            padding: 13px;
            border: 1px solid #3f3f46;
            border-radius: 8px;
            background: #18181b;
            color: #fafafa;
            box-sizing: border-box;
            color-scheme: dark;
        }

        .booking-form input:focus {

            outline: none;
            border-color: #ff6571;
        }

        .booking-form button {

            width: 100%;
            margin-top: 20px;
            cursor: pointer;
        }

        .booking-total {

            margin-top: 22px;
            padding: 18px;
            background: #18181b;
            border-left: 4px solid #ff6571;
            border-radius: 8px;
        }

        .booking-total p {

            margin: 10px 0;
        }

        .total-price {

            color: #ff6571;
            font-size: 25px;
            font-weight: bold;
        }

        .booking-message {

            padding: 15px;
            margin: 15px 0;
            border-radius: 8px;
            line-height: 1.6;
        }

        .booking-error {

            background: #482626;
            color: #ffb4b4;
        }

        .booking-success {

            background: #1c4230;
            color: #b4ffd0;
        }

        .booking-back {

            display: inline-block;
            margin-top: 20px;
            color: #ff6571;
            text-decoration: none;
        }

        .booking-note {

            color: #a1a1aa;
            font-size: 13px;
            line-height: 1.6;
            margin-top: 15px;
        }

        @media (max-width: 480px) {

            .booking-container {

                padding: 22px;
            }
        }

    </style>

<style>
/* DriveEase Purple V3 */

@media screen {

    body {
        background:
            radial-gradient(
                ellipse at top right,
                rgba(201, 28, 48,0.20),
                transparent 55%
            ),
            #09090b !important;

        color: #fafafa;
        font-family: "Segoe UI", Arial, sans-serif;
    }

    .navbar {
        background: linear-gradient(
            110deg,
            #27272a,
            #111113
        ) !important;
    }

    .logo,
    .stat-card h2,
    .stat-card p,
    .stat-card strong {
        color: #ff6571 !important;
    }

    .card,
    .panel,
    .section,
    .stat,
    .stat-card,
    .welcome-card,
    .reservation-card,
    .login-card,
    .login-container,
    .register-card,
    .booking-container,
    .empty-state,
    .management-links a {

        background: linear-gradient(
            145deg,
            #27272a,
            #18181b 50%,
            #111113
        ) !important;

        border-color: #353538 !important;
        border-radius: 20px !important;

        box-shadow:
            0 12px 35px rgba(0, 0, 0,0.30);
    }

    .stat-card,
    .management-links a,
    .reservation-card {
        transition: all 0.25s ease;
    }

    .stat-card:hover,
    .management-links a:hover,
    .reservation-card:hover {

        transform: translateY(-4px);

        border-color: #c91c30 !important;

        box-shadow:
            0 0 25px rgba(201, 28, 48,0.25);
    }

    .btn-primary,
    .primary-btn,
    .logout,
    .logout-button,
    .back-btn,
    .add-btn,
    .small-btn,
    .login-button,
    .register-button,
    .search-form button,
    .panel .btn,
    .header .btn,
    .login-container button {

        background: linear-gradient(
            135deg,
            #c91c30,
            #991b2b
        ) !important;

        color: #ffffff !important;
        border-radius: 12px !important;

        box-shadow:
            0 0 20px rgba(201, 28, 48,0.30);

        transition: all 0.25s ease;
    }

    .btn-primary:hover,
    .primary-btn:hover,
    .logout:hover,
    .logout-button:hover,
    .back-btn:hover,
    .add-btn:hover,
    .small-btn:hover,
    .login-button:hover,
    .register-button:hover,
    .search-form button:hover,
    .panel .btn:hover,
    .header .btn:hover,
    .login-container button:hover {

        background: #e52535 !important;
        color: #ffffff !important;

        box-shadow:
            0 0 30px rgba(201, 28, 48,0.50);
    }

    .management-links a {
        color: #fafafa !important;
    }

    .management-links a:hover {
        color: #ffffff !important;
        background: #c91c30 !important;
    }

    input,
    select,
    textarea {
        background: #111113 !important;
        color: #fafafa !important;
        border-color: #3f3f46 !important;
        border-radius: 10px !important;
        color-scheme: dark;
    }

    input:focus,
    select:focus,
    textarea:focus {
        border-color: #ff6571 !important;
        box-shadow:
            0 0 15px rgba(201, 28, 48,0.25);
    }

    th {
        color: #ff6571 !important;
        background: #27272a !important;
    }

    td {
        border-color: #353538 !important;
    }

    tr:hover td {
        background: #27272a !important;
    }

    ::-webkit-scrollbar {
        width: 9px;
        height: 9px;
    }

    ::-webkit-scrollbar-track {
        background: #09090b;
    }

    ::-webkit-scrollbar-thumb {
        background: #49494f;
        border-radius: 20px;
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

<!-- HEADER -->

<header class="site-header">

    <nav class="navbar">

        <a href="index.php" class="logo">

            Drive<span>Ease</span>

        </a>

        <ul class="nav-links">

            <li>

                <a href="index.php">

                    Home

                </a>

            </li>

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

                        value="<?= e(
                            $_SESSION['customer_logout_csrf']
                        ) ?>"

                    >

                    <button

                        type="submit"

                        class="btn btn-primary"

                        style="border:none;cursor:pointer;font-size:inherit;"

                    >

                        Logout

                    </button>

                </form>

            </li>

        </ul>

    </nav>

</header>

<!-- BOOKING PAGE -->

<main class="booking-page">

    <div class="booking-container">

        <h1>Book Your Car</h1>

        <p>

            Choose your rental dates and review
            the total price.

        </p>

        <!-- ERROR MESSAGE -->

        <?php if ($error !== ''): ?>

            <div class="booking-message booking-error"
                 role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- SUCCESS MESSAGE -->

        <?php if ($success !== ''): ?>

            <div class="booking-message booking-success"
                 role="status">

                <?= e($success) ?>

                <p>

                    Your reservation is pending
                    administrator confirmation.

                </p>

            </div>

            <a class="btn btn-primary"
               href="customer/dashboard.php">

                Go to My Dashboard

            </a>

        <?php elseif ($car): ?>

            <!-- CAR INFORMATION -->

            <div class="booking-car-info">

    <?php
    $image = $car['image'] ?? '';

    $validImage = is_string($image) &&
        preg_match(
            '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/iD',
            $image
        ) &&
        is_file(__DIR__ . '/images/cars/' . $image);
    ?>

    <div id="bookingCarPhoto"
         style="
            width:100%;
            aspect-ratio:16/10;
            overflow:hidden;
            border-radius:16px;
            margin-bottom:22px;
            border:1px solid #59436a;
            background:linear-gradient(
                145deg,#372343,#141521
            );
         ">

        <?php if ($validImage): ?>

            <img
                src="<?= e('images/cars/' . $image) ?>"
                alt="<?= e($car['brand'] . ' ' . $car['model']) ?>"
                style="
                    width:100%;
                    height:100%;
                    object-fit:cover;
                    display:block;
                "
            >

        <?php else: ?>

            <div style="
                display:flex;
                align-items:center;
                justify-content:center;
                height:100%;
                font-size:65px;
            ">
                No photo
            </div>

        <?php endif; ?>

    </div>

                <h2>

                    <?= e(
                        $car['brand'] . ' ' .
                        $car['model']
                    ) ?>

                </h2>

                <p>

                    <strong>Year:</strong>

                    <?= e($car['manufacture_year']) ?>

                </p>

                <p>

                    <strong>Plate Number:</strong>

                    <?= e($car['plate_number']) ?>

                </p>

                <p>

                    <strong>Color:</strong>

                    <?= e($car['color']) ?>

                </p>

                <p>

                    <strong>Type:</strong>

                    <?= e($car['car_type']) ?>

                </p>

                <p>

                    <strong>Daily Price:</strong>

                    <?= number_format(
                        (float)$car['daily_price'],
                        2
                    ) ?> EGP

                </p>

            </div>

            <!-- BOOKING FORM -->

            <form method="POST"
                  action="book.php"
                  class="booking-form"
                  id="bookingForm">

                <input

                    type="hidden"

                    name="csrf_token"

                    value="<?= e(
                        $_SESSION['csrf_token']
                    ) ?>"

                >

                <input

                    type="hidden"

                    name="car_id"

                    value="<?= (int)$car['car_id'] ?>"

                >

                <!-- PICKUP DATE -->

                <label for="start_date">

                    Pickup Date

                </label>

                <input

                    type="date"

                    id="start_date"

                    name="start_date"

                    min="<?= e($today) ?>"

                    value="<?= e($start_date) ?>"

                    required

                >

                <!-- RETURN DATE -->

                <label for="end_date">

                    Return Date

                </label>

                <input

                    type="date"

                    id="end_date"

                    name="end_date"

                    min="<?= e($tomorrow) ?>"

                    value="<?= e($end_date) ?>"

                    required

                >

                <!-- TOTAL PRICE -->

                <div class="booking-total">

                    <p>

                        <strong>Rental Days:</strong>

                        <span id="rentalDays">

                            <?= $error === ''
                                ? $days
                                : 0 ?>

                        </span>

                    </p>

                    <p>

                        <strong>Estimated Total:</strong>

                    </p>

                    <div class="total-price"
                         id="totalPrice">

                        <?= number_format(
                            $error === ''
                                ? $totalCents / 100
                                : 0,
                            2
                        ) ?> EGP

                    </div>

                </div>

                <p class="booking-note">

                    The return date must be after
                    the pickup date.

                    Your final rental price and vehicle
                    availability will be verified when
                    confirming the reservation.

                </p>

                <!-- CALCULATE PRICE -->

                <button

                    type="submit"

                    name="calculate_price"

                    value="1"

                    class="btn btn-primary"

                >

                    Calculate Price

                </button>

                <!-- CONFIRM BOOKING -->

                <?php if (
                    $isPost &&
                    $error === '' &&
                    $totalCents > 0
                ): ?>

                    <button

                        type="submit"

                        name="confirm_booking"

                        value="1"

                        class="btn btn-primary"

                        id="confirmButton"

                    >

                        Confirm Booking

                    </button>

                <?php endif; ?>

            </form>

        <?php endif; ?>

        <a href="index.php#cars"
           class="booking-back">

            &larr; Back to Cars

        </a>

    </div>

</main>

<script>

const startInput =
    document.getElementById('start_date');

const endInput =
    document.getElementById('end_date');

const confirmButton =
    document.getElementById('confirmButton');

function updateReturnDate() {

    if (!startInput || !endInput) {

        return;
    }

    if (startInput.value) {

        const nextDay = new Date(
            startInput.value + 'T00:00:00Z'
        );

        nextDay.setUTCDate(
            nextDay.getUTCDate() + 1
        );

        const minimumReturn =
            nextDay.toISOString().slice(0, 10);

        endInput.min = minimumReturn;

        if (
            endInput.value &&
            endInput.value < minimumReturn
        ) {

            endInput.value = '';
        }
    }
}

function resetCalculation() {

    if (confirmButton) {

        confirmButton.style.display = 'none';

        confirmButton.disabled = true;
    }

    const rentalDays =
        document.getElementById('rentalDays');

    const totalPrice =
        document.getElementById('totalPrice');

    if (rentalDays) {

        rentalDays.textContent = '0';
    }

    if (totalPrice) {

        totalPrice.textContent = '0.00 EGP';
    }
}

if (startInput && endInput) {

    updateReturnDate();

    startInput.addEventListener(
        'change',
        function () {

            updateReturnDate();

            resetCalculation();
        }
    );

    endInput.addEventListener(
        'change',
        resetCalculation
    );
}

</script>

</body>

</html>
