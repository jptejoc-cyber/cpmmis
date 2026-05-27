<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'group') {
    header("Location: ../index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_id = $_SESSION['user_id'];
    $meeting_time = $_POST['meeting_time'];
    $agenda = $_POST['agenda'];

    $stmt = $conn->prepare("SELECT adviser_id FROM `group` WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $group_data = $stmt->get_result()->fetch_assoc();
    $adviser_id = $group_data['adviser_id'];

    if (empty($adviser_id)) {
        die("You do not have an assigned adviser. You cannot request a consultation.");
    }

    $stmt = $conn->prepare("INSERT INTO meeting_requests (group_id, adviser_id, meeting_time, agenda, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())");
    $stmt->bind_param("iiss", $group_id, $adviser_id, $meeting_time, $agenda);

    if ($stmt->execute()) {
        $meeting_id = $conn->insert_id;
        $stmt = $conn->prepare("SELECT username FROM `group` WHERE id = ?");
        $stmt->bind_param("i", $group_id);
        $stmt->execute();
        $group_name = $stmt->get_result()->fetch_assoc()['username'] ?? 'A group';
        $notif_msg = "Meeting Request from: " . $group_name;
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, reference_id, created_at) VALUES (?, 'adviser', ?, 0, ?, NOW())");
        $stmt->bind_param("isi", $adviser_id, $notif_msg, $meeting_id);
        $stmt->execute();

        header("Location: ../../group/meetings.php?status=success");
        exit();
    } else {
        die("Database Error: " . $conn->error);
    }
}
?>