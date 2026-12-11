# DocuMind AI — Retrieval and RAG Pipeline

## 1. Overview

DocuMind AI implements a document-grounded
retrieval-augmented generation pipeline.

The architecture separates document ingestion,
candidate retrieval, ranking, context security,
prompt construction, answer generation,
and citation validation.

## 2. Document Ingestion

```mermaid
flowchart TD
    A[PDF Upload] --> B[Authorization and Validation]
    B --> C[Private File Storage]
    C --> D[Create Document Record]
    D --> E[Dispatch ProcessDocument Job]
    E --> F[PDF Text Extraction]
    F --> G[Persist Extracted Pages]
    G --> H[Dispatch Embedding Job]
    H --> I[Page-aware Chunking]
    I --> J[Batched Embedding Generation]
    J --> K[Transactional Chunk Persistence]
    K --> L[(PostgreSQL and pgvector)]
    K --> M[AI Ready]

    F -. Processing error .-> N[Failed Status]
    J -. Embedding error .-> N
    K -. Persistence error .-> N
```

## 3. Chunking Strategy

The document processing pipeline uses page-aware,
word-based chunking.

Configuration:

| Parameter | Value |
|---|---:|
| Chunk size | 80 words |
| Chunk overlap | 15 words |
| Embedding dimensions | 1024 |
| Embedding batch size | 4 |

Page boundaries are preserved to support
document citations.

Each chunk stores its document reference, page number,
chunk index, word count, content hash, and embedding.

The chunking implementation is word-based rather
than model-token-aware.

## 4. Embedding Generation

The system uses mxbai-embed-large through Ollama.

The same embedding model is used for stored document
vectors and query vectors.

Query embeddings use the configured retrieval-oriented
query instruction.

Embedding vectors are checked for valid dimensions
and numeric values before persistence or search.

Document embeddings are generated asynchronously.

## 5. Semantic Retrieval

VectorSearchService performs organization-scoped
cosine similarity retrieval using pgvector.

The service supports:

- HNSW-oriented approximate retrieval
- Exact vector retrieval
- Configurable ef_search
- Supported iterative scan settings
- Metadata filters
- Exact fallback when approximate retrieval
  returns insufficient candidates

The exact database execution plan depends on
PostgreSQL query planning and corpus size.

## 6. Keyword Retrieval

KeywordSearchService performs PostgreSQL
full-text retrieval.

It uses:

- Generated tsvector representations
- GIN indexing
- websearch_to_tsquery
- ts_rank_cd
- simple text search configuration

Keyword retrieval complements semantic search
for exact terminology and lexical matches.

## 7. Hybrid Retrieval

```mermaid
flowchart TD
    Q[User Question] --> A[Authorization]
    A --> F[Metadata Filters]

    F --> V[Vector Search]
    F --> K[Keyword Search]

    V --> VR[Semantic Ranked Candidates]
    K --> KR[Keyword Ranked Candidates]

    VR --> RRF[Reciprocal Rank Fusion]
    KR --> RRF

    RRF --> R[Candidate Reranking]
    R --> D[Deduplication]
    D --> T[Top K Selection]
    T --> S[Security Context Inspection]
```

HybridSearchService coordinates vector and keyword
retrieval and combines their results.

The retrieval branches are logical components.
Their current execution does not require parallel
or distributed retrieval infrastructure.

## 8. Reciprocal Rank Fusion

Reciprocal Rank Fusion combines ranking lists
without requiring semantic and keyword scores
to share the same numerical scale.

For each candidate, the contribution from each
ranking list is:

    1 / (k + rank)

The contributions are summed across ranking lists.

The configured fusion constant is:

    k = 60

Candidates are identified by chunk ID.

## 9. Candidate Reranking

CandidateRerankingService applies heuristic scoring
using normalized hybrid relevance and lexical query
coverage.

    rerank_score =
        0.70 * normalized_hybrid_score
        + 0.30 * keyword_coverage

Duplicate chunk IDs and highly overlapping chunks
from the same document are reduced.

The reranker is heuristic.

It is not a trained cross-encoder or a calibrated
answer confidence estimator.

## 10. Metadata Filtering

Retrieval supports:

- Date from
- Date to
- Author
- Document ID

Filters are applied within organization-scoped
retrieval queries before candidate limits.

The same filters are forwarded through semantic,
keyword, hybrid, and RAG retrieval operations.

## 11. Context Security

PromptInjectionDetectionService inspects retrieved
document text and selected metadata.

Suspicious instruction patterns are detected using
heuristic regular expressions.

Flagged chunks are excluded before prompt construction.

Sources are renumbered after filtering.

If all retrieved chunks are rejected, the system
returns a controlled abstention without invoking
the language model.

This filtering reduces risk but can remove legitimate
evidence and does not detect every possible attack.

## 12. Prompt Construction

RagPromptBuilder constructs messages for streaming
and non-streaming generation.

