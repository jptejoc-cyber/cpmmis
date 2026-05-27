<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (isset($_GET['id']) && $_SESSION['role'] === 'admin') {
    $id = (int)$_GET['id'];

    $stmt = $conn->prepare("SELECT full_name FROM adviser WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $adviser = $stmt->get_result()->fetch_assoc();

    if ($adviser) {
        $name = $adviser['full_name'];

        $stmt = $conn->prepare("DELETE FROM adviser_requests WHERE adviser_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM adviser WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            header("Location: ../../admin/advisers.php?status=deleted");
            exit();
        } else {
            echo "Error deleting record: " . $conn->error;
        }
    } else {
        header("Location: ../../admin/advisers.php?error=notfound");
        exit();
    }
} else {
    header("Location: ../index.php");
    exit();
}
?>