<?php
if (isset($_GET['file'])) {
    $requested_file = $_GET['file'];
    
    // Remove the leading '/cpmmis/' if it exists to fix the double-pathing
    $clean_path = str_replace('/cpmmis/', '/', $requested_file);
    $relative_path = ltrim($clean_path, '/');
    
    // Point to the root of your project
    $base_dir = realpath(__DIR__ . '/../'); 
    $full_path = $base_dir . '/' . $relative_path;

    if (file_exists($full_path)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.basename($full_path).'"');
        header('Content-Length: ' . filesize($full_path));
        readfile($full_path);
        exit;
    } else {
        die("Error: File not found at " . $full_path);
    }
}
?>