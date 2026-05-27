<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (isset($_GET['id']) && $_SESSION['role'] === 'admin') {
    $id = (int)$_GET['id'];

    $stmt = $conn->prepare("SELECT username FROM `group` WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $group = $stmt->get_result()->fetch_assoc();

    if ($group) {
        $stmt = $conn->prepare("DELETE FROM `group` WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            header("Location: ../../admin/groups.php?status=deleted");
            exit();
        } else {
            echo "Error deleting record: " . $conn->error;
        }
    } else {
        header("Location: ../../admin/groups.php?error=notfound");
        exit();
    }
} else {
    header("Location: ../index.php");
    exit();
}
?>