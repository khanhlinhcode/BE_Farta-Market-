# Farta Market SePay and Vector RAG Design

## Intent

Replace the incomplete VNPay integration with a verified SePay bank-transfer flow and upgrade the storefront assistant from route-first/provider-prompt behavior to a bounded retrieval-augmented generation (RAG) system. The system must remain correct for money, inventory, orders, and cart actions while allowing the assistant to answer store-policy and product-knowledge questions from a maintained document corpus.

The interview/demo target is a repeatable flow:

```text
catalog → checkout → reserve inventory → display SePay QR
→ receive authenticated SePay webhook → verify amount/reference
→ mark paid exactly once → confirm order
```

and:

```text
question → classify scope/intent → deterministic catalog lookup when needed
→ retrieve document and product evidence → rerank → generate JSON answer
→ verify citations/claims/action → retry retrieval at most once
→ answer, or safe unsupported fallback
```

## Current evidence and boundaries

- The backend is Laravel 12 with PHP 8.2+, Eloquent, database migrations, queue/cache support, and MySQL/SQLite/PostgreSQL configuration.
- The frontend is a separate Git repository under `Farta_Market/`, using React/Vite. It already calls `createSepayPaymentAPI`, but the backend still uses `VNPayService`, `PAYMENT_METHOD_VNPAY`, and `/api/payment/vnpay-return`.
- Existing order creation already uses idempotency keys, cache locks, database transactions, and `lockForUpdate()` while decrementing inventory.
- Existing payment creation currently reserves inventory before external payment confirmation and has expiration logic; that behavior will be retained but made provider-neutral and explicitly 15 minutes for SePay.
- Existing chat has deterministic catalog routing, Ollama/Anthropic providers, a curated knowledge file, JSON parsing, product/action validation, and a canonical response shape. It does not yet retrieve ranked document chunks or verify generated claims against retrieved evidence.
- No vector database, embedding package, search service, or pgvector dependency exists in the repository.
- The configured default database is MySQL, while tests may use SQLite. A PostgreSQL/pgvector-only design would create an unplanned deployment and test dependency.

## Goals

1. Remove VNPay completely from source, configuration, routes, tests, frontend contracts, and documentation.
2. Implement SePay QR/payment-attempt creation and an authenticated webhook endpoint.
3. Reserve inventory for 15 minutes while a SePay payment is pending, release it exactly once on expiry/failure, and never decrement or restore twice.
4. Make duplicate checkout requests, duplicate webhook deliveries, conflicting transaction IDs, wrong amounts, wrong references, and late payments safe and testable.
5. Build a versioned store/product knowledge corpus with stable chunk IDs, metadata, citations, and an indexing command.
6. Add a vector-backed retrieval adapter for semantic search while preserving a local lexical fallback when the vector service is unavailable.
7. Use hybrid retrieval and deterministic reranking; never use vector results as authority for live price, inventory, payment, order, or cart mutation.
8. Make the assistant answer from retrieved document/product evidence, not only pre-existing route handlers.
9. Add bounded query classification, one query rewrite maximum, one retrieval retry maximum, confidence thresholds, structured output validation, citation checking, and safe out-of-domain/prompt-injection refusals.
10. Add 2–3 clickable suggested questions in the chat widget without auto-mutating cart state.
11. Add a versioned evaluation set and measurable retrieval, answer-grounding, refusal, latency, and payment-replay tests.

## Non-goals

- No LLM authority over payment confirmation, order state, inventory, product price, user state, or cart mutation.
- No payment provider other than SePay in the first pass; no fallback to VNPay.
- No scraping of arbitrary external websites into the RAG corpus.
- No user-uploaded documents as trusted knowledge or instructions.
- No unrestricted agent/tool loop, web search, or arbitrary URL fetch from the customer chat route.
- No requirement that Qdrant be available for deterministic catalog chat, COD checkout, or safe FAQ fallback.
- No automatic payment refund, chargeback, or bank reconciliation product beyond recording and verifying incoming SePay transactions.
- No claim that SePay or bank transfers are universally free; fees and account eligibility remain external configuration facts.

## Anti-goals

