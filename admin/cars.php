
<?php

session_start();

require_once __DIR__ . "/admin_auth.php";
require_once __DIR__ . "/../config/database.php";

date_default_timezone_set("Africa/Cairo");

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

// CSRF Protection

if (empty($_SESSION["csrf_token"])) {

    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

// Escape HTML

function e($value) {

    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Read POST values safely

function postText($key) {

    $value = $_POST[$key] ?? "";

    return is_string($value)
        ? trim($value)
        : "";
}

// Redirect with message

function redirectCar($code) {

    header("Location: cars.php?result=" . $code);
    exit;
}

// Handle form submissions

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        redirectCar("security");
    }

    $action = postText("action");

    // ==========================================
    // ADD NEW CAR
    // ==========================================

    if ($action === "add") {

        $brand = postText("brand");

        $model = postText("model");

        $plate = postText("plate_number");

        $color = postText("color");

        $type = postText("car_type");

        $price = postText("daily_price");

        $year = filter_input(
            INPUT_POST,
            "manufacture_year",
            FILTER_VALIDATE_INT
        );

        $office = filter_input(
            INPUT_POST,
            "office_id",
            FILTER_VALIDATE_INT
        );

        $allowedTypes = [
            "Sedan",
            "SUV",
            "Hatchback",
            "Coupe",
            "Luxury"
        ];

        // Validate car information

        if (
            $brand === "" ||
            mb_strlen($brand) > 50 ||

            $model === "" ||
            mb_strlen($model) > 50 ||

            !$year ||
            $year < 1900 ||
            $year > ((int)date("Y") + 1) ||

            $plate === "" ||
            mb_strlen($plate) > 20 ||

            $color === "" ||
            mb_strlen($color) > 30 ||

            !in_array($type, $allowedTypes, true) ||

            !preg_match(
                '/^\d{1,8}(\.\d{1,2})?$/D',
                $price
            ) ||

            (float)$price < 1 ||

            !$office ||
            $office < 1
        ) {

            redirectCar("invalid");
        }

        try {

            // Check office

            $stmt = $conn->prepare(
                "SELECT office_id
                 FROM offices
                 WHERE office_id = ?"
            );

            $stmt->execute([$office]);

            if (!$stmt->fetchColumn()) {

                redirectCar("office");
            }

            // Check duplicate plate number

            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM cars
                 WHERE plate_number = ?"
            );

            $stmt->execute([$plate]);

            if ((int)$stmt->fetchColumn() > 0) {

                redirectCar("duplicate");
            }

            // DRIVEEASE_IMAGE_UPLOAD

$imageName = null;
$savedImagePath = null;

if (
    isset($_FILES['car_image']) &&
    $_FILES['car_image']['error'] !== UPLOAD_ERR_NO_FILE
) {

    $file = $_FILES['car_image'];

    if (
        $file['error'] !== UPLOAD_ERR_OK ||
        !is_string($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        redirectCar("image_upload_error");
    }

    $size = filesize($file['tmp_name']);

    if (
        $size === false ||
        $size < 1 ||
        $size > 5 * 1024 * 1024
    ) {
        redirectCar("image_size");
    }

    $allowedImages = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file($file['tmp_name']);

    $imageInfo = @getimagesize($file['tmp_name']);

    if (
        !isset($allowedImages[$mime]) ||
        $imageInfo === false ||
        ($imageInfo['mime'] ?? '') !== $mime ||
        $imageInfo[0] < 1 ||
        $imageInfo[1] < 1 ||
        $imageInfo[0] > 6000 ||
        $imageInfo[1] > 6000
    ) {
        redirectCar("image_invalid");
    }

    $uploadDirectory =
        __DIR__ . '/../images/cars/';

    if (!is_dir($uploadDirectory)) {
        redirectCar("image_upload_error");
    }

    $imageName =
        'car_' .
        bin2hex(random_bytes(16)) .
        '.' .
        $allowedImages[$mime];

    $destination =
        $uploadDirectory . $imageName;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $destination
    )) {
        redirectCar("image_upload_error");
    }

    $savedImagePath = $destination;
}

// Insert new car

            $stmt = $conn->prepare(
                "INSERT INTO cars
                 (
                     brand,
                     model,
                     manufacture_year,
                     plate_number,
                     color,
                     car_type,
                     daily_price,
                     status,
 office_id,
 image
 )

                 VALUES (
                     ?, ?, ?, ?, ?, ?, ?,
                     'available',
 ?, ?
 )"
            );

            $stmt->execute([
                $brand,
                $model,
                $year,
                $plate,
                $color,
                $type,
                $price,
$office,
$imageName
]);

            redirectCar("added");

        } catch (PDOException $exception) {

    if (
        isset($savedImagePath) &&
        is_file($savedImagePath)
    ) {
        @unlink($savedImagePath);
    }

    error_log($exception->getMessage());

            if (
                (int)($exception->errorInfo[1] ?? 0)
                === 1062
            ) {

                redirectCar("duplicate");
            }

            redirectCar("database");
        }
    }

    // ==========================================
    // UPDATE CAR STATUS
    // ==========================================

    elseif ($action === "status") {

        $carId = filter_input(
            INPUT_POST,
            "car_id",
            FILTER_VALIDATE_INT
        );

        $newStatus = postText("status");

        $allowedStatuses = [
            "available",
            "out_of_service"
        ];

        if (
            !$carId ||
            $carId < 1 ||
            !in_array(
                $newStatus,
                $allowedStatuses,
                true
            )
        ) {

            redirectCar("invalid");
        }

        try {

            $conn->beginTransaction();

            // Lock car during status update

            $stmt = $conn->prepare(
                "SELECT car_id, status
                 FROM cars
                 WHERE car_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$carId]);

            $car = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$car) {

                $conn->rollBack();

                redirectCar("not_found");
            }

            // Rented cars must be returned first

            if ($car["status"] === "rented") {

                $conn->rollBack();

                redirectCar("rented");
            }

            // Check active rentals

            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM reservations
                 WHERE car_id = ?
                 AND status = 'active'"
            );

            $stmt->execute([$carId]);

            if ((int)$stmt->fetchColumn() > 0) {

                $conn->rollBack();

                redirectCar("rented");
            }

            // Prevent taking a reserved car
            // out of service

            if ($newStatus === "out_of_service") {

                $stmt = $conn->prepare(
                    "SELECT COUNT(*)
                     FROM reservations
                     WHERE car_id = ?
                     AND status IN (
                         'pending',
                         'confirmed'
                     )
                     AND end_date > ?"
                );

                $stmt->execute([
                    $carId,
                    date("Y-m-d")
                ]);

                if ((int)$stmt->fetchColumn() > 0) {

                    $conn->rollBack();

                    redirectCar("reserved");
                }
            }

            // No change required

            if ($car["status"] === $newStatus) {

                $conn->commit();

                redirectCar("unchanged");
            }

            // Update car status

            $stmt = $conn->prepare(
                "UPDATE cars
                 SET status = ?
                 WHERE car_id = ?
                 AND status <> 'rented'"
            );

            $stmt->execute([
                $newStatus,
                $carId
            ]);

            if ($stmt->rowCount() !== 1) {

                $conn->rollBack();

                redirectCar("database");
            }

            // The database trigger automatically
            // records the status change.

            $conn->commit();

            redirectCar("updated");

        } catch (PDOException $exception) {

            if ($conn->inTransaction()) {

                $conn->rollBack();
            }

            error_log($exception->getMessage());

            redirectCar("database");
        }
    }

    // ==========================================
    // PREVENT PERMANENT DELETION
    // ==========================================

    
