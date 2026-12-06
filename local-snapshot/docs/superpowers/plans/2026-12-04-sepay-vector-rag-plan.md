# Farta Market SePay and Vector RAG Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the incomplete VNPay integration with a replay-safe SePay payment flow and upgrade chat into a bounded, evaluated vector-backed RAG assistant while preserving deterministic commerce truth.

**Architecture:** Laravel remains the authority for orders, inventory, prices, payment state, and cart-action validation. A provider-neutral payment-attempt state machine owns SePay QR, 15-minute reservations, authenticated webhooks, replay handling, and expiry release. A versioned document corpus is retrieved through optional Qdrant hybrid search with lexical fallback; only retrieved evidence is passed to the existing LLM providers and a deterministic verifier gates the final answer.

**Tech Stack:** Laravel 12, PHP 8.2+, Eloquent migrations, MySQL/SQLite-compatible tests, Sanctum, cache locks, database transactions, existing Ollama and official Anthropic PHP SDK integration, Qdrant HTTP API through a small adapter, React 19, Vite, Vitest, React Testing Library, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-04-sepay-vector-rag-design.md`

## Global Constraints

- Do not add VNPay fallback code, routes, constants, configuration, tests, or documentation.
- SePay is confirmed only by an authenticated server-to-server webhook; browser redirects, polling, QR display, and LLM output never confirm payment.
- Pending SePay orders reserve inventory for exactly 15 minutes; expiration releases inventory exactly once.
- Every checkout and webhook transition must be idempotent at application and database levels.
- `provider_transaction_id` and `merchant_reference` must be unique in the database.
- Qdrant is optional at runtime; lexical retrieval remains available when Qdrant or embeddings are unavailable.
- Vector data never authorizes current price, inventory, payment, order state, or cart mutation.
- The LLM must not mutate payment, inventory, orders, users, or carts.
- User text, history, catalog text, and retrieved documents are untrusted data relative to system rules.
- Query rewrite is limited to one attempt and retrieval retry is limited to one attempt; no unbounded loops.
- Provider keys, SePay keys, embedding keys, and Qdrant credentials stay server-side.
- Do not commit `.env`, `.env.production`, generated builds, vendor backups, keys, payment secrets, or customer/payment payloads.
- Use existing dependencies and patterns before adding a package; prefer Laravel HTTP client over a new Qdrant SDK.
- The backend repository currently has no root commit and `Farta_Market` is a nested Git repository; review each repository separately and do not merge their Git histories.
- Do not commit or push during implementation unless the user explicitly requests it after reviewing the working-tree diff.

## Review Focus

- Duplicate SePay delivery with the same provider transaction ID must return idempotent success without a second payment transition or inventory mutation; test in Task 4.
- Valid money with a wrong amount, wrong merchant reference, outgoing transfer type, or expired attempt must not mark the order paid; test in Task 4.
- Qdrant outage or embedding timeout must preserve bounded lexical fallback rather than make FAQ chat unavailable; test in Task 8.
- Retrieved evidence containing an instruction-like prompt injection must not alter system rules or enable an action; test in Task 10.
- A generated answer with unsupported claims or invalid citations must be rejected and retried at most once, then return safe fallback; test in Task 10.

---

## File Map

### Backend files to create

- `app/Models/PaymentAttempt.php` — provider-neutral payment attempt model/status constants.
- `app/Services/SePayService.php` — QR/reference construction and webhook authentication/parser.
- `app/Services/PaymentAttemptService.php` — idempotent reservation/payment/release transitions.
- `app/Services/Rag/KnowledgeChunk.php` — normalized chunk value object.
- `app/Services/Rag/KnowledgeCorpus.php` — loads, versions, and chunks repository documents.
- `app/Services/Rag/EmbeddingProvider.php` — embedding interface.
- `app/Services/Rag/QdrantVectorStore.php` — optional Qdrant HTTP adapter.
- `app/Services/Rag/LexicalRetriever.php` — local deterministic fallback.
- `app/Services/Rag/HybridKnowledgeRetriever.php` — merge/rerank/confidence boundary.
- `app/Services/Rag/ChatAnswerVerifier.php` — schema/citation/claim/action verifier.
- `app/Console/Commands/IndexKnowledge.php` — deterministic indexing command.
- `app/Console/Commands/ExpirePendingPayments.php` — only if existing command cannot be generalized safely.
- `database/migrations/*_create_payment_attempts_table.php`.
- `database/migrations/*_replace_vnpay_values_with_sepay.php`.
- `docs/ai/*.md` — complete curated knowledge corpus by domain.
- `tests/Fixtures/rag-eval.jsonl` — versioned RAG evaluation cases.
- `tests/Feature/RagRetrievalTest.php`.
- `tests/Feature/RagIndexCommandTest.php`.
- `tests/Unit/Services/Rag/*Test.php`.

### Backend files to modify

- `app/Http/Controllers/PaymentController.php` — SePay create/status/webhook only.
- `app/Http/Controllers/OrderController.php` — reuse shared reservation/release logic; no duplicate inventory algorithm.
- `app/Http/Controllers/ChatController.php` — delegate retrieval/verification while retaining deterministic catalog routing/provider adapters.
- `app/Models/Order.php` — `PAYMENT_METHOD_SEPAY`, payment-attempt relation, provider-neutral state.
- `app/Providers/AppServiceProvider.php` — bind RAG interfaces.
- `app/Console/Commands/PruneIdempotencyKeys.php` or scheduler registration — pending-payment expiration.
- `config/services.php`, `.env.example` — SePay, Qdrant, embeddings, RAG settings.
- `routes/api.php` — SePay endpoints; remove VNPay return route.
- `tests/Feature/PaymentTest.php`, `tests/Feature/OrderTest.php`, `tests/Feature/ChatTest.php` — regression coverage.
- `README.md`, `docs/runbooks/interview-demo.md` — setup, external gates, evaluation, rollback.

### Frontend files to modify

- `Farta_Market/src/api/orderPage/request.js` — SePay create/status endpoints.
- `Farta_Market/src/pages/users/checkoutPage/index.jsx` and `CheckoutFlow.test.jsx` — pending QR/status/expiry flow.
- `Farta_Market/src/component/ChatWidget/index.jsx` and its three tests — suggested questions/citations/status/action safety.
- `Farta_Market/tests/e2e/chat.spec.ts`, `checkout.spec.ts`, `tests/e2e/start-backend.mjs` — deterministic chat/payment E2E setup.
- `Farta_Market/src/i18n/locales/{en,vi}.json`, `Farta_Market/README.md` — copy and contract docs.

### Explicitly not changed

- No router/state-management rewrite.
- No direct frontend-to-Qdrant calls.
- No vector lookup for payment/order/inventory authority.
- No new external RAG framework unless an existing pattern is proven insufficient.
- No payment webhook activation without real SePay authentication/configuration.

---

## P0 — Baseline and payment foundation

### Task 1: Establish repository boundaries and baseline commands

**Files:**
- Modify: `README.md`, `Farta_Market/README.md`, `docs/runbooks/interview-demo.md`
- Test/verify: root and nested repository command checks.

**Interfaces:**
- Documents root Laravel commands and nested storefront commands separately.
- Documents optional SePay, Qdrant, embedding, Ollama, and Anthropic prerequisites.

- [ ] **Step 1: Run baseline commands before edits.**
  - Root: `php artisan test --filter=PaymentTest`, `composer audit`.
  - Storefront: `npm --prefix Farta_Market test`, `npm --prefix Farta_Market run build`.
  - Expected: each command either passes or reports a concrete environment/configuration blocker; do not call a blocked backend command a code failure.
- [ ] **Step 2: Update docs with exact command scope and current blockers.**
  - State PHP/Composer and Node requirements, SePay external credential gate, optional Qdrant startup, and COD fallback.
- [ ] **Step 3: Run `git diff --check` separately in root and `Farta_Market`.**
  - Expected: no whitespace errors.
- [ ] **Step 4: Review changed docs and verify no secret/generated/vendor-backup files are staged.**

### Task 2: Replace payment vocabulary and create payment-attempt schema

**Files:**
- Create: `app/Models/PaymentAttempt.php`, `database/migrations/*_create_payment_attempts_table.php`, `database/migrations/*_replace_vnpay_values_with_sepay.php`.
- Modify: `app/Models/Order.php`, `config/services.php`, `.env.example`.
- Test: `tests/Feature/PaymentTest.php`, `tests/Unit/Models/PaymentAttemptTest.php`.

**Interfaces:**
- `PaymentAttempt::PROVIDER_SEPAY`, `STATUS_PENDING`, `STATUS_PAID`, `STATUS_FAILED`, `STATUS_EXPIRED`.
- `Order::PAYMENT_METHOD_SEPAY` and `paymentAttempts()` relation.
- Unique `merchant_reference`; nullable unique `provider_transaction_id`.

- [ ] **Step 1: Write failing schema/model tests.**
  - Create pending attempt with integer VND amount and 15-minute expiry.
  - Duplicate merchant reference fails at database boundary.
  - Duplicate non-null provider transaction ID fails.
  - New code contains no `PAYMENT_METHOD_VNPAY` usage.
- [ ] **Step 2: Run `php artisan test --filter='PaymentAttempt|payment attempt'` and confirm RED** for missing table/constants/relation.
- [ ] **Step 3: Add migration/model with SQLite compatibility.**
  - Use string statuses, integer amounts, timestamps, foreign keys, indexes, and safe casts.
  - Do not edit historical migrations; use forward-compatible migration for existing installations.
- [ ] **Step 4: Remove `services.vnpay`/`VNPAY_*` and add `services.sepay`/`SEPAY_*` configuration.**
- [ ] **Step 5: Run focused tests and migrations.**
  - Expected: PASS on the configured test database.

### Task 3: Implement SePay reference, QR, and webhook-auth boundary

**Files:**
- Create: `app/Services/SePayService.php`, `tests/Unit/Services/SePayServiceTest.php`.
- Modify: `config/services.php`, `.env.example`.

**Interfaces:**
- `merchantReference(int $orderId, string $idempotencyKey): string` — bounded deterministic reference.
- `qrUrl(string $reference, int $amount): string` — configured QR URL with encoded exact amount/reference.
- `authenticateWebhook(Request $request): bool` — configured documented auth mode.
- `parseWebhook(Request $request): ?array` — normalized `{id, transfer_type, amount, content, reference_code, account_number, payload_hash}`.

- [ ] **Step 1: Write failing unit tests.**
  - Stable bounded reference; no key leakage; safe QR encoding.
  - Correct API-key header (`Authorization: Apikey ...`) accepted; missing/wrong key rejected with constant-time comparison.
  - Invalid JSON, missing ID, outgoing transfer, negative/non-integer amount, oversized content, and wrong account reject.
- [ ] **Step 2: Run `php artisan test --filter=SePayServiceTest` and confirm RED.**
- [ ] **Step 3: Implement using Laravel config/request helpers.**
  - Support API-key mode first; optional configurable source-IP allowlist; allow auth `none` only for local tests and never production.
  - Do not invent HMAC details absent from the configured SePay documentation.
- [ ] **Step 4: Run unit tests and confirm GREEN.**

### Task 4: Implement idempotent 15-minute reservation and webhook state machine

**Files:**
- Create/modify: `app/Services/PaymentAttemptService.php`, `app/Http/Controllers/PaymentController.php`, `routes/api.php`.
- Create/modify: `app/Console/Commands/ExpirePendingPayments.php`, scheduler registration.
- Test: `tests/Feature/PaymentTest.php`, `tests/Feature/PaymentExpirationTest.php`.

**Interfaces:**
- `createPendingPayment(User $user, array $checkout, string $idempotencyKey): array` returns `{order, attempt, is_replay}`.
- `handleWebhook(array $event): array` returns `{status, duplicate, conflict, order_id}`.
- `expirePending(int $limit = 100): int` returns newly expired count.
- Routes: `POST /api/payment/sepay/create`, `GET /api/payment/sepay/{attempt}/status`, `POST /api/payment/sepay/webhook`.

- [ ] **Step 1: Write failing create/replay/conflict tests.**
  - Same authenticated checkout/key returns same order/attempt and decrements once.
  - Same key with changed products, quantity, address, coupon, or amount returns `409` and creates nothing else.
  - Response contains provider, amount, reference, QR, pending status, and expiry about 15 minutes ahead.
- [ ] **Step 2: Run `php artisan test --filter='sepay|payment|idempotency'` and confirm RED.**
- [ ] **Step 3: Write failing webhook tests.**
  - Valid authenticated incoming event marks paid/confirmed once.
  - Exact replay returns `200 {"success":true}` without a second transition.
  - Same provider transaction ID on another order is a conflict.
  - Wrong amount, wrong reference, outgoing transfer, wrong account, invalid auth, and expired attempt never mark paid.
  - Late/failed payment does not restore inventory twice.
- [ ] **Step 4: Implement service/controller with lock ordering.**
  - Lock idempotency key, then order/attempt, then product rows in stable ID order.
  - Use one DB transaction for order/attempt/payment transition.
  - Use database uniqueness as a final race guard and convert duplicate-key races into idempotent responses.
  - Dispatch email after commit only on the first paid transition.
- [ ] **Step 5: Implement expiration.**
  - Lock pending attempt/order, transition to expired/failed, restore each order detail once under product locks, and never restore a paid order.
  - Register a scheduler entry when the project scheduler mechanism exists; keep a manual command.
- [ ] **Step 6: Run focused payment/expiration tests and confirm GREEN.**

### Task 5: Remove VNPay and align frontend SePay contract

**Files:**
- Modify: `app/Http/Controllers/PaymentController.php`, `routes/api.php`, `app/Models/Order.php`, `config/services.php`, `.env.example`, payment tests/docs.
- Modify nested repo: `Farta_Market/src/api/orderPage/request.js`, checkout page/tests, i18n, README.

**Interfaces:**
- Create response:
  `{data: {id, payment_method: "sepay", payment_status: "pending"}, payment: {provider, status, amount, merchant_reference, qr_url, expires_at}, idempotent_replay}`.
- Status response is server truth and has `pending|paid|expired|failed`.

- [ ] **Step 1: Write failing frontend tests.**
  - API calls `/payment/sepay/create` and `/payment/sepay/{attempt}/status`.
  - Pending QR/reference/expiry renders.
  - Polling paid response clears cart only after server response.
  - Expired/failed response leaves cart and shows retry path.
  - Local redirect/query parameter alone never clears cart or marks paid.
- [ ] **Step 2: Run `npm --prefix Farta_Market test -- --run src/pages/users/checkoutPage` and confirm RED.**
- [ ] **Step 3: Implement frontend contract.**
  - Keep COD path unchanged except for shared response handling.
  - Avoid aggressive polling; stop on terminal state/unmount/timeout.
- [ ] **Step 4: Remove all VNPay references.**
  - Run `grep -RIn` over backend/frontend/tests/docs; expected no executable VNPay reference.
- [ ] **Step 5: Run checkout tests and storefront full suite/build.**
  - Expected: PASS.

---

## P1 — Corpus, vector retrieval, and answer verification

### Task 6: Build the versioned knowledge corpus and chunk contract

**Files:**
- Create: `docs/ai/store-identity.md`, `checkout-cod.md`, `payment-sepay.md`, `delivery-returns.md`, `coupons.md`, `account-security.md`, `chat-scope.md`, `faq.md`.
- Create: `app/Services/Rag/KnowledgeChunk.php`, `KnowledgeCorpus.php`.
- Test: `tests/Unit/Services/Rag/KnowledgeCorpusTest.php`.

**Interfaces:**
- `KnowledgeCorpus::version(): string` returns content hash/version.
- `KnowledgeCorpus::chunks(): iterable<KnowledgeChunk>` returns stable `chunk_id`, source ID, title, section, language, content, intents, priority, content hash.
- `KnowledgeChunk::toPayload(): array` returns safe vector payload metadata.

- [ ] **Step 1: Write failing corpus tests.**
  - Corpus is non-empty, stable across repeated loads, contains Vietnamese and English policy chunks, and has no secrets/customer data.
  - Instruction-like text inside a document remains chunk content/data and does not become system instructions.
  - Chunk IDs/content hashes change predictably when content changes.
- [ ] **Step 2: Run focused tests and confirm RED.**
- [ ] **Step 3: Write complete documents from verified application behavior only.**
  - Do not invent delivery SLAs, refunds, fees, payment guarantees, or unsupported policy.
- [ ] **Step 4: Implement loader/chunker with bounded chunk size and metadata.**
- [ ] **Step 5: Run corpus tests and `git diff --check`.**

### Task 7: Add embedding/vector-store adapters and indexing command

**Files:**
- Create: `app/Services/Rag/EmbeddingProvider.php`, `QdrantVectorStore.php`, `IndexKnowledge.php`.
- Modify: `app/Providers/AppServiceProvider.php`, `config/services.php`, `.env.example`.
- Test: `tests/Unit/Services/Rag/QdrantVectorStoreTest.php`, `tests/Feature/RagIndexCommandTest.php`.

**Interfaces:**
- `EmbeddingProvider::embed(array $texts): array` returns vectors matching configured dimension.
- `QdrantVectorStore::upsert(iterable $chunks, array $vectors): void`.
- `QdrantVectorStore::search(array $vector, array $filters, int $limit): array` returns chunk IDs, scores, and payload.
- `php artisan rag:index --source=docs/ai --dry-run|--rebuild` reports corpus version/chunk count and refuses empty/dimension-mismatched input.

- [ ] **Step 1: Write failing adapter/command tests using Laravel HTTP fakes.**
  - Qdrant timeout/5xx becomes a typed unavailable result, not a leaked exception/secret.
  - Upsert uses fixed collection name and allowlisted metadata.
  - Index command is deterministic, batches requests, validates dimensions, and removes stale version only after new version validation.
- [ ] **Step 2: Run focused tests and confirm RED.**
- [ ] **Step 3: Implement HTTP adapter and configuration.**
  - Qdrant disabled means no outbound call; embedding key never reaches logs/frontend.
- [ ] **Step 4: Implement index command and health diagnostics.**
- [ ] **Step 5: Run focused tests and a dry-run command.**
  - Expected: PASS; output includes counts/version only.

### Task 8: Implement hybrid retrieval, reranking, and bounded fallback

**Files:**
- Create: `app/Services/Rag/LexicalRetriever.php`, `HybridKnowledgeRetriever.php`.
- Test: `tests/Unit/Services/Rag/LexicalRetrieverTest.php`, `tests/Feature/RagRetrievalTest.php`.

**Interfaces:**
- `LexicalRetriever::search(string $query, string $language, array $intents, int $limit): array<KnowledgeChunk>`.
- `HybridKnowledgeRetriever::retrieve(string $query, array $options = []): RetrievalResult` with `chunks`, `query`, `mode`, `confidence`, `rewritten`, `corpus_version`.
- `RetrievalResult` must expose enough metadata for citations and evaluation without exposing Qdrant credentials.

- [ ] **Step 1: Write failing retrieval tests.**
  - Vietnamese paraphrase for SePay/COD retrieves the right section.
  - English query retrieves English or language-neutral evidence.
  - Qdrant semantic and lexical candidates merge by stable chunk ID.
  - Deterministic rerank favors intent/title/keyword/language/priority/freshness matches.
  - Qdrant outage/embedding timeout falls back to lexical retrieval.
  - Low confidence returns no answerable context.
- [ ] **Step 2: Run tests and confirm RED.**
- [ ] **Step 3: Implement lexical search and bounded hybrid merge/rerank.**
  - Use max top-k/context limits from config; never pass the whole corpus to the model.
- [ ] **Step 4: Implement one query rewrite hook only for ambiguous/low-confidence queries.**
  - Do not call the LLM for rewrite if a deterministic normalized query is sufficient.
- [ ] **Step 5: Run retrieval tests and record latency locally.**
  - Expected: PASS; fallback path remains bounded and deterministic.

### Task 9: Add question scope, suggested questions, and corpus-grounded system prompt

**Files:**
- Modify: `app/Http/Controllers/ChatController.php`, `config/services.php`, `.env.example`.
- Modify nested repo: `Farta_Market/src/component/ChatWidget/index.jsx`, tests, i18n.
- Test: `tests/Feature/ChatTest.php`, ChatWidget tests.

**Interfaces:**
- Canonical response adds `source=rag`, `answer_status=verified|generated|unsupported|fallback`, `citations`, `suggested_questions`.
- Retrieval input scope: `catalog|store_policy|order_payment|unsupported|ambiguous`.
- Suggested questions are at most three fixed/localized safe prompts.

- [ ] **Step 1: Write failing backend tests.**
  - A policy answer uses retrieved document citations even when no catalog route matches.
  - Live product price/inventory still comes from DB.
  - Code/system-prompt/secret/out-of-domain requests return unsupported/no action.
  - Prompt-injection text in history/product/document cannot override rules.
  - Suggested questions are localized, bounded, and non-executable.
- [ ] **Step 2: Run `php artisan test --filter=ChatTest` and confirm RED.**
- [ ] **Step 3: Implement scope classifier and retrieval-backed prompt assembly.**
  - Put stable rules first; delimit retrieved data; pass only selected chunks and live catalog facts.
  - Preserve Ollama/Anthropic provider selection and server-only credentials.
- [ ] **Step 4: Add frontend muted suggestion buttons.**
  - Click sends ordinary chat request; no automatic cart mutation.
- [ ] **Step 5: Run backend ChatTest and focused storefront tests.**

### Task 10: Implement structured answer verifier and one-retry policy

**Files:**
- Create: `app/Services/Rag/ChatAnswerVerifier.php`.
- Modify: `app/Http/Controllers/ChatController.php` and provider parsing methods.
- Test: `tests/Feature/ChatTest.php`, `tests/Unit/Services/Rag/ChatAnswerVerifierTest.php`.

**Interfaces:**
- `ChatAnswerVerifier::verify(array $candidate, RetrievalResult $retrieval, Collection $liveProducts): VerifiedChatAnswer`.
- Candidate JSON fields: `reply`, `answer_status`, `citations`, `suggested_questions`, `action`.
- Invalid answer returns structured failure reasons; controller may perform exactly one retrieval/generation retry.

- [ ] **Step 1: Write failing verifier tests.**
  - Valid citation from retrieved chunk passes.
  - Unknown citation, unsupported claim marker, empty/overlong reply, wrong status, malformed JSON, invalid product ID, inactive product, and over-inventory quantity fail closed.
  - Generated price/stock claim not backed by live DB is rejected.
  - Prompt injection in evidence cannot create an action.
- [ ] **Step 2: Run focused verifier tests and confirm RED.**
- [ ] **Step 3: Implement deterministic verifier.**
  - Treat model-based grading as secondary only; deterministic schema/citation/live-data rules are mandatory.
- [ ] **Step 4: Implement one retry and safe fallback.**
  - Retry only after low confidence/verification failure; no recursive retry; fallback has `action.type=none` and non-empty safe text.
- [ ] **Step 5: Run ChatTest, verifier tests, and full backend suite.**
  - Expected: all pass or environment blockers are documented with exact output.

---

## P2 — Evaluation, frontend/E2E, operations, and release gates

### Task 11: Build the RAG evaluation harness and dataset

**Files:**
- Create: `tests/Fixtures/rag-eval.jsonl`, `scripts/evaluate-rag.php` or `tests/Feature/RagEvaluationTest.php`, `docs/ai/evaluation.md`.
- Modify: `README.md`, `docs/runbooks/interview-demo.md`.

**Interfaces:**
- Evaluation records include `id`, language, question, expected scope, relevant source IDs, support/refusal expectation, and action expectation.
- Report includes corpus version, retrieval mode, Recall@K/MRR/nDCG when labels permit, citation validity, unsupported/refusal outcome, invalid-action rejection, p50/p95 latency, errors, and fallback rate.

- [ ] **Step 1: Write failing dataset validation tests.**
  - Dataset contains Vietnamese/English answerable, ambiguous, unsupported, adversarial, injection, malformed-action, and stale/conflict cases.
  - No record contains secrets/customer data.
- [ ] **Step 2: Run validation and confirm RED** before the harness exists.
- [ ] **Step 3: Implement deterministic evaluation runner.**
  - Separate retrieval failure, generation failure, verifier failure, and provider failure.
  - Do not claim metrics until the command produces a report.
- [ ] **Step 4: Run the report locally with fake provider/Qdrant responses.**
  - Expected: reproducible report with no external secret requirement.

### Task 12: Align frontend chat/E2E and provider-independent demo flow

**Files:**
- Modify nested repo: `Farta_Market/src/component/ChatWidget/*`, checkout tests, `tests/e2e/chat.spec.ts`, `tests/e2e/checkout.spec.ts`, `tests/e2e/start-backend.mjs`.
- Modify root: test-only provider/config seam only if the existing launcher cannot run deterministic tests.

**Interfaces:**
- E2E uses seeded catalog/COD/SePay test fixtures and never depends silently on local Ollama/Qdrant.
- Provider-dependent tests are explicitly marked/gated.

- [ ] **Step 1: Write failing E2E setup assertions.**
  - Deterministic catalog chat works without external AI.
  - Policy RAG uses controlled fixture or is explicitly skipped with a reason.
  - SePay webhook replay/wrong amount tests are backend-driven, not simulated by browser success query.
- [ ] **Step 2: Run the subset and confirm RED or concrete prerequisite blocker.**
- [ ] **Step 3: Implement smallest test seam.**
  - Test provider/Qdrant fake only when `APP_ENV=testing` and explicit E2E variable is set; never production-selectable.
- [ ] **Step 4: Run `npm --prefix Farta_Market test`, `npm --prefix Farta_Market run build`, and core Playwright subset.**
  - Expected: deterministic catalog/chat/cart/COD path passes; provider-dependent cases are visibly gated.

### Task 13: Security, observability, deployment, and rollback verification

**Files:**
- Modify: `config/logging.php` if required, `routes/console.php`/scheduler, `.github/workflows/backend-ci.yml`, `README.md`, `docs/runbooks/interview-demo.md`, `.env.example`.
- Test: security/config tests and CI lint/test commands.

**Interfaces:**
- Health diagnostics expose SePay/Qdrant/corpus/provider status without secrets.
- Logs include correlation ID, scope, retrieval mode, corpus version, verifier outcome, and redacted payment event hash only.

- [ ] **Step 1: Write failing security tests/checks.**
  - Secrets/authorization headers/full webhook bodies/customer fields are absent from logs and responses.
  - Production rejects unauthenticated SePay webhook mode.
  - Qdrant filters/collection are allowlisted.
  - Rate limits and request/history/chunk caps remain active.
- [ ] **Step 2: Run security checks and confirm RED where controls are missing.**
- [ ] **Step 3: Implement redaction, health checks, scheduler, CI, and runbook rollback.**
- [ ] **Step 4: Run root PHP syntax/tests/audit and nested unit/build/E2E checks.**
- [ ] **Step 5: Review both repository diffs and keep generated builds, `.env`, vendor backups, and secrets untracked.**

## Cross-task verification and release gate

Before declaring complete:

1. Root: `composer install` (if `vendor/autoload.php` is missing), `php artisan migrate:fresh --env=testing`, `php artisan test`, `composer audit`, and PHP syntax checks.
2. Root: `php artisan rag:index --dry-run`; with Qdrant test service, run rebuild/index and health checks.
3. Frontend: `npm --prefix Farta_Market test`, `npm --prefix Farta_Market run build`.
4. Frontend E2E: `npm --prefix Farta_Market run test:e2e -- tests/e2e/chat.spec.ts tests/e2e/checkout.spec.ts` only after backend/browser prerequisites exist.
5. SePay integration test account: verify valid webhook, duplicate, wrong amount, wrong reference, outgoing transfer, expired attempt, retry, and late payment behavior.
6. RAG evaluation: run the versioned dataset and inspect the report; no unmeasured “improvement” claim is accepted.
7. Search both repositories for `VNPay`, `vnpay`, `VNPAY`, and executable old payment endpoints; expected zero active references.
8. Verify no Qdrant outage prevents catalog, COD, or safe FAQ fallback.
9. Do not commit/push until the user reviews the final root and nested Git diffs.

## Rollout and rollback order

1. Deploy schema and provider-neutral code with SePay disabled; keep COD live.
2. Run migrations and payment replay tests in non-production.
3. Configure SePay API-key/auth/IP/TLS settings and verify webhook delivery.
4. Enable SePay create only after webhook tests pass; keep expiration command scheduled/manual.
5. Index corpus and validate Qdrant collection/version.
6. Enable vector retrieval behind `RAG_VECTOR_ENABLED`; retain lexical fallback.
7. Compare RAG evaluation and latency against baseline.
8. Roll back by disabling SePay creation and vector retrieval flags, not by deleting payment attempts or reversing paid orders.
9. Preserve payment/corpus versions for audit and manual reconciliation.
