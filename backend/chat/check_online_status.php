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

$check_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$check_role = $_GET['role'] ?? '';

if ($check_id <= 0 || !in_array($check_role, ['admin', 'adviser'])) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit();
}

$table = ($check_role === 'admin') ? 'admin' : 'adviser';

$stmt = $conn->prepare("SELECT last_activity FROM `$table` WHERE id = ?");
$stmt->bind_param("i", $check_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $last_activity = $row['last_activity'];
    $is_online = false;

    if ($last_activity !== null) {
        $last = strtotime($last_activity);
        $now = time();
        $is_online = ($now - $last) <= 120;
    }

    echo json_encode([
        'status' => 'success',
        'is_online' => $is_online,
        'last_activity' => $last_activity
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
}
?>