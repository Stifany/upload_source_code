<?php
if (isset($_GET['file'])) {
    $fileName = $_GET['file'];
    $fileName = str_replace(array('/', '\\', '..'), '_', $fileName); // Prevent dir traversal
    
    $filePath = __DIR__ . '/uploads/' . $fileName;
    
    if (file_exists($filePath)) {
        // Force the download
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit;
    } else {
        die("Error: File not found.");
    }
} else {
    die("Error: No file specified.");
}
