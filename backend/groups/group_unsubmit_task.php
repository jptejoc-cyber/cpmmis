<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'group') {
    header("Location: ../index.php");
    exit();
}

$group_id = $_SESSION['user_id'];
$submission_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $conn->prepare("SELECT s.*, t.deadline FROM group_submissions s JOIN adviser_tasks t ON s.task_id = t.id WHERE s.id = ? AND s.group_id = ?");
$stmt->bind_param("ii", $submission_id, $group_id);
$stmt->execute();
$sub_result = $stmt->get_result();

if ($sub_result->num_rows == 0) {
    $_SESSION['error'] = "Invalid submission.";
    header("Location: ../../group/submissions.php");
    exit();
}

$sub = $sub_result->fetch_assoc();

if (strtotime($sub['deadline']) < time()) {
    $_SESSION['error'] = "Deadline has passed. Cannot unsubmit.";
    header("Location: ../../group/submissions.php");
    exit();
}

$file_path = __DIR__ . '/../../uploads/submissions/' . $sub['file_path'];
if (file_exists($file_path) && !empty($sub['file_path'])) {
    unlink($file_path);
}

$stmt = $conn->prepare("DELETE FROM group_submissions WHERE id = ?");
$stmt->bind_param("i", $submission_id);
if ($stmt->execute()) {
    $_SESSION['success'] = "Submission removed successfully. You can now upload a new file.";
} else {
    $_SESSION['error'] = "Failed to unsubmit.";
}

header("Location: ../../group/submissions.php");
exit();
?>