# SePay, RAG, and Release Gates Completion Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Complete SePay payment correctness, RAG safety, audit cleanup, and reproducible release verification across the Laravel backend and nested Farta_Market frontend.

**Architecture:** Laravel remains authoritative for orders, inventory, payment attempts, and live catalog facts. SePay uses authenticated webhooks and a transactional payment-attempt state machine; the browser only displays/polls server state. RAG uses a versioned local corpus with bounded lexical fallback and deterministic answer verification; Qdrant and model providers remain optional server-side integrations.

**Tech Stack:** Laravel 12, PHP 8.2+, Eloquent, Sanctum, Pest/PHPUnit, Laravel HTTP client, React 19, Vite, Vitest, Testing Library, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-05-sepay-rag-release-completion-design.md`

## Global Constraints

- No payment provider other than SePay.
- No browser redirect, QR display, polling result, or LLM output may confirm payment.
- No frontend-to-Qdrant access, payment authority in vectors, or LLM-driven mutations.
- No new dependency unless the existing Laravel/React stack cannot implement the required behavior.
- No commit, push, deployment, or production credential changes during implementation.
- Use forward-compatible migrations instead of editing historical migrations.
- Keep backend and nested frontend Git repositories separate.
- Do not commit `.env`, generated builds, vendor files, keys, payment secrets, or customer/payment payloads.

## Review Focus

- A valid SePay response must preserve the Laravel `{data, payment, idempotent_replay}` envelope and every payment field rendered by the frontend; covered by Tasks 2 and 4.
- A cancellation or late webhook must never double-mutate inventory or produce an invalid status transition; covered by Task 3.
- Missing/partial Composer vendor state must be reproducible from `composer.lock`, not silently bypassed; covered by Task 1.
- Retrieved prompt-injection text, invalid citations, unsupported claims, or invalid cart actions must fail closed with at most one retry; covered by Task 5.
- Provider outages must leave catalog/COD and bounded lexical FAQ fallback usable, while E2E must not silently require Ollama/Qdrant; covered by Tasks 5 and 7.

---

### Task 1: Restore reproducible backend verification

**Files:**
- Modify: `composer.json` only if dependency metadata is proven inconsistent with `composer.lock`.
- Do not track: `vendor/`.
- Test/verify: `vendor/autoload.php`, Composer metadata, `php artisan`, root test configuration.

**Interfaces:**
- Produces a reproducible Composer installation from the committed `composer.lock`.
- Produces a documented environment blocker if installation or PHP compatibility prevents runtime tests.

- [ ] **Step 1: Write a baseline verification note/test command list** in the plan/runbook without changing application behavior.
- [ ] **Step 2: Run `composer validate --strict` and `composer install --no-interaction --prefer-dist` from the Laravel root.**
  - Expected: all lockfile packages install and `vendor/composer` references existing files.
- [ ] **Step 3: Run `php artisan --version` and `php artisan test --filter=PaymentAttemptSchemaTest`.**
  - Expected: Artisan boots; if not, capture the exact missing package/PHP error as an environment blocker.
- [ ] **Step 4: Run backend PHP syntax checks over `app/`, `config/`, `routes/`, `database/`, and `tests/`.**
- [ ] **Step 5: Verify no vendor files, credentials, or generated artifacts appear in either Git status.**

---

### Task 2: Lock the SePay schema and response contract

**Files:**
- Modify: `app/Models/Order.php`, `app/Http/Controllers/PaymentController.php`, `app/Services/SePayService.php`, `config/services.php`, `.env.example`.
- Modify/create: forward migration under `database/migrations/` only when the live enum/schema requires it.
- Test: `tests/Feature/PaymentAttemptSchemaTest.php`, `tests/Unit/Services/SePayServiceTest.php`, `tests/Feature/PaymentTest.php`.

**Interfaces:**
- `Order::PAYMENT_METHOD_SEPAY`, `Order::STATUSES`, `Order::PAYMENT_STATUS_*` use the exact persisted lowercase values.
- `PaymentController::create()` returns `{data: Order, payment: PaymentAttemptView, idempotent_replay}`.
- `PaymentAttemptView` includes `id`, `provider`, `status`, integer `amount`, `merchant_reference`, `bank_code`, `account_number`, `account_name`, `qr_url`, and `expires_at`.
- `SePayService::parseWebhook(Request $request): ?array` rejects a destination account that does not equal configured `services.sepay.account_number`.

- [ ] **Step 1: Add failing tests for exact status values, unique payment-attempt constraints, required SePay configuration, wrong-account webhook rejection, and complete payment response fields.**
- [ ] **Step 2: Run focused tests and confirm RED for each missing contract.**
- [ ] **Step 3: Add the smallest forward migration needed to align existing schema values; never edit historical migrations.**
- [ ] **Step 4: Update `serializeAttempt()` and `qrUrl()` to use configured bank/account metadata and fail closed when required QR configuration is absent.**
- [ ] **Step 5: Implement constant-time configured-account comparison in `parseWebhook()` and retain API-key/IP checks.**
- [ ] **Step 6: Run schema/service/payment tests and verify GREEN.**

---

### Task 3: Finish payment state transitions, inventory, expiry, and legacy backend tests

**Files:**
- Modify: `app/Services/PaymentAttemptService.php`, `app/Services/OrderStatusService.php`, `app/Http/Controllers/OrderController.php`, `app/Console/Commands/ExpirePendingPayments.php`, `routes/console.php`.
- Rewrite: `tests/Feature/PaymentTest.php` from VNPay scenarios to SePay create/status/webhook/replay/expiry scenarios.
- Create/modify: `tests/Feature/PaymentExpirationTest.php`, `tests/Feature/OrderTest.php`.

**Interfaces:**
- `PaymentAttemptService::createPendingPayment($user, array $checkout, string $idempotencyKey): array` returns `[Order, PaymentAttempt, bool $isReplay]`.
- `PaymentAttemptService::handleWebhook(array $event): array` returns `status`, `duplicate`, `conflict`, and `order_id` without invalid transitions.
- `PaymentAttemptService::expirePending(int $limit = 100): int` releases reserved inventory once.
- `payments:expire-pending --limit=N` executes the service and returns a useful exit code/count.
- Customer cancellation shares one transaction-safe inventory-release path with expiry.

- [ ] **Step 1: Add failing feature tests for create, same-key replay, changed-payload conflict, valid webhook, duplicate transaction replay, wrong amount/reference/account, outgoing transfer, expired attempt, cancellation rollback, and late webhook after cancellation.**
- [ ] **Step 2: Run `php artisan test --filter='Payment|PaymentExpiration|Order'` and confirm the expected RED failures.**
- [ ] **Step 3: Implement shared inventory release guarded by payment/order state and stable product-row locks; ensure cancellation and expiry cannot restore twice.**
- [ ] **Step 4: Make late webhook handling return a non-500 terminal/conflict result without changing a cancelled order to confirmed.**
- [ ] **Step 5: Register and verify the expiration command/scheduler using the existing Laravel console pattern.**
- [ ] **Step 6: Replace all VNPay assertions/helpers/routes/config references in backend payment tests with SePay equivalents.**
- [ ] **Step 7: Run focused backend tests, then the complete backend suite if Composer/runtime is available.**

---

### Task 4: Complete frontend SePay contract and regression coverage

**Files:**
- Modify: `Farta_Market/src/api/orderPage/request.js`.
- Modify: `Farta_Market/src/pages/users/checkoutPage/index.jsx`.
- Modify: `Farta_Market/src/pages/users/orderSuccessPage/index.jsx`.
- Test: `Farta_Market/src/pages/users/orderSuccessPage/OrderSuccessPage.test.jsx`, `Farta_Market/src/pages/users/checkoutPage/CheckoutFlow.test.jsx`, `Farta_Market/src/api/orderPage/request.test.js`.

**Interfaces:**
- Create request: `/payment/sepay/create`; status request: `/payment/sepay/{attempt}/status`.
- Checkout navigates with `orderId`, `payment=sepay`, and `paymentAttemptId=payment.id`, preserving `{data, payment}` state.
- Status polling reads the backend envelope (`response.data` as order and `response.payment` as attempt), stops on paid/failed/expired/cancelled/error/unmount, and clears cart only for server-confirmed paid state.

- [ ] **Step 1: Add failing tests for attempt-ID polling, exact response envelope, paid cart clearing, pending non-clearing, expiry/failed non-clearing, malformed/foreign IDs, and cancelled status.**
- [ ] **Step 2: Run focused frontend tests and confirm RED for missing cases.**
- [ ] **Step 3: Implement the minimum frontend contract/polling changes without changing COD authority behavior.**
- [ ] **Step 4: Run focused tests, then all source Vitest tests excluding generated `.claude/**` and Playwright E2E files.**
- [ ] **Step 5: Run `npm run build` from `Farta_Market/`.**

---

### Task 5: Make RAG corpus, fallback, verifier, and evaluation measurable

**Files:**
- Modify: `.env.example`, `config/services.php`, `app/Providers/AppServiceProvider.php`, `app/Services/Rag/KnowledgeCorpus.php`, `app/Services/Rag/HybridKnowledgeRetriever.php`, `app/Services/Rag/LexicalRetriever.php`, `app/Services/Rag/ChatAnswerVerifier.php`, `app/Http/Controllers/ChatController.php`.
- Create/modify: `docs/ai/*.md`, `tests/Fixtures/rag-eval.jsonl`, `scripts/evaluate-rag.php` or `tests/Feature/RagEvaluationTest.php`.
- Test: `tests/Unit/Services/Rag/*Test.php`, `tests/Feature/RagRetrievalTest.php`, `tests/Feature/ChatTest.php`.

**Interfaces:**
- `KnowledgeCorpus` accepts the configured corpus directory and exposes stable versioned chunks; the example config points to a directory, not a file.
- `HybridKnowledgeRetriever::retrieve(string $query, array $options = []): array` returns bounded chunks, mode, confidence, query, and corpus version.
- `ChatAnswerVerifier` deterministically validates reply length, citations, claims, action type/product/quantity, and live catalog facts.
- `ChatController::send()` invokes verification and performs at most one retry before safe fallback.

- [ ] **Step 1: Add failing tests for non-empty corpus, stable chunk IDs, Vietnamese/English retrieval, Qdrant outage fallback, invalid citations/claims/actions, prompt injection, and one-retry limit.**
- [ ] **Step 2: Run focused RAG/Chat tests and confirm RED where verifier invocation or path alignment is missing.**
- [ ] **Step 3: Align corpus configuration and validate non-empty bounded input before indexing/retrieval.**
- [ ] **Step 4: Wire the existing retriever and verifier into `ChatController` without moving commerce authority into RAG.**
- [ ] **Step 5: Add deterministic evaluation cases covering answerable, unsupported, ambiguous, adversarial, injection, invalid-action, and stale/conflict inputs; report corpus version, retrieval mode, citation validity, fallback, latency, and errors.**
- [ ] **Step 6: Run RAG unit/feature/chat tests and the local evaluation command with provider/vector calls faked or disabled.**

---

### Task 6: Close security, health, documentation, and legacy-reference gaps

**Files:**
- Modify: `app/Http/Controllers/ChatController.php`, `routes/api.php`, `routes/web.php` if health routing is present, `README.md`, `docs/runbooks/interview-demo.md`, `.env.example`, CI workflow files if present.
- Modify nested: `Farta_Market/README.md`, frontend i18n/docs as needed.
- Test/verify: health/authorization tests, repository-wide searches, diff/secret checks.

**Interfaces:**
- Public health response exposes only safe `status`/availability information; provider and model identifiers stay server-side.
- Runbooks describe SePay, COD fallback, RAG fallback, external credential gates, rollback, and exact test commands.
- No executable/reference VNPay usage remains in source, tests, routes, config, or active docs.

- [ ] **Step 1: Add failing health test asserting driver/model are absent from public JSON while online/offline status remains available.**
- [ ] **Step 2: Remove/replace active VNPay references and update runbook/README claims to match current routes and behavior.**
- [ ] **Step 3: Add or update security checks for webhook auth mode, secret/log redaction, request/history/chunk caps, and Qdrant allowlists.**
- [ ] **Step 4: Run grep searches over both repositories for `VNPay`, `vnpay`, `VNPAY`, old payment endpoints, and secrets; classify intentional historical text versus executable references and remove the latter.**
- [ ] **Step 5: Run `git diff --check`, inspect both repository statuses, and verify no `.env`, build, vendor, key, or payload files are tracked.**

---

### Task 7: Deterministic E2E and final release gates

**Files:**
- Modify: `Farta_Market/tests/e2e/chat.spec.ts`, `Farta_Market/tests/e2e/checkout.spec.ts`, `Farta_Market/tests/e2e/start-backend.mjs`, Playwright config as needed.
- Modify: CI/runbook files only for explicit deterministic commands and provider gates.
- Test: backend integration suite, frontend source suite/build, Playwright catalog/COD subset, and release checklist.

**Interfaces:**
- Catalog/COD E2E runs without requiring Ollama or Qdrant.
- Provider-dependent RAG/SePay cases are explicitly gated with a visible reason and never silently skipped.
- SePay settlement coverage uses backend webhook integration tests, not browser query parameters.

- [ ] **Step 1: Add failing E2E setup assertions for deterministic catalog chat and COD checkout.**
- [ ] **Step 2: Add explicit test-environment provider seams only when `APP_ENV=testing` and an explicit E2E variable are set; never expose them as production behavior.**
- [ ] **Step 3: Run the Playwright catalog/COD subset and fix only deterministic setup/contract failures.**
- [ ] **Step 4: Run final backend commands: `composer validate --strict`, `php artisan migrate:fresh --env=testing`, `php artisan test`, `composer audit`, and PHP syntax checks.**
- [ ] **Step 5: Run final frontend commands from `Farta_Market/`: source Vitest suite, `npm run build`, and the deterministic Playwright subset.**
- [ ] **Step 6: Run `php artisan rag:index --dry-run` and the RAG evaluation report with vector services disabled and, if available, with a controlled Qdrant fake.**
- [ ] **Step 7: Perform the final release checklist: migration compatibility, SePay valid/duplicate/wrong-amount/wrong-reference/outgoing/expired/late callbacks, inventory invariants, fallback behavior, secret/generated-file hygiene, and zero active VNPay references.**
- [ ] **Step 8: Report every passed command and every remaining environmental blocker; do not commit or push until explicitly requested.**

## Execution Order

1. Task 1 (backend install/runtime baseline).
2. Tasks 2 and 3 (backend payment/schema/state; Task 3 depends on Task 2 interfaces).
3. Task 4 (frontend contract depends on Task 2 response shape).
4. Task 5 (RAG correctness and evaluation).
5. Task 6 (security/docs/legacy cleanup).
6. Task 7 (integrated release gates).

## Final Verification Commands

```bash
# Laravel root
composer validate --strict
composer install --no-interaction --prefer-dist
php artisan migrate:fresh --env=testing
php artisan test
composer audit

# Nested frontend
cd Farta_Market
npx vitest run --exclude '.claude/**' --exclude 'tests/e2e/**'
npm run build
npm run test:e2e -- tests/e2e/chat.spec.ts tests/e2e/checkout.spec.ts
```
