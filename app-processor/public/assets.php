<?php
session_start();
require_once __DIR__ . '/../shared/Database.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

try {
    $pdo = Database::connect();
    $stmt = $pdo->prepare('
        SELECT id, filename, mime_type, status, summary, extracted_metadata, created_at
        FROM assets
        WHERE user_id = :uid
        ORDER BY created_at DESC
    ');
    $stmt->execute(['uid' => $_SESSION['user_id']]);
    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($assets as &$row) {
        $row['extracted_metadata'] = $row['extracted_metadata']
            ? json_decode($row['extracted_metadata'], true)
            : null;
    }

    echo json_encode($assets);
} catch (Throwable $e) {
    error_log('Assets fetch error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to load assets.']);
}