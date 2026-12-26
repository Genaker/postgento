-- Runs once, when the PostgreSQL container creates its database (Docker and Warden).
-- Search by meaning needs pgvector. Search by words works without any extension.
CREATE EXTENSION IF NOT EXISTS vector;
