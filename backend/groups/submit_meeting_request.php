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

    $stmt = $conn->prepare("SELECT username, adviser_id FROM `group` WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $group_data = $stmt->get_result()->fetch_assoc();

    $adviser_id = $group_data['adviser_id'];
    $group_name = $group_data['username'];

    if (!$adviser_id) {
        header("Location: ../../student/submissions.php?error=no_adviser");
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO meeting_requests (group_id, adviser_id, meeting_time, agenda, status) VALUES (?, ?, ?, ?, 'pending')");
    $stmt->bind_param("iiss", $group_id, $adviser_id, $meeting_time, $agenda);

    if ($stmt->execute()) {
        $notif_msg = "Group '$group_name' requested a meeting for " . date('M d, g:i A', strtotime($meeting_time));
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, reference_id, created_at) VALUES (?, 'adviser', ?, 0, ?, NOW())");
        $stmt->bind_param("isi", $adviser_id, $notif_msg, $group_id);
        $stmt->execute();

        header("Location: ../../student/submissions.php?meeting=sent");
        exit();
    } else {
        header("Location: ../../student/submissions.php?error=db_fail");
        exit();
    }
} else {
    header("Location: ../../student/submissions.php");
    exit();
}
?>