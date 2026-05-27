<?php
include(__DIR__ . '/../db_config.php');
$user = $_GET['username'] ?? '';
$stmt = $conn->prepare("SELECT id FROM adviser WHERE username = ?");
$stmt->bind_param("s", $user);
$stmt->execute();
echo json_encode(['exists' => $stmt->get_result()->num_rows > 0]);
?>