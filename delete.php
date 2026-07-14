<?php
session_start();

if (isset($_GET['file'])) {
    $fileName = $_GET['file'];
    $fileName = str_replace(array('/', '\\', '..'), '_', $fileName); // Prevent dir traversal
    
    $filePath = __DIR__ . '/uploads/' . $fileName;
    
    if (file_exists($filePath)) {
        if (unlink($filePath)) {
            $_SESSION['message'] = "File '$fileName' was permanently deleted.";
            $_SESSION['msg_type'] = "success";
        } else {
            $_SESSION['message'] = "Error deleting file '$fileName'.";
            $_SESSION['msg_type'] = "error";
        }
    } else {
        $_SESSION['message'] = "File not found.";
        $_SESSION['msg_type'] = "error";
    }
} else {
    $_SESSION['message'] = "No file specified.";
    $_SESSION['msg_type'] = "error";
}

header("Location: index.php");
exit;
