<?php

session_start();

require_once '../config/database.php';

$error = '';

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Check CSRF token
    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $submitted_token)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } else {

        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!is_string($email) || !is_string($password)) {

            $error = 'Invalid email or password.';

        } else {

            $email = trim($email);

            if ($email === '' || $password === '') {

                $error = 'Please enter your email and password.';

            } elseif (
                strlen($email) > 255 ||
                strlen($password) > 4096 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {

                $error = 'Invalid email or password.';

            } else {

                try {

                    $stmt = $conn->prepare(
                        "SELECT customer_id, full_name, email, password
                         FROM customers
                         WHERE email = :email
                         LIMIT 1"
                    );

                    $stmt->execute([
                        'email' => $email
                    ]);

                    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (
                        $customer &&
                        password_verify($password, $customer['password'])
                    ) {

                        // Regenerate session ID after successful login
                        session_regenerate_id(true);

                        // Store customer information in session
                        $_SESSION['customer_id'] = $customer['customer_id'];
                        $_SESSION['customer_name'] = $customer['full_name'];

                        // Generate a new CSRF token
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        // Redirect to customer dashboard
                        header('Location: ../customer/dashboard.php');
                        exit;

                    } else {

                        $error = 'Invalid email or password.';

                    }

                } catch (PDOException $e) {

                    // Log technical details without exposing them to the user
                    error_log('Login error: ' . $e->getMessage());

                    $error = 'Something went wrong. Please try again.';

                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | DriveEase</title>

    <link rel="stylesheet" href="../css/style.css?v=20261208033320">

    <style>
        body {
            min-height: 100vh;
            margin: 0;
            background: #09090b !important;
            color: #fafafa;
            font-family: Arial, sans-serif;
        }

        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 20px;
            box-sizing: border-box;
        }

        .login-card {
            width: 100%;
            max-width: 450px;
            padding: 40px;
            box-sizing: border-box;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.3);
        }

        .login-logo {
            display: block;
            margin-bottom: 30px;
            color: #fafafa;
            font-size: 32px;
            font-weight: bold;
            text-align: center;
            text-decoration: none;
        }

        .login-logo span {
            color: #ff6571;
        }

        .login-card h2 {
            margin: 0 0 12px;
            color: #fafafa;
            font-size: 28px;
            text-align: center;
        }

        .login-description {
            margin-bottom: 30px;
            color: #a1a1aa;
            line-height: 1.6;
            text-align: center;
        }

        .login-form label {
            display: block;
            margin: 20px 0 8px;
            color: #fafafa;
            font-size: 14px;
        }

        .login-form input {
            display: block;
            width: 100%;
            padding: 14px;
            box-sizing: border-box;
            color: #fafafa;
            background: #18181b;
            border: 1px solid #3f3f46;
            border-radius: 8px;
            outline: none;
            font-size: 15px;
        }

        .login-form input:focus {
            border-color: #ff6571;
        }

        .login-button {
            display: block;
            width: 100%;
            margin-top: 28px;
            padding: 14px;
            box-sizing: border-box;
            color: #09090b;
            background: #ff6571;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: background 0.2s;
        }

        .login-button:hover {
            background: #e52535;
        }

        .login-error {
            margin-bottom: 20px;
            padding: 13px;
            color: #ffb4b4;
            background: #482626;
            border: 1px solid #703838;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.5;
        }

        .login-footer {
            margin-top: 25px;
            color: #a1a1aa;
            font-size: 14px;
            text-align: center;
        }

        .login-footer a,
        .back-home {
            color: #ff6571;
            text-decoration: none;
        }

        .login-footer a:hover,
        .back-home:hover {
            text-decoration: underline;
        }

        .back-home {
            display: block;
            margin-top: 25px;
            text-align: center;
            font-size: 14px;
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 28px 22px;
            }

            .login-card h2 {
                font-size: 24px;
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

<main class="login-page">

    <div class="login-card">

        <a href="../index.php" class="login-logo">
            Drive<span>Ease</span>
        </a>

        <h2>Welcome Back</h2>

        <p class="login-description">
            Sign in to your account and continue your journey.
        </p>

        <?php if ($error !== ''): ?>

            <div class="login-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="" class="login-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email"
                value="<?= htmlspecialchars(
                    $_POST['email'] ?? '',
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
                maxlength="255"
                autocomplete="email"
                required
            >

            <label for="password">Password</label>

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter your password"
                maxlength="4096"
                autocomplete="current-password"
                required
            >

            <button type="submit" class="login-button">
                Login to Your Account
            </button>

        </form>

        <div class="login-footer">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </div>

        <a href="../index.php" class="back-home">
            &larr; Back to Home
        </a>

    </div>

</main>

</body>
</html>