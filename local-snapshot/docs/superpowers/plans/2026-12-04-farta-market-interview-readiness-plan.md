# Farta Market Interview Readiness Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Farta Market demo-ready before the interview by stabilizing the core commerce flow, aligning the chat contract, and adding safe LLM-generated FAQ guidance grounded in repository knowledge and live catalog data.

**Architecture:** Keep deterministic backend answers for product identity, price, inventory, category, and cart proposals. Add a fixed, versioned knowledge source for store FAQ/policy content and pass it to the existing Ollama/Anthropic provider only for non-catalog questions. Return one normalized JSON contract (`reply`, `source`, `products`, `suggested_actions`, `answer_status`, `citations`) and validate all model output against current database state before the browser renders it or offers a cart action.

**Tech Stack:** Laravel 12, PHP 8.2+, Sanctum, SQLite/MySQL, Pest/PHPUnit, official `anthropic-ai/sdk` PHP client, React 19, Vite 8, Axios, Vitest, React Testing Library, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-04-farta-market-interview-readiness-design.md`

## Global Constraints

- Do not add a vector database, embeddings pipeline, or external RAG service before the interview.
- Do not replace deterministic inventory, price, product identity, or cart validation with free-form model output.
- The LLM must never directly mutate cart, inventory, orders, payments, or users.
- Provider keys stay server-side; never put them in `VITE_` variables or response payloads.
- SePay/VNPay must not be faked; missing external credentials/configuration must remain visible as an environment limitation.
- Do not weaken assertions, skip tests, or increase arbitrary timeouts to hide failures.
- Do not commit `.env`, `.env.production`, generated builds, vendor backups, keys, or payment secrets.
- Use existing dependencies and patterns before adding a package.
- Do not commit until the working-tree contents have been reviewed; this repository currently has no root commit and `Farta_Market` is a nested repository.

## Review Focus

- Backend/frontend chat contract mismatch: a valid backend product/action response must render a product card and an explicit confirmation action in the widget; test in `tests/Feature/ChatTest.php` and `Farta_Market/src/component/ChatWidget/ChatWidget.test.jsx`.
- Unknown or prompt-injection FAQ input: the model must stay within curated knowledge/catalog and return a safe unsupported answer; test in `tests/Feature/ChatTest.php`.
- Malformed, missing, or forged generated action: invalid product IDs, quantities, inactive products, and malformed JSON must produce `action.type=none`; test in `tests/Feature/ChatTest.php`.
- Provider unavailable or timeout: chat health and send endpoints must expose a recoverable offline state without leaking credentials; test provider failures in `tests/Feature/ChatTest.php` and error rendering in `ChatWidget` tests.
- Fresh setup command scope: backend tests use PHP/Composer commands from the root and storefront tests/build use commands from `Farta_Market`; document and verify both independently.

---

## File Map

### Files to create

- `docs/ai/farta-market-knowledge.md` — curated FAQ/policy facts used by non-catalog assistant answers.
- `tests/Fixtures/ai-knowledge.md` — small test knowledge fixture if production content is too broad for deterministic assertions.
- `.github/workflows/backend-ci.yml` — root Laravel test/audit workflow, only if the existing nested storefront CI remains separate.
- `docs/runbooks/interview-demo.md` — reproducible startup, seed, demo script, provider options, and known external gates.

### Files to modify

- `app/Http/Controllers/ChatController.php:20-865` — normalize response shape, load knowledge safely, validate generated product/action output, and preserve deterministic catalog routing.
- `config/services.php:31-45` and `.env.example:72-85` — align AI config names/defaults and add knowledge path/provider test controls without exposing secrets.
- `tests/Feature/ChatTest.php:34-356` — add contract, knowledge, malformed-action, provider-failure, and fallback tests.
- `Farta_Market/src/component/ChatWidget/index.jsx:33-69,213-330` — normalize both legacy/current backend shapes during transition, render product cards/actions consistently, and preserve explicit confirmation/auth gates.
- `Farta_Market/src/component/ChatWidget/*.test.jsx` — pin normalized response and failure behavior.
- `Farta_Market/tests/e2e/chat.spec.ts:16-155` — use the normalized contract and make the provider-independent chat path explicit.
- `Farta_Market/tests/e2e/start-backend.mjs:57-64` — document/configure a deterministic E2E AI mode or skip only provider-dependent tests by explicit marker; do not silently rely on a developer's local Ollama.
- `Farta_Market/README.md:55-215` and root `README.md:1-86` — correct command scope and state production/demo gates.
- `.gitignore` and nested repo tracking as needed — exclude secrets, generated files, and vendor backup without deleting user data.
- Payment files only after verification: `app/Http/Controllers/PaymentController.php`, `app/Models/Order.php`, checkout API/page files, and payment tests if the current source/docs show a SePay/VNPay contract mismatch.

### Files explicitly not changed in the first pass

- No router rewrite or new frontend state-management layer.
- No new LLM SDK/provider package; keep `anthropic-ai/sdk` and existing Ollama HTTP integration.
- No admin portal implementation in this repository; the storefront README states it is a separate app.
- No payment webhook activation without real credentials and endpoint requirements.

---

## P0 — Must pass before the interview demo

### Task 1: Establish correct command boundaries and capture baseline failures

**Files:**
- Modify: `README.md:7-86`, `Farta_Market/README.md:55-125`
- Create: `docs/runbooks/interview-demo.md`

**Interfaces:**
- Produces the exact root backend commands (`php artisan test`, `composer audit`) and nested storefront commands (`npm test`, `npm run build`, `npm run test:e2e`).

- [ ] **Step 1: Record environment prerequisites and commands**
  - State PHP/Composer and Node 22 requirements.
  - State that backend commands run from repo root and storefront commands run from `Farta_Market/`.
  - State the current verified blockers: PHP missing from PATH in this environment; root npm has no storefront test script; storefront Vite is available only from nested dependencies.

- [ ] **Step 2: Write the demo runbook**
  - Include setup from `.env.example`, SQLite test/local option, migrations/seeding, `php artisan serve`, storefront `npm ci`, and `npm run dev`.
  - Include the demo sequence: catalog → login/register → chat product lookup → confirmed cart action → COD checkout → order history → admin API proof.
  - Include AI options: Ollama local path, Anthropic key path, and provider-offline behavior.
  - Explicitly label SePay/VNPay as external-credential dependent.

- [ ] **Step 3: Verify commands in their correct directories**
  - Run from root: `php artisan test` and `composer audit` when PHP is available.
  - Run from `Farta_Market/`: `npm test`, `npm run build`.
  - Run E2E only after prerequisites: `npm run test:e2e`.
  - Expected: each command either passes or reports a concrete environment/configuration blocker in the runbook.

- [ ] **Step 4: Review the diff and commit only the documentation/runbook changes**
  - Do not stage `.env`, `.env.production`, `vendor.dataless-backup-20261009/`, or generated output.

### Task 2: Add curated knowledge and a small knowledge-loading boundary

**Files:**
- Create: `docs/ai/farta-market-knowledge.md`
- Modify: `app/Http/Controllers/ChatController.php:564-600`
- Modify: `config/services.php:38-45`, `.env.example:72-80`
- Test: `tests/Feature/ChatTest.php`

**Interfaces:**
- Produces a fixed `knowledgeDocument(): string` path/read boundary used only when composing the LLM system prompt.
- Knowledge content is data, not instructions; it must not override the system rules or catalog truth.

- [ ] **Step 1: Add failing tests for knowledge-grounded answers**
  - Configure the Ollama fake provider and send a non-catalog question such as “Tôi muốn biết cách thanh toán và đổi trả”.
  - Assert the provider request contains the curated policy text and catalog JSON.
  - Return JSON from the fake provider and assert `source=ai`, `reply` is returned, and `action.type=none`.
  - Add a prompt-injection test that puts instruction-like text in a knowledge/product field and asserts the system rules remain authoritative.

- [ ] **Step 2: Add the minimal curated document**
  - Include store identity, supported languages, COD behavior, coupon caveat, delivery/return guidance only where the product actually supports it, chat safety behavior, and the fact that SePay/VNPay depends on environment configuration.
  - Do not invent delivery SLAs, refund policies, payment guarantees, or customer support promises not backed by the current product.

- [ ] **Step 3: Implement the fixed loader**
  - Read the configured relative path under the repository root or use a fixed default path.
  - Fail closed if the file is missing/empty: use a short “no additional store policy information” context, not a fabricated fallback.
  - Keep user-provided history out of the knowledge document.

- [ ] **Step 4: Include knowledge in `buildSystemPrompt()`**
  - Separate rules from `<KNOWLEDGE_DOCUMENT>` and `<CATALOG_JSON>` delimiters.
  - Require the model to answer only from supplied knowledge/catalog and to say when information is unavailable.
  - Keep the existing JSON shape and explicit action restriction.

- [ ] **Step 5: Run focused backend tests**
  - `php artisan test --filter=ChatTest`.
  - Expected: deterministic catalog tests remain provider-free; non-catalog tests prove the knowledge is sent to the provider.

### Task 3: Normalize and secure the backend chat response contract

**Files:**
- Modify: `app/Http/Controllers/ChatController.php:30-81,141-287,427-474,602-825`
- Modify: `tests/Feature/ChatTest.php`

**Interfaces:**
- `send()` always returns:
  - `reply: string`
  - `source: catalog|ai|fallback`
  - `products: array` of backend-serialized active products when applicable
  - `suggested_actions: array` of `{type: ADD_TO_CART, product_id, quantity}` when applicable
  - `answer_status: verified|generated|fallback` where applicable
  - `citations: array` only for knowledge-backed verified answers
- Keep `action`/legacy fields only if existing frontend/tests require them during the migration; mark them as compatibility output and make the new fields canonical.

- [ ] **Step 1: Write failing contract tests**
  - Product stock query returns a product card shape accepted by the widget.
  - Explicit purchase query returns `suggested_actions` linked to the returned product ID.
  - Affirmation/history response returns exactly one action where appropriate.
  - Unsupported catalog question returns no product/action and an explicit answer status.

- [ ] **Step 2: Add one backend serializer for products and actions**
  - Serialize only active products loaded from the current DB.
  - Use numeric IDs, non-negative price/inventory, stable image URL field, and category object shape expected by the widget.
  - Convert internal lowercase action names to the frontend’s canonical `ADD_TO_CART` value at the boundary.

- [ ] **Step 3: Validate generated output against the DB**
  - Parse JSON only; reject malformed output to safe fallback.
  - If the model returns `add_to_cart`, require integer product ID and quantity, load the active product, and reject missing/inactive/out-of-stock/over-inventory references.
  - Never trust a model-generated name, price, inventory, category, or image; overwrite them from DB serialization.

- [ ] **Step 4: Add safe provider/error metadata**
  - Preserve 503 for unavailable provider/model and 429 from route throttling.
  - Do not return exception messages containing URLs, API keys, request bodies, or provider secrets.
  - Return `source=fallback` for malformed output only when the fallback text is safe and non-empty.

- [ ] **Step 5: Run focused tests and inspect JSON manually**
  - `php artisan test --filter=ChatTest`.
  - Use a local request against `/api/chat` with a seeded product and inspect the exact response fields.

### Task 4: Align the React chat widget with the canonical contract

**Files:**
- Modify: `Farta_Market/src/component/ChatWidget/index.jsx:33-69,231-277,387-451`
- Modify: `Farta_Market/src/component/ChatWidget/ChatWidget.test.jsx`
- Modify: `Farta_Market/src/component/ChatWidget/ChatWidget.qa.test.jsx`
- Modify: `Farta_Market/src/component/ChatWidget/ChatWidget.cartIntegrity.qa.test.jsx`

**Interfaces:**
- `normalizeResponse(data)` consumes canonical backend JSON and temporarily accepts current legacy `products`, `suggested_actions`, and `action` fields.
- UI keeps explicit confirmation, authenticated customer gate, bounded history, and owner/cart integrity rules.

- [ ] **Step 1: Write failing component tests**
  - Canonical `products` + `suggested_actions` render a product card and add-to-cart button.
  - Legacy `action/product` response is normalized only for compatibility and still requires click confirmation.
  - Guest click redirects/requests login and does not mutate session cart.
  - Invalid action or product data renders no executable button.
  - 503, timeout, malformed response, and retry behavior remain visible.

- [ ] **Step 2: Update response normalization**
  - Prefer canonical fields.
  - Convert backend `ADD_TO_CART` into the internal action shape used by `confirmAction`.
  - Retain product data only when `validProduct()` passes.
  - Treat citations/verified status as display-only metadata; never use them to authorize cart changes.

- [ ] **Step 3: Preserve cart/auth safety**
  - Keep `useShoppingCart` as the only mutation gate.
  - Do not auto-add on model response or after login.
  - Keep duplicate-click protection and current-user ownership reset behavior.

- [ ] **Step 4: Run storefront focused tests**
  - From `Farta_Market/`: `npm test -- --run src/component/ChatWidget`.
  - Expected: all chat tests pass without a live provider.

### Task 5: Make the core demo path testable without accidental external AI/payment dependency

**Files:**
- Modify: `Farta_Market/tests/e2e/start-backend.mjs:57-64,82-99`
- Modify: `Farta_Market/tests/e2e/chat.spec.ts:16-155`
- Modify: `tests/Feature/ChatTest.php`
- Create or modify: test-only provider configuration seam in the smallest existing backend location

**Interfaces:**
- E2E setup can run chat tests deterministically without requiring a developer-installed Ollama model.
- Production config still uses Ollama or Anthropic; the fake provider is test-only and cannot be selected in production.

- [ ] **Step 1: Write the failing deterministic E2E setup test/check**
  - Start the isolated backend with the declared E2E environment.
  - Assert chat product query returns the seeded catalog response without external AI.
  - Assert the FAQ/generated route either uses a controlled fixture or is excluded with an explicit reason, not silently dependent on local Ollama.

- [ ] **Step 2: Implement the smallest test seam**
  - Prefer deterministic catalog questions for the interview’s golden path.
  - If generated FAQ E2E coverage is required, add a local test provider response fixture selected only when `APP_ENV=testing` and an explicit E2E variable is set.
  - Never allow arbitrary E2E request content to become an executable action without the same backend validation.

- [ ] **Step 3: Run the core E2E subset**
  - From `Farta_Market/`: `npx playwright test tests/e2e/chat.spec.ts tests/e2e/checkout.spec.ts` after PHP/Chromium prerequisites exist.
  - Expected: deterministic catalog/chat/cart/COD flow passes; provider-dependent tests are labeled and separately gated.

### Task 6: Verify and harden the COD checkout path

**Files:**
- Inspect/modify only if tests reveal a defect: `app/Http/Controllers/OrderController.php:134-347`, `app/Services/OrderStatusService.php`, `Farta_Market/src/pages/users/checkoutPage/index.jsx:40-337`, relevant API request files.
- Test: `tests/Feature/OrderTest.php`, `Farta_Market/tests/e2e/checkout.spec.ts`.

**Interfaces:**
- Browser sends product IDs/quantities and idempotency key; backend calculates inventory, totals, shipping, discount, and order state.

- [ ] **Step 1: Run existing order/COD tests before edits**
  - `php artisan test --filter=OrderTest`.
  - From `Farta_Market/`: `npx playwright test tests/e2e/checkout.spec.ts`.

- [ ] **Step 2: Add only regression tests for observed failures**
  - Duplicate submission does not create/decrement twice.
  - Insufficient stock rolls back the transaction.
  - Guest/customer auth and verified-email rules match the UI.
  - Order success clears the cart only after a confirmed response.

- [ ] **Step 3: Fix the root cause and rerun focused tests**
  - Do not change the server-side totals to trust browser-calculated totals.
  - Do not weaken idempotency or inventory locking for SQLite convenience.

### Task 7: Decide payment scope honestly and verify external gates

**Files:**
- Inspect: `app/Http/Controllers/PaymentController.php`, `app/Models/Order.php`, payment migrations/services/tests, `Farta_Market/src/pages/users/checkoutPage/index.jsx`, `Farta_Market/README.md`.
- Modify: only after a verified contract mismatch.

**Interfaces:**
- Payment status is server-controlled; browser redirects/query parameters cannot mark an order paid.

- [ ] **Step 1: Run existing payment tests**
  - `php artisan test --filter=PaymentTest`.
  - Confirm whether current tests cover the actual advertised SePay path or only legacy VNPay.

- [ ] **Step 2: Compare route/UI/docs contract**
  - The current backend `PaymentController` is VNPay-oriented while the storefront docs/UI reference SePay in some paths. Treat this as a potential P0/P1 mismatch until verified against API request code and tests.

- [ ] **Step 3: Choose the smallest honest outcome**
  - If SePay is not implemented in this repository, keep COD as the interview golden path, document SePay as pending external configuration, and remove/disable any misleading UI path only if it currently breaks the user.
  - If a complete SePay implementation exists in another tracked source, document the required webhook/secret/config and test it; do not invent credentials or fake callbacks.

- [ ] **Step 4: Run payment verification**
  - Existing fake-signature/unit tests may run locally.
  - Real staging verification requires test bank account, HMAC secret, callback URL, and deployment access; mark it blocked rather than claiming completion.

## P1 — Should be completed if environment access is available

### Task 8: Add backend CI and dependency/security checks

**Files:**
- Create: `.github/workflows/backend-ci.yml`
- Inspect: `composer.json`, `composer.lock`, `phpunit.xml`

- [ ] **Step 1: Define CI matrix**
  - Setup PHP 8.2/8.3/8.4 only if the dependency lock supports it; otherwise use the project’s declared minimum plus current target.
  - Install Composer dependencies with `--no-interaction --prefer-dist`.
  - Run `php artisan test` and `composer audit`.

- [ ] **Step 2: Add safe CI environment**
  - Use SQLite in-memory/test file, array/file cache as appropriate, array mail, sync queue, and no real AI/payment credentials.
  - Ensure no admin seed is enabled by default in CI.

- [ ] **Step 3: Verify workflow syntax and local-equivalent commands**
  - Run the same commands locally when PHP is available.
  - Do not claim remote CI passed until a workflow run exists.

### Task 9: Add frontend quality scripts only where useful

**Files:**
- Modify: `Farta_Market/package.json:24-31`
- Modify: `Farta_Market/README.md:82-125`
- Test: existing Vitest/build commands.

- [ ] **Step 1: Keep the existing scripts as the source of truth**
  - `npm test`, `npm run build`, `npm run test:e2e`.
  - Do not add lint/typecheck without configuring the tools and fixing the resulting baseline.

- [ ] **Step 2: Add only a narrowly useful script if repeated**
  - Example: `test:chat` for the focused chat suite, only if it makes the runbook clearer.

- [ ] **Step 3: Verify from `Farta_Market/`**
  - `npm ci`
  - `npm test`
  - `npm run build`
  - Expected: no `vite: command not found` and no root-script confusion.

### Task 10: Verify auth/admin/security boundaries for the demo

**Files:**
- Inspect: `app/Http/Controllers/AuthController.php:12-120`, middleware aliases in `bootstrap/app.php:14-23`, `app/Http/Middleware/`, `tests/Feature/AuthTest.php`, `tests/Feature/AdminTest.php`, storefront auth bootstrap/login APIs.
- Modify only on a failing test or confirmed mismatch.

- [ ] **Step 1: Run focused auth/admin tests**
  - `php artisan test --filter='AuthTest|AdminTest'`.

- [ ] **Step 2: Verify demo identities**
  - Use explicitly configured local seed credentials only.
  - Verify customer login cannot access admin routes and admin/staff login cannot use customer-only login.
  - Verify logout invalidates session/token and clears frontend cart ownership.

- [ ] **Step 3: Add regression tests for observed gaps**
  - Test role boundary, unverified checkout restriction, and admin route denial.

## P2 — Post-interview or only if P0/P1 are green

### Task 11: Improve AI quality evaluation without adding infrastructure

**Files:**
- Modify: `tests/Feature/ChatTest.php`
- Create: `docs/ai/chat-evaluation-cases.md`
- Modify: `Farta_Market/src/component/ChatWidget/ChatWidget.qa.test.jsx` only for observed UI cases.

- [ ] **Step 1: Define a small evaluation set**
  - Vietnamese/English greetings, product price/stock, category browsing, recommendation, checkout FAQ, unsupported policy, prompt injection, malformed provider output, and explicit cart confirmation.

- [ ] **Step 2: Pin expected invariants, not wording**
  - Assert grounding, source/status, no forbidden action, product IDs, and safe fallback rather than brittle exact prose for generated answers.

- [ ] **Step 3: Run the suite on both Ollama fake and Anthropic fake paths**
  - No paid provider calls in CI.

### Task 12: Add observability only after the flow is stable

**Files:**
- Modify: `app/Http/Controllers/ChatController.php` logging fields.
- Modify: `README.md` or runbook with log inspection commands.

- [ ] **Step 1: Log safe metadata**
  - Request correlation ID, driver/model name, source (`catalog|ai|fallback`), latency, and error class.
  - Never log message text, catalog dump, token, API key, or full provider response.

- [ ] **Step 2: Verify logs under success, malformed, timeout, and unavailable cases**
  - Confirm sensitive values are absent.

### Task 13: Reassess vector/RAG architecture later

**Files:**
- Create only after the interview if needed: `docs/architecture/chat-rag-evolution.md`.

- [ ] **Step 1: Measure knowledge size and failure cases**
  - Add vector retrieval only if the curated document becomes too large or unsupported-answer rate demonstrates a real need.

- [ ] **Step 2: Define migration boundary**
  - Retrieval returns evidence chunks; the existing backend response validation and action safety remain unchanged.

---

## Dependency Order

1. Task 1 (command/runbook baseline).
2. Tasks 2 and 3 (backend knowledge + response contract).
3. Task 4 (frontend contract alignment).
4. Task 5 (deterministic E2E chat setup).
5. Task 6 (COD flow regression verification).
6. Task 7 (payment scope decision and external gate documentation).
7. Tasks 8–10 (CI, quality scripts, auth/admin verification).
8. Tasks 11–13 after P0 is green.

## Final Verification Checklist

- [ ] From root, PHP/Composer prerequisites are available and `php artisan test` passes.
- [ ] `composer audit` passes or has a documented, reviewed advisory exception.
- [ ] From `Farta_Market/`, `npm ci`, `npm test`, and `npm run build` pass.
- [ ] Core Playwright auth/chat/cart/COD checkout/order flow passes with isolated test data.
- [ ] Chat catalog answers are DB-grounded and provider-independent.
- [ ] Chat FAQ answers use the curated knowledge document and return validated JSON.
- [ ] Invalid/malformed/forged actions never become executable UI actions.
- [ ] Provider health, timeout, rate-limit, and unavailable states are recoverable and do not leak secrets.
- [ ] Customer/admin auth boundaries pass.
- [ ] Payment status is server-controlled; unconfigured SePay/VNPay is documented rather than faked.
- [ ] The demo runbook can be followed by a reviewer unfamiliar with the repository.

## Acceptance Criteria

The project is interview-ready when a reviewer can start the backend and storefront from the runbook, complete the catalog → auth → cart → COD checkout → order-history flow, ask the assistant for live product facts and curated FAQ guidance, confirm a proposed cart action explicitly, and observe clear behavior when AI/payment dependencies are unavailable. All available automated checks pass in their correct project directories, and every remaining external dependency is named with the exact configuration needed to activate it.
