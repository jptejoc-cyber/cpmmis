<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
include(__DIR__ . '/../db_config.php');

$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['user_id']) && isset($data['user_role'])) {
    $user_id = (int)$data['user_id'];
    $user_role = $data['user_role'];

    if (isset($_SESSION['user_id']) && $_SESSION['role'] === $user_role && $_SESSION['user_id'] == $user_id) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND user_role = ? AND is_read = 0");
        $stmt->bind_param("is", $user_id, $user_role);
        $stmt->execute();
        echo "success";
        exit;
    }
}

if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'admin') {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE message LIKE '%registered%' AND is_read = 0");
    $stmt->execute();
    echo "success";
}
?>