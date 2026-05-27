<?php
session_start();
include(__DIR__ . '/../db_config.php');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $_SESSION['role'] === 'admin') {

    try {
        $full_name = trim($_POST['full_name']);
        $username  = trim($_POST['username']);
        $email     = trim($_POST['email']);
        $password  = $_POST['password'];

        // 1. Check for Duplication
        $stmt = $conn->prepare("SELECT id FROM adviser WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            header("Location: ../../admin/advisers.php?error=duplicate");
            exit();
        }

        // 2. Hash password and insert
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO adviser (full_name, username, email, password) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $full_name, $username, $email, $hashed_password);

        if ($stmt->execute()) {
            $broadcast_msg = "New faculty adviser account has been registered: " . $full_name;
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, created_at) VALUES ('0', 'group', ?, 0, NOW())");
            $stmt->bind_param("s", $broadcast_msg);
            $stmt->execute();

            header("Location: ../../admin/advisers.php?status=added");
            exit();
        }
    } catch (Exception $e) {
        die("DATABASE ERROR: " . $e->getMessage());
    }
}
?>