
<?php

session_start();

date_default_timezone_set('Africa/Cairo');

require_once __DIR__ . '/../config/database.php';

$error = '';
$success = '';

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// Escape HTML
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Read input safely
function postText($key) {

    $value = $_POST[$key] ?? '';

    return is_string($value)
        ? trim($value)
        : '';
}

// Validate UTF-8 text length
function validLength($value, $max) {

    $length = preg_match_all('/./us', $value);

    return $length !== false &&
           $length <= $max;
}

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

$full_name = postText('full_name');
$email = postText('email');
$phone = postText('phone');
$driver_license = postText('driver_license');

// Handle registration
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = $_POST['csrf_token'] ?? '';
    $password = $_POST['password'] ?? '';

    $validInput = true;

    foreach ([
        'full_name',
        'email',
        'password',
        'phone',
        'driver_license'
    ] as $field) {

        if (!is_string($_POST[$field] ?? '')) {
            $validInput = false;
        }
    }

    // Validate CSRF token
    if (
        !is_string($submitted_token) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $submitted_token
        )
    ) {

        $error = 'Invalid request. Please refresh the page and try again.';

    } elseif (!$validInput) {

        $error = 'Invalid input.';

    } elseif (
        $full_name === '' ||
        $email === '' ||
        $password === ''
    ) {

        $error = 'Please fill in all required fields.';

    } elseif (
        !validLength($full_name, 100) ||
        !validLength($email, 100) ||
        !validLength($phone, 20) ||
        !validLength($driver_license, 50)
    ) {

        $error = 'One or more fields exceed the allowed length.';

    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {

        $error = 'Please enter a valid email address.';

    } elseif (
        preg_match_all('/./us', $password) < 8
    ) {

        $error = 'Password must be at least 8 characters.';

    } elseif (
        strlen($password) > 72 ||
        strpos($password, "\0") !== false
    ) {

        $error = 'Password must not exceed 72 bytes or contain null characters.';

    } elseif (
        $phone !== '' &&
        !preg_match(
            '/^[0-9+(). -]+$/D',
            $phone
        )
    ) {

        $error = 'Please enter a valid phone number.';

    } elseif (
        $phone !== '' &&
        strlen(preg_replace('/\D/', '', $phone)) < 7
    ) {

        $error = 'Phone number must contain at least 7 digits.';

    } else {

        try {

            // Check duplicate email
            $stmt = $conn->prepare(
                "SELECT customer_id
                 FROM customers
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);

            if ($stmt->fetchColumn()) {

                $error = 'This email is already registered.';

            } else {

                // Check duplicate driver license
                if ($driver_license !== '') {

                    $stmt = $conn->prepare(
                        "SELECT customer_id
                         FROM customers
                         WHERE driver_license = ?
                         LIMIT 1"
                    );

                    $stmt->execute([
                        $driver_license
                    ]);

                    if ($stmt->fetchColumn()) {

                        $error = 'This driver license is already registered.';
                    }
                }

                // Create customer account
                if ($error === '') {

                    $hashedPassword = password_hash(
                        $password,
                        PASSWORD_BCRYPT
                    );

                    $stmt = $conn->prepare(
                        "INSERT INTO customers
                        (
                            full_name,
                            email,
                            password,
                            phone,
                            driver_license
                        )
                        VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([

                        $full_name,

                        $email,

                        $hashedPassword,

                        $phone !== ''
                            ? $phone
                            : null,

                        $driver_license !== ''
                            ? $driver_license
                            : null

                    ]);

                    $success = 'Account created successfully! You can now log in.';

                    // Generate new CSRF token
                    $_SESSION['csrf_token'] =
                        bin2hex(random_bytes(32));

                    // Clear form values
                    $full_name = '';
                    $email = '';
                    $phone = '';
                    $driver_license = '';
                }
            }

        } catch (PDOException $exception) {

            if (
                (int)($exception->errorInfo[1] ?? 0)
                === 1062
            ) {

                $error = 'Email or driver license already exists.';

            } else {

                error_log(
                    'Registration error: ' .
                    $exception->getMessage()
                );

                $error = 'Something went wrong. Please try again.';
            }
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

    <title>Create Account | DriveEase</title>

    <link rel="stylesheet" href="../css/style.css?v=20261208033320">

    <style>

        body {
            min-height: 100vh;
            background: #09090b !important;
            color: #fafafa;
            font-family: Arial, sans-serif;
        }

        .register-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
            box-sizing: border-box;
        }

        .register-card {
            width: 100%;
            max-width: 480px;
            padding: 38px;
            box-sizing: border-box;
            background: #27272a;
            border: 1px solid #353538;
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(0, 0, 0,.3);
        }

        .register-logo {
            display: block;
            margin-bottom: 28px;
            color: #fafafa;
            font-size: 30px;
            font-weight: bold;
            text-align: center;
            text-decoration: none;
        }

        .register-logo span {
            color: #ff6571;
        }

        .register-card h2 {
            margin: 0 0 10px;
            color: #fafafa;
            font-size: 28px;
            text-align: center;
        }

        .register-description {
            margin-bottom: 28px;
            color: #a1a1aa;
            line-height: 1.6;
            text-align: center;
        }

        .register-form label {
            display: block;
            margin: 17px 0 8px;
            color: #fafafa;
            font-size: 14px;
        }

        .register-form input {
            display: block;
            width: 100%;
            padding: 13px 14px;
            box-sizing: border-box;
            color: #fafafa;
            background: #18181b;
            border: 1px solid #3f3f46;
            border-radius: 8px;
            outline: none;
            font-size: 15px;
            transition: border-color 0.2s;
        }

        .register-form input:focus {
            border-color: #ff6571;
        }

        .register-button {
            display: block;
            width: 100%;
            margin-top: 25px;
            padding: 14px;
            box-sizing: border-box;
            color: #09090b;
            background: #ff6571;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: bold;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.2s;
        }

        .register-button:hover {
            background: #e52535;
        }

        .register-message {
            margin-bottom: 20px;
            padding: 13px;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.5;
        }

        .register-error {
            color: #ffb4b4;
            background: #482626;
            border: 1px solid #703838;
        }

        .register-success {
            color: #b4ffd0;
            background: #1c4230;
            border: 1px solid #2c6547;
        }

        .register-footer {
            margin-top: 24px;
            color: #a1a1aa;
            font-size: 14px;
            text-align: center;
        }

        .register-footer a,
        .back-home {
            color: #ff6571;
            text-decoration: none;
        }

        .register-footer a:hover,
        .back-home:hover {
            text-decoration: underline;
        }

        .back-home {
            display: block;
            margin-top: 24px;
            text-align: center;
            font-size: 14px;
        }

        @media (max-width: 480px) {

            .register-card {
                padding: 25px 20px;
            }

            .register-card h2 {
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

<main class="register-page">

    <div class="register-card">

        <a href="../index.php" class="register-logo">

            Drive<span>Ease</span>

        </a>

        <h2>Create Account</h2>

        <p class="register-description">

            Join DriveEase and start your next journey.

        </p>

        <!-- Error Message -->

        <?php if ($error !== ''): ?>

            <div class="register-message register-error"
                 role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- Success Message -->

        <?php if ($success !== ''): ?>

            <div class="register-message register-success"
                 role="status">

                <?= e($success) ?>

            </div>

            <a href="login.php" class="register-button">

                Go to Login

            </a>

        <?php else: ?>

            <!-- Registration Form -->

            <form method="POST"
                  action="register.php"
                  class="register-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <!-- Full Name -->

                <label for="full_name">

                    Full Name *

                </label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter your full name"
                    value="<?= e($full_name) ?>"
                    maxlength="100"
                    autocomplete="name"
                    required
                >

                <!-- Email -->

                <label for="email">

                    Email Address *

                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?= e($email) ?>"
                    maxlength="100"
                    autocomplete="email"
                    required
                >

                <!-- Password -->

                <label for="password">

                    Password *

                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 8 characters"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

                <!-- Phone Number -->

                <label for="phone">

                    Phone Number

                </label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    placeholder="Enter your phone number"
                    value="<?= e($phone) ?>"
                    maxlength="20"
                    autocomplete="tel"
                >

                <!-- Driver License -->

                <label for="driver_license">

                    Driver License

                </label>

                <input
                    type="text"
                    id="driver_license"
                    name="driver_license"
                    placeholder="Enter your license number"
                    value="<?= e($driver_license) ?>"
                    maxlength="50"
                >

                <!-- Register Button -->

                <button
                    type="submit"
                    class="register-button"
                >

                    Create Account

                </button>

            </form>

            <div class="register-footer">

                Already have an account?

                <a href="login.php">

                    Login here

                </a>

            </div>

        <?php endif; ?>

        <a href="../index.php" class="back-home">

            &larr; Back to Home

        </a>

    </div>

</main>

</body>
</html>
