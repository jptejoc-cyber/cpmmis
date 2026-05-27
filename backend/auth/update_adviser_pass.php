<?php
session_start();
include(__DIR__ . '/../db_config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adviser_id = $_SESSION['user_id'];
    $current = $_POST['current_password'];
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];

    if ($new !== $confirm) {
        die(json_encode(['status' => 'error', 'message' => 'New passwords do not match']));
    }

    // Fetch current password
    $stmt = $conn->prepare("SELECT password FROM adviser WHERE id = ?");
    $stmt->bind_param("i", $adviser_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Verify current password using password_verify
    if (!password_verify($current, $user['password'])) {
        die(json_encode(['status' => 'error', 'message' => 'Incorrect current password']));
    }

    // Update password
    $hash = password_hash($new, PASSWORD_BCRYPT);
    $stmt = $conn->prepare("UPDATE adviser SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hash, $adviser_id);
    $update = $stmt->execute();

    if ($update) {
        echo json_encode(['status' => 'success', 'message' => 'Password updated successfully']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error']);
    }
}
?>