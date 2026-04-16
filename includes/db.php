<?php
// Turn OFF display of PHP errors on screen to prevent JS corruption
// (Errors will go to the server log instead)
ini_set('display_errors', 0);
ini_set('log_errors', 1);

 $host = '127.0.0.1';
 $port = '3307';
 $db   = 'dark_portfolio';
 $user = 'root';
 $pass = '';

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    // Detect if this is an AJAX request (API call)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'DB Connection Failed (Port 3307): ' . $e->getMessage()]);
        exit;
    } else {
        // For normal page loads, show a clean HTML message
        die("<h1>Database Error</h1><p>Could not connect to MySQL on Port 3307. Please check configuration.</p>");
    }
}
?>