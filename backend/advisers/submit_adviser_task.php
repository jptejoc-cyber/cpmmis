<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    header("Location: ../index.php");
    exit();
}

$adviser_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $task_type = $_POST['task_type'];
    $chapter_number = isset($_POST['chapter_number']) && is_numeric($_POST['chapter_number']) ? (int)$_POST['chapter_number'] : null;

    if (isset($_POST['caption']) && trim($_POST['caption']) !== '') {
        $caption = trim($_POST['caption']);
    } else {
        if ($task_type === 'chapter') {
            $caption = "Chapter " . $chapter_number . " Submission";
        } elseif ($task_type === 'letter') {
            $caption = "Letter / Forms Submission";
        } else {
            $caption = "Assignment Submission";
        }
    }

    $deadline = isset($_POST['deadline']) ? trim($_POST['deadline']) : '';

    $file_path_val = null;
    $original_filename_val = null;

    if (isset($_FILES['task_file']) && $_FILES['task_file']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../../uploads/tasks/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $original_name = $_FILES['task_file']['name'];
        $original_filename_val = $original_name;
        $file_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

        $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'zip', 'rar'];
        if (in_array($file_ext, $allowed)) {
            $new_filename = uniqid('task_') . '.' . $file_ext;
            $dest = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['task_file']['tmp_name'], $dest)) {
                $file_path_val = $new_filename;
            }
        } else {
            $_SESSION['error'] = "Invalid file format.";
            header("Location: ../../adviser/submissions.php");
            exit();
        }
    }

    $stmt = $conn->prepare("INSERT INTO adviser_tasks (adviser_id, task_type, chapter_number, caption, deadline, file_path, original_filename) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $deadline_formatted = $deadline ? date('Y-m-d H:i:s', strtotime($deadline)) : null;
    $stmt->bind_param("isissis", $adviser_id, $task_type, $chapter_number, $caption, $deadline_formatted, $file_path_val, $original_filename_val);

    if ($stmt->execute()) {
        $_SESSION['success'] = "Task successfully posted.";

        $stmt = $conn->prepare("SELECT id FROM `group` WHERE adviser_id = ?");
        $stmt->bind_param("i", $adviser_id);
        $stmt->execute();
        $assigned_groups = $stmt->get_result();
        if ($assigned_groups && $assigned_groups->num_rows > 0) {
            $adviser_name = $_SESSION['full_name'] ?? 'Your Adviser';

            $prefix = ($task_type === 'chapter') ? "New Task Posted for Chapter $chapter_number" : "New Task Posted";
            if ($deadline_formatted) {
                $notif_msg = "$prefix: $caption (Deadline: " . date('M d, Y', strtotime($deadline)) . ")";
            } else {
                $notif_msg = "$prefix: $caption";
            }

            while ($g = $assigned_groups->fetch_assoc()) {
                $gid = $g['id'];
                $stmt2 = $conn->prepare("INSERT INTO notifications (user_id, user_role, message) VALUES (?, 'group', ?)");
                $stmt2->bind_param("is", $gid, $notif_msg);
                $stmt2->execute();
            }
        }
    } else {
        $_SESSION['error'] = "Failed to post task. Database error.";
    }

    header("Location: ../../adviser/submissions.php");
    exit();
}
?>