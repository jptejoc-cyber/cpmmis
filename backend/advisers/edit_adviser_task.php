<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    header("Location: ../index.php");
    exit();
}

$adviser_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $task_id = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
    $new_deadline = trim($_POST['new_deadline']);

    $deadline_formatted = date('Y-m-d H:i:s', strtotime($new_deadline));

    $stmt = $conn->prepare("SELECT id, caption FROM adviser_tasks WHERE id = ? AND adviser_id = ?");
    $stmt->bind_param("ii", $task_id, $adviser_id);
    $stmt->execute();
    $check_result = $stmt->get_result();
    if ($check_result->num_rows > 0) {
        $task = $check_result->fetch_assoc();
        $caption = $task['caption'];

        $stmt = $conn->prepare("UPDATE adviser_tasks SET deadline = ? WHERE id = ?");
        $stmt->bind_param("si", $deadline_formatted, $task_id);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Task deadline successfully extended.";

            $stmt = $conn->prepare("SELECT id FROM `group` WHERE adviser_id = ?");
            $stmt->bind_param("i", $adviser_id);
            $stmt->execute();
            $groups_result = $stmt->get_result();
            if ($groups_result && $groups_result->num_rows > 0) {
                $notif_msg = "Deadline Extended for: $caption. New Deadline: " . date('M d, Y', strtotime($deadline_formatted));
                while ($g = $groups_result->fetch_assoc()) {
                    $gid = $g['id'];
                    $stmt2 = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read) VALUES (?, 'group', ?, 0)");
                    $stmt2->bind_param("is", $gid, $notif_msg);
                    $stmt2->execute();
                }
            }
        } else {
            $_SESSION['error'] = "Failed to update deadline.";
        }
    } else {
        $_SESSION['error'] = "Invalid task or permission denied.";
    }

    header("Location: ../../adviser/submissions.php");
    exit();
}
?>