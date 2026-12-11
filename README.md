# DocuMind AI

### Multi-Tenant AI-Powered Document Search & Retrieval-Augmented Generation

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Vue.js](https://img.shields.io/badge/Vue.js-3-4FC08D?logo=vuedotjs&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql&logoColor=white)
![pgvector](https://img.shields.io/badge/pgvector-Vector_Search-336791)
![Ollama](https://img.shields.io/badge/Ollama-Local_AI-000000)
![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white)
![PHPUnit](https://img.shields.io/badge/Testing-PHPUnit-366488)

DocuMind AI is a multi-tenant document intelligence
platform that enables users to upload, process, search,
and interact with PDF documents using locally hosted
AI models.

The platform combines semantic vector search,
PostgreSQL full-text search, hybrid retrieval,
candidate reranking, and retrieval-augmented generation
to deliver document-grounded answers with source
citations.

Built with Laravel, Vue.js, PostgreSQL, pgvector,
and Ollama, the project focuses on retrieval quality,
tenant isolation, asynchronous document processing,
AI security, performance evaluation, and transparent
AI responses.

---

## Application Preview

![DocuMind AI Search](documind-ai/docs/screenshots/ai-search.png)

Ask natural-language questions across your documents
and receive AI-generated answers with numbered
document sources and page-level references.

---

## Table of Contents

- [Key Features](#key-features)
- [Application Screenshots](#application-screenshots)
- [System Architecture](#system-architecture)
- [Document Processing](#document-processing)
- [AI Retrieval Pipeline](#ai-retrieval-pipeline)
- [Performance Evaluation](#performance-evaluation)
- [AI Security](#ai-security)
- [Multi-Tenant Access Control](#multi-tenant-access-control)
- [Technology Stack](#technology-stack)
- [Getting Started](#getting-started)
- [Testing](#testing)
- [Evaluation Commands](#evaluation-commands)
- [Project Structure](#project-structure)
- [Documentation](#documentation)
- [Known Limitations](#known-limitations)
- [Future Improvements](#future-improvements)

---

## Key Features

### Document Intelligence

- PDF upload and private document storage.
- Asynchronous PDF text extraction.
- Page-aware document chunking.
- Batched vector embedding generation.
- Document processing and embedding status tracking.
- Document metadata management.

### Advanced AI Retrieval

- Semantic vector similarity search.
- PostgreSQL full-text keyword search.
- Hybrid retrieval using Reciprocal Rank Fusion.
- Heuristic candidate reranking.
- Duplicate and overlapping candidate reduction.
- Date-aware retrieval.
- Author and document-level filtering.
- HNSW vector indexing.
- Configurable approximate and exact vector search.

### Retrieval-Augmented Generation

- Document-grounded AI question answering.
- Numbered source citations.
- Page-level document references.
- Real-time streaming responses.
- Stop generation functionality.
- Insufficient-information handling.
- Local language model inference through Ollama.

### AI Security

- Heuristic prompt injection detection.
- Inspection of retrieved document content and metadata.
- Suspicious context filtering.
- Shared security-oriented RAG prompt construction.
- Invalid and missing citation validation.
- Optional buffered output validation.

### Multi-Tenant Architecture

- Organization-based workspaces.
- Role-based access control.
- Organization-scoped document retrieval.
- Private document access.
- User-scoped search history.
- Personal search activity analytics.

### Evaluation and Analytics

- Retrieval quality evaluation.
- Semantic versus hybrid retrieval comparison.
- HNSW configuration benchmarking.
- Answer and citation evaluation.
- Unanswerable-question evaluation.
- Automated regression comparisons.
- Search latency and token usage tracking.
- Analytics dashboard.

---

## Application Screenshots

### Workspace Dashboard

![Dashboard](documind-ai/docs/screenshots/dashboard.png)

Manage and switch between organization workspaces.

### Document Management

![Documents](documind-ai/docs/screenshots/documents.png)

Upload PDFs and monitor document extraction,
embedding generation, and AI readiness.

### Advanced Retrieval Filters

![Advanced Filters](documind-ai/docs/screenshots/advanced-filters.png)

Restrict AI retrieval by document, author, and
document date range.

### Streaming AI Responses

![Streaming](documind-ai/docs/screenshots/streaming.png)

Receive generated responses progressively with
retrieval status and client-side cancellation support.

### Source Citations

![Citations](documind-ai/docs/screenshots/ai-search.png)

Inspect retrieved document sources, original page
references, and candidate relevance information.

### Search History

![Search History](documind-ai/docs/screenshots/search-history.png)

Review previous searches, response metrics, token
usage, and repeat earlier questions.

### Analytics Dashboard

![Analytics](documind-ai/docs/screenshots/analytics.png)

Visualize search activity, response latency,
generation performance, model usage, and
workspace document statistics.

---

## System Architecture

DocuMind AI follows a modular monolithic architecture
with dedicated services for document processing,
retrieval, AI generation, security, and evaluation.

```mermaid
flowchart TD
    U[User] --> FE[Vue.js Frontend]
    FE <-->|JSON and NDJSON| API[Laravel Backend]

    API --> AUTH[Authentication and RBAC]
    API --> DOC[Document Management]
    API --> RAG[RAG Services]
    API --> ANALYTICS[History and Analytics]

    DOC --> STORAGE[(Private Storage)]
    DOC --> QUEUE[Database Queue]
    QUEUE --> WORKER[Background Worker]
    WORKER --> PROCESS[Extraction and Chunking]
    PROCESS --> EMBED[Embedding Service]

    RAG --> SEARCH[Hybrid Retrieval]
    SEARCH --> SECURITY[Context Security]
    SECURITY --> PROMPT[Prompt Builder]
    PROMPT --> AI[Ollama Chat]
    AI --> VALIDATOR[Answer Validator]

    EMBED --> OLLAMA[Ollama Embeddings]
    EMBED --> DB[(PostgreSQL and pgvector)]
    SEARCH --> DB
    ANALYTICS --> DB
    AUTH --> DB
```

Detailed architecture documentation:

[System Architecture](documind-ai/docs/ARCHITECTURE.md)

---

## Document Processing

Uploaded documents are processed asynchronously
through Laravel background jobs.

```mermaid
flowchart LR
    A[PDF Upload] --> B[Private Storage]
    B --> C[PDF Extraction]
    C --> D[Page-aware Chunking]
    D --> E[Embedding Generation]
    E --> F[(pgvector)]
    F --> G[AI Ready]
```

### Embedding Configuration

| Parameter | Value |
|---|---|
| Embedding model | mxbai-embed-large |
| Embedding dimensions | 1024 |
| Chunk size | 80 words |
| Chunk overlap | 15 words |
| Embedding batch size | 4 |
| Processing | Asynchronous background jobs |

The current implementation uses word-based,
page-aware chunking to preserve document citations.

---

## AI Retrieval Pipeline

The retrieval pipeline combines semantic and lexical
retrieval signals before generating an AI answer.

```mermaid
flowchart TD
    Q[User Question] --> A[Authorization and Filters]

    A --> V[Vector Search]
    A --> K[Keyword Search]

    V --> RRF[Reciprocal Rank Fusion]
    K --> RRF

    RRF --> R[Heuristic Reranking]
    R --> D[Deduplication and Top K]
    D --> S[Security Inspection]
    S --> C[Filtered and Numbered Context]
    C --> P[RAG Prompt Builder]
    P --> LLM[Qwen 2.5 3B]
    LLM --> VAL[Answer Validation]
    VAL --> OUT[Answer and Citations]
```

### Semantic Search

PostgreSQL and pgvector provide cosine-distance
vector retrieval.

The implementation supports:

- HNSW vector indexing.
- Configurable ef_search.
- Supported iterative scan settings.
- Exact vector retrieval and fallback.
- Organization and metadata filters.

### Keyword Search

PostgreSQL full-text search provides lexical matching
using generated tsvector representations, GIN indexes,
websearch_to_tsquery, and ts_rank_cd.

### Hybrid Search

Reciprocal Rank Fusion combines semantic and keyword
ranking lists.

The fusion constant is k = 60.

Candidate reranking combines:

- 70% normalized hybrid relevance.
- 30% lexical query coverage.

The reranker is heuristic, not a trained neural
cross-encoder.

### AI Generation

| Parameter | Value |
|---|---|
| Runtime | Ollama |
| Language model | qwen2.5:3b |
| Temperature | 0.1 |
| Context window setting | 4096 |
| Maximum generated tokens setting | 512 |
| Response format | JSON / NDJSON |

See [RAG Pipeline](documind-ai/docs/RAG_PIPELINE.md) for the
complete retrieval and generation architecture.

---

## Performance Evaluation

The project includes an evaluation framework
for comparing retrieval configurations and
detecting AI quality regressions.

### Semantic vs Hybrid Retrieval

An earlier evaluation using 15 labeled questions
and Top K = 5 produced the following results:

| Metric | Semantic | Hybrid |
|---|---:|---:|
| Precision@5 | 22.67% | 25.33% |
| Recall@5 | 86.67% | 100.00% |
| Mean Reciprocal Rank | 0.8333 | 0.9000 |
| F1 Score | 35.24% | 39.68% |
| Hit Rate | 86.67% | 100.00% |

Hybrid retrieval improved recall by 13.33 percentage
points on the evaluated dataset.

These results use document-page relevance labels
on a small domain-specific corpus. They do not
represent general-purpose AI accuracy or
production-scale retrieval performance.

### Evaluation Capabilities

- Precision, recall, MRR, F1, and hit rate.
- Semantic and hybrid retrieval comparisons.
- Top K configuration evaluation.
- HNSW ef_search benchmarking.
- Exact versus approximate retrieval comparison.
- Citation validity, coverage, and relevance.
- Answer similarity.
- Unanswerable-question evaluation.
- Manual groundedness and factual accuracy review.
- Baseline-based regression testing.

### Performance Monitoring

The platform tracks:

- Retrieval latency.
- Generation latency.
- Total response time.
- Time to first model token.
- Input and output token counts.
- Retrieved source count.
- Model usage.

See the complete
[Performance Evaluation Report](documind-ai/docs/PERFORMANCE.md)
for final benchmark results and methodology.

---

## AI Security

Uploaded document content is treated as untrusted
data within the retrieval-augmented generation
pipeline.

Security testing identified a reproducible indirect
prompt injection issue in the initial implementation.

The system was subsequently enhanced with layered
mitigations:

- Suspicious instruction detection.
- Document and metadata inspection.
- Suspicious context filtering.
- Shared RAG prompt construction.
- Missing and invalid citation validation.
- Optional buffered output validation.

The dedicated RAG security test suite contains
25 automated tests.

Prompt injection detection is heuristic and does not
guarantee complete attack prevention.

Citation validation does not establish semantic
groundedness or factual correctness.

See [Security Architecture](documind-ai/docs/SECURITY.md)
for security testing, dependency audits, and
known limitations.

---

## Multi-Tenant Access Control

DocuMind AI supports multiple organization
workspaces within a shared database.

Users are assigned organization-specific roles.

| Permission | Owner | Admin | Member | Viewer |
|---|:---:|:---:|:---:|:---:|
| View workspace | Yes | Yes | Yes | Yes |
| View documents | Yes | Yes | Yes | Yes |
| AI Search | Yes | Yes | Yes | Yes |
| Search History | Yes | Yes | Yes | Yes |
| Analytics | Yes | Yes | Yes | Yes |
| Upload documents | Yes | Yes | Yes | No |
| Delete documents | Yes | Yes | No | No |
| Update workspace | Yes | Yes | No | No |
| Add members | Yes | Limited | No | No |
| Manage roles | Yes | No | No | No |
| Delete workspace | Yes | No | No | No |

Tenant isolation is enforced through Laravel policies,
gates, membership checks, and organization-scoped
database queries.

PostgreSQL Row-Level Security is not implemented.

---

## Technology Stack

| Layer | Technologies |
|---|---|
| Frontend | Vue.js 3, JavaScript, Vite |
| UI and analytics | CSS, Chart.js |
| Backend | Laravel 13, PHP 8.4 |
| Authentication | Laravel Fortify |
| Database | PostgreSQL 16 |
| Vector search | pgvector, HNSW |
| Keyword search | PostgreSQL FTS, GIN |
| AI runtime | Ollama |
| Embeddings | mxbai-embed-large |
| LLM | Qwen 2.5 3B |
| PDF processing | Smalot PDF Parser |
| Background processing | Laravel Queues |
| Infrastructure | Docker Compose |
| Testing | PHPUnit |
| Formatting | Laravel Pint |
| Version control | Git and GitHub |

---

## Getting Started

### Prerequisites

- PHP 8.4 or a compatible version.
- Composer.
- Node.js compatible with the project's Vite version.
- npm.
- Git.
- Docker and Docker Compose.
- Ollama.
- Required PHP extensions, including PostgreSQL support
  (`pdo_pgsql`, `pgsql`).

Local AI inference requires sufficient RAM and
available computing resources.

### 1. Clone the Repository

```bash
git clone https://github.com/gresapaci/AI-Powered-Document-Search-System.git
cd AI-Powered-Document-Search-System
```

The repository root contains `docker-compose.yml`.
The Laravel application lives in `documind-ai/`.

### 2. Start PostgreSQL

Create a root-level `.env` file (it is gitignored) with
a password of your choice for the database container:

```dotenv
POSTGRES_PASSWORD=choose-a-local-password
```

Then start the database from the repository root:

```bash
docker compose up -d
docker compose ps
```

Wait until PostgreSQL is ready.

The PostgreSQL container includes pgvector.

### 3. Install Dependencies

```bash
cd documind-ai
composer install
npm install
```

All remaining commands run inside `documind-ai/`.

### 4. Configure the Environment

```bash
cp .env.example .env
php artisan key:generate
```

Configure the PostgreSQL connection to match the
Docker Compose configuration:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5433
DB_DATABASE=documind
DB_USERNAME=documind
```

Set DB_PASSWORD to the same password used for
POSTGRES_PASSWORD above.

Configure the background queue:

```dotenv
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=630
```

### 5. Run Database Migrations

```bash
php artisan migrate
```

The database user must have the permissions
required by the project migrations.

### 6. Install Local AI Models

Ensure Ollama is running.

Download the required models:

```bash
ollama pull mxbai-embed-large
ollama pull qwen2.5:3b
```

Verify installation:

```bash
ollama list
```

If Ollama is not already running, start it:

```bash
ollama serve
```

### 7. Configure AI Settings

```dotenv
OLLAMA_BASE_URL=http://127.0.0.1:11434

OLLAMA_EMBEDDING_MODEL=mxbai-embed-large
OLLAMA_EMBEDDING_DIMENSIONS=1024
OLLAMA_EMBEDDING_BATCH_SIZE=4

OLLAMA_CHAT_MODEL=qwen2.5:3b
OLLAMA_CHAT_TIMEOUT=180

RAG_TOP_K=5

VECTOR_HNSW_EF_SEARCH=100
VECTOR_HNSW_ITERATIVE_SCAN=strict_order
VECTOR_HNSW_MAX_SCAN_TUPLES=20000
VECTOR_EXACT_FALLBACK=true

RAG_FILTER_SUSPICIOUS_CONTEXT=true
RAG_REQUIRE_CITATIONS=true
RAG_BUFFER_STREAMING_OUTPUT=false
```

The above configuration represents the local
development setup. Buffered output mode is
available when validation before output release
is preferred over real-time token streaming.

Clear cached configuration:

```bash
php artisan optimize:clear
```

### 8. Start the Application

Open separate terminals in `documind-ai/`.

Terminal 1 — Laravel:

```bash
php artisan serve
```

Terminal 2 — Vite:

```bash
npm run dev
```

Terminal 3 — Queue Worker:

```bash
php artisan queue:work --timeout=600
```

PostgreSQL and Ollama must also be running.

### 9. Open the Application

Visit:

http://127.0.0.1:8000

Register an account, create a workspace,
upload a PDF, and wait until the document
becomes AI Ready.

You can then ask questions through AI Search.

---

## Testing

Run the main automated test suite:

```bash
php artisan test
```

Run the PostgreSQL integration suite:

```bash
vendor/bin/phpunit --configuration phpunit.pgsql.xml
```

Configure a separate PostgreSQL test database before
running database integration tests.

Never run destructive database tests against a
database containing important application data.

### RAG Security Tests

```bash
php artisan test tests/Unit/PromptInjectionDetectionServiceTest.php

php artisan test tests/Unit/RagPromptBuilderTest.php

php artisan test tests/Feature/RagSecurityTest.php
```

### Code Formatting

```bash
vendor/bin/pint --test
```

### Frontend Build

```bash
npm run build
```

### Dependency Security

```bash
composer audit
npm audit
```

---

## Evaluation Commands

The project includes Artisan commands for retrieval
evaluation, answer evaluation, vector benchmarking,
and regression comparisons.

Organization and user IDs must correspond to
authorized accounts in the evaluation environment.

Evaluation datasets must reference accessible
documents in the selected organization.

### Semantic Retrieval Evaluation

```bash
php artisan rag:evaluate ORGANIZATION_ID USER_ID --mode=semantic --top=5
```

### Hybrid Retrieval Evaluation

```bash
php artisan rag:evaluate ORGANIZATION_ID USER_ID --mode=hybrid --top=5
```

### HNSW Benchmark

```bash
php artisan vector:benchmark ORGANIZATION_ID USER_ID "Example question" --top=5 --runs=10 --ef-search=100
```

### Answer Evaluation

```bash
php artisan rag:evaluate-answers ORGANIZATION_ID USER_ID --top=5
```

### Unanswerable Questions

```bash
php artisan rag:evaluate-answers ORGANIZATION_ID USER_ID --dataset=evaluation/unanswerable.json --top=5
```

### Regression Testing

```bash
php artisan rag:regression "BASELINE_REPORT_PATH" "CURRENT_REPORT_PATH" --type=retrieval
```

```bash
php artisan rag:regression "BASELINE_REPORT_PATH" "CURRENT_REPORT_PATH" --type=answers
```

Replace the example IDs and report paths before
running the commands.

Private evaluation documents, reports, and
baselines are not included in the public repository.

To reproduce evaluations, prepare an authorized
document corpus and compatible evaluation datasets.

---

## Project Structure

```text
AI-Powered-Document-Search-System/
├── docker-compose.yml
├── README.md
└── documind-ai/
    ├── app/
    │   ├── Console/
    │   │   └── Commands/
    │   ├── Http/
    │   │   └── Controllers/
    │   ├── Jobs/
    │   ├── Models/
    │   ├── Policies/
    │   ├── Providers/
    │   ├── Services/
    │   └── Support/
    ├── config/
    ├── database/
    │   ├── factories/
    │   ├── migrations/
    │   └── seeders/
    ├── docs/
    │   ├── screenshots/
    │   ├── ARCHITECTURE.md
    │   ├── ARCHITECTURE_DECISIONS.md
    │   ├── DATABASE.md
    │   ├── PERFORMANCE.md
    │   ├── RAG_PIPELINE.md
    │   └── SECURITY.md
    ├── resources/
    │   ├── js/
    │   └── views/
    ├── routes/
    ├── storage/
    ├── tests/
    │   ├── Feature/
    │   └── Unit/
    ├── .env.example
    ├── composer.json
    └── package.json
```

Private runtime files are excluded from source control.

---

## Documentation

| Document | Description |
|---|---|
| [System Architecture](documind-ai/docs/ARCHITECTURE.md) | High-level system design and technical components |
| [Database Architecture](documind-ai/docs/DATABASE.md) | Database schema, ERD, relationships, and indexes |
| [RAG Pipeline](documind-ai/docs/RAG_PIPELINE.md) | Document processing, retrieval, ranking, and AI generation |
| [Architecture Decisions](documind-ai/docs/ARCHITECTURE_DECISIONS.md) | Technical decisions and architectural trade-offs |
| [Performance Evaluation](documind-ai/docs/PERFORMANCE.md) | Benchmark results, evaluation methodology, and regression testing |
| [Security Architecture](documind-ai/docs/SECURITY.md) | Security controls, identified risks, and mitigations |

---

## Known Limitations

- The current evaluation corpus is relatively small
  and domain-specific.
- Local inference performance depends on available
  hardware.
- Chunking is word-based rather than token-aware.
- Candidate reranking is heuristic.
- Citation validation does not guarantee factual
  correctness.
- Prompt injection detection is not exhaustive.
- Suspicious context filtering may remove legitimate
  document information.
- Real-time streaming may expose provisional output
  before final validation.
- Tenant isolation is implemented at the application
  layer rather than database-level RLS.
- Dedicated PDF malware scanning and OCR are not
  implemented.
- Production-scale concurrency and million-vector
  workloads have not been established.

---

## Future Improvements

- Token-aware and structure-aware chunking.
- Neural cross-encoder reranking.
- Larger and more diverse evaluation datasets.
- Production-scale vector retrieval benchmarking.
- PostgreSQL Row-Level Security.
- OCR for scanned PDF documents.
- Dedicated PDF malware scanning.
- GPU-backed inference.
- Dedicated queue infrastructure.
- Object storage for document files.
- Semantic citation verification.
- Production monitoring and concurrency controls.

---

## Project Purpose

DocuMind AI was developed as an engineering
portfolio project to demonstrate practical
experience with:

- Full-stack software development.
- Retrieval-augmented generation systems.
- Vector databases and embeddings.
- Hybrid information retrieval.
- Multi-tenant application architecture.
- AI security and evaluation.
- Performance optimization and regression testing.

The project emphasizes building and evaluating
a complete AI retrieval pipeline rather than
simply integrating a language model API.

---

## Author

**Gresa Paci**

Software Developer

Developed with a focus on full-stack engineering,
AI-powered systems, and practical retrieval
architecture.