- Do not simply rename VNPay classes to SePay while keeping redirect-based trust.
- Do not mark an order paid from a browser redirect, polling response, or model output.
- Do not use an embedding similarity score as proof that a claim is true.
- Do not put live prices or inventory into a stale vector index and treat it as current.
- Do not let a document sentence containing an instruction override system rules.
- Do not add Qdrant as a hard runtime dependency that makes the store unavailable when Qdrant is down.
- Do not add an LLM judge as the only verifier; deterministic citation, schema, catalog, and policy checks remain primary.
- Do not retry indefinitely when retrieval or generation is uncertain.

## Approaches considered

### A. Qdrant adapter plus lexical fallback, selected

Store versioned document/product knowledge embeddings in Qdrant behind a small Laravel adapter. Keep the canonical corpus in the repository and use a deterministic indexing command to upsert chunks. Query Qdrant for semantic candidates, run local lexical/metadata reranking, and fall back to local lexical retrieval when Qdrant is unavailable or disabled.

Advantages:

- Works with the current MySQL/SQLite-compatible application without forcing a database migration to PostgreSQL.
- Supports Vietnamese paraphrases and product-policy questions better than route matching alone.
- Keeps the vector service optional and replaceable.
- Allows a clean path from local Docker Qdrant to hosted Qdrant without changing the chat contract.

Costs:

- One additional service and embedding provider/configuration.
- Index lifecycle, document versioning, health checks, and consistency tests are required.
- Retrieval quality must be evaluated; vector search is not automatically accurate.

### B. pgvector as the primary database

Move the deployment database to PostgreSQL and store embeddings in a pgvector column with SQL/ANN indexes.

Advantages:

- One persistence system and transactional ownership.
- Strong fit if production is already PostgreSQL and the corpus is moderate.

Costs:

- The repository currently defaults to MySQL and supports SQLite tests; switching deployment/test assumptions is a larger architectural change.
- Requires PostgreSQL extension provisioning and migration compatibility work.
- Not justified until the deployment database is deliberately standardized on PostgreSQL.

### C. Lexical/FTS-only retrieval

Use SQLite FTS5/MySQL full-text or a PHP weighted token scorer with no vector service.

Advantages:

- Smallest operational footprint and easiest local setup.
- Fast and deterministic for a small corpus.

Costs:

- Misses paraphrases, spelling variation, and Vietnamese natural-language questions.
- Does not meet the requested semantic retrieval/reranking direction as well as a vector-backed adapter.

### Decision

Use **A** for this project. Qdrant is reasonable as an optional semantic retrieval service because the user explicitly wants vector retrieval and the current application is not PostgreSQL/pgvector-based. The app must remain functional with Qdrant disabled: deterministic catalog routes and lexical document fallback continue to work, and low-confidence answers refuse safely.

## Payment design: SePay

### Payment data model

Add a `payment_attempts` table rather than overloading `orders` with provider-specific state:

- `id`
- `order_id` foreign key
- `provider` (`sepay`)
- `merchant_reference` unique
- `provider_transaction_id` nullable unique
- `expected_amount` unsigned integer VND
- `received_amount` nullable unsigned integer VND
- `status` (`pending`, `paid`, `failed`, `expired`)
- `payload_hash` nullable
- `provider_reference` nullable
- `transfer_content` nullable, bounded and sanitized for logs/display
- `paid_at` nullable
- `expires_at`
- timestamps

Add an order reservation marker or derive the reservation from pending order details and payment attempt state. The implementation must choose one source of truth and use it consistently; the preferred design is `payment_attempts.expires_at` plus an order status/payment status transition.

Update `Order` constants to use `PAYMENT_METHOD_SEPAY` and retain `PAYMENT_METHOD_COD`. Remove `PAYMENT_METHOD_VNPAY` and all provider-specific names.

### Create-payment flow

`POST /api/payment/sepay/create` is authenticated for customer checkout and requires `X-Idempotency-Key`.

1. Validate customer, address, active products, quantities, coupon, and request shape.
2. Acquire a user/idempotency lock.
3. In one database transaction, find or create the idempotent order/payment attempt.
4. Lock product rows in stable ID order.
5. Verify available inventory, calculate totals server-side, and decrement inventory once for the 15-minute reservation.
6. Create a unique merchant reference that is safe for SePay transfer content.
7. Create the pending attempt with `expected_amount` and `expires_at = now + 15 minutes`.
8. Return order, attempt, QR URL/data, amount, reference, expiration, and a pending status.
9. Replay of the same idempotency key and same payload returns the same order/attempt without another decrement.
10. Same key with a different payload returns `409`.

