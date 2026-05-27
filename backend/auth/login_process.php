<?php
session_start();
header('Content-Type: application/json');
include(__DIR__ . '/../db_config.php');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($token)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid security token. Please refresh the page.']);
        exit();
    }

    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';

    if (empty($user) || empty($pass)) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill all fields.']);
        exit();
    }

    $login_found = false;

    // 1. CHECK ADMIN TABLE (hashed password)
    $stmt = $conn->prepare("SELECT * FROM admin WHERE username = ? LIMIT 1");
    $stmt->bind_param("s", $user);
    $stmt->execute();
    $admin_result = $stmt->get_result();
    if ($admin_result->num_rows > 0) {
        $row = $admin_result->fetch_assoc();
        if (password_verify($pass, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role'] = 'admin';
            $_SESSION['username'] = $row['username'];
            $login_found = true;
        }
    }

    // 2. CHECK ADVISER TABLE (hashed password)
    if (!$login_found) {
        $stmt = $conn->prepare("SELECT * FROM adviser WHERE username = ? LIMIT 1");
        $stmt->bind_param("s", $user);
        $stmt->execute();
        $adv_result = $stmt->get_result();
        if ($adv_result->num_rows > 0) {
            $row = $adv_result->fetch_assoc();
            if (password_verify($pass, $row['password'])) {
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['role'] = 'adviser';
                $_SESSION['username'] = $row['username'];
                $login_found = true;
            }
        }
    }

    // 3. CHECK GROUP TABLE
    if (!$login_found) {
        $stmt = $conn->prepare("SELECT * FROM `group` WHERE username = ? LIMIT 1");
        $stmt->bind_param("s", $user);
        $stmt->execute();
        $group_result = $stmt->get_result();
        if ($group_result->num_rows > 0) {
            $row = $group_result->fetch_assoc();

            if (password_verify($pass, $row['password'])) {

                if (($row['status'] ?? '') === 'pending') {
                    echo json_encode([
                        'status' => 'pending',
                        'message' => 'Your account is pending. Please wait for admin approval.'
                    ]);
                    exit();
                }

                $_SESSION['user_id'] = $row['id'];
                $_SESSION['role'] = 'group';
                $_SESSION['username'] = $row['username'];
                $login_found = true;
            }
        }
    }

    if ($login_found) {
        $lifespan = 30 * 24 * 60 * 60;
        session_set_cookie_params($lifespan, '/');
        ini_set('session.cookie_lifetime', $lifespan);

        $user_agent = $_SERVER['HTTP_USER_AGENT'];
        $device = "Unknown Device";
        if (preg_match('/Mobile/i', $user_agent)) $device = "Mobile Device";
        elseif (preg_match('/Windows/i', $user_agent)) $device = "Windows PC";
        elseif (preg_match('/Mac/i', $user_agent)) $device = "Macintosh";

        $ip = $_SERVER['REMOTE_ADDR'];
        $role = $_SESSION['role'];
        $u_id = $_SESSION['user_id'];

        $stmt = $conn->prepare("INSERT INTO login_logs (user_id, role, device_info, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $u_id, $role, $device, $ip);
        $stmt->execute();

        $redirect_url = "";
        if ($role === 'admin') {
            $redirect_url = "admin/admin_dashboard.php";
        } elseif ($role === 'adviser') {
            $redirect_url = "adviser/adviser_dashboard.php";
        } elseif ($role === 'group') {
            $redirect_url = "group/group_dashboard.php";
        }

        echo json_encode([
            'status' => 'success',
            'role' => $role,
            'redirect' => $redirect_url
        ]);
        exit();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'The user or password you entered is incorrect.']);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>