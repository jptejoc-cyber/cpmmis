<?php
session_start();
include(__DIR__ . '/../db_config.php');

header('Content-Type: application/json');

if (isset($_GET['id']) && $_SESSION['role'] === 'admin') {

    $archive_id = (int)$_GET['id'];

    $stmt = $conn->prepare("SELECT title, file_path FROM capstone_archive WHERE id = ?");
    $stmt->bind_param("i", $archive_id);
    $stmt->execute();
    $archive_data = $stmt->get_result()->fetch_assoc();

    if ($archive_data) {
        $title_to_remove = trim($archive_data['title']);

        // Delete the file from disk
        $file_path = __DIR__ . "/../../uploads/archive/" . $archive_data['file_path'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }

        $stmt = $conn->prepare("DELETE FROM capstone_archive WHERE id = ?");
        $stmt->bind_param("i", $archive_id);

        if ($stmt->execute()) {
            $like_pattern = '%' . $title_to_remove . '%';
            $stmt2 = $conn->prepare("DELETE FROM notifications WHERE message LIKE ?");
            $stmt2->bind_param("s", $like_pattern);
            $stmt2->execute();

            echo json_encode(['status' => 'success']);
            exit();
        } else {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
            exit();
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Record not found']);
        exit();
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit();
}
?>