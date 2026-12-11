# DocuMind AI — Database Architecture

## 1. Overview

DocuMind AI uses PostgreSQL as its primary relational
database and pgvector for vector similarity search.

Relational data, document metadata, extracted text,
vector embeddings, full-text search indexes, and
search execution metrics are managed within the
same database.

## 2. Entity Relationship Diagram

The following diagram represents the primary
application entities.

Framework-managed authentication, cache, session,
and queue tables are omitted for clarity.

```mermaid
erDiagram
    USERS ||--o{ ORGANIZATION_USER : membership
    ORGANIZATIONS ||--o{ ORGANIZATION_USER : contains
    ORGANIZATIONS ||--o{ DOCUMENTS : owns
    USERS ||--o{ DOCUMENTS : uploads
    ORGANIZATIONS ||--o{ DOCUMENT_CHUNKS : scopes
    DOCUMENTS ||--o{ DOCUMENT_CHUNKS : contains
    ORGANIZATIONS ||--o{ SEARCH_LOGS : scopes
    USERS |o--o{ SEARCH_LOGS : performs

    USERS {
        bigint id PK
        string name
        string email
        string password
    }

    ORGANIZATIONS {
        bigint id PK
        string name
        timestamp created_at
        timestamp updated_at
    }

    ORGANIZATION_USER {
        bigint user_id FK
        bigint organization_id FK
        string role
    }

    DOCUMENTS {
        bigint id PK
        bigint organization_id FK
        bigint uploaded_by FK
        string title
        string original_name
        string file_path
        string mime_type
        bigint file_size
        string author
        date document_date
        text extracted_text
        json extracted_pages
        integer page_count
        integer word_count
        string status
        text error_message
        timestamp processed_at
        string embedding_status
        integer chunk_count
        integer embedding_tokens
        string embedding_model
        timestamp embedded_at
        text embedding_error
    }

    DOCUMENT_CHUNKS {
        bigint id PK
        bigint organization_id FK
        bigint document_id FK
        integer chunk_index
        integer page_number
        text content
        integer word_count
        string content_hash
        string embedding_model
        vector embedding
        tsvector search_vector
    }

    SEARCH_LOGS {
        bigint id PK
        bigint organization_id FK
        bigint user_id FK
        text query
        string model
        integer sources_count
        integer retrieval_ms
        integer generation_ms
        integer total_ms
        integer ttft_ms
        integer input_tokens
        integer output_tokens
        timestamp created_at
    }
```

The diagram describes the logical schema.
Laravel migration files remain the authoritative
source for exact SQL types, nullability, constraints,
and default values.

## 3. Core Tables

### users

Stores registered application users and authentication
information.

A user may belong to multiple organizations.

### organizations

Represents independent workspace boundaries.

Organization data is associated with an organization ID.

### organization_user

Defines the many-to-many relationship between
users and organizations.

Each membership includes a role.

Supported roles:

- owner
- admin
- member
- viewer

A unique organization-user constraint prevents
duplicate memberships.

### documents

Stores uploaded document metadata, private file
references, extracted text, processing state,
and embedding generation state.

Document content is associated with an organization.

### document_chunks

Stores page-aware document segments used for
semantic and keyword retrieval.

Each chunk includes:

- Document and organization references
- Chunk index
- Page number
- Text content
- Word count
- Content hash
- Embedding model
- Vector embedding
- Full-text search representation

Embeddings contain 1024 dimensions.

### search_logs

Stores search execution information and
performance metrics.

Search history is scoped by organization and user.

Document text and raw generated answers are not
required for search performance tracking.

## 4. Database Relationships

| Parent | Child | Relationship |
|---|---|---|
| User | Organization | Many-to-many |
| Organization | Document | One-to-many |
| User | Document | One-to-many |
| Organization | DocumentChunk | One-to-many |
| Document | DocumentChunk | One-to-many |
| Organization | SearchLog | One-to-many |
| User | SearchLog | One-to-many |

The organization_user table implements the
many-to-many membership relationship.

## 5. Vector Storage

Document embeddings are stored using the
PostgreSQL pgvector extension.

Embedding representation:

    vector(1024)

Embedding model:

    mxbai-embed-large

The embedding model used for querying must match
the model used to create stored document embeddings.

## 6. Vector Similarity

Semantic search uses cosine distance.

Similarity is represented as:

    similarity = 1 - cosine_distance

The pgvector cosine distance operator is:

    <=>

Candidates are ordered by increasing vector distance.

## 7. HNSW Index

Hierarchical Navigable Small World (HNSW) indexing
supports approximate nearest-neighbor vector search.

The vector index uses cosine distance operations.

Illustrative index definition:

```sql
CREATE INDEX example_embedding_hnsw
ON document_chunks
USING hnsw (embedding vector_cosine_ops);
```

This statement illustrates the architecture.
The real index is managed by Laravel migrations.

Do not execute it solely to reproduce the documentation.

Search behavior can be configured using ef_search
and supported iterative scan settings.

Exact vector retrieval is available for benchmarking
and fallback behavior.

PostgreSQL may choose a different execution plan
for small datasets.

## 8. Full-Text Search

Document chunks contain a generated tsvector
search representation.

The keyword retrieval implementation uses:

- PostgreSQL full-text search
- simple text search configuration
- websearch_to_tsquery
- ts_rank_cd
- GIN indexing

Illustrative index:

```sql
CREATE INDEX example_search_vector_gin
ON document_chunks
USING gin (search_vector);
```

The existing migration defines the actual index.

## 9. Tenant Isolation

Organization IDs are included in document,
document chunk, and search log records.

Retrieval queries enforce organization scope
and membership authorization.

Search history and personal activity analytics
also enforce user scope.

Document metadata filters are applied before
returning retrieval results.

Tenant isolation is implemented through
application-layer controls.

Database Row-Level Security is not implemented.

## 10. Data Integrity

The application uses relational foreign keys,
membership uniqueness, and document chunk
uniqueness constraints.

Embedding persistence is performed transactionally.

Stored chunks are associated with the embedding
model that generated their vectors.

The retrieval pipeline excludes documents that
are not ready for AI search.

## 11. Data Lifecycle

A document progresses through extraction and
embedding generation states.

Extraction status and embedding status are
tracked separately.

Only successfully processed and embedded documents
are available for semantic and hybrid retrieval.

Document deletion must remove associated database
records and private stored files according to the
application's deletion logic.

## 12. Supporting Infrastructure Tables

Laravel also maintains framework-managed tables
for authentication and application infrastructure,
including database-backed queue jobs.

These tables are not included in the main logical ERD.

## 13. Database Limitations and Future Work

- Application-layer tenant isolation instead of RLS.
- No demonstrated million-vector production workload.
- No distributed database architecture.
- No production database partitioning strategy.
- No automated production backup and retention policy.
- The search index configuration is tuned for the
  current development and evaluation environment.

## 14. Schema Source of Truth

The exact database schema is maintained in:

    database/migrations/

Current schema and index definitions can be inspected
using Laravel database inspection commands and
PostgreSQL system catalogs.
