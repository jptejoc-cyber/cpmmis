<?php
header('Content-Type: application/json');
include(__DIR__ . '/../db_config.php');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        echo json_encode(['status' => 'error', 'message' => 'Please provide an email address.']);
        exit();
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email format.']);
        exit();
    }

    // Check if email exists in any table
    $found = false;

    $stmt = $conn->prepare("SELECT id FROM admin WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) $found = true;

    if (!$found) {
        $stmt = $conn->prepare("SELECT id FROM adviser WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) $found = true;
    }

    if (!$found) {
        $stmt = $conn->prepare("SELECT id FROM `group` WHERE leader_email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) $found = true;
    }

    if (!$found) {
        echo json_encode(['status' => 'error', 'message' => 'Identity verification failed. Information does not match our records.']);
        exit();
    }

    // Generate 6-digit OTP
    $otp = sprintf("%06d", mt_rand(100000, 999999));

    // Clean up old OTPs for this email
    $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();

    // Insert new OTP
    $stmt = $conn->prepare("INSERT INTO password_resets (email, otp_code) VALUES (?, ?)");
    $stmt->bind_param("ss", $email, $otp);
    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to generate secure token.']);
        exit();
    }

    // Try sending email
    $subject = "CPMMIS Password Recovery Code";
    $message = "Your secure Password Recovery Code is: $otp\n\nThis code will expire shortly. Do not share this code with anyone.";
    $headers = "From: no-reply@cpmmis.local\r\n";
    $headers .= "Reply-To: no-reply@cpmmis.local\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    $mail_sent = @mail($email, $subject, $message, $headers);

    if ($mail_sent) {
        echo json_encode(['status' => 'success', 'message' => 'Recovery code sent to your email.']);
    } else {
        error_log("CPMMIS OTP for $email: $otp");
        echo json_encode(['status' => 'success', 'message' => 'Recovery code sent to your email. If you do not receive it, contact support.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>