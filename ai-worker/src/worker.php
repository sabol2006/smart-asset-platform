<?php
require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/AssetProcessor.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$envelope = json_decode(file_get_contents('php://input'), true);
if (!isset($envelope['message']['data'])) {
    http_response_code(400);
    exit('Invalid Pub/Sub message');
}

$eventData = json_decode(base64_decode($envelope['message']['data']), true);
$bucket = $eventData['bucket'] ?? null;
$name = $eventData['name'] ?? null;

if (!$bucket || !$name) {
    http_response_code(200);
    exit('Ignored: missing bucket or object name');
}

$gcsUri = "gs://{$bucket}/{$name}";

try {
    $pdo = Database::connect();
    $stmt = $pdo->prepare("SELECT id FROM assets WHERE storage_uri = :uri LIMIT 1");
    $stmt->execute(['uri' => $gcsUri]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        error_log("No DB record found for {$gcsUri}");
        http_response_code(200);
        exit('No matching asset record');
    }

    $processor = new AssetProcessor($pdo);
    $processor->processAsset($row['id']);

    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    error_log('Worker error: ' . $e->getMessage());
    http_response_code(200); // Acknowledge to prevent infinite Pub/Sub retry loops on permanent errors
    echo 'Handled error';
}