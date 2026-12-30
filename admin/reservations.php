
<?php

session_start();

require_once "admin_auth.php";
require_once "../config/database.php";

date_default_timezone_set('Africa/Cairo');

// CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function fail($conn, $code) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    header('Location: reservations.php?error=' . $code);
    exit;
}

// Handle reservation actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)) {
        fail($conn, 'security');
    }

    $reservationId = filter_input(
        INPUT_POST,
        'reservation_id',
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST['status'] ?? '';

    $allowedStatuses = [
        'confirmed',
        'cancelled',
        'active',
        'completed'
    ];

    if (!$reservationId ||
        $reservationId < 1 ||
        !in_array($newStatus, $allowedStatuses, true)) {
        fail($conn, 'invalid');
    }

    try {

        $conn->beginTransaction();

        // Get reservation
        $stmt = $conn->prepare(
            "SELECT reservation_id, car_id,
                    start_date, end_date, status
             FROM reservations
             WHERE reservation_id = ?
             FOR UPDATE"
        );

        $stmt->execute([$reservationId]);

        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        // Validate status transition
        $requiredStatus = match ($newStatus) {
            'active' => 'confirmed',
            'completed' => 'active',
            default => 'pending'
        };

        if (!$reservation ||
            $reservation['status'] !== $requiredStatus) {
            fail($conn, 'changed');
        }

        // Lock car
        $stmt = $conn->prepare(
            "SELECT car_id, status
             FROM cars
             WHERE car_id = ?
             FOR UPDATE"
        );

        $stmt->execute([$reservation['car_id']]);

        $car = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$car) {
            fail($conn, 'car');
        }

        // Check availability and overlapping reservations
        if ($newStatus === 'confirmed' ||
            $newStatus === 'active') {

            if ($car['status'] !== 'available') {
                fail($conn, 'unavailable');
            }

            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM reservations
                 WHERE car_id = ?
                 AND reservation_id <> ?
                 AND status IN ('confirmed', 'active')
                 AND start_date < ?
                 AND end_date > ?"
            );

            $stmt->execute([
                $reservation['car_id'],
                $reservationId,
                $reservation['end_date'],
                $reservation['start_date']
            ]);

            if ((int)$stmt->fetchColumn() > 0) {
                fail($conn, 'overlap');
            }
        }

        // =========================
        // PICK UP CAR
        // =========================

        if ($newStatus === 'active') {

            $today = date('Y-m-d');

            if ($today < $reservation['start_date'] ||
                $today >= $reservation['end_date']) {
                fail($conn, 'pickup_date');
            }

            // Prevent multiple active rentals
            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM reservations
                 WHERE car_id = ?
                 AND reservation_id <> ?
                 AND status = 'active'"
            );

            $stmt->execute([
                $reservation['car_id'],
                $reservationId
            ]);

            if ((int)$stmt->fetchColumn() > 0) {
                fail($conn, 'unavailable');
            }

            // Create rental record
            $stmt = $conn->prepare(
                "INSERT INTO rental_records
                 (reservation_id, actual_pickup)
                 VALUES (?, ?)"
            );

            $stmt->execute([
                $reservationId,
                date('Y-m-d H:i:s')
            ]);

            // Change car status to rented
            $stmt = $conn->prepare(
                "UPDATE cars
                 SET status = 'rented'
                 WHERE car_id = ?
                 AND status = 'available'"
            );

            $stmt->execute([
                $reservation['car_id']
            ]);

            if ($stmt->rowCount() !== 1) {
                fail($conn, 'unavailable');
            }
        }

        // =========================
        // RETURN CAR
        // =========================

        if ($newStatus === 'completed') {

            if ($car['status'] !== 'rented') {
                fail($conn, 'not_rented');
            }

            // Get rental record
            $stmt = $conn->prepare(
                "SELECT rental_id, actual_pickup, actual_return
                 FROM rental_records
                 WHERE reservation_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$reservationId]);

            $rental = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$rental ||
                empty($rental['actual_pickup']) ||
                $rental['actual_return'] !== null) {
                fail($conn, 'invalid_return');
            }

            $returnTime = date('Y-m-d H:i:s');

            if ($returnTime < $rental['actual_pickup']) {
                fail($conn, 'invalid_return');
            }

            // Save actual return date
            $stmt = $conn->prepare(
                "UPDATE rental_records
                 SET actual_return = ?
                 WHERE reservation_id = ?
                 AND actual_return IS NULL"
            );

            $stmt->execute([
                $returnTime,
                $reservationId
            ]);

            if ($stmt->rowCount() !== 1) {
                fail($conn, 'invalid_return');
            }

            // Make car available again
            $stmt = $conn->prepare(
                "UPDATE cars
                 SET status = 'available'
                 WHERE car_id = ?
                 AND status = 'rented'"
            );

            $stmt->execute([
                $reservation['car_id']
            ]);

            if ($stmt->rowCount() !== 1) {
                fail($conn, 'not_rented');
            }
        }

        // Update reservation status
        $stmt = $conn->prepare(
            "UPDATE reservations
             SET status = ?
             WHERE reservation_id = ?
             AND status = ?"
        );

        $stmt->execute([
            $newStatus,
            $reservationId,
            $requiredStatus
        ]);

        if ($stmt->rowCount() !== 1) {
            fail($conn, 'changed');
        }

        $conn->commit();

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));

        header('Location: reservations.php?updated=1');
        exit;

    } catch (PDOException $exception) {

        error_log(
            'Reservation update error: ' .
            $exception->getMessage()
        );

        fail($conn, 'database');
    }
}

