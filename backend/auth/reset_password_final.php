<?php
header('Content-Type: application/json');
include(__DIR__ . '/../db_config.php');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $otp = trim($_POST['otp'] ?? '');
    $new_password = $_POST['new_password'] ?? '';

    if (empty($email) || empty($otp) || empty($new_password)) {
        echo json_encode(['status' => 'error', 'message' => 'Missing required data.']);
        exit();
    }

    // 1. Verify OTP
    $stmt = $conn->prepare("SELECT id FROM password_resets WHERE email = ? AND otp_code = ? LIMIT 1");
    $stmt->bind_param("ss", $email, $otp);
    $stmt->execute();
    if ($stmt->get_result()->num_rows == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid or expired OTP. Cannot reset password.']);
        exit();
    }

    $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
    $updated = false;

    // 2. Find which table the email belongs to and update
    $stmt = $conn->prepare("SELECT id FROM `group` WHERE leader_email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE `group` SET password = ? WHERE leader_email = ?");
        $stmt->bind_param("ss", $hashed_password, $email);
        $stmt->execute();
        $updated = true;
    }

    if (!$updated) {
        $stmt = $conn->prepare("SELECT id FROM adviser WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE adviser SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hashed_password, $email);
            $stmt->execute();
            $updated = true;
        }
    }

    if (!$updated) {
        $stmt = $conn->prepare("SELECT id FROM admin WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE admin SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hashed_password, $email);
            $stmt->execute();
            $updated = true;
        }
    }

    if ($updated) {
        $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        echo json_encode(['status' => 'success', 'message' => 'Password reset securely. You can now log in.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Critical error: Account not found during final phase.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>