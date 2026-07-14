<?php
session_start();

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['fileToUpload'])) {
    $files = $_FILES['fileToUpload'];
    
    // Check if it's an array (multiple files)
    if (is_array($files['name'])) {
        $totalFiles = count($files['name']);
        $successCount = 0;
        $errorCount = 0;
        
        for ($i = 0; $i < $totalFiles; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK && $files['name'][$i] !== '') {
                $fileName = basename($files['name'][$i]);
                $fileName = str_replace(array('/', '\\', '..'), '_', $fileName);
                $targetPath = $uploadDir . $fileName;
                
                if (move_uploaded_file($files['tmp_name'][$i], $targetPath)) {
                    $successCount++;
                } else {
                    $errorCount++;
                }
            }
        }
        
        if ($successCount > 0) {
            $_SESSION['message'] = "$successCount file(s) uploaded successfully." . ($errorCount > 0 ? " $errorCount file(s) failed." : "");
            $_SESSION['msg_type'] = "success";
        } else {
            $_SESSION['message'] = "Sorry, there was an error moving your file(s).";
            $_SESSION['msg_type'] = "error";
        }
    } else {
        // Fallback for single file (if array syntax wasn't used)
        if ($files['error'] === UPLOAD_ERR_OK && $files['name'] !== '') {
            $fileName = basename($files['name']);
            $fileName = str_replace(array('/', '\\', '..'), '_', $fileName);
            $targetPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($files['tmp_name'], $targetPath)) {
                $_SESSION['message'] = "File '$fileName' has been uploaded successfully.";
                $_SESSION['msg_type'] = "success";
            } else {
                $_SESSION['message'] = "Sorry, there was an error moving your file.";
                $_SESSION['msg_type'] = "error";
            }
        } else {
            $_SESSION['message'] = "Upload error.";
            $_SESSION['msg_type'] = "error";
        }
    }
} else {
    $_SESSION['message'] = "No file uploaded or invalid request.";
    $_SESSION['msg_type'] = "error";
}

header("Location: index.php");
exit;
