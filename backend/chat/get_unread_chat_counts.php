<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit();
}

$admin_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT sender_id, COUNT(*) as count FROM messages WHERE sender_role = 'adviser' AND receiver_id = ? AND receiver_role = 'admin' AND is_read = 0 GROUP BY sender_id");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$counts = [];

while ($row = $result->fetch_assoc()) {
    $counts[intval($row['sender_id'])] = intval($row['count']);
}

header('Content-Type: application/json');
echo json_encode(['status' => 'success', 'counts' => $counts]);
?>