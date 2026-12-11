# DocuMind AI — Architecture Decision Records

## Overview

This document records the major architectural
decisions behind DocuMind AI and their trade-offs.

All decisions describe the current implementation
unless explicitly identified as future work.

---

## ADR-001: Modular Monolithic Architecture

Status: Accepted

### Context

The application includes authentication, document
processing, retrieval, AI generation, and evaluation.

### Decision

Use a Laravel modular monolith with separate
controllers, policies, services, jobs, and models.

### Benefits

- Reduced deployment complexity.
- Centralized authorization.
- Easier development and testing.
- Clear separation of application responsibilities.

### Trade-offs

- Application components share one codebase.
- Independent service scaling is limited.
- Larger workloads may require further separation.

---

## ADR-002: PostgreSQL with pgvector

Status: Accepted

### Context

The platform requires relational document metadata,
organization membership, and vector similarity search.

### Decision

Store relational data and vector embeddings in
PostgreSQL using pgvector.

### Benefits

- Unified storage architecture.
- Metadata filtering alongside vector retrieval.
- Relational integrity.
- Reduced infrastructure overhead.
- Support for vector and full-text indexes.

### Trade-offs

- Vector workloads compete with relational workloads.
- Large-scale retrieval requires additional tuning.
- Production-scale performance is not yet established.

---

## ADR-003: Local AI Inference with Ollama

Status: Accepted

### Context

The project requires embedding and language model
capabilities without mandatory paid AI API access.

### Decision

Use Ollama with:

- mxbai-embed-large for embeddings.
- qwen2.5:3b for answer generation.

### Benefits

- No mandatory external inference API fees.
- Local development and testing.
- Greater control over inference configuration.
- Document context remains within the configured
  local inference environment.

### Trade-offs

- CPU inference can be slow.
- Smaller models may have limited reasoning quality.
- Prompt injection resistance is not guaranteed.
- Concurrent workloads depend on available hardware.

---

## ADR-004: Page-Aware Word-Based Chunking

Status: Accepted

### Context

Documents must be divided into retrievable units
while preserving references to original pages.

### Decision

Use page-aware chunks of 80 words with a
15-word overlap.

### Benefits

- Preserved page references.
- Reduced context fragmentation.
- Predictable implementation.
- Compatibility with the current embedding model.

### Trade-offs

- Word count does not equal model token count.
- Some semantic units may be split across chunks.
- Overlap introduces redundant content.

Future improvement:

Token-aware and structure-aware chunking.

---

## ADR-005: Hybrid Retrieval

Status: Accepted

### Context

Semantic retrieval alone may miss exact terms,
names, or important lexical matches.

### Decision

Combine pgvector semantic search and PostgreSQL
full-text search using Reciprocal Rank Fusion.

Apply heuristic candidate reranking and deduplication.

### Benefits

- Combines semantic and lexical retrieval signals.
- Avoids direct comparison of incompatible raw scores.
- Supports metadata filtering.
- Improves retrieval coverage in the evaluated corpus.

### Trade-offs

- Additional retrieval work.
- Additional ranking parameters.
- Heuristic reranking is not a neural cross-encoder.

---

## ADR-006: HNSW Vector Indexing

Status: Accepted

### Context

Exact similarity search can become expensive
as vector collections grow.

### Decision

Use HNSW cosine-distance indexing with configurable
search settings and an exact retrieval fallback.

### Benefits

- Approximate nearest-neighbor retrieval.
- Configurable recall and latency trade-offs.
- Compatibility with PostgreSQL and pgvector.

### Trade-offs

- Additional index storage and maintenance.
- Approximate retrieval can miss relevant candidates.
- Filtered retrieval requires careful configuration.
- Small datasets may favor exact scans.

Future improvement:

Evaluate larger corpora and alternative vector
indexing strategies.

DiskANN is not part of the current implementation.

---

## ADR-007: Asynchronous Document Processing

Status: Accepted

### Context

PDF extraction and embedding generation can take
longer than a normal HTTP request.

### Decision

Use Laravel database-backed queues and background jobs
for document processing and embedding generation.

### Benefits

- Reduced upload request duration.
- Independent processing lifecycle.
- Retry and failure handling.
- Transactional embedding persistence.

### Trade-offs

- A queue worker must be running.
- Failed jobs require monitoring.
- Database-backed queues may become a bottleneck
  under larger workloads.

Future improvement:

Dedicated queue infrastructure and worker supervision.

---

## ADR-008: Organization-Level Multi-Tenancy

Status: Accepted

### Context

Users need independent workspaces and
organization-specific permissions.

### Decision

Use shared database tables with organization-scoped
records, membership roles, policies, and gates.

### Benefits

- Users can belong to multiple workspaces.
- Centralized access control.
- Reduced database management overhead.
- Consistent organization-level authorization.

### Trade-offs

- Every tenant-sensitive operation must enforce scope.
- Application-layer authorization errors can introduce
  cross-tenant risks.
- Database Row-Level Security is not implemented.

---

## ADR-009: NDJSON Streaming

Status: Accepted

### Context

Local AI generation can introduce noticeable
response latency.

### Decision

Stream newline-delimited JSON events over HTTP.

### Benefits

- Progressive answer rendering.
- Retrieval and generation status updates.
- Source events.
- Time-to-first-token measurement.
- Client-side cancellation support.

### Trade-offs

- More complex error handling.
- Provisional tokens can appear before validation.
- Hosting and proxy buffering must be considered.

---

## ADR-010: Layered RAG Security

Status: Accepted

### Context

Uploaded documents are untrusted.

Security testing demonstrated that embedded document
instructions could override intended model behavior.

### Decision

Introduce heuristic prompt injection detection,
suspicious context filtering, shared prompt construction,
mandatory citation validation, and optional buffered
output validation.

### Benefits

- Rejects detected suspicious document chunks.
- Centralizes RAG prompt rules.
- Rejects missing and invalid citations.
- Allows validation before output release.

### Trade-offs

- Detection can produce false positives and negatives.
- Filtering may remove legitimate evidence.
- Citation validity does not guarantee factual accuracy.
- Buffered output delays visible responses.
- Complete prompt injection prevention is not guaranteed.

---

## ADR-011: Evaluation-Driven Development

Status: Accepted

### Context

AI behavior can change when retrieval settings,
prompts, ranking logic, or model configurations change.

### Decision

Maintain retrieval evaluations, answer evaluations,
manual quality review, and regression comparisons
against approved baselines.

### Benefits

- Quantifiable retrieval quality.
- Repeatable comparisons.
- Detection of quality regressions.
- Better visibility into AI performance.

### Trade-offs

- Evaluation quality depends on dataset quality.
- Small domain-specific datasets limit generalization.
- Automated answer metrics cannot replace manual review.
- Local hardware affects latency measurements.

---

## Future Architecture Considerations

Potential future extensions include:

- Token-aware chunking.
- Neural cross-encoder reranking.
- Larger evaluation datasets.
- Production-scale vector benchmarks.
- PostgreSQL Row-Level Security.
- Object storage.
- Redis-backed queues.
- GPU-backed inference.
- Concurrent inference management.
- OCR support.
- Dedicated PDF malware scanning.
- Semantic citation verification.
- Distributed retrieval infrastructure.

These capabilities are not claimed as implemented
features of the current application.
