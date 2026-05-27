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

$sender_id = $_SESSION['user_id'];
$sender_role = $_SESSION['role'];

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    $data = $_POST;
}

$receiver_id = isset($data['receiver_id']) ? intval($data['receiver_id']) : 0;
$receiver_role = $data['receiver_role'] ?? '';
$message = isset($data['message']) ? trim($data['message']) : '';

if ($receiver_id <= 0 || !in_array($receiver_role, ['admin', 'adviser']) || empty($message)) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit();
}

$stmt = $conn->prepare("INSERT INTO messages (sender_id, sender_role, receiver_id, receiver_role, message) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("isiss", $sender_id, $sender_role, $receiver_id, $receiver_role, $message);

if ($stmt->execute()) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success', 'message' => 'Message sent successfully']);
} else {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
}
?>