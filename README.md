# Multimodal Smart Asset Management Platform

A containerized, event-driven media management platform built for CIS 3100 and deployed on Google Cloud Platform. Users can upload images, PDFs, and audio files, which are analyzed asynchronously by Vertex AI and indexed in PostgreSQL (`pgvector`) for semantic text and cross-modal image search.

**Live Application URL:** `(https://app-processor-pvbxl27yha-uc.a.run.app)`

---

## Architecture Overview

The platform is split into two decoupled PHP 8.3 (Apache) microservices deployed on **Google Cloud Run**:

1. **`app-processor` (Public Web UI & API):**
   * Serves the Bootstrap 5 and jQuery dashboard.
   * Validates file MIME types (rejecting unsupported formats with HTTP 415), streams uploads to **Google Cloud Storage (GCS)**, and writes an initial `PENDING` record to **Cloud SQL (PostgreSQL 16 + `pgvector`)**.
   * Handles semantic text search and cross-modal image search using Vertex AI `multimodalembedding@001` and cosine distance (`<=>`) over HNSW vector indexes.
2. **`ai-worker` (Private Event-Driven Worker):**
   * Configured with `--no-allow-unauthenticated` and invoked exclusively by an authenticated **Cloud Pub/Sub** push subscription triggered on GCS `OBJECT_FINALIZE` events.
   * Calls **Vertex AI `gemini-3.5-flash`** (global endpoint) to generate structured JSON summaries, tags, dominant colors, entities, or audio transcripts, with exponential backoff for rate limits.
   * Generates 768-dimensional text embeddings (`text-embedding-004`) and 1408-dimensional multimodal embeddings (`multimodalembedding@001`), then updates the asset record to `COMPLETED` (or `FAILED` with error details).

---

## Tech Stack & GCP Services

* **Application:** PHP 8.3 (Apache, `pdo_pgsql`, `bcmath`), Composer, Bootstrap 5, jQuery
* **Database:** Cloud SQL for PostgreSQL 16 (`ENTERPRISE` edition, `pgvector` extension with HNSW indexes)
* **AI / ML:** Vertex AI (`gemini-3.5-flash`, `text-embedding-004`, `multimodalembedding@001`)
* **Storage & Messaging:** Google Cloud Storage (`OBJECT_FINALIZE` notifications) and Cloud Pub/Sub (authenticated push subscription)
* **Security & CI/CD:** Least-privilege IAM (`asset-pipeline-sa`), Secret Manager (`db-pass`), Artifact Registry, and Cloud Build (`cloudbuild.yaml`) triggered on pushes to `main`

---

## Local Development (Docker Compose)

The repository supports a local `ENV_MODE=LOCAL` mode using Docker Compose with a local `pgvector` container and simulated AI responses.

```bash
docker compose up --build
