ALTER TABLE documents ADD COLUMN available_at TEXT;

UPDATE documents
SET available_at = created_at
WHERE available_at IS NULL;