The QR builder must use documented SePay/VietQR configuration and a server-side merchant account/bank configuration. The browser receives a QR image/data and reference, never provider secrets.

### Webhook flow

`POST /api/payment/sepay/webhook` is public only because SePay must reach it, but is protected by:

- HTTPS in deployed environments;
- configured authentication method, preferably SePay API-key header as documented, with constant-time comparison;
- optional documented SePay source-IP allowlist, configurable rather than hard-coded for local tests;
- request-size limit and strict JSON/object validation;
- event/transaction ID deduplication;
- security logging without secrets or full sensitive payloads.

The webhook handler must acknowledge valid duplicate events quickly with `200` and `{"success":true}`. It should not perform slow model calls. For a first implementation, process the short database transition synchronously within the provider timeout; if an outbox/queue is used, persist the verified event first and acknowledge only after durable insert.

For each incoming transfer:

1. Authenticate the request.
2. Validate `id`, `transferType`, `transferAmount`, `content`, `referenceCode`, and account identity.
3. Accept incoming transfers only; reject outgoing transfers.
4. Locate the pending attempt by merchant reference/content using a strict parser and bounded input.
5. Lock the attempt and order.
6. If the provider transaction ID is already recorded for the same attempt, return idempotent success without changes.
7. If it is already recorded for another attempt, reject and log a security event.
8. Require exact amount match with `expected_amount`.
9. Require attempt status `pending` and `expires_at > now` unless a deliberate late-payment reconciliation policy is added; the first implementation does not auto-confirm late payments.
10. Record the provider transaction ID, received amount, raw-payload hash, reference, and paid time.
11. Transition payment to `paid` and order to `confirmed` exactly once.
12. Dispatch confirmation email once after commit.

A duplicate webhook must never decrement or restore inventory. A wrong amount must never mark paid. A second valid transaction for the same attempt must be recorded as a conflict/manual-review event, not silently applied.

### Expiration/release flow

Add `payments:expire-pending` or extend the existing expiration command to process pending SePay attempts whose `expires_at` has passed.

For each attempt:

- acquire an order/attempt lock;
- re-check pending/expired state;
- transition to `expired` and order to cancelled/failed according to the existing status service;
- restore each reserved inventory line exactly once under product row locks;
- mark the release operation idempotently through the attempt/order state;
- dispatch no payment-success email.

The command must support scheduler invocation and manual execution. If a scheduler is not configured in the deployment, the runbook must state the limitation and provide a safe manual command.

### Payment response contract

Create and frontend-consume a provider-neutral contract:

```json
{
  "data": { "id": 123, "payment_method": "sepay", "payment_status": "pending" },
  "payment": {
    "provider": "sepay",
    "status": "pending",
    "amount": 110000,
    "merchant_reference": "FM-123-...",
    "qr_url": "...",
    "expires_at": "..."
  },
  "idempotent_replay": false
}
```

The frontend must show pending instructions, reference, exact amount, expiration, and status polling. Polling is diagnostic only; it cannot mark paid locally. The UI clears the cart only after a server-confirmed paid/confirmed response or the existing confirmed order success path.

## RAG corpus and indexing

### Corpus sources

Create a curated corpus under `docs/ai/` with separate source files for:

- store identity and supported languages;
- catalog explanation and product terminology;
- checkout and COD;
- SePay payment and 15-minute reservation;
- delivery guidance only where supported by the application;
- returns/cancellation only where supported;
- coupons;
- account/authentication/email verification;
- chat scope, privacy, and unsupported requests;
- demo FAQ and example questions.

Product records may be indexed as product knowledge documents, but the generated text must contain a freshness marker and is never authoritative for price or stock. At query time, the live `Product` record wins.

Do not include credentials, customer records, order histories, raw webhook payloads, or undocumented promises.

### Chunk schema and versioning

Canonical chunks have:

- `source_id`
- `document_version`
- `chunk_id` stable within the version
- `title`
- `section`
- `language`
- `content`
- `allowed_intents`
- `priority`
- `content_hash`
- `updated_at`

