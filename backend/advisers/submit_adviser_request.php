<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'group') {
    header("Location: ../index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $max_post = ini_get('post_max_size');
    if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
        header("Location: ../../group/advisers.php?error=file_too_large&max=" . urlencode($max_post));
        exit();
    }

    $group_id = $_SESSION['user_id'];
    $adviser_id = isset($_POST['adviser_id']) ? (int)$_POST['adviser_id'] : 0;
    $project_title = trim($_POST['project_title'] ?? '');

    if (empty($adviser_id)) {
        header("Location: ../../group/advisers.php?error=missing_data");
        exit();
    }

    $message = '';
    if (isset($_FILES['message']) && $_FILES['message']['error'] == 0) {
        $upload_dir = __DIR__ . '/../../uploads/letters/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $file_name = basename($_FILES['message']['name']);
        $target_file = $upload_dir . $file_name;

        $file_type = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        if ($file_type != "pdf") {
            die("Only PDF files are allowed.");
        }

        if (move_uploaded_file($_FILES['message']['tmp_name'], $target_file)) {
            $message = 'uploads/letters/' . $file_name;
        } else {
            die("Error uploading file.");
        }
    } else {
        die("Please upload a PDF letter.");
    }

    $stmt = $conn->prepare("SELECT adviser_id FROM `group` WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $group_data = $stmt->get_result()->fetch_assoc();
    if (!empty($group_data['adviser_id'])) {
        die("You already have an assigned adviser. You cannot request a new one.");
    }

    $stmt = $conn->prepare("SELECT id FROM adviser_requests WHERE group_id = ? AND adviser_id = ?");
    $stmt->bind_param("ii", $group_id, $adviser_id);
    $stmt->execute();
    $existing = $stmt->get_result();

    if ($existing->num_rows > 0) {
        $sql = "UPDATE adviser_requests SET project_title = ?, message = ?, status = 'pending', created_at = NOW() WHERE group_id = ? AND adviser_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssii", $project_title, $message, $group_id, $adviser_id);
    } else {
        $sql = "INSERT INTO adviser_requests (group_id, adviser_id, project_title, message, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iiss", $group_id, $adviser_id, $project_title, $message);
    }

    if ($stmt->execute()) {
        $stmt = $conn->prepare("SELECT username FROM `group` WHERE id = ?");
        $stmt->bind_param("i", $group_id);
        $stmt->execute();
        $gname = $stmt->get_result()->fetch_assoc()['username'] ?? 'Unknown Group';

        $notif_msg = "Group Advisership Request: " . $gname;
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, created_at, reference_id) VALUES (?, 'adviser', ?, 0, NOW(), ?)");
        $stmt->bind_param("isi", $adviser_id, $notif_msg, $group_id);
        $stmt->execute();

        header("Location: ../../group/advisers.php?status=sent");
        exit();
    } else {
        die("Database Error: " . $conn->error);
    }
}
?>