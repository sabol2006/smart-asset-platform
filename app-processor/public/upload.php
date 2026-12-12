<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../shared/Database.php';

use Google\Cloud\Storage\StorageClient;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['asset'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded.']);
    exit;
}

$file = $_FILES['asset'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'File upload error code: ' . $file['error']]);
    exit;
}

$mimeType = mime_content_type($file['tmp_name']);
$allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/pdf',
    'audio/mpeg',
    'audio/mp3',
    'audio/wav',
    'audio/x-wav'
];

if (!in_array($mimeType, $allowedTypes, true)) {
    http_response_code(415);
    echo json_encode(['error' => "Unsupported file type: {$mimeType}. Allowed: JPEG, PNG, WEBP, PDF, MP3, WAV."]);
    exit;
}

$envMode = getenv('ENV_MODE') ?: 'LOCAL';
$safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($file['name']));
$filename = uniqid('', true) . '_' . $safeBase;

try {
    $pdo = Database::connect();

    if ($envMode === 'CLOUD') {
        $bucketName = getenv('GCS_BUCKET_NAME');
        if (!$bucketName) {
            throw new RuntimeException('GCS_BUCKET_NAME environment variable is not set.');
        }

        $storageUri = "gs://{$bucketName}/{$filename}";

        // Insert DB record BEFORE GCS upload so the row exists when Pub/Sub triggers ai-worker
        $stmt = $pdo->prepare("
            INSERT INTO assets (filename, mime_type, storage_uri, status)
            VALUES (:filename, :mime_type, :storage_uri, 'PENDING')
            RETURNING id
        ");
        $stmt->execute([
            'filename'    => $safeBase,
            'mime_type'   => $mimeType,
            'storage_uri' => $storageUri,
        ]);
        $assetId = $stmt->fetchColumn();

        $storage = new StorageClient();
        $bucket = $storage->bucket($bucketName);
        $bucket->upload(fopen($file['tmp_name'], 'r'), [
            'name' => $filename,
            'metadata' => ['contentType' => $mimeType],
        ]);
    } else {
        $uploadDir = '/var/www/html/storage/uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $storageUri = $uploadDir . $filename;
        if (!move_uploaded_file($file['tmp_name'], $storageUri)) {
            throw new RuntimeException('Failed to save uploaded file to local storage.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO assets (filename, mime_type, storage_uri, status)
            VALUES (:filename, :mime_type, :storage_uri, 'PENDING')
            RETURNING id
        ");
        $stmt->execute([
            'filename'    => $safeBase,
            'mime_type'   => $mimeType,
            'storage_uri' => $storageUri,
        ]);
        $assetId = $stmt->fetchColumn();
    }

    echo json_encode([
        'status' => 'uploaded',
        'id'     => $assetId,
        'uri'    => $storageUri,
    ]);
} catch (Throwable $e) {
    error_log('Upload failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Upload failed: ' . $e->getMessage()]);
}