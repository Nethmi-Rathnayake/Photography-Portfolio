<?php
require 'includes/db.php';

header('Content-Type: application/json');

// Check for file upload errors
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['status' => 'error', 'message' => 'No file uploaded or upload error.']);
    exit;
}

 $file = $_FILES['image'];
 $uploadDir = 'uploads/';

// Create upload directory if it doesn't exist
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Security: Validate File Type and Extension
 $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
 $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
 $maxSize = 5 * 1024 * 1024; // 5MB

 $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

// Use finfo to verify actual MIME type (not just extension)
 $finfo = finfo_open(FILEINFO_MIME_TYPE);
 $mime = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime, $allowedTypes) || !in_array($ext, $allowedExts)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid file type. Allowed: JPG, PNG, GIF, WEBP']);
    exit;
}

if ($file['size'] > $maxSize) {
    echo json_encode(['status' => 'error', 'message' => 'File size exceeds 5MB limit.']);
    exit;
}

// Generate unique filename to prevent overwriting
 $newFileName = uniqid('img_', true) . '.' . $ext;
 $targetFilePath = $uploadDir . $newFileName;

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $targetFilePath)) {
    // Return the path relative to the root for the frontend to display
    echo json_encode([
        'status' => 'success', 
        'message' => 'Upload successful',
        'path' => $targetFilePath
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to save file to server.']);
}
?>