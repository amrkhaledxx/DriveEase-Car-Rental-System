
<?php

session_start();

date_default_timezone_set('Africa/Cairo');

require_once __DIR__ . '/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// Escape HTML
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Read filters safely
function reportFilterText($key, $default = '') {

    $value = $_GET[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : '';
}

// Validate dates
function validDate($value) {

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date &&
        $date->format('Y-m-d') === $value &&
        $value >= '1000-01-01' &&
        $value <= '9999-12-30';
}

// Execute SQL query
function getRows($conn, $sql, $params = []) {

    $stmt = $conn->prepare($sql);

    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Display report table
function renderTable($headers, $rows) {

    echo '<div class="table-wrapper">';
    echo '<table><thead><tr>';

    foreach ($headers as $header) {

        echo '<th>' . e($header) . '</th>';
    }

    echo '</tr></thead><tbody>';

    if (!$rows) {

        echo '<tr><td class="empty" colspan="' .
            count($headers) .
            '">No records found.</td></tr>';
    }

    foreach ($rows as $row) {

        echo '<tr>';

        foreach ($row as $value) {

            echo '<td>' . e($value ?? 'N/A') . '</td>';
        }

        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

// ==========================================
// REPORT FILTERS
// ==========================================

$today = date('Y-m-d');

$from = reportFilterText(
    'from',
    date('Y-m-01')
);

$to = reportFilterText(
    'to',
    $today
);

$carDate = reportFilterText(
    'car_date',
    $today
);

$periodType = reportFilterText(
    'period_type',
    'rental'
);

$customerId = filter_input(
    INPUT_GET,
    'customer_id',
    FILTER_VALIDATE_INT
) ?: 0;

$periodError = '';

$carDateError = '';

$customerError = '';

// Validate period

if (!validDate($from) || !validDate($to)) {

    $periodError = 'Please enter valid dates.';

} elseif ($from > $to) {

    $periodError =
        'From date must not be after To date.';
}

if (!in_array(
    $periodType,
    ['rental', 'created'],
    true
)) {

    $periodType = 'rental';

    $periodError = 'Invalid reservation period type.';
}

// Validate car status date

if (!validDate($carDate)) {

    $carDateError = 'Invalid car status date.';

} elseif ($carDate > $today) {

    $carDateError =
        'Future actual car statuses are unavailable.';
}

$toExclusive = '';

if ($periodError === '') {

    $toExclusive = (
        new DateTimeImmutable($to)
    )->modify('+1 day')->format('Y-m-d');
}

// ==========================================
// REPORT 1: RESERVATIONS WITHIN PERIOD
// ==========================================

$reservations = [];

if ($periodError === '') {

    if ($periodType === 'created') {

        $condition =
            'r.created_at >= ? AND r.created_at < ?';

        $params = [
            $from,
            $toExclusive
        ];

    } else {

        $condition =
            'r.start_date < ? AND r.end_date > ?';

        $params = [
            $toExclusive,
            $from
        ];
    }

    $reservations = getRows(
        $conn,

        "SELECT

            r.reservation_id,

            c.customer_id,
            c.full_name,
            c.email,
            c.phone,
            c.driver_license,
            c.created_at AS customer_created_at,

            car.car_id,
            car.brand,
            car.model,
            car.manufacture_year,
            car.plate_number,
            car.color,
            car.car_type,
            car.daily_price,
            car.status AS current_car_status,

            o.office_id,
            o.office_name,
            o.city,

            r.start_date,
            r.end_date,
            r.total_price,
            r.status AS reservation_status,
            r.created_at AS reservation_created_at

         FROM reservations r

         JOIN customers c
         ON r.customer_id = c.customer_id

         JOIN cars car
         ON r.car_id = car.car_id

         JOIN offices o
         ON car.office_id = o.office_id

         WHERE $condition

         ORDER BY
            r.start_date DESC,
            r.reservation_id DESC",

        $params
    );
}

// ==========================================
// REPORT 2: CAR STATUS ON SPECIFIC DAY
// ==========================================

$carStatuses = [];

if ($carDateError === '') {

    if ($carDate === $today) {

        // Current status

        $carStatuses = getRows(
            $conn,

            "SELECT

                c.car_id,
                c.brand,
                c.model,
                c.plate_number,
                o.office_name,
                COALESCE(c.status, 'Unknown')
                    AS status_on_date

             FROM cars c

             JOIN offices o
             ON c.office_id = o.office_id

             ORDER BY c.car_id"
        );

    } else {

        // Historical status at end of selected day

        $carDateExclusive = (
            new DateTimeImmutable($carDate)
        )->modify('+1 day')->format('Y-m-d');

        $carStatuses = getRows(
            $conn,

            "SELECT

                c.car_id,
                c.brand,
                c.model,
                c.plate_number,
                o.office_name,

                COALESCE(
                    (
                        SELECT h.status

                        FROM car_status_history h

                        WHERE h.car_id = c.car_id

                        AND h.changed_at < ?

                        ORDER BY
                            h.changed_at DESC,
                            h.history_id DESC

                        LIMIT 1
                    ),

                    'Unknown'

                ) AS status_on_date

             FROM cars c

             JOIN offices o
             ON c.office_id = o.office_id

             ORDER BY c.car_id",

            [$carDateExclusive]
        );
    }
}

// Calculate car status statistics

$statusCounts = [

    'available' => 0,

    'rented' => 0,

    'out_of_service' => 0,

    'Unknown' => 0
];

foreach ($carStatuses as $car) {

    $status = $car['status_on_date'];

    if (!array_key_exists($status, $statusCounts)) {
        $status = 'Unknown';
    }

    $statusCounts[$status]++;
}

// ==========================================
// REPORT 3: CUSTOMER RESERVATIONS
// ==========================================

$customers = getRows(
    $conn,

    "SELECT
        customer_id,
        full_name,
        email

     FROM customers

     ORDER BY full_name, customer_id"
);

$customerInfo = [];

$customerReservations = [];

if ($customerId > 0) {

    $customerInfo = getRows(
        $conn,

        "SELECT
            customer_id,
            full_name,
            email,
            phone,
            driver_license,
            created_at

         FROM customers

         WHERE customer_id = ?",

        [$customerId]
    );

    if (!$customerInfo) {

        $customerError = 'Customer not found.';

    } else {

        $customerReservations = getRows(
            $conn,

            "SELECT

                r.reservation_id,
                c.full_name,
                car.brand,
                car.model,
                car.plate_number,
                o.office_name,
                r.start_date,
                r.end_date,
                r.total_price,
                r.status

             FROM reservations r

             JOIN customers c
             ON r.customer_id = c.customer_id

             JOIN cars car
             ON r.car_id = car.car_id

             JOIN offices o
             ON car.office_id = o.office_id

             WHERE r.customer_id = ?

             ORDER BY
                r.start_date DESC,
                r.reservation_id DESC",

            [$customerId]
        );
    }
}

// ==========================================
// REPORT 4: DAILY PAYMENTS
// ==========================================

$dailyPayments = [];

$paymentDetails = [];

$totalRevenue = '0.00';

if ($periodError === '') {

    // Daily payment summary

    $dailyPayments = getRows(
        $conn,

        "SELECT

            DATE(payment_date) AS payment_day,

            COUNT(payment_id) AS payment_count,

            SUM(amount) AS total_amount

         FROM payments

         WHERE payment_date >= ?

         AND payment_date < ?

         AND payment_status = 'completed'

         GROUP BY DATE(payment_date)

         ORDER BY payment_day DESC",

        [
            $from,
            $toExclusive
        ]
    );

    // Individual payment details

    $paymentDetails = getRows(
        $conn,

        "SELECT

            p.payment_id,
            p.reservation_id,
            c.full_name,
            car.brand,
            car.model,
            p.amount,
            p.payment_method,
            p.payment_date,
            p.payment_status

         FROM payments p

         JOIN reservations r
         ON p.reservation_id = r.reservation_id

         JOIN customers c
         ON r.customer_id = c.customer_id

         JOIN cars car
         ON r.car_id = car.car_id

         WHERE p.payment_date >= ?

         AND p.payment_date < ?

         AND p.payment_status = 'completed'

         ORDER BY
            p.payment_date DESC,
            p.payment_id DESC",

        [
            $from,
            $toExclusive
        ]
    );

    // Total revenue

    $totals = getRows(
        $conn,

        "SELECT
            COALESCE(SUM(amount), 0) AS total

         FROM payments

         WHERE payment_date >= ?

         AND payment_date < ?

         AND payment_status = 'completed'",

        [
            $from,
            $toExclusive
        ]
    );

    $totalRevenue = $totals[0]['total'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>System Reports | DriveEase</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #09090b;
    color: #fafafa;
    font-family: Arial, sans-serif;
    padding: 30px;
}

.container {
    max-width: 1600px;
    margin: auto;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 30px;
}

h1 {
    color: #ff6571;
    margin-bottom: 10px;
}

h2 {
    color: #ff6571;
    margin-bottom: 15px;
}

h3 {
    margin-top: 25px;
    margin-bottom: 15px;
}

.subtitle {
    color: #a1a1aa;
    line-height: 1.6;
}

.panel {
    background: #18181b;
    border: 1px solid #353538;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 25px;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 20px;
    margin-top: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

label {
    font-weight: bold;
    color: #ddd;
}

input,
select {
    background: #09090b;
    color: #fafafa;
    border: 1px solid #353538;
    border-radius: 6px;
    padding: 12px;
    color-scheme: dark;
    max-width: 100%;
}

select {
    max-width: 280px;
}

.btn {
    background: #ff6571;
    color: #09090b;
    border: none;
    border-radius: 7px;
    padding: 12px 18px;
    font-weight: bold;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
}

.btn:hover {
    background: #e52535;
}

.table-wrapper {
    overflow-x: auto;
    margin-top: 20px;
}

table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

th,
td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #353538;
    white-space: nowrap;
}

th {
    background: #27272a;
    color: #ff6571;
}

tr:hover td {
    background: #27272a;
}

.empty {
    text-align: center;
    color: #a1a1aa;
    padding: 25px;
}

.total {
    margin-top: 20px;
    color: #8df0b0;
    font-size: 22px;
    font-weight: bold;
}

.error {
    padding: 15px;
    margin: 15px 0;
    border-radius: 7px;
    background: #492222;
    color: #ffaaaa;
}

.stats {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(160px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.stat {
    background: #27272a;
    border: 1px solid #353538;
    border-radius: 8px;
    padding: 18px;
}

.stat span {
    color: #a1a1aa;
    font-size: 14px;
}

.stat strong {
    display: block;
    margin-top: 10px;
    font-size: 26px;
    color: #ff6571;
}

.notice {
    margin-top: 15px;
    color: #ffd27a;
    line-height: 1.6;
    font-size: 14px;
}

@media (max-width: 600px) {

    body {
        padding: 15px;
    }

    .panel {
        padding: 15px;
    }
}

@media print {

    @page {
        size: landscape;
        margin: 10mm;
    }

    body {
        background: white;
        color: black;
        padding: 0;
    }

    .filters-panel,
    .btn {
        display: none;
    }

    .panel,
    .stat {
        background: white;
        color: black;
        border: 1px solid #aaa;
    }

    h1,
    h2,
    h3,
    .subtitle,
    .notice,
    .total,
    .stat span,
    .stat strong {
        color: black;
    }

    .table-wrapper {
        overflow: visible;
    }

    table {
        min-width: 0;
        width: 100%;
        table-layout: fixed;
    }

    th,
    td {
        background: white;
        color: black;
        white-space: normal;
        overflow-wrap: anywhere;
        font-size: 8px;
        padding: 5px;
    }

    tr {
        break-inside: avoid;
    }

    thead {
        display: table-header-group;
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

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <div>

            <h1>System Reports</h1>

            <p class="subtitle">
                Car rental reports and business statistics.
            </p>

            <p class="subtitle">

                Generated on:
                <?= e(date('Y-m-d H:i:s')) ?>

            </p>

        </div>

        <div>

            <button class="btn"
                    onclick="window.print()">

                Print Reports

            </button>

            <a href="dashboard.php"
               class="btn">

                Back to Dashboard

            </a>

        </div>

    </div>

    <!-- REPORT FILTERS -->

    <div class="panel filters-panel">

        <h2>Report Filters</h2>

        <form method="GET"
              action="reports.php"
              class="filters">

            <div class="form-group">

                <label for="from">
                    From Date
                </label>

                <input
                    type="date"
                    id="from"
                    name="from"
                    value="<?= e($from) ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="to">
                    To Date
                </label>

                <input
                    type="date"
                    id="to"
                    name="to"
                    value="<?= e($to) ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="period_type">
                    Reservation Period
                </label>

                <select
                    name="period_type"
                    id="period_type">

                    <option
                        value="rental"
                        <?= $periodType === 'rental'
                            ? 'selected' : '' ?>>

                        Rental Period

                    </option>

                    <option
                        value="created"
                        <?= $periodType === 'created'
                            ? 'selected' : '' ?>>

                        Booking Creation Date

                    </option>

                </select>

            </div>

            <div class="form-group">

                <label for="car_date">
                    Car Status Date
                </label>

                <input
                    type="date"
                    id="car_date"
                    name="car_date"
                    max="<?= e($today) ?>"
                    value="<?= e($carDate) ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="customer_id">
                    Customer
                </label>

                <select
                    name="customer_id"
                    id="customer_id">

                    <option value="0">
                        Select Customer
                    </option>

                    <?php foreach ($customers as $customer): ?>

                        <option

                            value="<?= (int)$customer['customer_id'] ?>"

                            <?= $customerId ===
                                (int)$customer['customer_id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $customer['full_name'] .
                                ' - ' .
                                $customer['email']
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit"
                    class="btn">

                Generate Reports

            </button>

            <a href="reports.php"
               class="btn">

                Reset

            </a>

        </form>

    </div>

    <!-- REPORT 1 -->

    <div class="panel">

        <h2>
            Report 1: Reservations Within Period
        </h2>

        <p class="subtitle">

            Period:
            <?= e($from) ?>
            to
            <?= e($to) ?>

        </p>

        <p class="subtitle">

            Filter type:

            <?= $periodType === 'rental'
                ? 'Overlapping rental periods'
                : 'Booking creation date' ?>

        </p>

        <?php if ($periodError !== ''): ?>

            <div class="error">

                <?= e($periodError) ?>

            </div>

        <?php else: ?>

            <?php

            renderTable(
                [
                    'Reservation ID',
                    'Customer ID',
                    'Customer',
                    'Email',
                    'Phone',
                    'Driver License',
                    'Customer Registered At',
                    'Car ID',
                    'Brand',
                    'Model',
                    'Year',
                    'Plate Number',
                    'Color',
                    'Type',
                    'Daily Price',
                    'Current Car Status',
                    'Office ID',
                    'Office',
                    'City',
                    'Start Date',
                    'End Date',
                    'Total Price',
                    'Reservation Status',
                    'Created At'
                ],
                $reservations
            );

            ?>

            <p class="total">

                Total Reservations:
                <?= count($reservations) ?>

            </p>

        <?php endif; ?>

    </div>

    <!-- REPORT 2 -->

    <div class="panel">

        <h2>
            Report 2: Car Status on Specific Day
        </h2>

        <p class="subtitle">

            Selected Date:
            <?= e($carDate) ?>

        </p>

        <?php if ($carDateError !== ''): ?>

            <div class="error">

                <?= e($carDateError) ?>

            </div>

        <?php else: ?>

            <p class="subtitle">

                <?= $carDate === $today
                    ? 'Showing the current vehicle statuses.'
                    : 'Showing the last recorded status before the end of the selected day.' ?>

            </p>

            <div class="stats">

                <div class="stat">

                    <span>Available</span>

                    <strong>

                        <?= $statusCounts['available'] ?>

                    </strong>

                </div>

                <div class="stat">

                    <span>Rented</span>

                    <strong>

                        <?= $statusCounts['rented'] ?>

                    </strong>

                </div>

                <div class="stat">

                    <span>Out of Service</span>

                    <strong>

                        <?= $statusCounts['out_of_service'] ?>

                    </strong>

                </div>

                <div class="stat">

                    <span>Unknown</span>

                    <strong>

                        <?= $statusCounts['Unknown'] ?>

                    </strong>

                </div>

            </div>

            <?php

            renderTable(
                [
                    'Car ID',
                    'Brand',
                    'Model',
                    'Plate Number',
                    'Office',
                    'Status'
                ],
                $carStatuses
            );

            ?>

            <p class="notice">

                Unknown means no historical status
                was recorded for that vehicle by
                the selected date.

            </p>

        <?php endif; ?>

    </div>

    <!-- REPORT 3 -->

    <div class="panel">

        <h2>
            Report 3: Customer Reservations
        </h2>

        <?php if ($customerError !== ''): ?>

            <div class="error">

                <?= e($customerError) ?>

            </div>

        <?php elseif ($customerId > 0): ?>

            <h3>Customer Information</h3>

            <?php

            renderTable(
                [
                    'Customer ID',
                    'Full Name',
                    'Email',
                    'Phone',
                    'Driver License',
                    'Registered At'
                ],
                $customerInfo
            );

            ?>

            <h3>Reservation History</h3>

            <?php

            renderTable(
                [
                    'Reservation ID',
                    'Customer',
                    'Brand',
                    'Model',
                    'Plate Number',
                    'Office',
                    'Start Date',
                    'End Date',
                    'Total Price',
                    'Status'
                ],
                $customerReservations
            );

            ?>

            <p class="total">

                Total Customer Reservations:
                <?= count($customerReservations) ?>

            </p>

        <?php else: ?>

            <p class="empty">

                Please select a customer
                from Report Filters.

            </p>

        <?php endif; ?>

    </div>

    <!-- REPORT 4 -->

    <div class="panel">

        <h2>
            Report 4: Daily Payments
        </h2>

        <p class="subtitle">

            Completed payments from

            <?= e($from) ?>

            to

            <?= e($to) ?>.

        </p>

        <?php if ($periodError !== ''): ?>

            <div class="error">

                <?= e($periodError) ?>

            </div>

        <?php else: ?>

            <h3>Daily Payment Summary</h3>

            <?php

            renderTable(
                [
                    'Payment Date',
                    'Number of Payments',
                    'Total Amount (EGP)'
                ],
                $dailyPayments
            );

            ?>

            <h3>Detailed Payment Records</h3>

            <?php

            renderTable(
                [
                    'Payment ID',
                    'Reservation ID',
                    'Customer',
                    'Brand',
                    'Model',
                    'Amount (EGP)',
                    'Payment Method',
                    'Payment Date',
                    'Payment Status'
                ],
                $paymentDetails
            );

            ?>

            <p class="total">

                Total Payments:

                <?= count($paymentDetails) ?>

            </p>

            <p class="total">

                Total Revenue:

                <?= number_format(
                    (float)$totalRevenue,
                    2
                ) ?>

                EGP

            </p>

        <?php endif; ?>

    </div>

</div>

</body>

</html>
