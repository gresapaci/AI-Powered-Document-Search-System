# DocuMind AI — System Architecture

## 1. Overview

DocuMind AI is a multi-tenant, AI-powered document
search and retrieval-augmented generation (RAG) platform.

The system enables users to upload PDF documents,
generate vector embeddings, retrieve relevant content,
and receive document-grounded AI answers with citations.

The application follows a modular monolithic architecture
with separate services for document processing, retrieval,
AI generation, security, and evaluation.

## 2. Technology Stack

| Component | Technology |
|---|---|
| Backend | Laravel 13 |
| Programming language | PHP 8.4 |
| Frontend | Vue.js 3 |
| Build tooling | Vite |
| HTTP client | Axios / Fetch API |
| Data visualization | Chart.js |
| Authentication | Laravel Fortify |
| Database | PostgreSQL 16 |
| Vector database extension | pgvector |
| Vector index | HNSW |
| Full-text search index | GIN |
| PDF extraction | Smalot PDF Parser |
| AI runtime | Ollama |
| Embedding model | mxbai-embed-large |
| Embedding dimensions | 1024 |
| Language model | qwen2.5:3b |
| Queue backend | Database |
| Infrastructure | Docker Compose |
| Automated testing | PHPUnit |
| Code formatting | Laravel Pint |

## 3. High-Level Architecture

```mermaid
flowchart TD
    U[Authenticated User] --> FE[Vue.js Frontend]
    FE <-->|HTTP JSON and NDJSON| API[Laravel Application]

    API --> AUTH[Fortify Authentication]
    API --> RBAC[Organization Policies and Gates]
    API --> DOC[Document Management]
    API --> SEARCH[Search and RAG Controllers]
    API --> ANALYTICS[History and Analytics]

    DOC --> STORAGE[(Private File Storage)]
    DOC --> QUEUE[Database Queue]
    QUEUE --> WORKER[Queue Worker]

    WORKER --> EXTRACT[PDF Extraction]
    EXTRACT --> CHUNK[Page-aware Chunking]
    CHUNK --> EMBED[Embedding Service]

    SEARCH --> RETRIEVAL[Hybrid Retrieval]
    RETRIEVAL --> SECURITY[RAG Security Layer]
    SECURITY --> GENERATION[AI Generation]

    EMBED --> OLLAMA[Ollama Runtime]
    GENERATION --> OLLAMA

    OLLAMA --> EM[mxbai-embed-large]
    OLLAMA --> LLM[Qwen 2.5 3B]

    EMBED --> DB[(PostgreSQL and pgvector)]
    RETRIEVAL --> DB
    RBAC --> DB
    ANALYTICS --> DB

    EVAL[Evaluation Commands] --> RETRIEVAL
    EVAL --> GENERATION
    EVAL --> REPORTS[(Private Evaluation Reports)]
```

## 4. Frontend Architecture

The frontend is implemented using Vue.js and Vite.

Main application modules:

- Authentication
- Workspace management
- Document management
- AI Search
- Advanced retrieval filters
- Streaming AI answers
- Source citations
- Search History
- Analytics Dashboard

The frontend communicates with Laravel through
authenticated HTTP endpoints.

Axios is used for standard API requests.

The Fetch API is used to consume streaming NDJSON
responses.

Chart.js provides visualizations for search activity,
response latency, token usage, and document statistics.

## 5. Backend Architecture

The Laravel backend separates application concerns
into controllers, models, policies, services,
background jobs, and console commands.

### Controllers

- OrganizationController
- DocumentController
- SearchController
- AnalyticsController

Controllers handle HTTP requests, input validation,
authorization, and response construction.

### Models

- User
- Organization
- Document
- DocumentChunk
- SearchLog

### Authorization

OrganizationPolicy defines organization-level
permissions for supported user roles.

### Document Processing Services

- PdfExtractionService
- ChunkingService
- EmbeddingService

### Retrieval Services

- VectorSearchService
- KeywordSearchService
- ReciprocalRankFusion
- CandidateRerankingService
- HybridSearchService

### AI Generation Services

- OllamaChatService
- RagService
- StreamingRagService

### AI Security Services

- PromptInjectionDetectionService
- RagPromptBuilder
- RagAnswerValidator

### Evaluation Services

- RetrievalMetricsService
- AnswerEvaluationService
- RegressionEvaluationService

