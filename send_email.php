<?php
/**
 * send_email.php
 * Handles the public contact form submission.
 * FIX: Reads JSON body correctly, validates all fields, saves to DB,
 *      and optionally writes a log file as fallback.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

require 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed.']);
    exit;
}

// FIX: Support both JSON body and regular form POST
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (strpos($contentType, 'application/json') !== false) {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
} else {
    $input = $_POST;
}

$name    = trim(strip_tags($input['name']    ?? ''));
$email   = trim(filter_var($input['email'] ?? '', FILTER_SANITIZE_EMAIL));
$message = trim(strip_tags($input['message'] ?? ''));

if ($name === '' || $email === '' || $message === '') {
    echo json_encode(['status' => 'error', 'message' => 'All fields are required.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
    exit;
}

try {
    // FIX: Ensure the table exists (idempotent, won't error if already present)
    $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        name       VARCHAR(100)  NOT NULL,
        email      VARCHAR(100)  NOT NULL,
        message    TEXT          NOT NULL,
        created_at TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmt = $pdo->prepare(
        "INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)"
    );
    $stmt->execute([$name, $email, $message]);

    // Optional: also write to a plain-text log file for quick admin review
    $logFile = __DIR__ . '/messages.txt';
    $entry = str_repeat('=', 40) . "\n"
           . "Time: " . date('Y-m-d H:i:s') . "\n"
           . "Name: $name\n"
           . "Email: $email\n"
           . "Message:\n$message\n"
           . str_repeat('=', 40) . "\n";
    file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);

    echo json_encode(['status' => 'success', 'message' => 'Message sent successfully!']);

} catch (PDOException $e) {
    error_log('send_email.php PDO error: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error. Please try again later.']);
}