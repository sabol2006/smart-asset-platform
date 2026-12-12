<?php
require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/AssetProcessor.php';

echo "Starting local AI worker poller...\n";

$pdo = Database::connect();
$processor = new AssetProcessor($pdo);

while (true) {
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->query("
            SELECT id FROM assets
            WHERE status = 'PENDING'
            ORDER BY created_at ASC
            LIMIT 1
            FOR UPDATE SKIP LOCKED
        ");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $pdo->commit();

        if ($row) {
            echo "Processing asset ID: {$row['id']}\n";
            $processor->processAsset($row['id']);
            echo "Finished asset ID: {$row['id']}\n";
        } else {
            sleep(2);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Poller error: " . $e->getMessage());
        sleep(3);
    }
}