The system message contains application instructions.

The user message contains the question and structured
document evidence.

Document content and metadata are treated as
untrusted data.

Sources include citation numbers and document
page information.

## 13. Answer Generation

OllamaChatService communicates with the local
Ollama chat API.

Chat model:

    qwen2.5:3b

Current generation configuration:

- Temperature: 0.1
- Context window setting: 4096
- Maximum generated tokens setting: 512

These are configuration values, not measured
effective context usage or guaranteed output length.

## 14. Answer Validation

RagAnswerValidator performs:

- Citation number validation
- Missing citation detection
- Controlled abstention handling

An answer containing nonexistent source numbers
is rejected.

Factual responses without source citations are
rejected when citation enforcement is enabled.

A valid citation number does not prove that
the cited source supports the generated claim.

## 15. AI Search Sequence Diagram

```mermaid
sequenceDiagram
    actor User
    participant Vue as Vue.js Frontend
    participant API as SearchController
    participant RAG as StreamingRagService
    participant Hybrid as HybridSearchService
    participant DB as PostgreSQL
    participant Security as RAG Security Services
    participant AI as Ollama

    User->>Vue: Submit question and filters
    Vue->>API: POST ask-stream
    API->>API: Validate and authorize
    API->>RAG: Start streaming generation

    RAG-->>API: Retrieval status
    API-->>Vue: NDJSON status event

    RAG->>Hybrid: Retrieve candidates
    Hybrid->>AI: Generate query embedding
    AI-->>Hybrid: Query vector
    Hybrid->>DB: Scoped vector and keyword queries
    DB-->>Hybrid: Ranked candidates
    Hybrid->>Hybrid: RRF, reranking and deduplication
    Hybrid-->>RAG: Top K chunks

    RAG->>Security: Inspect context
    Security-->>RAG: Filtered chunks

    alt No acceptable context
        RAG-->>API: Controlled fallback response
    else Acceptable context
        RAG-->>API: Numbered sources
        API-->>Vue: Sources event
        RAG->>Security: Build RAG messages
        Security-->>RAG: Structured prompt
        RAG->>AI: Generate streaming answer

        loop Generated model fragments
            AI-->>RAG: Model token
            opt Real-time streaming enabled
                RAG-->>API: Provisional token
                API-->>Vue: Token event
            end
        end

        RAG->>Security: Validate complete answer
        Security-->>RAG: Final validated answer

        opt Buffered mode enabled
            RAG-->>API: Validated output
            API-->>Vue: Validated token event
        end

        RAG-->>API: Final answer and metrics
    end

    API->>DB: Persist search log
    API-->>Vue: Done event
    Vue-->>User: Final answer and sources
```

## 16. Streaming Architecture

The streaming endpoint uses newline-delimited JSON
events over an HTTP response.

Supported event types include:

- status
- sources
- token
- done
- error

The frontend processes incoming events using
the Fetch API.

Users can stop generation through client-side
request cancellation.

Immediate cancellation of all backend computation
is not guaranteed by client cancellation alone.

### Real-Time Mode

Tokens are released during generation.

Final validation occurs when generation completes.

Provisional output may be visible before validation.

### Buffered Mode

The complete answer is collected server-side.

Output is released only after the implemented
answer validation completes.

This reduces exposure to rejected provisional output
but increases user-visible response latency.

## 17. Retrieval and Generation Metrics

The pipeline records:

- retrieval_ms
- generation_ms
- total_ms
- ttft_ms
- input_tokens
- output_tokens
- sources_count

TTFT represents time to the first model token
observed by the backend, including initial retrieval.

In buffered mode, TTFT does not represent the
first visible token in the browser.

## 18. Evaluation

The retrieval evaluation framework measures:

- Precision at K
- Recall at K
- Mean Reciprocal Rank
- F1 score
- Hit rate
- Retrieval latency

Relevance labels are based on document-page
references in the evaluation dataset.

Answer evaluation includes:

- Citation validity
- Citation coverage
- Citation relevance
- Expected source coverage
- Lexical answer similarity
- Abstention behavior

Factual accuracy and groundedness are additionally
assessed through manual review.

Lexical similarity and citation validity are not
substitutes for factual correctness.

## 19. Regression Testing

Evaluation reports can be compared against
approved baselines.

Regression checks enforce configured quality
thresholds and tolerances.

Latency measurements can be monitored separately
from quality regressions.

See PERFORMANCE.md for measured evaluation results.

## 20. Limitations

- Local language model quality depends on model capacity.
- Word-based chunking is not token-aware.
- Heuristic reranking is not neural reranking.
- Exact citation validation does not verify entailment.
- Prompt injection detection is not exhaustive.
- Suspicious chunks may contain legitimate information.
- Real-time streaming can expose provisional output.
- The current corpus is not a production-scale benchmark.
- Distributed inference is not implemented.
