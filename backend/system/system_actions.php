<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$action = $_GET['action'] ?? '';
$isApi = isset($_GET['api']);

if ($action === 'optimize_db') {
    $tables = [];
    $table_query = $conn->query("SHOW TABLES");
    while ($row = $table_query->fetch_row()) {
        $tables[] = $row[0];
    }

    if (!empty($tables)) {
        $table_list = implode(", ", array_map(function($t) { return "`$t`"; }, $tables));
        $conn->query("OPTIMIZE TABLE $table_list");
    }

    $tables_q = $conn->query("SHOW TABLE STATUS");
    $total_size = 0;
    while ($row = $tables_q->fetch_assoc()) {
        $total_size += ($row['Data_length'] + $row['Index_length']);
    }
    $db_size_mb = round($total_size / 1024 / 1024, 2);

    if ($isApi) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'new_size' => $db_size_mb]);
        exit();
    } else {
        header("Location: ../../admin/maintenance.php?optimization=success");
        exit();
    }

} elseif ($action === 'clear_logs') {
    $conn->query("SET FOREIGN_KEY_CHECKS=0");
    $conn->query("TRUNCATE TABLE `notifications`");
    $conn->query("TRUNCATE TABLE `login_logs`");
    $conn->query("SET FOREIGN_KEY_CHECKS=1");

    if ($isApi) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success']);
        exit();
    } else {
        header("Location: ../../admin/maintenance.php?purge=success");
        exit();
    }
} else {
    header("Location: ../../admin/maintenance.php");
    exit();
}
?>