<?php
session_start();
include(__DIR__ . '/../db_config.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get current logged-in admin ID from session
    $admin_id = $_SESSION['user_id'] ?? null;
    $inputPassword = $_POST['password'] ?? '';

    if (!$admin_id) {
        echo json_encode(['success' => false, 'message' => 'Session expired']);
        exit();
    }

    // Query the 'admin' table specifically
    $stmt = $conn->prepare("SELECT password FROM admin WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $admin = $result->fetch_assoc();

    if ($admin) {
        $dbPassword = $admin['password'];

        // Support for both Hashed (Professional) and Plain Text (Development)
        $isMatch = password_verify($inputPassword, $dbPassword) || ($inputPassword === $dbPassword);

        if ($isMatch) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Admin not found']);
    }
}