<?php

session_start();

require_once "admin_auth.php";
require_once "../config/database.php";

// Create CSRF token for logout
if (empty($_SESSION["admin_logout_csrf"])) {
    $_SESSION["admin_logout_csrf"] = bin2hex(random_bytes(32));
}

// Escape output safely
function e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {

    // Dashboard statistics
    $totalCars = (int) $conn->query(
        "SELECT COUNT(*) FROM cars"
    )->fetchColumn();

    $totalCustomers = (int) $conn->query(
        "SELECT COUNT(*) FROM customers"
    )->fetchColumn();

    $totalReservations = (int) $conn->query(
        "SELECT COUNT(*) FROM reservations"
    )->fetchColumn();

    $pendingReservations = (int) $conn->query(
        "SELECT COUNT(*) FROM reservations
         WHERE status = 'pending'"
    )->fetchColumn();

    // Recent reservations
    $stmt = $conn->query(
        "SELECT
            r.reservation_id,
            r.start_date,
            r.end_date,
            r.total_price,
            r.status,
            c.full_name,
            cars.brand,
            cars.model
        FROM reservations r
        INNER JOIN customers c
            ON r.customer_id = c.customer_id
        INNER JOIN cars
            ON r.car_id = cars.car_id
        ORDER BY r.reservation_id DESC
        LIMIT 5"
    );

    $recentReservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        "Admin dashboard error: " . $e->getMessage()
    );

    http_response_code(500);

    exit(
        "Something went wrong while loading the dashboard. Please try again later."
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | DriveEase</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #09090b;
            color: #fafafa;
        }

        .navbar {
            background: #18181b;
            border-bottom: 1px solid #353538;
            padding: 20px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .logo {
            color: #ff6571;
            font-size: 28px;
            font-weight: bold;
        }

        .navbar-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .welcome {
            color: #a1a1aa;
        }

        .logout {
            padding: 10px 18px;
            background: #ff6571;
            color: #09090b;
            text-decoration: none;
            font-weight: bold;
            border-radius: 7px;
            transition: 0.2s;
        }

        .logout:hover {
            background: #e52535;
        }

        .container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        h1 {
            margin-bottom: 10px;
            font-size: 30px;
        }

        .subtitle {
            color: #a1a1aa;
            margin-bottom: 30px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            padding: 25px;
        }

        .stat-card h3 {
            color: #a1a1aa;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .stat-card p {
            color: #ff6571;
            font-size: 30px;
            font-weight: bold;
        }

        .section {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
        }

        .section h2 {
            margin-bottom: 20px;
            font-size: 21px;
        }

        .management-links {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .management-links a {
            background: #27272a;
            border: 1px solid #353538;
            padding: 20px;
            color: #fafafa;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
            text-align: center;
            transition: 0.2s;
        }

        .management-links a:hover {
            border-color: #ff6571;
            color: #ff6571;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #353538;
        }

        th {
            color: #ff6571;
            font-size: 13px;
        }

        td {
            color: #a1a1aa;
            font-size: 14px;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 5px;
            background: #3f3f46;
            color: #fafafa;
            font-size: 12px;
        }

        .empty {
            color: #a1a1aa;
        }

        @media (max-width: 900px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .management-links {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 500px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .navbar-right {
                flex-wrap: wrap;
            }

            .section {
                padding: 15px;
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

<style>

/* DRIVEEASE ADMIN SIDEBAR V1 */

@media screen {

    body {
        min-height: 100vh;

        background:
            radial-gradient(
                ellipse at top right,
                rgba(201, 28, 48,0.20),
                transparent 50%
            ),
            #09090b !important;

        color: #fafafa;

        font-family: "Segoe UI", Arial, sans-serif;
    }

    /* Floating Header */

    .navbar {
        width: calc(100% - 40px);
        margin: 20px auto;

        padding: 18px 26px;

        background: linear-gradient(
            110deg,
            #27272a,
            #111113
        ) !important;

        border: 1px solid #3f3f46;
        border-radius: 20px;

        box-shadow:
            0 10px 30px rgba(0, 0, 0,0.30);
    }

    .logo {
        color: #ff6571 !important;

        font-size: 27px;

        letter-spacing: -1px;
    }

    .logout {
        background: linear-gradient(
            135deg,
            #c91c30,
            #991b2b
        ) !important;

        color: white !important;

        border-radius: 12px !important;

        box-shadow:
            0 0 20px rgba(201, 28, 48,0.30);
    }

    /* Main Layout */

    .admin-layout {

        width: calc(100% - 40px);

        max-width: 1800px;

        margin: 0 auto 30px;

        display: grid;

        grid-template-columns: 245px minmax(0,1fr);

        gap: 24px;

        align-items: start;
    }

    /* Sidebar */

    .admin-sidebar {

        position: sticky;

        top: 20px;

        padding: 22px 16px;

        background: linear-gradient(
            150deg,
            rgba(39, 39, 42,0.95),
            rgba(17, 17, 19,0.95)
        );

        border: 1px solid #353538;

        border-radius: 22px;

        box-shadow:
            0 15px 40px rgba(0, 0, 0,0.30);
    }

    .sidebar-brand {

        display: flex;

        align-items: center;

        gap: 12px;

        margin-bottom: 32px;
    }

    .sidebar-symbol {

        width: 44px;
        height: 44px;

        display: grid;

        place-items: center;

        border-radius: 13px;

        background: linear-gradient(
            135deg,
            #e52535,
            #991b2b
        );

        color: #ffffff;

        font-size: 25px;

        font-weight: bold;

        box-shadow:
            0 0 20px rgba(201, 28, 48,0.35);
    }

    .sidebar-brand h3 {
        color: #fafafa;
        font-size: 18px;
    }

    .sidebar-brand small {
        color: #a1a1aa;
        font-size: 11px;
    }

    .sidebar-label {

        color: #a1a1aa;

        font-size: 10px;

        font-weight: 700;

        letter-spacing: 1.5px;

        margin: 24px 12px 12px;
    }

    .sidebar-link {

        display: flex;

        align-items: center;

        gap: 12px;

        padding: 13px 12px;

        margin-bottom: 7px;

        color: #b4b4bb;

        text-decoration: none;

        font-size: 14px;

        font-weight: 600;

        border: 1px solid transparent;

        border-radius: 12px;

        transition: all 0.25s ease;
    }

    .sidebar-icon {

        width: 25px;

        flex-shrink: 0;

        text-align: center;

        color: #ff6571;

        font-size: 19px;
    }

    .sidebar-link:hover {

        background: rgba(201, 28, 48,0.15);

        border-color: #49494f;

        color: white;

        transform: translateX(3px);
    }

    .sidebar-link.active {

        background: linear-gradient(
            135deg,
            #c91c30,
            #991b2b
        );

        color: white;

        border-color: #e52535;

        box-shadow:
            0 0 22px rgba(201, 28, 48,0.30);
    }

    .sidebar-link.active .sidebar-icon {
        color: white;
    }

    .sidebar-footer {

        display: flex;

        align-items: center;

        gap: 8px;

        margin-top: 30px;

        padding: 15px 10px;

        border-top: 1px solid #353538;

        color: #a1a1aa;

        font-size: 12px;
    }

    .online-dot {

        width: 8px;
        height: 8px;

        background: #b4ed75;

        border-radius: 50%;
    }

    /* Main Dashboard */

    .admin-main {

        width: 100%;

        min-width: 0;

        max-width: none;

        margin: 0;

        padding: 18px 0 0;
    }

    .admin-main h1 {

        font-size: clamp(27px,3vw,38px);

        color: #fafafa;

        margin-bottom: 10px;
    }

    .admin-main .subtitle {

        color: #a1a1aa;
    }

    /* Statistics */

    .stats {

        display: grid;

        grid-template-columns:
            repeat(4,minmax(0,1fr));

        gap: 18px;
    }

    .stat-card {

        min-width: 0;

        padding: 24px;

        background: linear-gradient(
            145deg,
            #27272a,
            #18181b
        ) !important;

        border: 1px solid #3f3f46 !important;

        border-radius: 20px !important;

        box-shadow:
            0 10px 30px rgba(0, 0, 0,0.25);

        transition: all 0.3s ease;
    }

    .stat-card:hover {

        transform: translateY(-5px);

        border-color: #ff6571 !important;

        box-shadow:
            0 0 25px rgba(201, 28, 48,0.30);
    }

    .stat-icon {

        width: 46px;
        height: 46px;

        display: grid;

        place-items: center;

        margin-bottom: 20px;

        background: rgba(201, 28, 48,0.22);

        border: 1px solid #49494f;

        border-radius: 13px;

        color: #ff6571;

        font-size: 24px;
    }

    .stat-card h3 {

        color: #b4b4bb !important;

        font-size: 13px;
    }

    .stat-card p {

        font-size: 34px;

        color: #ff6571 !important;

        text-shadow:
            0 0 18px rgba(229, 37, 53,0.25);
    }

    /* Reservation Table */

    .admin-main .section {

        background: linear-gradient(
            145deg,
            #232326,
            #111113
        ) !important;

        border: 1px solid #353538 !important;

        border-radius: 22px !important;

        padding: 25px;
    }

    .table-wrapper {

        overflow-x: auto;

        border-radius: 12px;
    }

    th {

        background: #27272a !important;

        color: #ff6571 !important;

        padding: 17px 14px;
    }

    td {

        padding: 18px 14px;

        border-bottom:
            1px solid #353538 !important;
    }

    tr:hover td {

        background: rgba(201, 28, 48,0.09) !important;
    }

    /* Reservation Status Colors */

    .status {

        border-radius: 30px;

        padding: 7px 12px;

        font-size: 11px;

        font-weight: 600;

        white-space: nowrap;
    }

    .status-confirmed {

        background: rgba(120, 150, 255,0.13);

        color: #b5c7ff;
    }

    .status-completed {

        background: rgba(180, 237, 117,0.12);

        color: #b4ed75;
    }

    .status-pending {

        background: rgba(244, 197, 117,0.12);

        color: #f4c575;
    }

    .status-active {

        background: rgba(201, 28, 48,0.20);

        color: #ff6571;
    }

    .status-cancelled {

        background: rgba(255, 133, 143,0.12);

        color: #ff858f;
    }

    /* Responsive Layout */

    @media (max-width: 1250px) {

        .stats {

            grid-template-columns:
                repeat(2,minmax(0,1fr));
        }
    }

    @media (max-width: 900px) {

        .admin-layout {

            grid-template-columns:
                195px minmax(0,1fr);

            gap: 16px;
        }

        .sidebar-link {

            font-size: 12px;

            padding: 11px 8px;
        }
    }

    @media (max-width: 700px) {

        .admin-layout {

            grid-template-columns: 1fr;
        }

        .admin-sidebar {

            position: relative;

            top: 0;
        }

        .admin-sidebar nav {

            display: grid;

            grid-template-columns:
                repeat(2,minmax(0,1fr));

            gap: 8px;
        }

        .sidebar-label {

            grid-column: 1 / -1;
        }

        .sidebar-footer {

            display: none;
        }
    }

    @media (max-width: 430px) {

        .stats {
            grid-template-columns: 1fr;
        }
    }

    @media (prefers-reduced-motion: reduce) {

        .sidebar-link,
        .stat-card {

            transition: none !important;
        }

        .sidebar-link:hover,
        .stat-card:hover {

            transform: none !important;
        }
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

<header class="navbar">

    <div class="logo">DriveEase</div>

    <div class="navbar-right">

        <span class="welcome">
            Welcome, <?= e($_SESSION["admin_name"] ?? "Admin") ?>
        </span>

        <form method="POST" action="logout.php" style="margin: 0;">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["admin_logout_csrf"]) ?>"
            >

            <button
                type="submit"
                class="logout"
                style="border: none; cursor: pointer; font-size: 14px;"
            >
                Logout
            </button>

        </form>

    </div>

</header>


<div class="admin-layout">

    <aside class="admin-sidebar">

        <div class="sidebar-brand">

            <div class="sidebar-symbol">D</div>

            <div>
                <h3>DriveEase</h3>
                <small>Admin Workspace</small>
            </div>

        </div>

        <p class="sidebar-label">OVERVIEW</p>

        <nav aria-label="Administration">

            <a href="dashboard.php"
               class="sidebar-link active"
               aria-current="page">

                <span class="sidebar-icon">▦</span>
                Dashboard

            </a>

            <p class="sidebar-label">MANAGEMENT</p>

            <a href="cars.php" class="sidebar-link">

                <span class="sidebar-icon">🚘</span>
                Manage Cars

            </a>

            <a href="customers.php" class="sidebar-link">

                <span class="sidebar-icon">♙</span>
                Customers

            </a>

            <a href="reservations.php" class="sidebar-link">

                <span class="sidebar-icon">▤</span>
                Reservations

            </a>

            <a href="payments.php" class="sidebar-link">

                <span class="sidebar-icon">$</span>
                Payments

            </a>

            <a href="reports.php" class="sidebar-link">

                <span class="sidebar-icon">▥</span>
                Reports

            </a>

            <p class="sidebar-label">SYSTEM</p>

            <a href="../index.php" class="sidebar-link">

                <span class="sidebar-icon">↗</span>
                View Website

            </a>

        </nav>

        <div class="sidebar-footer">

            <span class="online-dot"></span>

            System Dashboard

        </div>

    </aside>

    <main class="container admin-main">


    <h1>Admin Dashboard</h1>

    <p class="subtitle">
        Manage your car rental business from one place.
    </p>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-icon">🚘</div><h3>Total Cars</h3>
            <p><?= $totalCars ?></p>
        </div>

        <div class="stat-card">
            <div class="stat-icon">♙</div><h3>Total Customers</h3>
            <p><?= $totalCustomers ?></p>
        </div>

        <div class="stat-card">
            <div class="stat-icon">▤</div><h3>Total Reservations</h3>
            <p><?= $totalReservations ?></p>
        </div>

        <div class="stat-card">
            <div class="stat-icon">◷</div><h3>Pending Reservations</h3>
            <p><?= $pendingReservations ?></p>
        </div>

    </section>

    

    
<!-- DRIVEEASE ANALYTICS V1 -->

<?php

$analyticsToday = new DateTimeImmutable(
    'today',
    new DateTimeZone('Africa/Cairo')
);

$analyticsStart = $analyticsToday->modify('-6 days');

$analyticsEnd = $analyticsToday->modify('+1 day');

// Daily completed payments

$analyticsStmt = $conn->prepare(
    "SELECT
        DATE(payment_date) AS payment_day,
        SUM(amount) AS revenue

     FROM payments

     WHERE payment_status = 'completed'

     AND payment_date >= ?
     AND payment_date < ?

     GROUP BY DATE(payment_date)

     ORDER BY payment_day"
);

$analyticsStmt->execute([
    $analyticsStart->format('Y-m-d'),
    $analyticsEnd->format('Y-m-d')
]);

$analyticsPayments = $analyticsStmt->fetchAll(
    PDO::FETCH_KEY_PAIR
);

$analyticsDays = [];

$analyticsRevenue = [];

for ($i = 0; $i < 7; $i++) {

    $day = $analyticsStart->modify("+$i days");

    $analyticsDays[] = $day->format('d/m');

    $analyticsRevenue[] = (float)(
        $analyticsPayments[
            $day->format('Y-m-d')
        ] ?? 0
    );
}

$analyticsTotal = array_sum(
    $analyticsRevenue
);

$analyticsMax = max(
    1,
    max($analyticsRevenue)
);

// Car status statistics

$analyticsFleet = [

    'available' => 0,

    'rented' => 0,

    'out_of_service' => 0

];

$analyticsCars = $conn->query(
    "SELECT status, COUNT(*) AS total
     FROM cars
     GROUP BY status"
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($analyticsCars as $row) {

    if (isset(
        $analyticsFleet[$row['status']]
    )) {

        $analyticsFleet[$row['status']] =
            (int)$row['total'];
    }
}

$analyticsFleetTotal = array_sum(
    $analyticsFleet
);

$analyticsAvailable = $analyticsFleetTotal > 0
    ? $analyticsFleet['available'] /
        $analyticsFleetTotal * 100
    : 0;

$analyticsRented = $analyticsFleetTotal > 0
    ? $analyticsFleet['rented'] /
        $analyticsFleetTotal * 100
    : 0;

$analyticsSecond = $analyticsAvailable +
    $analyticsRented;

?>

<section class="analytics-section">

    <div class="analytics-heading">

        <div>

            <h2>Business Analytics</h2>

            <p>
                Revenue and fleet performance
            </p>

        </div>

        <span class="analytics-period">

            Last 7 Days

        </span>

    </div>

    <div class="analytics-grid">

        <!-- REVENUE CHART -->

        <article class="analytics-card">

            <div class="analytics-card-header">

                <div>

                    <h3>Revenue Analytics</h3>

                    <p>Completed payments</p>

                </div>

                <div class="analytics-icon">

                    $

                </div>

            </div>

            <div class="analytics-total">

                <?= number_format(
                    $analyticsTotal,
                    2
                ) ?>

                <small>EGP</small>

            </div>

            <div class="revenue-chart">

                <?php foreach (
                    $analyticsRevenue as $i => $amount
                ): ?>

                    <?php

                    $height =
                        $amount / $analyticsMax * 100;

                    ?>

                    <div class="revenue-column">

                        <div class="revenue-track">

                            <div

                                class="revenue-bar"

                                style="height:<?= max(
                                    1,
                                    $height
                                ) ?>%;"

                                title="<?= $analyticsDays[$i] ?>
                                : <?= number_format(
                                    $amount,
                                    2
                                ) ?> EGP"

                            ></div>

                        </div>

                        <span class="revenue-date">

                            <?= $analyticsDays[$i] ?>

                        </span>

                        <small class="revenue-amount">

                            <?= number_format(
                                $amount,
                                0
                            ) ?>

                        </small>

                    </div>

                <?php endforeach; ?>

            </div>

        </article>

        <!-- FLEET CHART -->

        <article class="analytics-card">

            <div class="analytics-card-header">

                <div>

                    <h3>Fleet Overview</h3>

                    <p>Current vehicle statuses</p>

                </div>

                <div class="analytics-icon">

                    ▦

                </div>

            </div>

            <div class="fleet-chart-layout">

                <div class="fleet-donut"

                    style="background:
                    <?= $analyticsFleetTotal > 0
                        ? 'conic-gradient(
                            #b4ed75 0% ' .
                            $analyticsAvailable . '%,
                            #60a5fa ' .
                            $analyticsAvailable . '% ' .
                            $analyticsSecond . '%,
                            #ff858f ' .
                            $analyticsSecond . '% 100%
                        )'
                        : '#443352' ?>;">

                    <div class="fleet-donut-center">

                        <strong>

                            <?= $analyticsFleetTotal ?>

                        </strong>

                        <span>Total Cars</span>

                    </div>

                </div>

                <div class="fleet-legend">

                    <div class="fleet-legend-row">

                        <span class="fleet-dot available-dot">
                        </span>

                        Available

                        <strong>

                            <?= $analyticsFleet['available'] ?>

                        </strong>

                    </div>

                    <div class="fleet-legend-row">

                        <span class="fleet-dot rented-dot">
                        </span>

                        Rented

                        <strong>

                            <?= $analyticsFleet['rented'] ?>

                        </strong>

                    </div>

                    <div class="fleet-legend-row">

                        <span class="fleet-dot service-dot">
                        </span>

                        Out of Service

                        <strong>

                            <?= $analyticsFleet['out_of_service'] ?>

                        </strong>

                    </div>

                </div>

            </div>

        </article>

    </div>

</section>

<style>

.analytics-section {

    margin: 30px 0;
}

.analytics-heading {

    display: flex;
    justify-content: space-between;
    align-items: center;

    flex-wrap: wrap;

    gap: 15px;

    margin-bottom: 20px;
}

.analytics-heading h2 {

    color: #fafafa;

    font-size: 25px;
}

.analytics-heading p {

    color: #a1a1aa;

    font-size: 14px;

    margin-top: 5px;
}

.analytics-period {

    padding: 8px 15px;

    border: 1px solid #3f3f46;

    background: rgba(201, 28, 48,0.15);

    color: #ff6571;

    border-radius: 30px;

    font-size: 12px;
}

.analytics-grid {

    display: grid;

    grid-template-columns:
        repeat(2,minmax(0,1fr));

    gap: 20px;
}

.analytics-card {

    min-width: 0;

    padding: 25px;

    background: linear-gradient(
        145deg,
        #27272a,
        #111113
    );

    border: 1px solid #3f3f46;

    border-radius: 22px;

    box-shadow:
        0 15px 35px rgba(0, 0, 0,0.25);
}

.analytics-card-header {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;

    margin-bottom: 22px;
}

.analytics-card-header h3 {

    color: #fafafa;

    font-size: 18px;
}

.analytics-card-header p {

    color: #a1a1aa;

    margin-top: 6px;

    font-size: 12px;
}

.analytics-icon {

    width: 42px;
    height: 42px;

    display: grid;

    place-items: center;

    border-radius: 12px;

    background: rgba(201, 28, 48,0.20);

    color: #ff6571;

    border: 1px solid #49494f;

    font-size: 23px;
}

.analytics-total {

    color: #ff6571;

    font-size: clamp(24px,3vw,34px);

    font-weight: 800;

    margin-bottom: 25px;
}

.analytics-total small {

    font-size: 13px;

    color: #a1a1aa;
}

/* Revenue bars */

.revenue-chart {

    display: grid;

    grid-template-columns:
        repeat(7,minmax(0,1fr));

    gap: 10px;
}

.revenue-column {

    min-width: 0;

    display: flex;

    flex-direction: column;

    align-items: center;
}

.revenue-track {

    width: 100%;

    height: 155px;

    display: flex;

    align-items: flex-end;

    justify-content: center;

    background: repeating-linear-gradient(
        to top,
        transparent 0,
        transparent 37px,
        rgba(255, 101, 113,0.12) 38px,
        transparent 39px
    );
}

.revenue-bar {

    width: 70%;

    max-width: 38px;

    background: linear-gradient(
        to top,
        #991b2b,
        #ff6571
    );

    border-radius: 7px 7px 3px 3px;

    box-shadow:
        0 0 15px rgba(229, 37, 53,0.25);

    transform-origin: bottom;

    animation: revenueGrow 0.9s ease both;

    transition: filter 0.25s ease;
}

.revenue-bar:hover {

    filter: brightness(1.3);
}

@keyframes revenueGrow {

    from {
        transform: scaleY(0);
    }

    to {
        transform: scaleY(1);
    }
}

.revenue-date {

    color: #a1a1aa;

    font-size: 11px;

    margin-top: 12px;
}

.revenue-amount {

    color: #ff6571;

    font-size: 10px;

    margin-top: 5px;

    overflow-wrap: anywhere;
}

/* Fleet donut chart */

.fleet-chart-layout {

    display: flex;

    flex-direction: column;

    align-items: center;

    gap: 25px;
}

.fleet-donut {

    width: 180px;

    max-width: 100%;

    aspect-ratio: 1;

    border-radius: 50%;

    display: grid;

    place-items: center;

    box-shadow:
        0 0 25px rgba(201, 28, 48,0.20);
}

.fleet-donut-center {

    width: 78%;

    aspect-ratio: 1;

    display: flex;

    flex-direction: column;

    align-items: center;

    justify-content: center;

    border-radius: 50%;

    background: #18181b;
}

.fleet-donut-center strong {

    color: #fafafa;

    font-size: 37px;
}

.fleet-donut-center span {

    color: #a1a1aa;

    font-size: 12px;
}

.fleet-legend {

    width: 100%;

    display: flex;

    flex-direction: column;

    gap: 13px;
}

.fleet-legend-row {

    display: flex;

    align-items: center;

    gap: 10px;

    color: #b4b4bb;

    font-size: 13px;
}

.fleet-legend-row strong {

    margin-left: auto;

    color: #fafafa;
}

.fleet-dot {

    width: 10px;
    height: 10px;

    border-radius: 50%;

    flex-shrink: 0;
}

.available-dot {
    background: #b4ed75;
}

.rented-dot {
    background: #60a5fa;
}

.service-dot {
    background: #ff858f;
}

@media (max-width: 1100px) {

    .analytics-grid {

        grid-template-columns: 1fr;
    }
}

@media (max-width: 500px) {

    .analytics-card {

        padding: 16px;
    }

    .revenue-chart {

        gap: 4px;
    }
}

@media (prefers-reduced-motion: reduce) {

    .revenue-bar {

        animation: none;

        transition: none;
    }
}

</style>

<section class="section">

        <h2>Recent Reservations</h2>

        <?php if (!empty($recentReservations)): ?>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Car</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Total Price</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($recentReservations as $reservation): ?>

                        <tr>

                            <td>
                                <?= (int) $reservation["reservation_id"] ?>
                            </td>

                            <td>
                                <?= e($reservation["full_name"]) ?>
                            </td>

                            <td>
                                <?= e(
                                    $reservation["brand"] . " " .
                                    $reservation["model"]
                                ) ?>
                            </td>

                            <td>
                                <?= e($reservation["start_date"]) ?>
                            </td>

                            <td>
                                <?= e($reservation["end_date"]) ?>
                            </td>

                            <td>
                                <?= number_format(
                                    (float) $reservation["total_price"],
                                    2
                                ) ?>
                            </td>

                            <td>
                                <span class="status status-<?= e($reservation["status"]) ?>">
                                    <?= e(
                                        ucfirst($reservation["status"])
                                    ) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p class="empty">
                No reservations found yet.
            </p>

        <?php endif; ?>

    </section>

</main>
</div>


<!-- DRIVEEASE ANIMATED COUNTERS V1 -->

<style>

.stat-card p,
.stat-card strong,
.analytics-total,
.fleet-donut-center strong {

    font-variant-numeric: tabular-nums;

    letter-spacing: -1px;
}

.counter-finished {

    animation: counterGlow 0.6s ease;
}

@keyframes counterGlow {

    0%, 100% {
        text-shadow: none;
    }

    50% {
        text-shadow:
            0 0 25px rgba(229, 37, 53,0.7);
    }
}

@media (prefers-reduced-motion: reduce) {

    .counter-finished {
        animation: none;
    }
}

</style>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    if (reducedMotion) {
        return;
    }

    const counters = document.querySelectorAll(
        '.stat-card p, ' +
        '.stat-card strong, ' +
        '.analytics-total, ' +
        '.fleet-donut-center strong'
    );

    counters.forEach(function (counter) {

        const textNode = Array.from(
            counter.childNodes
        ).find(function (node) {

            return node.nodeType === Node.TEXT_NODE &&
                   node.textContent.trim() !== '';
        });

        if (!textNode) {
            return;
        }

        const originalText =
            textNode.textContent.trim();

        if (!/^\d[\d,]*(\.\d+)?$/.test(originalText)) {
            return;
        }

        const target = Number(
            originalText.replace(/,/g, '')
        );

        if (!Number.isFinite(target) || target === 0) {
            return;
        }

        const decimals = originalText.includes('.')
            ? originalText.split('.')[1].length
            : 0;

        const duration = 1400;

        const startTime = performance.now();

        const formatter = new Intl.NumberFormat(
            'en-US',
            {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals
            }
        );

        function animate(currentTime) {

            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const easing =
                1 - Math.pow(1 - progress, 3);

            const current = target * easing;

            textNode.textContent =
                formatter.format(current);

            if (progress < 1) {

                requestAnimationFrame(animate);

            } else {

                textNode.textContent = originalText;

                counter.classList.add(
                    'counter-finished'
                );
            }
        }

        requestAnimationFrame(animate);
    });
});

</script>

</body>
</html>