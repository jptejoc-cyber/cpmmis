<?php
header('Content-Type: application/json');
include(__DIR__ . '/../db_config.php');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $otp = trim($_POST['otp'] ?? '');

    if (empty($email) || empty($otp)) {
        echo json_encode(['status' => 'error', 'message' => 'Please provide the OTP code.']);
        exit();
    }

    $stmt = $conn->prepare("SELECT id FROM password_resets WHERE email = ? AND otp_code = ? LIMIT 1");
    $stmt->bind_param("ss", $email, $otp);
    $stmt->execute();

    if ($stmt->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'OTP verified successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid or expired OTP code.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>