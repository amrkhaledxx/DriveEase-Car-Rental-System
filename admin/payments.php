
<?php

session_start();

require_once "admin_auth.php";
require_once "../config/database.php";

date_default_timezone_set('Africa/Cairo');

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// CSRF Protection
if (empty($_SESSION['payment_csrf'])) {
    $_SESSION['payment_csrf'] =
        bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Convert money to integer cents
function toCents($value) {
    $parts = explode('.', (string)$value, 2);

    return ((int)$parts[0] * 100) +
        (int)str_pad($parts[1] ?? '', 2, '0');
}

// Handle new payments
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) ||
            !hash_equals(
                $_SESSION['payment_csrf'],
                $token
            )) {
            throw new RuntimeException(
                'Security validation failed.'
            );
        }

        $reservationId = filter_input(
            INPUT_POST,
            'reservation_id',
            FILTER_VALIDATE_INT
        );

        $amount = $_POST['amount'] ?? '';
        $method = $_POST['payment_method'] ?? '';

        // Validate payment information
        if (!$reservationId ||
            $reservationId < 1 ||
            !is_string($amount) ||
            !preg_match(
                '/^\d{1,8}(\.\d{1,2})?$/D',
                $amount
            ) ||
            toCents($amount) <= 0 ||
            !in_array(
                $method,
                ['cash', 'card', 'wallet'],
                true
            )) {

            throw new RuntimeException(
                'Invalid payment information.'
            );
        }

        $conn->beginTransaction();

        // Get reservation
        $stmt = $conn->prepare(
            "SELECT reservation_id,
                    total_price,
                    status
             FROM reservations
             WHERE reservation_id = ?
             FOR UPDATE"
        );

        $stmt->execute([$reservationId]);

        $reservation =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reservation) {
            throw new RuntimeException(
                'Reservation not found.'
            );
        }

        // Only valid reservations can receive payments
        if (!in_array(
            $reservation['status'],
            ['confirmed', 'active', 'completed'],
            true
        )) {
            throw new RuntimeException(
                'This reservation cannot receive payments.'
            );
        }

        // Get total completed payments
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(amount), 0)
             FROM payments
             WHERE reservation_id = ?
             AND payment_status = 'completed'"
        );

        $stmt->execute([$reservationId]);

        $paid = $stmt->fetchColumn();

        $remaining =
            toCents($reservation['total_price']) -
            toCents($paid);

        // Prevent overpayment
        if (toCents($amount) > $remaining) {
            throw new RuntimeException(
                'Payment exceeds the remaining balance.'
            );
        }

        // Insert payment
        $stmt = $conn->prepare(
            "INSERT INTO payments
             (
                 reservation_id,
                 amount,
                 payment_date,
                 payment_method,
                 payment_status
             )
             VALUES (?, ?, ?, ?, 'completed')"
        );

        $stmt->execute([
            $reservationId,
            $amount,
            date('Y-m-d H:i:s'),
            $method
        ]);

        $conn->commit();

        $_SESSION['payment_csrf'] =
            bin2hex(random_bytes(32));

        $_SESSION['payment_success'] =
            'Payment recorded successfully.';

    } catch (Exception $exception) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        if ($exception instanceof PDOException) {

            error_log($exception->getMessage());

            $_SESSION['payment_error'] =
                'Database error. Please try again.';

        } else {

            $_SESSION['payment_error'] =
                $exception->getMessage();
        }
    }

    header('Location: payments.php');
    exit;
}

// Get eligible reservations
$reservations = $conn->query(
    "SELECT
        r.reservation_id,
        r.total_price,
        r.status,
        c.full_name,
        car.brand,
        car.model,
        COALESCE(p.paid_amount, 0) AS paid_amount,

        r.total_price -
        COALESCE(p.paid_amount, 0)
        AS remaining_amount

     FROM reservations r

     JOIN customers c
     ON r.customer_id = c.customer_id

     JOIN cars car
     ON r.car_id = car.car_id

     LEFT JOIN (
         SELECT reservation_id,
                SUM(amount) AS paid_amount
         FROM payments
         WHERE payment_status = 'completed'
         GROUP BY reservation_id
     ) p
     ON r.reservation_id = p.reservation_id

     WHERE r.status IN (
         'confirmed',
         'active',
         'completed'
     )

     ORDER BY r.reservation_id DESC"

)->fetchAll(PDO::FETCH_ASSOC);