// DRIVEEASE_CHANGE_PHOTO

elseif ($action === "change_photo") {

    $carId = filter_input(
        INPUT_POST,
        "car_id",
        FILTER_VALIDATE_INT
    );

    if (!$carId || $carId < 1) {
        redirectCar("invalid");
    }

    $file = $_FILES["new_car_image"] ?? null;

    if (
        !is_array($file) ||
        ($file["error"] ?? null) !== UPLOAD_ERR_OK ||
        !is_string($file["tmp_name"] ?? null) ||
        !is_uploaded_file($file["tmp_name"])
    ) {
        redirectCar("image_upload_error");
    }

    $size = filesize($file["tmp_name"]);

    if (
        $size === false ||
        $size < 1 ||
        $size > 5 * 1024 * 1024
    ) {
        redirectCar("image_size");
    }

    $allowedImages = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file($file["tmp_name"]);

    $imageInfo = @getimagesize($file["tmp_name"]);

    if (
        !isset($allowedImages[$mime]) ||
        $imageInfo === false ||
        ($imageInfo["mime"] ?? "") !== $mime ||
        $imageInfo[0] < 1 ||
        $imageInfo[1] < 1 ||
        $imageInfo[0] > 6000 ||
        $imageInfo[1] > 6000
    ) {
        redirectCar("image_invalid");
    }

    $uploadDirectory =
        __DIR__ . "/../images/cars/";

    if (!is_dir($uploadDirectory)) {
        redirectCar("image_upload_error");
    }

    $newImage =
        "car_" .
        bin2hex(random_bytes(16)) .
        "." .
        $allowedImages[$mime];

    $destination =
        $uploadDirectory . $newImage;

    $saved = false;

    try {

        $conn->beginTransaction();

        $stmt = $conn->prepare(
            "SELECT car_id
             FROM cars
             WHERE car_id = ?
             FOR UPDATE"
        );

        $stmt->execute([$carId]);

        if (!$stmt->fetchColumn()) {

            $conn->rollBack();

            redirectCar("not_found");
        }

        if (!move_uploaded_file(
            $file["tmp_name"],
            $destination
        )) {

            $conn->rollBack();

            redirectCar("image_upload_error");
        }

        $saved = true;

        $stmt = $conn->prepare(
            "UPDATE cars
             SET image = ?
             WHERE car_id = ?"
        );

        $stmt->execute([
            $newImage,
            $carId
        ]);

        $conn->commit();

        redirectCar("photo_updated");

    } catch (PDOException $exception) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        if ($saved && is_file($destination)) {
            @unlink($destination);
        }

        error_log($exception->getMessage());

        redirectCar("database");
    }
}

