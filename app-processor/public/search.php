<?php
session_start();
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../shared/Database.php';

use Google\Cloud\AIPlatform\V1\Client\PredictionServiceClient;
use Google\Cloud\AIPlatform\V1\PredictRequest;
use Google\Cloud\Storage\StorageClient;
use Google\Protobuf\Struct;
use Google\Protobuf\Value;

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in to search your assets.']);
    exit;
}

$tempObject = null;

try {
    $pdo = Database::connect();
    $envMode = getenv('ENV_MODE') ?: 'LOCAL';
    $textQuery = trim($_POST['q'] ?? '');
    $hasImage = !empty($_FILES['query_image']['tmp_name']);

    if (!$hasImage && $textQuery === '') {
        echo json_encode([]);
        exit;
    }

    // Lock Cross-Modal Image Search to Pro tier
    if ($hasImage) {
        $tierStmt = $pdo->prepare('SELECT plan_tier FROM users WHERE id = :uid');
        $tierStmt->execute(['uid' => $_SESSION['user_id']]);
        $planTier = $tierStmt->fetchColumn() ?: 'FREE';

        if ($planTier !== 'PRO') {
            http_response_code(402);
            echo json_encode([
                'error' => 'Cross-Modal Image Search is a Pro feature. Upgrade to Pro ($19/mo) to unlock.',
                'upgrade_required' => true,
            ]);
            exit;
        }
    }

    // LOCAL mode fallback
    if ($envMode === 'LOCAL') {
        $like = '%' . ($textQuery !== '' ? $textQuery : '') . '%';
        $stmt = $pdo->prepare("
            SELECT id, filename, mime_type, status, summary, extracted_metadata,
                   1.0 AS similarity
            FROM assets
            WHERE user_id = :uid
              AND status = 'COMPLETED'
              AND (filename ILIKE :q OR summary ILIKE :q OR extracted_metadata::text ILIKE :q)
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute(['uid' => $_SESSION['user_id'], 'q' => $like]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($results as &$row) {
            $row['extracted_metadata'] = $row['extracted_metadata']
                ? json_decode($row['extracted_metadata'], true)
                : null;
        }
        echo json_encode($results);
        exit;
    }

    // CLOUD mode: Cross-modal vector search via Vertex AI multimodalembedding@001
    $projectId = getenv('GCP_PROJECT_ID');
    $location = getenv('GCP_LOCATION') ?: 'us-central1';

    $client = new PredictionServiceClient([
        'apiEndpoint' => "{$location}-aiplatform.googleapis.com",
    ]);

    $endpoint = "projects/{$projectId}/locations/{$location}/publishers/google/models/multimodalembedding@001";
    $fields = [];

    if ($hasImage) {
        $bucketName = getenv('GCS_BUCKET_NAME');
        $storage = new StorageClient();
        $bucket = $storage->bucket($bucketName);

        $tempName = 'temp_queries/' . uniqid('q_', true) . '.jpg';
        $tempObject = $bucket->upload(fopen($_FILES['query_image']['tmp_name'], 'r'), [
            'name' => $tempName,
        ]);

        $gcsUri = "gs://{$bucketName}/{$tempName}";
        $imageStruct = new Struct();
        $imageStruct->setFields([
            'gcsUri' => (new Value())->setStringValue($gcsUri),
        ]);
        $fields['image'] = (new Value())->setStructValue($imageStruct);
        $targetKey = 'imageEmbedding';
    } else {
        $fields['text'] = (new Value())->setStringValue($textQuery);
        $targetKey = 'textEmbedding';
    }

    $struct = new Struct();
    $struct->setFields($fields);
    $instance = (new Value())->setStructValue($struct);

    $request = (new PredictRequest())
        ->setEndpoint($endpoint)
        ->setInstances([$instance]);

    $response = $client->predict($request);
    $predictions = $response->getPredictions()[0]->getStructValue()->getFields();
    $values = $predictions[$targetKey]->getListValue()->getValues();

    $floats = [];
    foreach ($values as $val) {
        $floats[] = $val->getNumberValue();
    }
    $queryVector = '[' . implode(',', $floats) . ']';

    $sql = "
        SELECT id, filename, mime_type, status, summary, extracted_metadata,
               1 - (multimodal_embedding <=> :vector::vector) AS similarity
        FROM assets
        WHERE user_id = :uid
          AND status = 'COMPLETED'
          AND multimodal_embedding IS NOT NULL
        ORDER BY multimodal_embedding <=> :vector::vector
        LIMIT 10
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'uid' => $_SESSION['user_id'],
        'vector' => $queryVector,
    ]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($results as &$row) {
        $row['extracted_metadata'] = $row['extracted_metadata']
            ? json_decode($row['extracted_metadata'], true)
            : null;
    }

    echo json_encode($results);
} catch (Throwable $e) {
    error_log('Search failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Search failed: ' . $e->getMessage()]);
} finally {
    if ($tempObject !== null) {
        try {
            $tempObject->delete();
        } catch (Throwable $ignore) {
            // Ignore cleanup errors
        }
    }
}