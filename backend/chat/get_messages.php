<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'adviser'])) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit();
}

$current_user_id = $_SESSION['user_id'];
$current_role = $_SESSION['role'];

$other_id = isset($_GET['other_id']) ? intval($_GET['other_id']) : 0;
$other_role = $_GET['other_role'] ?? '';

if ($other_id <= 0 || !in_array($other_role, ['admin', 'adviser'])) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit();
}

$stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND sender_role = ? AND receiver_id = ? AND receiver_role = ? AND is_read = 0");
$stmt->bind_param("isii", $other_id, $other_role, $current_user_id, $current_role);
$stmt->execute();

$stmt = $conn->prepare("SELECT * FROM messages 
          WHERE (sender_id = ? AND sender_role = ? AND receiver_id = ? AND receiver_role = ?)
             OR (sender_id = ? AND sender_role = ? AND receiver_id = ? AND receiver_role = ?)
          ORDER BY created_at ASC");
$stmt->bind_param("isiiisii", $current_user_id, $current_role, $other_id, $other_role, $other_id, $other_role, $current_user_id, $current_role);
$stmt->execute();
$result = $stmt->get_result();
$messages = [];

while ($row = $result->fetch_assoc()) {
    $messages[] = [
        'id' => $row['id'],
        'sender_id' => intval($row['sender_id']),
        'sender_role' => $row['sender_role'],
        'receiver_id' => intval($row['receiver_id']),
        'receiver_role' => $row['receiver_role'],
        'message' => htmlspecialchars($row['message']),
        'is_read' => intval($row['is_read']),
        'created_at' => $row['created_at']
    ];
}

header('Content-Type: application/json');
echo json_encode(['status' => 'success', 'messages' => $messages]);
?>