### Background Jobs

- ProcessDocument
- GenerateDocumentEmbeddings

## 6. Multi-Tenant Architecture

Organizations act as workspace boundaries.

A user can belong to multiple organizations through
the organization_user membership table.

Each membership defines an organization-specific role.

Supported roles:

- Owner
- Admin
- Member
- Viewer

Documents and document chunks belong to an organization.

Retrieval operations are restricted to documents
belonging to the authorized organization.

Search history and search activity analytics are
additionally scoped to the authenticated user.

Tenant isolation is enforced at the application layer
using policies, gates, and scoped database queries.

PostgreSQL Row-Level Security is not implemented.

## 7. Document Processing Architecture

PDF documents are stored in private application storage.

Document extraction and embedding generation are
performed asynchronously through background jobs.

Processing includes:

1. Upload validation and authorization.
2. Private document storage.
3. PDF text extraction.
4. Page-aware document chunking.
5. Batched embedding generation.
6. Transactional vector persistence.
7. Document readiness updates.

The document becomes available for AI retrieval
when extraction and embedding generation succeed.

## 8. AI Retrieval Architecture

The platform supports semantic vector retrieval
and PostgreSQL full-text keyword retrieval.

Hybrid retrieval combines both ranking lists using
Reciprocal Rank Fusion.

A heuristic reranking stage improves relevance
using hybrid ranking and lexical query coverage.

Duplicate and highly overlapping candidates are reduced.

Date, author, and document filters can be applied
during retrieval.

## 9. AI Generation Architecture

Retrieved document chunks pass through security
inspection before prompt construction.

Suspicious chunks are excluded from the model context.

The remaining sources are numbered and included
as untrusted evidence in a shared RAG prompt.

Ollama generates answers using a locally hosted
Qwen language model.

Generated answers undergo citation validation.

The platform supports both standard responses and
streaming NDJSON responses.

An optional buffered mode validates the complete
answer before releasing generated output.

## 10. Observability and Analytics

Search execution metrics include:

- Retrieval latency
- Generation latency
- Total response time
- Time to first model token
- Input token count
- Output token count
- Number of retrieved sources
- Model information

Search logs support personal search history
and search activity analytics.

Workspace document statistics are aggregated separately.

## 11. Evaluation Architecture

The application provides CLI-based evaluation for:

- Semantic retrieval
- Hybrid retrieval
- HNSW configuration benchmarking
- Answer quality
- Citation quality
- Unanswerable questions
- Regression comparisons

Automated evaluations are complemented by
manual groundedness and factual accuracy review.

Evaluation reports and baselines are stored privately.

See PERFORMANCE.md for benchmark methodology
and verified results.

## 12. Security Architecture

Security controls include:

- Session authentication
- CSRF protection
- Role-based access control
- Organization-scoped queries
- Private document storage
- File upload validation
- Rate limiting
- Prompt injection detection
- Suspicious context filtering
- Citation validation
- Optional buffered output validation

See SECURITY.md for the complete security architecture,
security testing results, and known limitations.

## 13. Development Runtime

The local development environment contains:

- Laravel development server
- Vite development server
- PostgreSQL Docker container
- Laravel queue worker
- Local Ollama runtime

Docker Compose manages the PostgreSQL service.

Ollama runs separately and provides the embedding
and chat generation APIs.

The entire application is not currently deployed
as a fully containerized production system.

## 14. Scalability Considerations

The architecture supports:

- Asynchronous document processing
- Batched embedding generation
- Indexed vector retrieval
- Indexed full-text retrieval
- Configurable retrieval depth
- Configurable HNSW search settings
- Streaming generation
- Application-level multi-tenancy

Future scaling considerations include:

- Dedicated queue infrastructure
- Multiple queue workers
- GPU-backed inference
- Inference concurrency controls
- Object storage for documents
- Distributed application caching
- Database partitioning
- PostgreSQL Row-Level Security
- Larger-scale retrieval benchmarks

These items represent potential improvements,
not currently implemented capabilities.

## 15. Related Documentation

- [Database Architecture](DATABASE.md)
- [RAG Pipeline](RAG_PIPELINE.md)
- [Architecture Decisions](ARCHITECTURE_DECISIONS.md)
- [Performance Evaluation](PERFORMANCE.md)
- [Security Architecture](SECURITY.md)
