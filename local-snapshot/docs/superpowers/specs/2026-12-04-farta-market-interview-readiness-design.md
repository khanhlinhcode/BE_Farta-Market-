# Farta Market Interview Readiness Design

## Intent

Make the existing Farta Market system reliable enough for a product demo before Monday's interview, while making the AI assistant genuinely useful without sacrificing commerce-data correctness.

The current project is already a Laravel 12 API plus a React/Vite storefront. It has catalog, authentication, customer profile/address, wishlist, reviews, orders, coupons, admin endpoints, payment flows, and a chat widget. The main gap is not the absence of features; it is reliability, repeatable setup, and the distinction between deterministic catalog answers and generated assistant answers.

## Evidence from the current project

- The API exposes customer, catalog, order, payment, chat, and admin routes in `routes/api.php:24-107`.
- Chat validates bounded input, answers grounded catalog questions before invoking an LLM, and invokes the configured provider for other questions in `app/Http/Controllers/ChatController.php:20-81`.
- The current assistant prompt requires JSON and forbids invented catalog facts in `app/Http/Controllers/ChatController.php:564-600`.
- Provider support currently includes Ollama and Anthropic in `app/Http/Controllers/ChatController.php:602-737`; the frontend never receives the provider key, as documented in `README.md:42-51`.
- The storefront validates structured product/action responses and requires explicit confirmation before cart mutation in `Farta_Market/src/component/ChatWidget/index.jsx:23-69` and `:286-330`.
- Chat tests cover catalog grounding, prompt-injection resistance, Ollama parsing, unavailable models, and health checks in `tests/Feature/ChatTest.php:34-356`.
- The storefront README identifies SePay staging configuration as unavailable and returns `503` until real Test Mode bank/HMAC settings exist in `Farta_Market/README.md:19-22`.
- Storefront CI runs unit tests, build, dependency audit, and Playwright E2E in `Farta_Market/.github/workflows/ci.yml:14-97`; the root backend has no corresponding repository workflow.
- The local E2E launcher intentionally uses a missing Ollama model by default in `Farta_Market/tests/e2e/start-backend.mjs:57-64`, so chat E2E requires an external model or a deterministic test setup.

## Goals

1. Make the primary demo path repeatable: catalog -> auth -> cart -> COD checkout -> order history.
2. Make chat useful for both product questions and non-catalog shopping guidance.
3. Keep prices, stock, product identity, order/payment status, and cart actions grounded in backend data.
4. Make provider failure visible and recoverable instead of silently producing misleading content.
5. Add enough documentation and verification commands that the project can be started and demonstrated on a fresh machine.
6. Produce a short demo script and a clear list of environment-dependent features.

## Non-goals

- No vector database, embeddings pipeline, or external RAG service before the interview.
- No rewrite of the existing frontend architecture or commerce domain model.
- No production payment activation without real SePay Test Mode credentials, bank configuration, and webhook secret.
- No exposure of Anthropic/Ollama credentials to the browser.
- No promise that an LLM is available when the configured provider is offline.
- No large catalog/admin feature expansion unrelated to the demo path.

## Anti-goals

- Do not replace deterministic inventory and price answers with free-form model output.
- Do not allow an LLM to directly mutate the cart, inventory, order, payment, or user state.
- Do not add a dependency only to make a small FAQ dataset searchable.
- Do not hide provider errors behind a successful-looking generic answer.
- Do not use real secrets, seeded default admin credentials, or production payment callbacks in source control.

## Approaches considered

### A. Demo-first hybrid assistant (selected)

Keep deterministic catalog routing for product identity, price, stock, category, and cart proposals. Add a versioned internal knowledge document containing store policies, checkout guidance, delivery/returns/FAQ content, and interview-safe product explanations. Include that document in the generated system prompt for non-catalog questions. Require a small JSON response schema, validate the response server-side, and revalidate any product/action against the current DB before returning it. Add test fixtures and a provider-independent fake path for repeatable tests.

Trade-off: answers are limited to curated knowledge, but behavior is explainable, cheap, and reliable for a demo. This is the recommended option because it improves perceived AI capability without making commerce facts probabilistic.

### B. Full RAG with embeddings/vector search

