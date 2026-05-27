<?php
session_start();
include(__DIR__ . '/../db_config.php');

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $request_id = (int)$_POST['request_id'];
    $action = $_POST['action'];
    $reason = $_POST['reason'];

    $stmt = $conn->prepare("SELECT group_id, adviser_id FROM adviser_requests WHERE id = ?");
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $req_data = $stmt->get_result()->fetch_assoc();

    $group_id = $req_data['group_id'];
    $adviser_id = $req_data['adviser_id'];

    if ($action === 'accept') {
        $stmt = $conn->prepare("UPDATE adviser_requests SET status = 'accepted' WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();

        $stmt = $conn->prepare("UPDATE `group` SET adviser_id = ? WHERE id = ?");
        $stmt->bind_param("ii", $adviser_id, $group_id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Group accepted']);
        } else {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
        }
    } else {
        $stmt = $conn->prepare("UPDATE adviser_requests SET status = 'declined', message = ? WHERE id = ?");
        $stmt->bind_param("si", $reason, $request_id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Request declined']);
        } else {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
        }
    }
}
?>