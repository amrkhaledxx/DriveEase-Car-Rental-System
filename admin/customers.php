<?php

session_start();

require_once "admin_auth.php";
require_once "../config/database.php";

// Search customers
$search = trim($_GET["search"] ?? "");

// Get customers
try {
    $sql = "SELECT
                customer_id,
                full_name,
                email,
                phone,
                driver_license
            FROM customers";

    if ($search !== "") {
        $sql .= " WHERE full_name LIKE :search
                  OR email LIKE :search
                  OR phone LIKE :search";
    }

    $sql .= " ORDER BY customer_id DESC";

    $stmt = $conn->prepare($sql);

    if ($search !== "") {
        $stmt->bindValue(
            ":search",
            "%" . $search . "%",
            PDO::PARAM_STR
        );
    }

    $stmt->execute();

    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Count all registered customers
    $countStmt = $conn->query(
        "SELECT COUNT(*) FROM customers"
    );

    $totalCustomers = (int) $countStmt->fetchColumn();

} catch (PDOException $e) {

    error_log("Customers page error: " . $e->getMessage());

    http_response_code(500);

    exit(
        "Something went wrong while loading customers. Please try again later."
    );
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

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Customers | DriveEase</title>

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
            max-width: 1250px;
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

        .subtitle {
            color: #a1a1aa;
            line-height: 1.6;
        }

        .back-btn {
            display: inline-block;
            background: #ff6571;
            color: #09090b;
            padding: 12px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
            transition: 0.2s;
        }

        .back-btn:hover {
            background: #e52535;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            padding: 25px;
        }

        .stat-card p {
            color: #a1a1aa;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            color: #ff6571;
            font-size: 30px;
        }

        .card {
            background: #18181b;
            border: 1px solid #353538;
            border-radius: 12px;
            padding: 25px;
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .card-header h2 {
            color: #ff6571;
        }

        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .search-form input {
            width: 280px;
            max-width: 100%;
            padding: 12px;
            background: #09090b;
            color: #fafafa;
            border: 1px solid #353538;
            border-radius: 7px;
            outline: none;
        }

        .search-form input:focus {
            border-color: #ff6571;
        }

        .search-form button {
            padding: 12px 18px;
            background: #ff6571;
            color: #09090b;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .search-form button:hover {
            background: #e52535;
        }

        .clear-btn {
            display: inline-block;
            padding: 12px 15px;
            color: #fafafa;
            text-decoration: none;
            border: 1px solid #353538;
            border-radius: 7px;
        }

        .clear-btn:hover {
            background: #27272a;
        }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
        }

        th,
        td {
            text-align: left;
            padding: 16px 12px;
            border-bottom: 1px solid #353538;
        }

        th {
            background: #27272a;
            color: #ff6571;
        }

        td {
            color: #fafafa;
        }

        tbody tr:hover {
            background: #27272a;
        }

        .customer-id {
            color: #ff6571;
            font-weight: bold;
        }

        .email {
            color: #a1a1aa;
            font-size: 13px;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #a1a1aa;
        }

        .results {
            color: #a1a1aa;
            margin-bottom: 15px;
            font-size: 14px;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .card {
                padding: 15px;
            }

            .search-form {
                width: 100%;
            }

            .search-form input {
                width: 100%;
                flex: 1;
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
            <h1>Manage Customers</h1>

            <p class="subtitle">
                View registered customers and search their information.
            </p>
        </div>

        <a href="dashboard.php" class="back-btn">
            Back to Dashboard
        </a>

    </div>

    <div class="stats">

        <div class="stat-card">
            <p>Total Registered Customers</p>

            <h2>
                <?= $totalCustomers ?>
            </h2>
        </div>

        <div class="stat-card">
            <p>Search Results</p>

            <h2>
                <?= count($customers) ?>
            </h2>
        </div>

    </div>

    <div class="card">

        <div class="card-header">

            <h2>All Customers</h2>

            <form
                method="GET"
                action="customers.php"
                class="search-form"
            >

                <input
                    type="text"
                    name="search"
                    placeholder="Search name, email, or phone..."
                    value="<?= e($search) ?>"
                    maxlength="100"
                >

                <button type="submit">
                    Search
                </button>

                <?php if ($search !== ""): ?>

                    <a href="customers.php" class="clear-btn">
                        Clear
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <p class="results">
            Showing <?= count($customers) ?> customer(s).
        </p>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Driver License</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($customers)): ?>

                    <?php foreach ($customers as $customer): ?>

                        <tr>

                            <td class="customer-id">
                                #<?= (int) $customer["customer_id"] ?>
                            </td>

                            <td>
                                <?= e($customer["full_name"]) ?>
                            </td>

                            <td class="email">
                                <?= e($customer["email"]) ?>
                            </td>

                            <td>
                                <?= e(
                                    $customer["phone"] ?: "Not provided"
                                ) ?>
                            </td>

                            <td>
                                <?= e(
                                    $customer["driver_license"] ?: "Not provided"
                                ) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No customers found.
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