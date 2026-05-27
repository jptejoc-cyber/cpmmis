<?php
session_start();
include(__DIR__ . '/../db_config.php');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['adviser', 'admin'])) {
    http_response_code(403);
    die("Unauthorized access.");
}

$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
if (!$group_id) {
    die("Invalid group ID.");
}

$stmt = $conn->prepare("SELECT username FROM `group` WHERE id = ?");
$stmt->bind_param("i", $group_id);
$stmt->execute();
$group_data = $stmt->get_result()->fetch_assoc();
if (!$group_data) {
    die("Group not found.");
}
$group_name = preg_replace('/[^A-Za-z0-9_\-]/', '_', $group_data['username']);

$stmt = $conn->prepare("
    SELECT chapter_number, file_path, document_name
    FROM group_submissions
    WHERE group_id = ? AND status = 'approved'
    ORDER BY chapter_number ASC
");
$stmt->bind_param("i", $group_id);
$stmt->execute();
$subs_result = $stmt->get_result();

if ($subs_result->num_rows === 0) {
    die("No approved chapters found for this group.");
}

$submissions = [];
while ($row = $subs_result->fetch_assoc()) {
    $submissions[$row['chapter_number']] = $row;
}

$required = [1, 2, 3, 4, 5];
$missing = array_diff($required, array_keys($submissions));
if (!empty($missing)) {
    die("Not all chapters are approved yet. Missing: Chapter(s) " . implode(', ', $missing));
}

$zip_filename = $group_name . '_Final_Project_' . date('Ymd') . '.zip';
$zip_temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zip_filename;

$zip = new ZipArchive();
if ($zip->open($zip_temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    die("Could not create ZIP file.");
}

$uploads_dir = __DIR__ . '/../../uploads/submissions/';
$all_found = true;

foreach ($required as $ch_num) {
    $sub = $submissions[$ch_num];
    $file_path = $uploads_dir . $sub['file_path'];

    if (file_exists($file_path)) {
        $ext = strtolower(pathinfo($sub['file_path'], PATHINFO_EXTENSION));
        $entry_name = "Chapter_{$ch_num}." . $ext;
        $zip->addFile($file_path, $entry_name);
    } else {
        $all_found = false;
        $zip->addFromString("Chapter_{$ch_num}_MISSING.txt", "The file for Chapter {$ch_num} was not found on the server.");
    }
}

$readme_content = "FINAL PROJECT COMPILATION\n";
$readme_content .= "=========================\n\n";
$readme_content .= "Group: " . $group_data['username'] . "\n";
$readme_content .= "Generated: " . date('F d, Y h:i A') . "\n\n";
$readme_content .= "Contents:\n";
foreach ($required as $ch_num) {
    $sub = $submissions[$ch_num];
    $readme_content .= "  - Chapter_{$ch_num} (Original: " . $sub['document_name'] . ")\n";
}
$readme_content .= "\nAll files approved by adviser.\n";
$zip->addFromString('README.txt', $readme_content);

$zip->close();

if (file_exists($zip_temp)) {
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zip_filename . '"');
    header('Content-Length: ' . filesize($zip_temp));
    header('Pragma: no-cache');
    header('Expires: 0');
    ob_clean();
    flush();
    readfile($zip_temp);
    unlink($zip_temp);
    exit();
} else {
    die("Failed to generate ZIP file.");
}
?>