// Get all reservations
$reservations = $conn->query(
    "SELECT
        r.reservation_id,
        r.start_date,
        r.end_date,
        r.total_price,
        r.status,
        r.created_at,
        c.full_name,
        c.email,
        car.brand,
        car.model,
        car.plate_number,
        rr.actual_pickup,
        rr.actual_return

     FROM reservations r

     JOIN customers c
     ON r.customer_id = c.customer_id

     JOIN cars car
     ON r.car_id = car.car_id

     LEFT JOIN rental_records rr
     ON r.reservation_id = rr.reservation_id

     ORDER BY r.created_at DESC"

)->fetchAll(PDO::FETCH_ASSOC);

// Error messages
$errorMessages = [

    'security' =>
        'Security validation failed. Please try again.',

    'invalid' =>
        'Invalid reservation information.',

    'changed' =>
        'This reservation has already been processed.',

    'car' =>
        'The associated car could not be found.',

    'unavailable' =>
        'This car is not currently available.',

    'overlap' =>
        'This car has an overlapping reservation.',

    'pickup_date' =>
        'Pickup is only allowed during the reservation period.',

    'not_rented' =>
        'This car is not currently rented.',

    'invalid_return' =>
        'Invalid rental record or car already returned.',

    'database' =>
        'A database error occurred. Please try again.'
];

