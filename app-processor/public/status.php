<?php
require_once __DIR__ . '/../shared/Database.php';

header('Content-Type: application/json');

try {
    $pdo = Database::connect();
    $stmt = $pdo->query("
        SELECT id, filename, mime_type, status, summary, extracted_metadata,
               TO_CHAR(created_at, 'YYYY-MM-DD HH24:MI:SS') AS created_at
        FROM assets
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($assets as &$asset) {
        $asset['extracted_metadata'] = $asset['extracted_metadata']
            ? json_decode($asset['extracted_metadata'], true)
            : null;
    }

    echo json_encode($assets);
} catch (Throwable $e) {
    error_log('Status fetch failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch asset statuses.']);
}