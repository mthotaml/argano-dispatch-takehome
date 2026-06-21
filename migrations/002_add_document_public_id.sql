ALTER TABLE documents ADD COLUMN public_id TEXT;

UPDATE documents
SET public_id = 'doc-' || id
WHERE public_id IS NULL;

CREATE UNIQUE INDEX idx_documents_public_id ON documents(public_id);
