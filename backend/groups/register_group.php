<?php
header('Content-Type: application/json');

include(__DIR__ . '/../db_config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($token)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid security token. Please refresh the page.']);
        exit();
    }
    try {
        $group_name    = trim($_POST['group_name'] ?? '');
        $leader_name   = trim($_POST['leader_name'] ?? '');
        $leader_email  = trim($_POST['leader_email'] ?? '');
        $password      = $_POST['password'] ?? '';
        $project_title = trim($_POST['project_title'] ?? '');

        if (empty($group_name) || empty($leader_name) || empty($leader_email) || empty($password) || empty($project_title)) {
            throw new Exception('All registration fields are required.');
        }

        if (!filter_var($leader_email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Please provide a valid email address structure.');
        }

        $stmt = $conn->prepare("SELECT id FROM `group` WHERE LOWER(project_title) = LOWER(?) LIMIT 1");
        $stmt->bind_param("s", $project_title);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            throw new Exception('This Capstone Title is already registered.');
        }

        $stmt = $conn->prepare("SELECT id FROM `group` WHERE LOWER(username) = LOWER(?) LIMIT 1");
        $stmt->bind_param("s", $group_name);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            throw new Exception('Group ID/Name is already taken, even with different capitalization.');
        }

        $stmt = $conn->prepare("SELECT id FROM `group` WHERE leader_email = ? LIMIT 1");
        $stmt->bind_param("s", $leader_email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            throw new Exception('This email address is already linked to a registered group.');
        }

        $hashed_password = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $conn->prepare("INSERT INTO `group` (username, full_name, leader_email, password, project_title, status) VALUES (?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param("sssss", $group_name, $leader_name, $leader_email, $hashed_password, $project_title);

        if ($stmt->execute()) {
            $new_group_id = $conn->insert_id;
            $notif_msg = "Group account registered: " . $group_name;

            $check_fields = $conn->query("SHOW COLUMNS FROM `notifications` LIKE 'group_id'");
            $has_group_id = $check_fields->num_rows > 0;

            if ($has_group_id) {
                $stmt2 = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, group_id, created_at) VALUES ('1', 'admin', ?, 0, ?, NOW())");
                $stmt2->bind_param("si", $notif_msg, $new_group_id);
            } else {
                $stmt2 = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, created_at) VALUES ('1', 'admin', ?, 0, NOW())");
                $stmt2->bind_param("s", $notif_msg);
            }
            $stmt2->execute();

            echo json_encode(['status' => 'success', 'message' => 'Registration submitted for approval!']);
        } else {
            throw new Exception('Database entry error: ' . $conn->error);
        }

    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>