<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorized access.']));
}

if (isset($_POST['action']) && $_POST['action'] == 'upload') {
    $title    = trim($_POST['title']);
    $group    = trim($_POST['group']);
    $adviser  = trim($_POST['adviser']);
    $year     = trim($_POST['year']);
    $category = trim($_POST['category']);

    $target_dir = __DIR__ . "/../../uploads/archive/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $file_name = $_FILES["file"]["name"];
    $file_ext  = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $allowed   = array('pdf');

    if (in_array($file_ext, $allowed)) {
        $new_file_name = time() . "_" . preg_replace("/[^a-zA-Z0-9.]/", "_", $file_name);
        $target_file   = $target_dir . $new_file_name;

        if (move_uploaded_file($_FILES["file"]["tmp_name"], $target_file)) {

            $stmt = $conn->prepare("INSERT INTO capstone_archive (title, adviser, year, file_path, category) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $title, $adviser, $year, $new_file_name, $category);

            if ($stmt->execute()) {
                header("Location: ../../admin/archive.php?tab=$category&status=success");
                exit();
            } else {
                die("Database Error: " . $conn->error);
            }
        } else {
            die("Upload Error: Could not move file to $target_dir. Check folder permissions.");
        }
    } else {
        header("Location: ../../admin/archive.php?status=invalid_format");
        exit();
    }
}

if (isset($_GET['delete_id'])) {
    $id = (int)$_GET['delete_id'];

    $stmt = $conn->prepare("SELECT file_path FROM capstone_archive WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();

    if ($data) {
        $full_path = __DIR__ . "/../../uploads/archive/" . $data['file_path'];
        if (file_exists($full_path)) {
            unlink($full_path);
        }
    }

    $stmt = $conn->prepare("DELETE FROM capstone_archive WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: ../../admin/archive.php?status=deleted");
    exit();
}
?>