$errorCode = $_GET['error'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Reservations | DriveEase</title>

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
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        h1 {
            color: #ff6571;
            margin-bottom: 10px;
        }

        .subtitle,
        .no-action {
            color: #a1a1aa;
        }

        .back-btn,
        button {
            background: #ff6571;
            color: #09090b;
            border: 0;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .back-btn {
            display: inline-block;
            text-decoration: none;
            padding: 12px 18px;
        }

        button {
            padding: 9px 12px;
            margin-top: 5px;
        }

        button:hover,
        .back-btn:hover {
            background: #e52535;
        }

        .return-btn {
            background: #298b55;
            color: white;
        }

        .return-btn:hover {
            background: #37a969;
        }

        .message {
            padding: 15px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success,
        .confirmed {
            background: #183c2a;
            color: #8df0b0;
        }

        .error,
        .cancelled {
            background: #492222;
            color: #ffaaaa;
        }

        .table-container {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1200px;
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

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .pending {
            background: #49391f;
            color: #ffd27a;
        }

        .active {
            background: #3f3f46;
            color: #9ed9ff;
        }

        .completed {
            background: #174638;
            color: #9fffd4;
        }

        .other {
            background: #3f3f46;
            color: #ddd;
        }

        select {
            padding: 9px;
            background: #09090b;
            color: #fafafa;
            border: 1px solid #353538;
            border-radius: 6px;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #a1a1aa;
        }

        .price {
            color: #ff6571;
            font-weight: bold;
            white-space: nowrap;
        }

        .customer-email,
        .rental-date {
            color: #a1a1aa;
            font-size: 12px;
            margin-top: 5px;
        }

        .no-action {
            font-size: 13px;
        }

        @media (max-width: 600px) {

            body {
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

            <h1>Manage Reservations</h1>

            <p class="subtitle">
                View customer bookings and manage
                reservation status.
            </p>

        </div>

        <a href="dashboard.php" class="back-btn">
            Back to Dashboard
        </a>

    </div>

    <!-- Success Message -->

    <?php if (isset($_GET['updated'])): ?>

        <div class="message success">

            Reservation status updated successfully.

        </div>

    <?php endif; ?>

    <!-- Error Message -->

    <?php if (isset($_GET['error'])): ?>

        <div class="message error">

            <?= e(
                is_string($errorCode)
                ? ($errorMessages[$errorCode]
                    ?? 'Unable to update reservation.')
                : 'Invalid request.'
            ) ?>

        </div>

    <?php endif; ?>

    <!-- Reservations Table -->

    <div class="table-container">

        <table>

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Customer</th>
                    <th>Car</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Total Price</th>
                    <th>Rental Details</th>
                    <th>Status</th>
                    <th>Action</th>

                </tr>

            </thead>

            <tbody>

            <?php foreach ($reservations as $reservation): ?>

                <?php

                $status = strtolower($reservation['status']);

                $statusClass = in_array(
                    $status,
                    [
                        'pending',
                        'confirmed',
                        'cancelled',
                        'active',
                        'completed'
                    ],
                    true
                ) ? $status : 'other';

                ?>

                <tr>

                    <td>
                        #<?= (int)$reservation['reservation_id'] ?>
                    </td>

                    <td>

                        <?= e($reservation['full_name']) ?>

                        <div class="customer-email">

                            <?= e($reservation['email']) ?>

                        </div>

                    </td>

                    <td>

                        <?= e(
                            $reservation['brand'] . ' ' .
                            $reservation['model']
                        ) ?>

                        <div class="customer-email">

                            <?= e($reservation['plate_number']) ?>

                        </div>

                    </td>

                    <td>
                        <?= e($reservation['start_date']) ?>
                    </td>

                    <td>
                        <?= e($reservation['end_date']) ?>
                    </td>

                    <td class="price">

                        <?= number_format(
                            (float)$reservation['total_price'],
                            2
                        ) ?>

                        EGP

                    </td>

                    <!-- Rental Details -->

                    <td>

                        <div class="rental-date">

                            <strong>Pickup:</strong>

                            <?= e(
                                $reservation['actual_pickup']
                                ?? 'Not picked up'
                            ) ?>

                        </div>

                        <div class="rental-date">

                            <strong>Return:</strong>

                            <?= e(
                                $reservation['actual_return']
                                ?? 'Not returned'
                            ) ?>

                        </div>

                    </td>

                    <td>

                        <span class="status <?= e($statusClass) ?>">

                            <?= e($status) ?>

                        </span>

                    </td>

                    <!-- Reservation Actions -->

                    <td>

                        <?php if (in_array(
                            $status,
                            ['pending', 'confirmed', 'active'],
                            true
                        )): ?>

                            <form method="POST"
                                  action="reservations.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_token']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="reservation_id"
                                    value="<?= (int)$reservation['reservation_id'] ?>"
                                >

                                <?php if ($status === 'pending'): ?>

                                    <select name="status" required>

                                        <option value="confirmed">
                                            Confirm
                                        </option>

                                        <option value="cancelled">
                                            Cancel
                                        </option>

                                    </select>

                                    <br>

                                    <button type="submit">
                                        Update
                                    </button>

                                <?php elseif ($status === 'confirmed'): ?>

                                    <input
                                        type="hidden"
                                        name="status"
                                        value="active"
                                    >

                                    <button type="submit">
                                        Pick Up
                                    </button>

                                <?php elseif ($status === 'active'): ?>

                                    <input
                                        type="hidden"
                                        name="status"
                                        value="completed"
                                    >

                                    <button
                                        type="submit"
                                        class="return-btn"
                                        onclick="return confirm('Are you sure you want to return this car?');"
                                    >

                                        Return

                                    </button>

                                <?php endif; ?>

                            </form>

                        <?php else: ?>

                            <span class="no-action">

                                No action available

                            </span>

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            <?php if (!$reservations): ?>

                <tr>

                    <td colspan="9" class="empty">

                        No reservations found.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>