// Payment history
$payments = $conn->query(
    "SELECT
        p.payment_id,
        p.reservation_id,
        p.amount,
        p.payment_date,
        p.payment_method,
        p.payment_status,
        c.full_name,
        car.brand,
        car.model

     FROM payments p

     JOIN reservations r
     ON p.reservation_id = r.reservation_id

     JOIN customers c
     ON r.customer_id = c.customer_id

     JOIN cars car
     ON r.car_id = car.car_id

     ORDER BY p.payment_date DESC,
              p.payment_id DESC"

)->fetchAll(PDO::FETCH_ASSOC);

// Total revenue
$totalRevenue = $conn->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM payments
     WHERE payment_status = 'completed'"
)->fetchColumn();

$success = $_SESSION['payment_success'] ?? '';
$error = $_SESSION['payment_error'] ?? '';

unset(
    $_SESSION['payment_success'],
    $_SESSION['payment_error']
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Payments | DriveEase</title>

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
            margin-bottom: 20px;
        }

        .subtitle {
            color: #a1a1aa;
        }

        .btn {
            background: #ff6571;
            color: #09090b;
            border: none;
            padding: 12px 18px;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background: #e52535;
        }

        .stats {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card,
        .panel {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            padding: 25px;
        }

        .stat-card h3 {
            color: #a1a1aa;
            font-size: 16px;
            margin-bottom: 15px;
        }

        .stat-card strong {
            color: #ff6571;
            font-size: 28px;
        }

        .panel {
            margin-bottom: 25px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        th,
        td {
            padding: 16px 12px;
            text-align: left;
            border-bottom: 1px solid #353538;
        }

        th {
            background: #27272a;
            color: #ff6571;
        }

        tr:hover td {
            background: #27272a;
        }

        input,
        select {
            background: #09090b;
            color: #fafafa;
            border: 1px solid #353538;
            border-radius: 6px;
            padding: 10px;
            width: 150px;
        }

        form {
            display: flex;
            flex-direction: column;
            gap: 8px;
            align-items: flex-start;
        }

        .message {
            padding: 15px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #183c2a;
            color: #8df0b0;
        }

        .error {
            background: #492222;
            color: #ffaaaa;
        }

        .price {
            color: #ff6571;
            font-weight: bold;
            white-space: nowrap;
        }

        .paid {
            color: #8df0b0;
            font-weight: bold;
        }

        .remaining {
            color: #ffd27a;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            border-radius: 20px;
            padding: 6px 10px;
            background: #3f3f46;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .completed {
            background: #183c2a;
            color: #8df0b0;
        }

        .empty {
            color: #a1a1aa;
            text-align: center;
            padding: 25px;
        }

        @media (max-width: 600px) {

            body {
                padding: 15px;
            }

            .panel {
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
<!-- DRIVEEASE_TOAST_LINK -->

<link rel="stylesheet"
      href="../css/toast.css?v=20261208032832">

<script src="../js/toast.js?v=20261208032832"
        defer></script>

</head>

<body>

<div class="container">

    <div class="header">

        <div>

            <h1>Manage Payments</h1>

            <p class="subtitle">
                Record and track reservation payments.
            </p>

        </div>

        <a href="dashboard.php" class="btn">
            Back to Dashboard
        </a>

    </div>

    <?php if ($success): ?>

        <div class="message success">
            <?= e($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="message error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- Statistics -->

    <div class="stats">

        <div class="stat-card">

            <h3>Total Revenue</h3>

            <strong>
                <?= number_format(
                    (float)$totalRevenue,
                    2
                ) ?> EGP
            </strong>

        </div>

        <div class="stat-card">

            <h3>Total Payment Records</h3>

            <strong>
                <?= count($payments) ?>
            </strong>

        </div>

    </div>

    <!-- Record Payments -->

    <div class="panel">

        <h2>Reservation Payments</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Car</th>
                        <th>Total Price</th>
                        <th>Paid</th>
                        <th>Remaining</th>
                        <th>Status</th>
                        <th>Record Payment</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach (
                    $reservations as $reservation
                ): ?>

                    <tr>

                        <td>
                            #<?= (int)$reservation[
                                'reservation_id'
                            ] ?>
                        </td>

                        <td>
                            <?= e($reservation['full_name']) ?>
                        </td>

                        <td>
                            <?= e(
                                $reservation['brand'] . ' ' .
                                $reservation['model']
                            ) ?>
                        </td>

                        <td class="price">

                            <?= number_format(
                                (float)$reservation['total_price'],
                                2
                            ) ?> EGP

                        </td>

                        <td class="paid">

                            <?= number_format(
                                (float)$reservation['paid_amount'],
                                2
                            ) ?> EGP

                        </td>

                        <td class="remaining">

                            <?= number_format(
                                (float)$reservation[
                                    'remaining_amount'
                                ],
                                2
                            ) ?> EGP

                        </td>

                        <td>

                            <span class="status">
                                <?= e($reservation['status']) ?>
                            </span>

                        </td>

                        <td>

                            <?php if (
                                toCents(
                                    $reservation['remaining_amount']
                                ) > 0
                            ): ?>

                                <form method="POST"
                                      action="payments.php">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(
                                            $_SESSION['payment_csrf']
                                        ) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="reservation_id"
                                        value="<?= (int)$reservation[
                                            'reservation_id'
                                        ] ?>"
                                    >

                                    <input
                                        type="number"
                                        name="amount"
                                        min="0.01"
                                        max="<?= e(
                                            $reservation[
                                                'remaining_amount'
                                            ]
                                        ) ?>"
                                        step="0.01"
                                        placeholder="Amount"
                                        required
                                    >

                                    <select
                                        name="payment_method"
                                        required
                                    >

                                        <option value="cash">
                                            Cash
                                        </option>

                                        <option value="card">
                                            Card
                                        </option>

                                        <option value="wallet">
                                            Wallet
                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        class="btn"
                                        onclick="return confirm('Record this payment?');"
                                    >

                                        Add Payment

                                    </button>

                                </form>

                            <?php else: ?>

                                <span class="status completed">
                                    Fully Paid
                                </span>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$reservations): ?>

                    <tr>

                        <td colspan="8" class="empty">
                            No eligible reservations found.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- Payment History -->

    <div class="panel">

        <h2>Payment History</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Payment ID</th>
                        <th>Reservation ID</th>
                        <th>Customer</th>
                        <th>Car</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($payments as $payment): ?>

                    <tr>

                        <td>
                            #<?= (int)$payment['payment_id'] ?>
                        </td>

                        <td>
                            #<?= (int)$payment['reservation_id'] ?>
                        </td>

                        <td>
                            <?= e($payment['full_name']) ?>
                        </td>

                        <td>
                            <?= e(
                                $payment['brand'] . ' ' .
                                $payment['model']
                            ) ?>
                        </td>

                        <td class="price">

                            <?= number_format(
                                (float)$payment['amount'],
                                2
                            ) ?> EGP

                        </td>

                        <td>
                            <?= e(ucfirst(
                                $payment['payment_method']
                            )) ?>
                        </td>

                        <td>
                            <?= e($payment['payment_date']) ?>
                        </td>

                        <td>

                            <span class="status <?= e(
                                $payment['payment_status']
                            ) ?>">

                                <?= e(
                                    $payment['payment_status']
                                ) ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$payments): ?>

                    <tr>

                        <td colspan="8" class="empty">
                            No payments recorded yet.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>