elseif ($action === "delete") {

        redirectCar("delete_disabled");
    }

    else {

        redirectCar("invalid");
    }
}

// ==========================================
// GET OFFICES
// ==========================================

$offices = $conn->query(
    "SELECT office_id, office_name
     FROM offices
     ORDER BY office_id"
)->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// GET CARS
// ==========================================

$cars = $conn->query(
    "SELECT
         c.*,
         o.office_name

     FROM cars c

     LEFT JOIN offices o
     ON c.office_id = o.office_id

     ORDER BY c.car_id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// CAR STATISTICS
// ==========================================

$totalCars = count($cars);

$availableCars = 0;

$rentedCars = 0;

$outOfServiceCars = 0;

foreach ($cars as $car) {

    if ($car["status"] === "available") {

        $availableCars++;

    } elseif ($car["status"] === "rented") {

        $rentedCars++;

    } elseif ($car["status"] === "out_of_service") {

        $outOfServiceCars++;
    }
}

// ==========================================
// MESSAGES
// ==========================================

$messages = [

    "photo_updated" => [
        "success",
        "Car photo updated successfully."
    ],


    "image_invalid" => [
        "error",
        "Invalid image. Please upload JPG, PNG or WEBP."
    ],

    "image_size" => [
        "error",
        "Image size must not exceed 5 MB."
    ],

    "image_upload_error" => [
        "error",
        "Unable to upload image. Check file size and server settings."
    ],

    "added" => [
        "success",
        "Car added successfully."
    ],

    "updated" => [
        "success",
        "Car status updated successfully."
    ],

    "unchanged" => [
        "success",
        "The car already has this status."
    ],

    "security" => [
        "error",
        "Security verification failed."
    ],

    "invalid" => [
        "error",
        "Please enter valid information."
    ],

    "office" => [
        "error",
        "The selected office does not exist."
    ],

    "duplicate" => [
        "error",
        "This plate number is already registered."
    ],

    "not_found" => [
        "error",
        "Car not found."
    ],

    "rented" => [
        "error",
        "This car must be returned before changing its status."
    ],

    "reserved" => [
        "error",
        "This car has pending or confirmed reservations and cannot be taken out of service."
    ],

    "delete_disabled" => [
        "error",
        "Permanent deletion is disabled to preserve rental history."
    ],

    "database" => [
        "error",
        "A database error occurred. Please try again."
    ]
];

$result = $_GET["result"] ?? "";

$message = is_string($result)
    ? ($messages[$result] ?? null)
    : null;

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Cars | DriveEase</title>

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
            margin-bottom: 20px;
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
        }

        .stats {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(190px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card,
        .card {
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
            font-size: 30px;
        }

        .card {
            margin-bottom: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns:
                repeat(4, minmax(0, 1fr));
            gap: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #a1a1aa;
            font-size: 14px;
        }

        input,
        select {
            width: 100%;
            padding: 12px;
            background: #09090b;
            color: #fafafa;
            border: 1px solid #353538;
            border-radius: 7px;
            outline: none;
        }

        input:focus,
        select:focus {
            border-color: #ff6571;
        }

        button {
            padding: 11px 15px;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .add-btn,
        .small-btn {
            background: #ff6571;
            color: #09090b;
        }

        .add-btn {
            margin-top: 20px;
        }

        button:hover,
        .back-btn:hover {
            background: #e52535;
        }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 1150px;
            border-collapse: collapse;
        }

        th,
        td {
            text-align: left;
            padding: 15px 12px;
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
            white-space: nowrap;
        }

        .available {
            background: #183c2a;
            color: #8df0b0;
        }

        .rented {
            background: #49391f;
            color: #ffd27a;
        }

        .out_of_service {
            background: #492222;
            color: #ffaaaa;
        }

        .status-form {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-form select {
            min-width: 135px;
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

        .empty {
            text-align: center;
            padding: 30px;
            color: #a1a1aa;
        }

        .muted {
            color: #a1a1aa;
            font-size: 13px;
        }

        .price {
            color: #ff6571;
            font-weight: bold;
            white-space: nowrap;
        }

        .notice {
            color: #a1a1aa;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        @media (max-width: 950px) {

            .form-grid {
                grid-template-columns:
                    repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 550px) {

            body {
                padding: 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .card {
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

    <!-- HEADER -->

    <div class="header">

        <div>

            <h1>Manage Cars</h1>

            <p class="subtitle">

                Add cars, view the fleet,
                and manage vehicle availability.

            </p>

        </div>

        <a href="dashboard.php" class="back-btn">

            Back to Dashboard

        </a>

    </div>

    <!-- MESSAGES -->

    <?php if ($message): ?>

        <div class="message <?= e($message[0]) ?>">

            <?= e($message[1]) ?>

        </div>

    <?php endif; ?>

    <!-- CAR STATISTICS -->

    <div class="stats">

        <div class="stat-card">

            <h3>Total Cars</h3>

            <strong><?= $totalCars ?></strong>

        </div>

        <div class="stat-card">

            <h3>Available Cars</h3>

            <strong><?= $availableCars ?></strong>

        </div>

        <div class="stat-card">

            <h3>Rented Cars</h3>

            <strong><?= $rentedCars ?></strong>

        </div>

        <div class="stat-card">

            <h3>Out of Service</h3>

            <strong><?= $outOfServiceCars ?></strong>

        </div>

    </div>

    <!-- ADD NEW CAR -->

    <div class="card">

        <h2>Add New Car</h2>

        <form method="POST" action="cars.php" enctype="multipart/form-data">

            <input
                type="hidden"
                name="action"
                value="add"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <div class="form-grid">

                <!-- BRAND -->

                <div class="form-group">

                    <label for="brand">Brand</label>

                    <input
                        type="text"
                        id="brand"
                        name="brand"
                        maxlength="50"
                        required
                    >

                </div>

                <!-- MODEL -->

                <div class="form-group">

                    <label for="model">Model</label>

                    <input
                        type="text"
                        id="model"
                        name="model"
                        maxlength="50"
                        required
                    >

                </div>

                <!-- YEAR -->

                <div class="form-group">

                    <label for="manufacture_year">

                        Manufacture Year

                    </label>

                    <input
                        type="number"
                        id="manufacture_year"
                        name="manufacture_year"
                        min="1900"
                        max="<?= (int)date("Y") + 1 ?>"
                        step="1"
                        required
                    >

                </div>

                <!-- PLATE NUMBER -->

                <div class="form-group">

                    <label for="plate_number">

                        Plate Number

                    </label>

                    <input
                        type="text"
                        id="plate_number"
                        name="plate_number"
                        maxlength="20"
                        required
                    >

                </div>

                <!-- COLOR -->

                <div class="form-group">

                    <label for="color">Color</label>

                    <input
                        type="text"
                        id="color"
                        name="color"
                        maxlength="30"
                        required
                    >

                </div>

                <!-- CAR TYPE -->

                <div class="form-group">

                    <label for="car_type">

                        Car Type

                    </label>

                    <select
                        id="car_type"
                        name="car_type"
                        required
                    >

                        <option value="">
                            Choose Type
                        </option>

                        <option value="Sedan">
                            Sedan
                        </option>

                        <option value="SUV">
                            SUV
                        </option>

                        <option value="Hatchback">
                            Hatchback
                        </option>

                        <option value="Coupe">
                            Coupe
                        </option>

                        <option value="Luxury">
                            Luxury
                        </option>

                    </select>

                </div>

                <!-- DAILY PRICE -->

                <div class="form-group">

                    <label for="daily_price">

                        Daily Price (EGP)

                    </label>

                    <input
                        type="number"
                        id="daily_price"
                        name="daily_price"
                        min="1"
                        max="99999999.99"
                        step="0.01"
                        required
                    >

                </div>

                <!-- OFFICE -->

                <div class="form-group">

                    <label for="office_id">

                        Office

                    </label>

                    <select
                        id="office_id"
                        name="office_id"
                        required
                    >

                        <option value="">

                            Choose Office

                        </option>

                        <?php foreach ($offices as $office): ?>

                            <option value="<?= (int)$office["office_id"] ?>">

                                <?= e($office["office_name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

            <div class="form-group" style="margin-top:20px;">

    <label for="car_image">
        Upload Car Image (Optional)
    </label>

    <input
        type="file"
        name="car_image"
        id="car_image"
        accept="image/jpeg,image/png,image/webp"
        style="
            background:#141521;
            border:1px solid #59436a;
            border-radius:12px;
            padding:15px;
            color:#f5efff;
        "
    >

    <p style="
        color:#b8aec8;
        font-size:13px;
        margin-top:8px;
    ">
        JPG, JPEG, PNG, WEBP - Maximum 5 MB
    </p>

</div>

<button type="submit" class="add-btn">

                Add Car

            </button>

        </form>

    </div>

    <!-- ALL CARS -->

    <div class="card">

        <h2>All Cars</h2>

        <p class="notice">

            Cars are retained to preserve reservation
            and status history. Use Out of Service
            to remove a vehicle from available rentals.

        </p>

        <div class="table-container">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>
<th>Photo</th>
                        <th>Car</th>
                        <th>Year</th>
                        <th>Plate</th>
                        <th>Color</th>
                        <th>Type</th>
                        <th>Daily Price</th>
                        <th>Office</th>
                        <th>Status</th>
                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($cars as $car): ?>

                    <?php

                    $status = $car["status"] ?? "";

                    $statusClass = in_array(
                        $status,
                        [
                            "available",
                            "rented",
                            "out_of_service"
                        ],
                        true
                    ) ? $status : "";

                    ?>

                    <tr>

                        <td>

                            <?= (int)$car["car_id"] ?>

                        </td>
<td>

    <?php
    $image = $car['image'] ?? '';

    $validImage = is_string($image) &&
        preg_match(
            '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/iD',
            $image
        ) &&
        is_file(
            __DIR__ . '/../images/cars/' . $image
        );
    ?>

    <div class="admin-car-photo"
         style="
            width:130px;
            height:85px;
            overflow:hidden;
            border-radius:12px;
            border:1px solid #59436a;
            background:#201b2c;
            display:flex;
            align-items:center;
            justify-content:center;
         ">

        <?php if ($validImage): ?>

            <img
                src="<?= e('../images/cars/' . $image) ?>"
                alt="<?= e($car['brand'] . ' ' . $car['model']) ?>"
                loading="lazy"
                style="
                    width:100%;
                    height:100%;
                    object-fit:cover;
                    display:block;
                "
            >

        <?php else: ?>

            <span style="color:#b8aec8;font-size:13px;">
                No photo
            </span>

        <?php endif; ?>

    </div>


<form method="POST"
      action="cars.php"
      enctype="multipart/form-data"
      style="margin-top:12px;width:150px;">

    <input
        type="hidden"
        name="action"
        value="change_photo"
    >

    <input
        type="hidden"
        name="car_id"
        value="<?= (int)$car['car_id'] ?>"
    >

    <input
        type="hidden"
        name="csrf_token"
        value="<?= e($csrfToken) ?>"
    >

    <label
        style="
            display:block;
            color:#cc92ed;
            font-size:12px;
            margin-bottom:6px;
        "
    >
        Choose New Photo

        <input
            type="file"
            name="new_car_image"
            accept="image/jpeg,image/png,image/webp"
            required
            style="
                width:100%;
                padding:6px;
                font-size:11px;
                margin-top:5px;
                background:#141521;
                border:1px solid #59436a;
                border-radius:8px;
                color:#f5efff;
            "
        >
    </label>

    <button
        type="submit"
        style="
            width:100%;
            margin-top:8px;
            padding:9px;
            background:linear-gradient(
                135deg,#914ba8,#71388c
            );
            color:white;
            border:none;
            border-radius:8px;
            font-size:12px;
            cursor:pointer;
        "
    >
        Change Photo
    </button>

</form>

</td>

                        <td>

                            <?= e(
                                $car["brand"] . " " .
                                $car["model"]
                            ) ?>

                        </td>

                        <td>

                            <?= (int)$car["manufacture_year"] ?>

                        </td>

                        <td>

                            <?= e($car["plate_number"]) ?>

                        </td>

                        <td>

                            <?= e($car["color"]) ?>

                        </td>

                        <td>

                            <?= e($car["car_type"]) ?>

                        </td>

                        <td class="price">

                            <?= number_format(
                                (float)$car["daily_price"],
                                2
                            ) ?> EGP

                        </td>

                        <td>

                            <?= e(
                                $car["office_name"] ?? "N/A"
                            ) ?>

                        </td>

                        <td>

                            <span class="status <?= e($statusClass) ?>">

                                <?= e(
                                    str_replace("_", " ", $status)
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <?php if ($status !== "rented"): ?>

                                <form
                                    method="POST"
                                    action="cars.php"
                                    class="status-form"
                                >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="status"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="car_id"
                                        value="<?= (int)$car["car_id"] ?>"
                                    >

                                    <select name="status" required>

                                        <option
                                            value="available"
                                            <?= $status === "available"
                                                ? "selected"
                                                : "" ?>
                                        >

                                            Available

                                        </option>

                                        <option
                                            value="out_of_service"
                                            <?= $status === "out_of_service"
                                                ? "selected"
                                                : "" ?>
                                        >

                                            Out of Service

                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        class="small-btn"
                                    >

                                        Save

                                    </button>

                                </form>

                            <?php else: ?>

                                <span class="muted">

                                    Currently rented.
                                    Return required.

                                </span>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$cars): ?>

                    <tr>

                        <td colspan="11" class="empty">

                            No cars found.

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
