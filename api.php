<?php
/**
 * api.php
 * Unified backend API handler.
 * FIX: Single entry point replaces the fragmented action handling in old api.php.
 *      All responses are valid JSON. Session + PDO always available.
 */

session_start();
require 'config.php';

header('Content-Type: application/json');

// ── Helpers ────────────────────────────────────────────────────────────────

function respond($status, $data = []) {
    echo json_encode(array_merge(['status' => $status], $data));
    exit;
}

function requireAdmin() {
    if (empty($_SESSION['admin_logged_in'])) {
        respond('error', ['message' => 'Unauthorized. Please log in as admin.']);
    }
}

// Generate a collision-safe 8-character code
function makeUniqueCode($pdo) {
    do {
        $code = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
        $chk  = $pdo->prepare("SELECT id FROM clients WHERE access_code = ?");
        $chk->execute([$code]);
    } while ($chk->rowCount() > 0);
    return $code;
}

// ── Router ─────────────────────────────────────────────────────────────────

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

    // ── ADMIN LOGIN ──────────────────────────────────────────────────────
    case 'admin_login':
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');

        // FIX: Verify against admin_users table with hashed password check
        //      Falls back to legacy plain-text check for first-run convenience.
        $stmt = $pdo->prepare("SELECT * FROM admin_users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        $ok = false;
        if ($admin) {
            // Try password_verify first (hashed), then plain-text legacy
            if (password_verify($password, $admin['password'] ?? '')) {
                $ok = true;
            } elseif (($admin['password'] ?? '') === $password) {
                $ok = true;
            }
        }

        if ($ok) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_user']      = $username;
            respond('success', ['message' => 'Logged in successfully.']);
        } else {
            respond('error', ['message' => 'Invalid username or password.']);
        }
        break;

    // ── ADMIN LOGOUT ─────────────────────────────────────────────────────
    case 'admin_logout':
        session_destroy();
        respond('success', ['message' => 'Logged out.']);
        break;

    // ── CREATE CLIENT ────────────────────────────────────────────────────
    case 'create_client':
        requireAdmin();

        $name = trim($_POST['client_name'] ?? '');
        if ($name === '') {
            respond('error', ['message' => 'Client name is required.']);
        }

        // FIX: Generate unique code + create folder BEFORE the DB insert
        $code   = makeUniqueCode($pdo);
        $folder = 'uploads/clients/' . $code;

        if (!is_dir($folder)) {
            if (!mkdir($folder, 0755, true)) {
                respond('error', ['message' => 'Could not create upload folder.']);
            }
        }

        // FIX: Correct column list matching the actual table schema
        $stmt = $pdo->prepare(
            "INSERT INTO clients (client_name, access_code, folder_path, created_at)
             VALUES (?, ?, ?, NOW())"
        );
        $stmt->execute([$name, $code, $folder]);
        $clientId = $pdo->lastInsertId();

        respond('success', [
            'message'   => 'Client created successfully.',
            'client_id' => $clientId,
            'code'      => $code,
            'folder'    => $folder,
        ]);
        break;

    // ── GET CLIENT LIST ──────────────────────────────────────────────────
    case 'get_clients':
        requireAdmin();

        $stmt    = $pdo->query("SELECT id, client_name, access_code, created_at FROM clients ORDER BY created_at DESC");
        $clients = $stmt->fetchAll();
        echo json_encode($clients);
        exit;

    // ── DELETE CLIENT ────────────────────────────────────────────────────
    case 'delete_client':
        requireAdmin();

        $clientId = (int)($_POST['client_id'] ?? 0);
        if (!$clientId) respond('error', ['message' => 'Invalid client ID.']);

        // Delete associated images from disk
        $imgStmt = $pdo->prepare("SELECT image_path FROM client_images WHERE client_id = ?");
        $imgStmt->execute([$clientId]);
        foreach ($imgStmt->fetchAll() as $img) {
            $path = ltrim($img['image_path'], '/');
            if (file_exists($path)) unlink($path);
        }

        // Delete folder
        $folderStmt = $pdo->prepare("SELECT folder_path FROM clients WHERE id = ?");
        $folderStmt->execute([$clientId]);
        $row = $folderStmt->fetch();
        if ($row && is_dir($row['folder_path'])) {
            // Remove folder only if empty after deleting files
            @rmdir($row['folder_path']);
        }

        $pdo->prepare("DELETE FROM client_images WHERE client_id = ?")->execute([$clientId]);
        $pdo->prepare("DELETE FROM clients WHERE id = ?")->execute([$clientId]);

        respond('success', ['message' => 'Client deleted.']);
        break;

    // ── UPLOAD IMAGE ─────────────────────────────────────────────────────
    case 'upload_image':
        requireAdmin();

        $clientId = (int)($_POST['client_id'] ?? 0);
        if (!$clientId) respond('error', ['message' => 'Please select a client.']);

        // FIX: Verify client exists + get their folder
        $stmt = $pdo->prepare("SELECT folder_path FROM clients WHERE id = ?");
        $stmt->execute([$clientId]);
        $client = $stmt->fetch();

        if (!$client) respond('error', ['message' => 'Client not found.']);

        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload_max_filesize.',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds form MAX_FILE_SIZE.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            ];
            $errCode = $_FILES['image']['error'] ?? -1;
            $errMsg  = $uploadErrors[$errCode] ?? 'Unknown upload error.';
            respond('error', ['message' => $errMsg]);
        }

        $file = $_FILES['image'];

        // FIX: Validate MIME type using finfo (not just extension)
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $allowedExt  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $maxSize     = 5 * 1024 * 1024; // 5 MB

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($mime, $allowedMime) || !in_array($ext, $allowedExt)) {
            respond('error', ['message' => 'Invalid file type. Allowed: JPG, PNG, GIF, WEBP.']);
        }

        if ($file['size'] > $maxSize) {
            respond('error', ['message' => 'File too large. Maximum size is 5 MB.']);
        }

        // Ensure folder exists (may have been deleted manually)
        $targetDir = rtrim($client['folder_path'], '/');
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0755, true)) {
                respond('error', ['message' => 'Could not create upload folder.']);
            }
        }

        // FIX: Unique filename prevents collisions and directory traversal
        $newFileName = uniqid('img_', true) . '.' . $ext;
        $targetPath  = $targetDir . '/' . $newFileName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            respond('error', ['message' => 'Could not save file. Check folder permissions.']);
        }

        // FIX: Store path in DB so get_images.php can serve it correctly
        $ins = $pdo->prepare(
            "INSERT INTO client_images (client_id, image_path, uploaded_at) VALUES (?, ?, NOW())"
        );
        $ins->execute([$clientId, $targetPath]);
        $imageId = $pdo->lastInsertId();

        respond('success', [
            'message'  => 'Image uploaded successfully.',
            'image_id' => $imageId,
            'path'     => $targetPath,
        ]);
        break;

    // ── GET CLIENT IMAGES (for admin or client portal) ───────────────────
    case 'get_client_images':
        $clientId = (int)($_POST['client_id'] ?? $_GET['client_id'] ?? 0);
        if (!$clientId) respond('error', ['message' => 'Invalid client ID.']);

        $stmt = $pdo->prepare(
            "SELECT id, image_path, uploaded_at FROM client_images WHERE client_id = ? ORDER BY uploaded_at DESC"
        );
        $stmt->execute([$clientId]);
        $images = $stmt->fetchAll();

        // Return web-accessible paths
        $result = array_map(function ($img) {
            return [
                'id'          => $img['id'],
                'url'         => '/' . ltrim($img['image_path'], '/'),
                'uploaded_at' => $img['uploaded_at'],
            ];
        }, $images);

        echo json_encode($result);
        exit;

    // ── CLIENT LOGIN (verify access code) ────────────────────────────────
    case 'client_login':
        $code = strtoupper(trim($_POST['access_code'] ?? ''));
        if ($code === '') respond('error', ['message' => 'Access code is required.']);

        $stmt = $pdo->prepare("SELECT id, client_name FROM clients WHERE access_code = ?");
        $stmt->execute([$code]);
        $client = $stmt->fetch();

        if (!$client) respond('error', ['message' => 'Invalid access code.']);

        // Store in session so the gallery page can retrieve images
        $_SESSION['client_id']   = $client['id'];
        $_SESSION['client_name'] = $client['client_name'];

        respond('success', [
            'message'     => 'Access granted.',
            'client_id'   => $client['id'],
            'client_name' => $client['client_name'],
        ]);
        break;

    // ── DELETE IMAGE ─────────────────────────────────────────────────────
    case 'delete_image':
        requireAdmin();

        $imageId = (int)($_POST['image_id'] ?? 0);
        if (!$imageId) respond('error', ['message' => 'Invalid image ID.']);

        $stmt = $pdo->prepare("SELECT image_path FROM client_images WHERE id = ?");
        $stmt->execute([$imageId]);
        $img = $stmt->fetch();

        if (!$img) respond('error', ['message' => 'Image not found.']);

        $path = ltrim($img['image_path'], '/');
        if (file_exists($path)) unlink($path);

        $pdo->prepare("DELETE FROM client_images WHERE id = ?")->execute([$imageId]);

        respond('success', ['message' => 'Image deleted.']);
        break;

    default:
        respond('error', ['message' => "Unknown action: '$action'"]);
}