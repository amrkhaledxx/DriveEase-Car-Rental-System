<?php

session_start();

if (!isset($_SESSION['customer_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

require_once '../config/database.php';

$customerId = $_SESSION['customer_id'];
$name = $_SESSION['customer_name'] ?? 'Customer';

// Create CSRF token for customer logout
if (empty($_SESSION['customer_logout_csrf'])) {
    $_SESSION['customer_logout_csrf'] = bin2hex(random_bytes(32));
}

$sql = "SELECT
            r.reservation_id,
            r.start_date,
            r.end_date,
            r.total_price,
            r.status,
            c.brand,
            c.model,
            c.manufacture_year,
            c.color
        FROM reservations r
        INNER JOIN cars c ON r.car_id = c.car_id
        WHERE r.customer_id = :customer_id
        ORDER BY r.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute(['customer_id' => $customerId]);

$reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalReservations = count($reservations);
$pendingReservations = 0;
$confirmedReservations = 0;

foreach ($reservations as $reservation) {
    if ($reservation['status'] === 'pending') {
        $pendingReservations++;
    }

    if ($reservation['status'] === 'confirmed') {
        $confirmedReservations++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Dashboard | DriveEase</title>

    <link rel="stylesheet" href="../css/style.css?v=20261208033320">

    <style>
        body {
            margin: 0;
            background: #09090b;
            color: #fafafa;
            font-family: Arial, sans-serif;
        }

        .dashboard-container {
            width: 90%;
            max-width: 1200px;
            margin: 50px auto;
        }

        .welcome-card {
            padding: 35px;
            margin-bottom: 30px;
            background: linear-gradient(135deg, #27272a, #18181b);
            border: 1px solid #353538;
            border-radius: 16px;
        }

        .welcome-card .label {
            color: #ff6571;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 2px;
        }

        .welcome-card h1 {
            margin: 15px 0;
            font-size: 34px;
        }

        .welcome-card h1 span {
            color: #ff6571;
        }

        .welcome-card p {
            color: #a1a1aa;
            line-height: 1.7;
        }

        .dashboard-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        .dashboard-btn {
            display: inline-block;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            transition: 0.2s;
        }

        .primary-btn {
            background: #ff6571;
            color: #09090b;
        }

        .primary-btn:hover {
            background: #e52535;
        }

        .secondary-btn {
            color: #fafafa;
            background: #3f3f46;
            border: 1px solid #3f3f46;
        }

        .secondary-btn:hover {
            border-color: #ff6571;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            padding: 25px;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 12px;
        }

        .stat-card p {
            margin: 0 0 12px;
            color: #a1a1aa;
        }

        .stat-card h2 {
            margin: 0;
            color: #ff6571;
            font-size: 32px;
        }

        .section-title {
            margin-bottom: 25px;
        }

        .section-title h2 {
            margin-bottom: 8px;
            font-size: 28px;
        }

        .section-title p {
            color: #a1a1aa;
        }

        .reservation-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .reservation-card {
            padding: 25px;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 12px;
        }

        .reservation-card h3 {
            margin-top: 0;
            margin-bottom: 10px;
            font-size: 22px;
        }

        .reservation-number {
            color: #ff6571;
            font-size: 13px;
        }

        .reservation-details {
            margin: 20px 0;
            color: #b4b4bb;
            line-height: 1.9;
            overflow-wrap: anywhere;
        }

        .reservation-price {
            margin: 15px 0;
            font-size: 22px;
            font-weight: bold;
            color: #ff6571;
        }

        .reservation-price span {
            color: #a1a1aa;
            font-size: 13px;
            font-weight: normal;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-pending {
            color: #ffd28a;
            background: #493a22;
        }

        .status-confirmed {
            color: #9ce5b0;
            background: #203e2a;
        }

        .status-active {
            color: #8ecbff;
            background: #3f3f46;
        }

        .status-completed {
            color: #ff6571;
            background: #3f3f46;
        }

        .status-cancelled {
            color: #ffaaaa;
            background: #482626;
        }

        .empty-state {
            padding: 40px 20px;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 12px;
            text-align: center;
        }

        .empty-state h3 {
            margin-top: 0;
        }

        .empty-state p {
            color: #a1a1aa;
            line-height: 1.7;
        }

        .dashboard-footer {
            margin-top: 50px;
            padding: 25px 10px;
            border-top: 1px solid #353538;
            color: #a1a1aa;
            text-align: center;
        }

        .dashboard-footer a {
            color: #ff6571;
            text-decoration: none;
        }

        .logout-form {
            margin: 0;
        }

        .logout-button {
            cursor: pointer;
            font-size: inherit;
            font-family: inherit;
        }

        @media (max-width: 700px) {
            .stats-grid,
            .reservation-grid {
                grid-template-columns: 1fr;
            }

            .welcome-card {
                padding: 25px;
            }

            .welcome-card h1 {
                font-size: 28px;
            }

            .dashboard-container {
                width: 92%;
                margin-top: 25px;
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
      href="../css/toast.css?v=20261208032832">

<script src="../js/toast.js?v=20261208032832"
        defer></script>

</head>

<body>

<header class="site-header">
    <nav class="navbar">

        <a href="../index.php" class="logo">
            Drive<span>Ease</span>
        </a>

        <ul class="nav-links">

            <li>
                <a href="../index.php">Home</a>
            </li>

            <li>
                <a href="../index.php#cars">Our Cars</a>
            </li>

            <li>
                <a href="dashboard.php">My Dashboard</a>
            </li>

            <li>
                <form method="POST" action="../auth/logout.php" class="logout-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                            $_SESSION['customer_logout_csrf'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <button
                        type="submit"
                        class="btn btn-primary logout-button"
                        style="border: none;"
                    >
                        Logout
                    </button>

                </form>
            </li>

        </ul>
    </nav>
</header>

<main class="dashboard-container">

    <section class="welcome-card">

        <span class="label">CUSTOMER DASHBOARD</span>

        <h1>
            Welcome back,
            <span><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>!</span>
        </h1>

        <p>
            Manage your reservations and keep track of your rental journey
            from one place.
        </p>

        <div class="dashboard-actions">

            <a href="../index.php#cars" class="dashboard-btn primary-btn">
                Explore Available Cars →
            </a>

            <a href="../index.php" class="dashboard-btn secondary-btn">
                Back to Home
            </a>

        </div>

    </section>

    <section class="stats-grid">

        <article class="stat-card">
            <p>Total Reservations</p>
            <h2><?= $totalReservations ?></h2>
        </article>

        <article class="stat-card">
            <p>Pending Reservations</p>
            <h2><?= $pendingReservations ?></h2>
        </article>

        <article class="stat-card">
            <p>Confirmed Reservations</p>
            <h2><?= $confirmedReservations ?></h2>
        </article>

    </section>

    <section>

        <div class="section-title">
            <h2>My Reservations</h2>
            <p>View the details and status of your car bookings.</p>
        </div>

        <?php if (!empty($reservations)): ?>

            <div class="reservation-grid">

                <?php foreach ($reservations as $reservation): ?>

                    <?php
                    $status = strtolower($reservation['status']);

                    $statusClass = in_array(
                        $status,
                        ['pending', 'confirmed', 'active', 'completed', 'cancelled'],
                        true
                    ) ? $status : 'pending';
                    ?>

                    <article class="reservation-card">

                        <span class="reservation-number">
                            RESERVATION #<?= (int) $reservation['reservation_id'] ?>
                        </span>

                        <h3>
                            <?= htmlspecialchars(
                                $reservation['brand'] . ' ' . $reservation['model'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </h3>

                        <p style="color:#a8a8a8;">
                            <?= htmlspecialchars(
                                (string) $reservation['manufacture_year'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                            ·
                            <?= htmlspecialchars(
                                $reservation['color'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </p>

                        <div class="reservation-details">

                            <div>
                                <strong>Start Date:</strong>
                                <?= htmlspecialchars(
                                    $reservation['start_date'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </div>

                            <div>
                                <strong>End Date:</strong>
                                <?= htmlspecialchars(
                                    $reservation['end_date'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </div>

                            <div>
                                <strong>Status:</strong>

                                <span class="status status-<?= htmlspecialchars(
                                    $statusClass,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">
                                    <?= htmlspecialchars(
                                        $status,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </span>
                            </div>

                        </div>

                        <div class="reservation-price">
                            <?= number_format(
                                (float) $reservation['total_price'],
                                2
                            ) ?>
                            <span>EGP total</span>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <h3>You haven't made any reservations yet.</h3>

                <p>
                    Find your favorite car and book it to see your reservation
                    details here.
                </p>

                <a href="../index.php#cars" class="dashboard-btn primary-btn">
                    Browse Available Cars →
                </a>

            </div>

        <?php endif; ?>

    </section>

    <footer class="dashboard-footer">

        <p>DriveEase — Premium car rental, made simple.</p>

        <p>
            <form method="POST" action="../auth/logout.php" class="logout-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['customer_logout_csrf'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <button
                    type="submit"
                    class="logout-button"
                    style="background:none; border:none; color:#e58a45; text-decoration:none;"
                >
                    Logout from your account
                </button>

            </form>
        </p>

    </footer>

</main>

</body>
</html>