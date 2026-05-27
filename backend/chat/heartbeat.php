<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include(__DIR__ . '/../db_config.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'adviser'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$user_id = intval($_SESSION['user_id']);
$role = $_SESSION['role'];

$table = ($role === 'admin') ? 'admin' : 'adviser';

$stmt = $conn->prepare("UPDATE `$table` SET last_activity = NOW() WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();

echo json_encode(['status' => 'success']);
?>