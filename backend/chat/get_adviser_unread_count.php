<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit();
}

$adviser_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM messages WHERE sender_role = 'admin' AND receiver_id = ? AND receiver_role = 'adviser' AND is_read = 0");
$stmt->bind_param("i", $adviser_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$count = intval($row['unread_count']);

header('Content-Type: application/json');
echo json_encode(['status' => 'success', 'count' => $count]);
?>