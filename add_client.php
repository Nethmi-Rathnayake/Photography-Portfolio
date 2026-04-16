<?php
// add_client.php
require 'config.php';

header('Content-Type: application/json');

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Request Method. Use POST.']);
    exit;
}

// 1. Retrieve and Sanitize Inputs
 $clientName = isset($_POST['client_name']) ? trim($_POST['client_name']) : '';
 $clientEmail = isset($_POST['client_email']) ? trim($_POST['client_email']) : '';

// 2. Validate Inputs
if (empty($clientName)) {
    echo json_encode(['status' => 'error', 'message' => 'Client Name is required']);
    exit;
}

if (empty($clientEmail) || !filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Valid Email is required']);
    exit;
}

try {
    // 3. Generate Access Code and Folder Path
    $accessCode = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
    $folderPath = 'uploads/clients/' . $accessCode;

    // 4. Create Folder if it doesn't exist
    if (!is_dir($folderPath)) {
        mkdir($folderPath, 0777, true);
    }

    // 5. Prepare SQL Insert Query (Secure - Prevents SQL Injection)
    $sql = "INSERT INTO clients (client_name, client_email, access_code, folder_path, created_at) 
            VALUES (?, ?, ?, ?, NOW())";
    
    $stmt = $pdo->prepare($sql);
    
    // 6. Execute Query with parameters
    $result = $stmt->execute([$clientName, $clientEmail, $accessCode, $folderPath]);

    if ($result) {
        // Success
        echo json_encode([
            'status' => 'success', 
            'message' => 'Client added successfully!',
            'access_code' => $accessCode
        ]);
    } else {
        // Logic error (should be caught by exception, but fallback here)
        echo json_encode(['status' => 'error', 'message' => 'Failed to insert data']);
    }

} catch (PDOException $e) {
    // Catch SQL Errors
    echo json_encode([
        'status' => 'error', 
        'message' => 'Database Error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    // Catch General Errors
    echo json_encode([
        'status' => 'error', 
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>