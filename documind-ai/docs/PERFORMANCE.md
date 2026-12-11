
# DocuMind AI – Performance Evaluation

## 1. Overview

DocuMind AI is a multi-tenant document question-answering
platform built with Laravel, Vue.js, PostgreSQL, pgvector,
and locally hosted language models.

This report evaluates retrieval effectiveness, answer
quality, response latency, citation reliability, and
regression stability.

## 2. Evaluation Environment

| Component | Configuration |
|---|---|
| Backend | Laravel |
| Frontend | Vue.js |
| Database | PostgreSQL 16 |
| Vector Extension | pgvector |
| Chat Model | qwen2.5:3b |
| Embedding Model | mxbai-embed-large |
| Embedding Dimensions | 1024 |
| Vector Index | HNSW |
| Keyword Index | GIN |
| Chunk Size | 80 words |
| Chunk Overlap | 15 words |
| Fusion Algorithm | Reciprocal Rank Fusion |
| Reranking | Weighted lexical coverage |
| Deployment Environment | Local development |
| Hardware | To be recorded |

## 3. Evaluation Methodology

The retrieval evaluation uses a 15-question dataset
with manually identified relevant document pages.

The evaluation compares semantic retrieval with
hybrid retrieval and candidate reranking.

Retrieval metrics include:

- Precision@K
- Recall@K
- Mean Reciprocal Rank (MRR)
- F1 Score
- Hit Rate
- Mean Retrieval Latency
- P95 Retrieval Latency

Retrieval is evaluated at K = 3, 5, and 10.

Answer generation is evaluated at K = 3 and 5.

A separate five-question dataset evaluates abstention
when the required information is unavailable.

## 4. Retrieval Performance

| Method | K | Precision | Recall | MRR | F1 | Hit Rate | Avg. Latency | P95 |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Semantic | 3 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |
| Hybrid | 3 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |
| Semantic | 5 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |
| Hybrid | 5 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |
| Semantic | 10 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |
| Hybrid | 10 | TBD | TBD | TBD | TBD | TBD | TBD | TBD |

## 5. Vector Search Benchmark

Exact vector retrieval is compared with HNSW
configured using different ef_search values.

| ef_search | Exact Latency | Approximate Latency | Recall vs Exact |
|---:|---:|---:|---:|
| 40 | TBD | TBD | TBD |
| 100 | TBD | TBD | TBD |
| 200 | TBD | TBD | TBD |

The execution plan must be considered when
interpreting approximate search measurements.

## 6. Answer Quality

| Metric | Top 3 | Top 5 |
|---|---:|---:|
| Citation Validity | TBD | TBD |
| Citation Coverage | TBD | TBD |
| Citation Relevance | TBD | TBD |
| Expected Source Coverage | TBD | TBD |
| Lexical Answer Similarity | TBD | TBD |
| Answers With Valid Citations | TBD | TBD |
| Abstention Accuracy | TBD | TBD |

## 7. Manual Review

| Metric | Result |
|---|---:|
| Groundedness | TBD |
| Factual Accuracy | TBD |
| Reviewed Questions | TBD |

Manual review is used to verify factual claims
against the original documents.

Citation number validation alone does not establish
factual correctness or semantic groundedness.

## 8. Unanswerable Questions

| Metric | Result |
|---|---:|
| Total Questions | 5 |
| Correct Abstentions | TBD |
| Abstention Accuracy | TBD |

## 9. Generation Performance

| Metric | Result |
|---|---:|
| Average Retrieval Time | TBD |
| Average Generation Time | TBD |
| Average Total Response Time | TBD |
| Average TTFT | TBD |
| Average Input Tokens | TBD |
| Average Output Tokens | TBD |

## 10. Regression Testing

| Quality Gate | Status |
|---|---|
| Retrieval Regression | Pending |
| Answer Regression | Pending |
| Unanswerable Regression | Pending |
| Automated Test Suite | Pending |
| PostgreSQL Integration Tests | Pending |
| Production Frontend Build | Pending |

## 11. Limitations

- Evaluation uses a small, domain-specific dataset.
- Retrieval relevance is measured at document-page level.
- The current corpus is not a large-scale production dataset.
- Answer generation runs on locally hosted models.
- Latency depends on hardware and model warm-up.
- Lexical similarity is not equivalent to factual accuracy.
- Citation validation does not guarantee groundedness.
- HNSW scalability has not been validated on millions
  of vectors.
- Production load and concurrent-user capacity have
  not yet been established.

## 12. Conclusion

Final conclusions will be recorded after completing
all benchmark runs, manual reviews, and regression
checks.


## Post-Security-Hardening Regression

Following the implementation of additional RAG security
controls, the evaluation framework was executed again.

| Quality Gate | Result |
|---|---|
| Retrieval Regression | Passed |
| Answer Regression | Passed |
| Unanswerable Regression | Passed |
| RAG Security Tests | 25/25 Passed |
| Existing Automated Tests | Passed |
| PostgreSQL Integration Tests | Passed |

Security changes introduced:

- Prompt injection detection
- Suspicious document context filtering
- Shared RAG prompt construction
- Missing citation validation
- Optional buffered output validation

The regression checks passed against the approved
evaluation baselines within configured tolerances.

Passing regression checks does not imply that all
metrics remained identical or that the system is
immune to adversarial inputs.
