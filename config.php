<?php
/**
 * config.php
 * Database connection configuration
 * FIX: Suppressed display errors to prevent JSON corruption from PHP notices
 */

// Log errors to file, never display them (prevents corrupting JSON API responses)
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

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
    // If it's an AJAX/API call, return JSON error
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $isApiCall = isset($_SERVER['HTTP_ACCEPT']) &&
                 strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;

    if ($isAjax || $isApiCall) {
        header('Content-Type: application/json');
        echo json_encode([
            'status'  => 'error',
            'message' => 'Database connection failed. Check port 3307 is running.'
        ]);
    } else {
        die("<h1>Database Error</h1><p>Could not connect to MySQL on port 3307.<br>" .
            htmlspecialchars($e->getMessage()) . "</p>");
    }
    exit;
}