Index product and documentation content, retrieve relevant chunks, and pass them to the model.

Trade-off: stronger scaling and larger knowledge bases, but it adds infrastructure, indexing, deployment, and failure modes that are not justified before the interview. It is a later upgrade if the knowledge set grows beyond a small curated document.

### C. LLM-first conversational commerce

Send all questions to the model and let it infer catalog answers and actions from the prompt.

Trade-off: the fastest apparent implementation, but it risks stale prices, invented stock, unsafe actions, and harder debugging. It conflicts with the existing tests and the project's grounded-commerce design, so it is rejected.

## Selected design

### 1. Knowledge source

Add a small Markdown or PHP-returned data file under `docs/ai/` for stable, human-maintained facts:

- store identity and supported languages;
- checkout methods and COD behavior;
- SePay status and environment limitation;
- delivery, return, and support guidance;
- how the assistant handles product search and cart proposals;
- concise interview/demo-safe FAQ answers.

The backend reads this content from a fixed repository path, not from user input or a browser-provided URL. It is included only in the LLM system prompt. Product facts continue to come from the database.

### 2. Routing and generation

The current order remains:

1. Validate request size, history shape, and cart context.
2. Load active catalog/category data.
3. Resolve deterministic catalog questions and explicit purchase proposals.
4. For other shopping/FAQ questions, call the configured AI provider with catalog data plus the curated knowledge.
5. Parse the provider response as JSON.
6. Validate reply length, action type, product ID, quantity, and product availability against the current database.
7. Return structured JSON with source metadata and safe fallback on malformed/unavailable output.

The model may explain or recommend, but it cannot assert facts outside the supplied knowledge/catalog or perform state changes. The browser remains the only place that confirms a suggested add-to-cart action; the API never accepts an LLM-generated mutation command as an executable operation.

### 3. Provider behavior

Keep Ollama and Anthropic drivers. Use the installed official Anthropic PHP SDK for Anthropic calls. Do not add streaming in the first implementation unless the current client and endpoint can consume it without changing response validation; a complete JSON response is safer for action-bearing chat. If streaming is later added, it must be text-only and must not stream executable actions before final validation.

Provider errors, malformed JSON, missing model, timeout, and rate limiting return the existing recoverable error contract. Health checks remain a diagnostic endpoint and must not leak secrets.

### 4. Verification

Backend:

- Run the full Laravel test suite.
- Add tests for FAQ knowledge grounding, prompt injection against knowledge, malformed generated output, invalid generated product action, provider timeout/error, and no-provider fallback.
- Verify migration/seeding and the COD demo path on SQLite.

Frontend:

- Run Vitest and production build.
- Run Playwright chat, auth, cart, checkout, order, and responsive flows with the isolated backend launcher.
- Ensure chat errors remain retryable and product cards/actions cannot bypass auth.

Operational:

- Keep `.env.example` and README aligned with actual config names.
- Add a root/backend CI workflow or document why frontend CI is the only remote workflow.
- Provide a demo runbook with commands, test accounts generated locally, and a fallback demo mode that does not depend on a live paid provider.

### 5. Demo scope and stop criteria

The implementation is complete for the interview when:

- A fresh local setup can start backend and storefront using documented commands.
- Catalog, login, cart, COD checkout, order history, and logout work in one repeatable flow.
- Chat answers at least product stock/price, product recommendation, checkout/return FAQ, and unsupported-question fallback correctly.
- Chat actions require explicit confirmation and never expose provider secrets.
- Backend and frontend unit tests pass, production build passes, and the core E2E flow passes.
- SePay is either configured and demonstrated in Test Mode or explicitly shown as a documented environment-dependent feature; it is not faked.
- The demo runbook explains what is live, what is mocked/faked in tests, and what requires external credentials.

## Implementation decisions left to the builder

- Prefer the smallest existing Laravel service/controller change over introducing a new abstraction with one implementation.
- Prefer a static knowledge file and deterministic prompt assembly over a vector store.
- Use a test-only fake provider seam if needed; never make production fallback fabricate provider-generated answers.
- Fix root causes found by tests rather than weakening assertions or increasing timeouts.
- Do not commit `.env`, `.env.production`, generated build output, vendor backups, API keys, or payment secrets.
