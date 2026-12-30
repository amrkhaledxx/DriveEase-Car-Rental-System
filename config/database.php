<?php

$host = "localhost";
$port = "3308";
$dbname = "car_rental_db.sql";
$username = "root";
$password = "";

try {
    $conn = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Save technical details in the server error log
    error_log("Database connection error: " . $e->getMessage());

    // Show a generic message instead of sensitive details
    http_response_code(500);
    exit("A database connection error occurred. Please try again later.");

}

?>
