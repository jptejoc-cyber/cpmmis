<?php
header('Content-Type: application/json');
include(__DIR__ . '/../db_config.php');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $role = trim($_POST['role'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $new_password = $_POST['new_password'] ?? '';

    if (empty($role) || empty($username) || empty($email) || empty($new_password)) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all recovery fields.']);
        exit();
    }

    $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
    $success = false;

    if ($role === 'admin') {
        $stmt = $conn->prepare("SELECT id FROM admin WHERE username = ? AND email = ? LIMIT 1");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE admin SET password = ? WHERE username = ?");
            $stmt->bind_param("ss", $hashed_password, $username);
            $stmt->execute();
            $success = true;
        }
    } elseif ($role === 'adviser') {
        $stmt = $conn->prepare("SELECT id FROM adviser WHERE username = ? AND email = ? LIMIT 1");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE adviser SET password = ? WHERE username = ?");
            $stmt->bind_param("ss", $hashed_password, $username);
            $stmt->execute();
            $success = true;
        }
    } elseif ($role === 'group') {
        $stmt = $conn->prepare("SELECT id FROM `group` WHERE username = ? AND leader_email = ? LIMIT 1");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE `group` SET password = ? WHERE username = ?");
            $stmt->bind_param("ss", $hashed_password, $username);
            $stmt->execute();
            $success = true;
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid role specified.']);
        exit();
    }

    if ($success) {
        echo json_encode(['status' => 'success', 'message' => 'Password reset securely. You can now log in.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Identity verification failed. Information does not match our records.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>