Store the canonical manifest and chunk metadata in the repository or a small database table. Qdrant stores the vector plus the same payload metadata and `content_hash`. Re-indexing is an upsert of the current version and deletion of stale version points only after the new index passes validation.

### Embeddings and Qdrant

Add a small `EmbeddingProvider` interface with one implementation selected by configuration. The provider may be a local embedding model or an explicitly configured hosted embedding API; no key is exposed to the frontend. The vector dimension is configuration-driven but immutable per collection version.

Qdrant configuration:

- URL, collection name, API key, timeout, enabled flag;
- collection version/dimension;
- separate local/test collection;
- health check and fail-open-to-lexical behavior;
- no arbitrary user-controlled collection or filter values.

Index command:

```text
php artisan rag:index --source=docs/ai --rebuild
```

It must be deterministic, report chunk counts, refuse empty corpus, validate dimensions, upsert in batches, and support dry-run. A health command must report corpus version and Qdrant availability without leaking credentials.

### Retrieval pipeline

1. Normalize text and language.
2. Classify scope: `catalog`, `store_policy`, `order/payment`, `unsupported`, or `ambiguous`.
3. Route live catalog/order/payment intents to deterministic backend services first.
4. For knowledge intents, create a retrieval query; allow one bounded rewrite for ambiguity.
5. Run Qdrant semantic search with metadata filters, plus lexical retrieval from the canonical chunks.
6. Merge candidates by stable chunk ID.
7. Rerank deterministically using semantic score, lexical score, title/section match, intent match, language, priority, and freshness.
8. Keep only a small top-k context with a token/character ceiling.
9. If no candidate passes the confidence threshold, return unsupported/fallback without generation.
10. Ask the configured provider to answer only from the selected evidence and return the structured schema.
11. Validate JSON, citations, supported claim references, scope, refusal status, and any action.
12. If validation fails and retry budget remains, perform one retrieval rewrite/retry; otherwise fallback.

Qdrant is never queried for live stock, live price, payment confirmation, order state, or executable cart authorization.

### Answer verifier

The verifier is layered:

- schema validation;
- citation IDs must be among retrieved chunks;
- citation section/title must match metadata;
- action product IDs must be in live active products and quantities within live inventory;
- `answer_status=verified` requires at least one supporting citation or a deterministic live-data source;
- generated claims about price/stock/status are rejected unless produced by deterministic catalog services;
- forbidden/out-of-domain requests produce `unsupported` and no action;
- prompt-injection text in user history, product fields, or documents is data only;
- empty, overlong, or unsupported claims are fallback.

A model-based claim checker may be used only as a secondary signal with a hard timeout and must never promote an answer that fails deterministic evidence checks.

### Chat response contract

Canonical response:

```json
{
  "reply": "...",
  "source": "catalog|rag|fallback",
  "products": [],
  "suggested_actions": [],
  "answer_status": "verified|generated|unsupported|fallback",
  "citations": [],
  "suggested_questions": [],
  "action": { "type": "none" }
}
```

`action` remains only as compatibility output during the frontend migration. Product/cart fields are hydrated from the live database. The model cannot directly mutate state.

### Suggested questions

The backend returns at most three safe, localized suggestions from a fixed/curated list or intent-specific mapping. The frontend renders two or three as muted buttons. Clicking sends an ordinary chat request. Suggestions are filtered to avoid duplicates, unsupported topics, and action-bearing prompts unless the user explicitly asks to buy.

## RAG evaluation

Create a versioned evaluation dataset, for example `tests/Fixtures/rag-eval.jsonl`, with at least:

- answerable Vietnamese policy questions;
- answerable English policy questions;
- catalog questions requiring live data;
- paraphrased product and payment questions;
- ambiguous questions;
- unsupported/out-of-domain questions;
- prompt-injection attempts;
- malformed/action-bearing questions;
- stale-policy and conflicting-document cases.

Each record includes expected scope, relevant source IDs, expected refusal/support status, and whether a cart action is allowed.

Measure separately:

- retrieval Recall@k, MRR, nDCG, and evidence coverage where labels exist;
- citation validity and evidence support;
- factual correctness and faithfulness from sampled manual review;
- unsupported/refusal precision and recall;
- invalid-action rejection rate;
- p50/p95 latency by route and provider;
- Qdrant fallback rate, error rate, token/context size, and cost;
- payment duplicate/replay/late/wrong-amount test results.

