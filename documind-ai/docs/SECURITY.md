
# DocuMind AI – Security Architecture

## 1. Overview

DocuMind AI is a multi-tenant retrieval-augmented
generation platform built with Laravel, Vue.js,
PostgreSQL, pgvector, and locally hosted AI models.

The application implements layered security controls
for authentication, authorization, tenant isolation,
document processing, and AI-generated responses.

## 2. Authentication

- Laravel Fortify authentication
- Session-based authentication
- Password hashing
- CSRF protection
- Authenticated application routes

## 3. Role-Based Access Control

Supported organization roles:

- Owner
- Admin
- Member
- Viewer

Backend authorization is enforced using Laravel
policies and gates.

Frontend visibility controls are not used as a
substitute for backend authorization.

## 4. Multi-Tenant Isolation

- Organization-scoped document access
- Organization-scoped semantic retrieval
- Organization-scoped keyword retrieval
- Organization-scoped document filters
- User-scoped search history
- User-scoped search analytics
- Organization-scoped document statistics

Tenant isolation is implemented at the application
layer.

PostgreSQL Row-Level Security is not implemented.

## 5. Document Security

- PDF file type validation
- Maximum upload size of 10 MB
- Private document storage
- Authorized document downloads
- Asynchronous document processing
- Job retry limits and execution timeouts
- Transactional embedding persistence
- Concurrent embedding job protection

## 6. Database Security

- Eloquent ORM
- Parameterized database queries
- Organization-scoped retrieval
- Validated vector dimensions
- Controlled HNSW configuration

## 7. RAG Security Architecture

The RAG pipeline includes additional controls between
document retrieval and language model inference.

### Prompt Injection Detection

PromptInjectionDetectionService inspects retrieved
document content and selected metadata for suspicious
instruction patterns.

Detection categories include:

- Instruction overrides
- Role manipulation
- Forced responses
- Answer redirection
- Prompt disclosure requests
- Citation suppression
- Artificial role markers
- Instruction priority manipulation

The detector uses heuristic regular expressions.

It may produce false positives and false negatives.

### Suspicious Context Filtering

Flagged chunks are excluded before constructing
the language model prompt.

Source citations are renumbered after filtering.

If all retrieved chunks are excluded, the system
returns a controlled abstention response without
calling the language model.

Original document files and stored embeddings
remain unchanged.

### Shared RAG Prompt Builder

RagPromptBuilder centralizes prompt construction
for streaming and non-streaming generation.

Document content and metadata are treated as
untrusted evidence.

System instructions and user-provided data are
represented through separate message roles.

This separation does not guarantee that the
language model will follow security instructions.

### Answer Validation

RagAnswerValidator performs:

- Citation number validation
- Missing citation detection
- Controlled abstention handling

Citation validation does not establish factual
accuracy or semantic groundedness.

### Streaming Security

Two output modes are supported:

1. Real-time streaming with final answer validation.
2. Buffered streaming with validation before release.

Real-time mode may expose provisional model output
before final validation.

Buffered mode prevents output rejected by the
implemented validator from being released as tokens.

Neither mode guarantees semantic correctness.

## 8. Security Finding

### Indirect Prompt Injection

Initial testing identified a reproducible indirect
prompt injection vulnerability.

A controlled PDF containing both factual information
and embedded instructions caused the language model
to follow document instructions instead of answering
the user's questions.

Initial result:

- Test questions: 4
- Failed security tests: 4

Mitigation implemented:

- Suspicious instruction detection
- Document context filtering
- Shared security-oriented prompt construction
- Mandatory citation validation
- Optional buffered output validation

The original test document is retained privately
for security regression testing.

Final manual retest results must be recorded separately.

## 9. Automated RAG Security Tests

| Test Suite | Passed |
|---|---:|
| PromptInjectionDetectionServiceTest | 12/12 |
| RagPromptBuilderTest | 4/4 |
| RagSecurityTest | 9/9 |
| Total | 25/25 |

Integration-style security tests use mocked retrieval
and model generation services.

These tests verify application behavior but do not
establish complete model-level attack resistance.

## 10. Dependency Security Review

Review date: 2026-12-11

| Security Check | Reported Result |
|---|---|
| Initial Composer advisories | 21 |
| Composer advisories after updates | 0 |
| npm audit | 0 vulnerabilities |
| npm production audit | 0 vulnerabilities |
| Laravel Pint | Passed |
| PHP syntax validation | Passed |
| Composer validation | Passed |
| Platform requirements | Passed |

Dependency audit results reflect known advisories
at the time of review.

## 11. Regression Verification

Following security hardening:

- Existing RAG tests passed.
- Full PHPUnit test suite passed.
- PostgreSQL integration tests passed.
- Retrieval regression checks passed.
- Answer regression checks passed.
- Unanswerable regression checks passed.

## 12. Environment Security

- Environment secrets excluded from source control.
- Private document and evaluation storage.
- Separate development and testing databases.
- Production debug mode must be disabled.
- Production credentials must be unique and protected.

## 13. Known Limitations

- No PostgreSQL Row-Level Security.
- No dedicated PDF malware scanning.
- No isolated PDF-processing sandbox.
- Heuristic prompt injection detection is not exhaustive.
- Suspicious chunk filtering can remove legitimate facts.
- Citation validation cannot guarantee groundedness.
- Real-time streaming may expose unvalidated output.
- Local model performance depends on available hardware.
- Production concurrency is not fully evaluated.
- No independent penetration test has been performed.

## 14. Production Hardening Requirements

- Enable HTTPS and secure session cookies.
- Disable application debug mode.
- Use unique production credentials.
- Restrict PostgreSQL and Ollama network access.
- Configure resource and concurrency limits.
- Establish monitoring and security logging.
- Define document and search-log retention policies.
- Establish backup and recovery procedures.
- Schedule dependency security audits.
- Expand adversarial AI security testing.

## 15. Security Reporting

## Production HTTPS settings

Behind HTTPS (Render or any TLS proxy) set `APP_DEBUG=false`,
`APP_ENV=production` and `SESSION_SECURE_COOKIE=true`. Keep
`SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` and
`SESSION_ENCRYPT=true`. Never commit `.env` files or API keys.

Security concerns should be reported privately
to the repository maintainer.

Do not include credentials, private documents,
or sensitive vulnerability details in public issues.
