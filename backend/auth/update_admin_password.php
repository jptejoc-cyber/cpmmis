<?php
session_start();
include(__DIR__ . '/../db_config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_SESSION['user_id'])) {
    $admin_id = $_SESSION['user_id'];
    $current_p = $_POST['current_password'];
    $new_p = $_POST['new_password'];

    // 1. Fetch current password
    $stmt = $conn->prepare("SELECT password FROM admin WHERE id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    // 2. Verify using password_verify
    if (password_verify($current_p, $row['password'])) {
        $hash = password_hash($new_p, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE admin SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $admin_id);
        $update = $stmt->execute();

        if ($update) {
            echo "success";
        } else {
            echo "Database error occurred.";
        }
    } else {
        echo "incorrect_current";
    }
    exit();
}
?>