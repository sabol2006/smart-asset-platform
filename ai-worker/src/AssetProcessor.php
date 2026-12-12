<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Google\ApiCore\ApiException;
use Google\Cloud\AIPlatform\V1\Client\PredictionServiceClient;
use Google\Cloud\AIPlatform\V1\Content;
use Google\Cloud\AIPlatform\V1\FileData;
use Google\Cloud\AIPlatform\V1\GenerateContentRequest;
use Google\Cloud\AIPlatform\V1\GenerationConfig;
use Google\Cloud\AIPlatform\V1\Part;
use Google\Cloud\AIPlatform\V1\PredictRequest;
use Google\Protobuf\Struct;
use Google\Protobuf\Value;

class AssetProcessor {
    private PDO $pdo;
    private string $envMode;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
        $this->envMode = getenv('ENV_MODE') ?: 'LOCAL';
    }

    public function processAsset(string $assetId): void {
        $stmt = $this->pdo->prepare("UPDATE assets SET status = 'PROCESSING' WHERE id = :id RETURNING *");
        $stmt->execute(['id' => $assetId]);
        $asset = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$asset) {
            return;
        }

        try {
            if ($this->envMode === 'LOCAL') {
                if (!file_exists($asset['storage_uri'])) {
                    throw new RuntimeException("Local file not found: {$asset['storage_uri']}");
                }

                $summary = "Simulated local AI summary for {$asset['filename']} ({$asset['mime_type']}).";
                $metadata = json_encode([
                    'tags'   => ['local-test', 'simulated', explode('/', $asset['mime_type'])[0]],
                    'source' => 'local-poller',
                ]);
                $textVector = '[' . implode(',', array_fill(0, 768, 0.01)) . ']';
                $multimodalVector = '[' . implode(',', array_fill(0, 1408, 0.01)) . ']';
            } else {
             $location = getenv('GCP_LOCATION') ?: 'us-central1';

             // Global client for Gemini 3.x models
             $geminiClient = new PredictionServiceClient([
                 'apiEndpoint' => 'aiplatform.googleapis.com',
             ]);

             // Regional client for text and multimodal embeddings
             $embedClient = new PredictionServiceClient([
                 'apiEndpoint' => "{$location}-aiplatform.googleapis.com",
             ]);

             // Exponential backoff retry for HTTP 429 rate limits
             $aiData = null;
             $maxRetries = 3;
             $attempt = 0;

             while ($attempt < $maxRetries) {
                 try {
                     $aiData = $this->analyzeWithGemini($geminiClient, $asset['storage_uri'], $asset['mime_type']);
                     break;
                 } catch (ApiException $e) {
                     if ($e->getStatus() === 'RESOURCE_EXHAUSTED' && ++$attempt < $maxRetries) {
                         sleep((int) pow(2, $attempt));
                         continue;
                     }
                     throw $e;
                 }
             }

             $summary = $aiData['summary'] ?? 'No summary generated.';
             $metadata = json_encode($aiData);
             $searchableText = $summary . ' ' . $metadata;

             $textVector = $this->getTextEmbedding($embedClient, $searchableText);
             $multimodalVector = $this->getMultimodalEmbedding(
                 $embedClient,
                 $asset['storage_uri'],
                 $asset['mime_type'],
                 $summary
             );
         }

            $update = $this->pdo->prepare("
                UPDATE assets
                SET status = 'COMPLETED',
                    summary = :summary,
                    extracted_metadata = :metadata::jsonb,
                    text_embedding = :text_vec::vector,
                    multimodal_embedding = :multi_vec::vector
                WHERE id = :id
            ");
            $update->execute([
                'summary'   => $summary,
                'metadata'  => $metadata,
                'text_vec'  => $textVector,
                'multi_vec' => $multimodalVector,
                'id'        => $assetId,
            ]);
        } catch (Throwable $e) {
            error_log("Asset {$assetId} processing failed: " . $e->getMessage());
            $fail = $this->pdo->prepare("UPDATE assets SET status = 'FAILED', summary = :err WHERE id = :id");
            $fail->execute([
                'err' => $e->getMessage(),
                'id'  => $assetId,
            ]);
        }
    }

    private function analyzeWithGemini(PredictionServiceClient $client, string $gcsUri, string $mimeType): array {
        $projectId = getenv('GCP_PROJECT_ID');
     	$model = "projects/{$projectId}/locations/global/publishers/google/models/gemini-3.5-flash";

        $prompt = match (true) {
            str_starts_with($mimeType, 'image/') => 'Analyze this image. Return a JSON object with keys: "summary" (string), "tags" (array of 5 keywords), and "dominant_colors" (array of strings).',
            $mimeType === 'application/pdf'      => 'Summarize this PDF document. Return a JSON object with keys: "summary" (string) and "entities" (array of key topics, organizations, or people).',
            str_starts_with($mimeType, 'audio/') => 'Transcribe and summarize this audio. Return a JSON object with keys: "summary" (string), "transcript" (string), and "sentiment" (string).',
            default => throw new RuntimeException("Unsupported MIME type: {$mimeType}")
        };

        $filePart = (new Part())->setFileData(
            (new FileData())->setFileUri($gcsUri)->setMimeType($mimeType)
        );
        $textPart = (new Part())->setText($prompt);

        $content = (new Content())
            ->setRole('user')
            ->setParts([$filePart, $textPart]);

        $config = (new GenerationConfig())
            ->setResponseMimeType('application/json')
            ->setTemperature(0.2);

        $request = (new GenerateContentRequest())
            ->setModel($model)
            ->setContents([$content])
            ->setGenerationConfig($config);

        $response = $client->generateContent($request);
        $rawJson = $response->getCandidates()[0]->getContent()->getParts()[0]->getText();

        return json_decode($rawJson, true) ?: ['summary' => $rawJson];
    }

    public function getTextEmbedding(PredictionServiceClient $client, string $text): string {
        $projectId = getenv('GCP_PROJECT_ID');
        $location = getenv('GCP_LOCATION') ?: 'us-central1';
        $endpoint = "projects/{$projectId}/locations/{$location}/publishers/google/models/text-embedding-004";

        $struct = new Struct();
        $struct->setFields([
            'content'   => (new Value())->setStringValue(mb_substr($text, 0, 8000)),
            'task_type' => (new Value())->setStringValue('RETRIEVAL_DOCUMENT'),
        ]);
        $instance = (new Value())->setStructValue($struct);

        $request = (new PredictRequest())
            ->setEndpoint($endpoint)
            ->setInstances([$instance]);

        $response = $client->predict($request);
        $predictions = $response->getPredictions()[0]->getStructValue()->getFields();
        $values = $predictions['embeddings']->getStructValue()->getFields()['values']->getListValue()->getValues();

        $floats = [];
        foreach ($values as $val) {
            $floats[] = $val->getNumberValue();
        }

        return '[' . implode(',', $floats) . ']';
    }

    public function getMultimodalEmbedding(
        PredictionServiceClient $client,
        ?string $gcsUri,
        string $mimeType,
        string $textContext
    ): string {
        $projectId = getenv('GCP_PROJECT_ID');
        $location = getenv('GCP_LOCATION') ?: 'us-central1';
        $endpoint = "projects/{$projectId}/locations/{$location}/publishers/google/models/multimodalembedding@001";

        $fields = [
            'text' => (new Value())->setStringValue(mb_substr($textContext, 0, 1024)),
        ];

        if ($gcsUri && str_starts_with($mimeType, 'image/')) {
            $imageStruct = new Struct();
            $imageStruct->setFields([
                'gcsUri' => (new Value())->setStringValue($gcsUri),
            ]);
            $fields['image'] = (new Value())->setStructValue($imageStruct);
        }

        $struct = new Struct();
        $struct->setFields($fields);
        $instance = (new Value())->setStructValue($struct);

        $request = (new PredictRequest())
            ->setEndpoint($endpoint)
            ->setInstances([$instance]);

        $response = $client->predict($request);
        $predictions = $response->getPredictions()[0]->getStructValue()->getFields();

        $targetField = isset($predictions['imageEmbedding']) ? 'imageEmbedding' : 'textEmbedding';
        $values = $predictions[$targetField]->getListValue()->getValues();

        $floats = [];
        foreach ($values as $val) {
            $floats[] = $val->getNumberValue();
        }

        return '[' . implode(',', $floats) . ']';
    }
}