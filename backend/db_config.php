<?php
define('CPMMIS_ENV', 'local');

if (CPMMIS_ENV === 'live') {
    $host     = "localhost";
    $username = "YOUR_DB_USER";
    $password = "YOUR_DB_PASSWORD";
    $dbname   = "YOUR_DB_NAME";
} else {
    $host     = "127.0.0.1";
    $username = "root";
    $password = "";
    $dbname   = "cpmmis_db";
}

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    if (CPMMIS_ENV === 'live') {
        die(json_encode(['status' => 'error', 'message' => 'Service temporarily unavailable. Please try again later.']));
    } else {
        die(json_encode(['status' => 'error', 'message' => 'Database connection failed: ' . $conn->connect_error]));
    }
}

$conn->set_charset("utf8mb4");

include_once(__DIR__ . '/auth/csrf.php');

if (session_status() === PHP_SESSION_ACTIVE && !isset($_SESSION['deadlines_checked'])) {
    $_SESSION['deadlines_checked'] = true;
    include_once(__DIR__ . '/notifications/check_deadlines.php');
}

if (!function_exists('system_log')) {
    function system_log($conn, $message) {
        $stmt = $conn->prepare("INSERT INTO activity_logs (action_message) VALUES (?)");
        $stmt->bind_param("s", $message);
        $stmt->execute();
    }
}
?>