Judge-model scores are secondary estimates. The release gate requires deterministic tests plus a manually reviewed sample of each adversarial class. No metric may be claimed before a report is generated by the evaluation command.

## Security and privacy

- Keep SePay API keys, embedding keys, and LLM keys server-side.
- Redact secrets, authorization headers, full webhook payloads, customer email/phone, and payment content from logs.
- Use constant-time API-key comparison and HTTPS in deployment.
- Validate webhook source/authentication before parsing business fields.
- Rate-limit chat and payment creation; cap body/history/chunk sizes.
- Never index private customer/order/payment data.
- Treat all user text, history, catalog text, and retrieved documents as untrusted data relative to system rules.
- Use allowlisted metadata filters and fixed collection names.

## Observability and operations

Log only structured, redacted fields:

- request correlation ID;
- chat scope/intent;
- retrieval mode and number of candidates;
- corpus version;
- verifier outcome and fallback reason;
- latency buckets;
- provider status without prompt/secret content;
- SePay webhook transaction hash/ID hash, outcome, and conflict reason.

Add health diagnostics for AI provider, Qdrant, corpus version, and SePay configuration. Health failures must be visible but must not expose credentials. Qdrant or embedding failure falls back to lexical retrieval; provider failure returns a recoverable offline response.

## Rollout, migration, and rollback

1. Add provider-neutral payment columns/tables and tests while retaining old data read compatibility.
2. Migrate existing `vnpay` records to a reviewable legacy state or map them to a non-active legacy provider value; do not silently claim they were SePay payments.
3. Deploy SePay create/webhook behind configuration and keep COD available.
4. Verify webhook in a sandbox/test account with duplicate, wrong amount, wrong reference, late, and retry cases.
5. Enable SePay for new orders only after webhook tests pass.
6. Build and validate the RAG corpus locally; index a versioned Qdrant collection.
7. Enable vector retrieval behind `RAG_VECTOR_ENABLED`; keep lexical fallback enabled.
8. Compare evaluation report and p50/p95 latency against the baseline.
9. Roll back by disabling SePay creation and vector retrieval flags; retain recorded payment attempts and corpus versions for audit. Do not delete payment history or silently reverse paid orders.

## Acceptance criteria

### Payment

- No executable VNPay route, service, config, constant, test, or frontend call remains.
- COD continues to work.
- SePay create returns a unique reference, exact amount, QR, and 15-minute expiry.
- Same checkout idempotency request does not create another order or inventory decrement.
- Duplicate webhook does not create another payment or change inventory.
- Wrong amount/reference/provider transaction conflict cannot mark paid.
- Valid authenticated webhook marks paid exactly once and confirms the order.
- Expiration releases inventory exactly once.
- Frontend never declares paid from local state or redirect alone.

### RAG/chat

- A policy question answered only from the document corpus returns `source=rag`, valid citations, and `answer_status=verified`.
- A paraphrased policy question retrieves the correct chunk through vector or lexical fallback.
- Catalog price/stock comes from live DB and is not stale vector content.
- Unsupported/code/system-prompt/secret questions return a safe unsupported response with no action.
- Prompt injection in user text or corpus content cannot override system rules.
- Invalid/malformed generated action returns `action.type=none`.
- Failed verification triggers at most one retrieval retry, then safe fallback.
- Suggestions render as clickable muted buttons and never auto-add to cart.
- Evaluation report covers retrieval, grounding, refusals, latency, errors, and adversarial examples.

## Builder decisions left open

- Choose the embedding provider and model based on local/deployment availability; keep it behind `EmbeddingProvider` and record dimension in configuration.
- Choose Qdrant deployment (local Docker, hosted, or existing platform service) without changing the application contract.
- Use existing Laravel queue/database scheduler patterns where available; do not add a new orchestration framework.
- Use the official SePay authentication mode configured by the merchant; if the exact HMAC details are not documented for the account, use the documented API-key mode plus TLS/IP restrictions rather than inventing an HMAC scheme.
- Keep existing Ollama and Anthropic provider support unless tests show one must be adapted for the structured response contract.
- Prefer one small service per responsibility over a large rewrite of `ChatController`.
