<?php
session_start();
include(__DIR__ . '/../db_config.php');

// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

$error_log_path = __DIR__ . '/../../uploads/archive/upload_errors.log';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $_SESSION['role'] === 'admin') {
    
    // 1. Validate File Extension
    if (!isset($_FILES["pdf_file"]) || $_FILES["pdf_file"]["error"] !== UPLOAD_ERR_OK) {
        $err_code = isset($_FILES["pdf_file"]) ? $_FILES["pdf_file"]["error"] : 'NO_FILE';
        $msg = "Upload error (code: $err_code). File too large or not sent.";
        file_put_contents($error_log_path, date('Y-m-d H:i:s') . " - $msg\n", FILE_APPEND);
        header("Location: ../../admin/archive.php?error=failed&reason=upload_error");
        exit();
    }

    $allowed_extensions = ['pdf'];
    $file_ext = strtolower(pathinfo($_FILES["pdf_file"]["name"], PATHINFO_EXTENSION));

    if (!in_array($file_ext, $allowed_extensions)) {
        header("Location: ../../admin/archive.php?error=invalid_format");
        exit();
    }

    // 2. Sanitize Inputs
    $title = trim(mysqli_real_escape_string($conn, $_POST['title']));
    $adviser = mysqli_real_escape_string($conn, $_POST['adviser']);
    $year = mysqli_real_escape_string($conn, $_POST['year']); 
    $category = mysqli_real_escape_string($conn, $_POST['category']);

    // --- DUPLICATION CHECK ---
    $check_stmt = $conn->prepare("SELECT id FROM capstone_archive WHERE title = ?");
    $check_stmt->bind_param("s", $title);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        header("Location: ../../admin/archive.php?error=duplicate");
        exit();
    }
    $check_stmt->close();
    
    // 3. Setup Directory and Filename
    $target_dir = __DIR__ . "/../../uploads/archive/";
    if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);

    $clean_title = preg_replace('/[^A-Za-z0-9]/', '_', $title);
    $final_name = $clean_title . "_" . time() . "." . $file_ext;
    $target_file = $target_dir . $final_name;

    // 4. Move File and Insert
    if (move_uploaded_file($_FILES["pdf_file"]["tmp_name"], $target_file)) {
        $stmt = $conn->prepare("INSERT INTO capstone_archive (title, adviser, year, file_path, category) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            $db_err = $conn->error;
            file_put_contents($error_log_path, date('Y-m-d H:i:s') . " - Prepare failed: $db_err\n", FILE_APPEND);
            die("DB Prepare Error: " . $db_err);
        }
        $stmt->bind_param("sssss", $title, $adviser, $year, $final_name, $category);
        
        if ($stmt->execute()) {
            $archive_id = $conn->insert_id;
            
            // --- AUTOMATED GLOBAL NOTIFICATION BROADCAST ---
            $notif_msg = "Capstone Archive Added: " . $title;

            $broadcast_sql = "
                SELECT id, 'admin' as target_role FROM admin
                UNION
                SELECT id, 'adviser' as target_role FROM adviser
                UNION
                SELECT id, 'group' as target_role FROM `group`
            ";

            $all_users = mysqli_query($conn, $broadcast_sql);

            if ($all_users) {
                $stmt_notif = $conn->prepare("INSERT INTO notifications (user_id, user_role, message, is_read, reference_id) VALUES (?, ?, ?, 0, ?)");
                while ($user = mysqli_fetch_assoc($all_users)) {
                    $stmt_notif->bind_param("issi", $user['id'], $user['target_role'], $notif_msg, $archive_id);
                    $stmt_notif->execute();
                }
                $stmt_notif->close();
            }
            
            // UPDATED SUCCESS REDIRECT TO TRIGGER YOUR FRONTEND TOAST
            header("Location: ../../admin/archive.php?status=success&upload=success");
            exit();
        } else {
            $db_err = $stmt->error;
            file_put_contents($error_log_path, date('Y-m-d H:i:s') . " - Execute failed: $db_err\n", FILE_APPEND);
            die("DB Execute Error: " . $db_err);
        }
    } else {
        $php_err = error_get_last();
        $err_msg = $php_err ? $php_err['message'] : 'Unknown move_uploaded_file failure';
        file_put_contents($error_log_path, date('Y-m-d H:i:s') . " - move_uploaded_file failed: $err_msg | tmp_name: " . ($_FILES["pdf_file"]["tmp_name"] ?? 'none') . " | target: $target_file\n", FILE_APPEND);
        die("Upload Error: Could not move file. Check $error_log_path for details.");
    }
}
header("Location: ../../admin/archive.php?error=failed");
exit();
?>
