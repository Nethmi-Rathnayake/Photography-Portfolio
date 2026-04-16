<?php
/**
 * get_images.php
 * Returns a JSON array of image URLs.
 *
 * Usage:
 *   GET  get_images.php               → latest 20 public portfolio images
 *   GET  get_images.php?client_id=5   → all images for that client (requires
 *                                        valid session OR admin session)
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
require 'config.php';

header('Content-Type: application/json');

$clientId = isset($_GET['client_id']) ? (int)$_GET['client_id'] : 0;

try {
    if ($clientId > 0) {
        // --- Client portal or admin: return images for specific client ----

        // Security: only the logged-in client or an admin may request
        $isAdmin  = !empty($_SESSION['admin_logged_in']);
        $isClient = isset($_SESSION['client_id']) && (int)$_SESSION['client_id'] === $clientId;

        if (!$isAdmin && !$isClient) {
            echo json_encode([]);
            exit;
        }

        $stmt = $pdo->prepare(
            "SELECT image_path FROM client_images WHERE client_id = ? ORDER BY uploaded_at DESC"
        );
        $stmt->execute([$clientId]);

    } else {
        // --- Public portfolio: return the 20 most-recently uploaded images --
        $stmt = $pdo->query(
            "SELECT image_path FROM client_images ORDER BY uploaded_at DESC LIMIT 20"
        );
    }

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // FIX: Normalise paths to web-accessible URLs and skip missing files
    $urls = [];
    foreach ($rows as $path) {
        // Remove any leading slash duplicates, ensure single leading slash
        $webPath = '/' . ltrim(str_replace('\\', '/', $path), '/');

        // Map web path → filesystem path for existence check
        $fsPath = __DIR__ . '/' . ltrim($webPath, '/');

        if (file_exists($fsPath)) {
            $urls[] = $webPath;
        }
    }

    echo json_encode($urls);

} catch (PDOException $e) {
    error_log('get_images.php error: ' . $e->getMessage());
    echo json_encode([]);
}