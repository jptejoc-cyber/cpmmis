<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    exit('Access Denied');
}

$group_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$action = $_GET['action'] ?? 'approve';

if ($group_id) {
    if ($action === 'approve') {
        $stmt = $conn->prepare("UPDATE `group` SET status = 'active' WHERE id = ?");
        $stmt->bind_param("i", $group_id);

        if ($stmt->execute()) {
            $msg = "Your group registration has been approved! You now have full access.";

            $stmt2 = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read) VALUES (?, 'group', ?, 0)");
            $stmt2->bind_param("is", $group_id, $msg);
            $stmt2->execute();

            header("Location: ../../admin/groups.php?approved=success");
            exit();
        } else {
            echo "Error updating record: " . $conn->error;
        }

    } elseif ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM adviser_requests WHERE group_id = ?");
        $stmt->bind_param("i", $group_id);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND user_role = 'group'");
        $stmt->bind_param("i", $group_id);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM `group` WHERE id = ?");
        $stmt->bind_param("i", $group_id);

        if ($stmt->execute()) {
            header("Location: ../../admin/groups.php?status=deleted");
            exit();
        } else {
            echo "Error deleting record: " . $conn->error;
        }
    }
} else {
    header("Location: ../../admin/groups.php");
    exit();
}
?>