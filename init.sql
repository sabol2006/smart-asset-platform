CREATE EXTENSION IF NOT EXISTS vector;

CREATE TABLE IF NOT EXISTS assets (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    storage_uri TEXT NOT NULL,
    status VARCHAR(50) DEFAULT 'PENDING',
    summary TEXT,
    extracted_metadata JSONB,
    text_embedding vector(768),
    multimodal_embedding vector(1408),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_assets_text_embedding
    ON assets USING hnsw (text_embedding vector_cosine_ops);

CREATE INDEX IF NOT EXISTS idx_assets_multimodal_embedding
    ON assets USING hnsw (multimodal_embedding vector_cosine_ops);