
<?php

session_start();

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: dashboard.php");
    exit;
}

// CSRF protection
$csrfToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["admin_logout_csrf"] ?? "";

if (
    !is_string($csrfToken) ||
    !is_string($sessionToken) ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $csrfToken)
) {
    http_response_code(403);
    exit("Invalid request. Please return to the dashboard and try again.");
}

// Clear session data
$_SESSION = [];

// Delete session cookie
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax"
        ]
    );
}

// Destroy session
session_destroy();

// Redirect to admin login
header("Location: login.php");
exit;
