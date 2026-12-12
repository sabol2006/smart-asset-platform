<?php
session_start();
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../shared/Database.php';

use Google\Cloud\Storage\StorageClient;

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in to upload assets.']);
    exit;
}

if (empty($_FILES['asset']['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded.']);
    exit;
}

$allowedMimes = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/pdf',
    'audio/mpeg',
    'audio/wav',
    'audio/mp3',
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($_FILES['asset']['tmp_name']);

if (!in_array($mimeType, $allowedMimes, true)) {
    http_response_code(415);
    echo json_encode(['error' => "Unsupported file type: {$mimeType}. Allowed: JPEG, PNG, WEBP, PDF, MP3, WAV."]);
    exit;
}

try {
    $pdo = Database::connect();

    // Enforce Free tier quota (3 assets max)
    $userStmt = $pdo->prepare('SELECT plan_tier FROM users WHERE id = :uid');
    $userStmt->execute(['uid' => $_SESSION['user_id']]);
    $planTier = $userStmt->fetchColumn() ?: 'FREE';

    if ($planTier !== 'PRO') {
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE user_id = :uid');
        $countStmt->execute(['uid' => $_SESSION['user_id']]);
        if ((int) $countStmt->fetchColumn() >= 3) {
            http_response_code(402);
            echo json_encode([
                'error' => 'Free tier limit reached (3/3 assets). Upgrade to Pro ($19/mo) for unlimited uploads.',
                'upgrade_required' => true,
            ]);
            exit;
        }
    }

    $originalName = basename($_FILES['asset']['name']);
    $envMode = getenv('ENV_MODE') ?: 'LOCAL';

    if ($envMode === 'CLOUD') {
        $bucketName = getenv('GCS_BUCKET_NAME');
        $storage = new StorageClient();
        $bucket = $storage->bucket($bucketName);

        $objectName = 'uploads/' . uniqid('', true) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
        $bucket->upload(fopen($_FILES['asset']['tmp_name'], 'r'), [
            'name' => $objectName,
        ]);
        $storageUri = "gs://{$bucketName}/{$objectName}";
    } else {
        $storageUri = 'local://' . uniqid('', true) . '_' . $originalName;
    }

    $stmt = $pdo->prepare('
        INSERT INTO assets (user_id, filename, mime_type, storage_uri, status)
        VALUES (:uid, :filename, :mime_type, :storage_uri, \'PENDING\')
        RETURNING id
    ');
    $stmt->execute([
        'uid' => $_SESSION['user_id'],
        'filename' => $originalName,
        'mime_type' => $mimeType,
        'storage_uri' => $storageUri,
    ]);

    echo json_encode([
        'success' => true,
        'id' => $stmt->fetchColumn(),
        'status' => 'PENDING',
    ]);
} catch (Throwable $e) {
    error_log('Upload error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Upload failed: ' . $e->getMessage()]);
}