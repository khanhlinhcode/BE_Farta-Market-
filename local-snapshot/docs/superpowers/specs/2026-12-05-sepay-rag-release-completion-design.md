# SePay and RAG Release Completion Design

## Intent

Complete both the SePay release blockers (scope A) and the remaining audit cleanup (scope B) accurately, without weakening Laravel's server-side authority over orders, inventory, payment state, or catalog facts.

## Goals

- Make SePay checkout, status polling, webhook settlement, idempotency, expiry, cancellation, inventory reservation, and late-webhook handling consistent end to end.
- Make the payment JSON contract complete and test the exact `{data, payment, idempotent_replay}` envelope and all frontend-rendered payment metadata.
- Remove active VNPay code, tests, routes, configuration, and runbook claims.
- Make the documented RAG corpus loadable, bounded, optionally vector-backed, safely fall back to lexical retrieval, and enforce deterministic answer verification.
- Keep public health responses free of provider/model implementation details while preserving useful availability status.
- Make backend verification reproducible from `composer.lock`, and distinguish dependency/environment blockers from code failures.
- Verify deterministic frontend/E2E flows, CI/release checks, rollback instructions, repository boundaries, and secret/generated-file hygiene.
- Provide regression tests and exact verification commands for backend and nested frontend repositories.

## Non-goals

- No payment provider other than SePay.
- No browser redirect, QR display, polling result, or LLM output may confirm payment.
- No frontend-to-Qdrant access, payment authority in vectors, or LLM-driven mutations.
- No new dependency unless the existing Laravel/React stack cannot implement the required behavior.
- No commit, push, deployment, or production credential changes during implementation.

## Approaches considered

1. **Payment-only completion:** smallest diff, but leaves known RAG, disclosure, legacy, and runbook defects; rejected because the user requested A+B.
2. **Unbounded audit cleanup:** touches unrelated code and risks regressions; rejected because accuracy and release verification require a controlled scope.
3. **Layered completion (chosen):** fix and test payment/runtime blockers first, then RAG correctness and security cleanup, then documentation and repository-wide searches. This gives a working authority boundary at every stage and isolates failures.

## Chosen design

1. **Payment foundation:** add/fix expiry command and scheduler wiring, normalize state values against the live schema, ensure required SePay configuration fails closed, enforce webhook destination-account identity, make cancellation and late-webhook transitions idempotent, protect inventory release with transaction/lock ordering, and migrate stale VNPay feature tests to SePay.
2. **Payment contract and frontend:** preserve the Laravel JSON envelope (`data` plus `payment`), return every payment field rendered by the UI, pass the payment-attempt ID, poll the attempt-status route, clear the cart only after server-confirmed paid state, and stop on terminal/error/expiry/unmount states. Add tests for pending, paid, expired, failed, foreign-order, malformed-query, and replay cases.
3. **Backend reproducibility:** repair dependency installation from `composer.lock` without committing vendor artifacts, run migrations and backend tests, and document exact blockers if external services or PHP compatibility prevent execution.
4. **RAG:** align the example corpus path with `KnowledgeCorpus`, add non-empty/configuration validation, retain bounded lexical fallback when vector services fail, verify that `ChatAnswerVerifier` is actually invoked, enforce citation/claim/action/prompt-injection rules, and add a deterministic evaluation fixture/report.
5. **Health/security/docs:** strip driver/model details from public health output, retain only safe status information, update the interview runbook and README, remove executable VNPay references across both repositories, and verify secrets/generated files remain untracked.
6. **Release gates:** make catalog/COD E2E deterministic without Ollama/Qdrant, gate provider-dependent cases explicitly, test SePay callbacks through backend integration tests rather than browser redirects, validate CI/rollback instructions, run both repository test/build checks, and perform final diff, secret, legacy-reference, migration, and release checklist review.

## Builder decisions

- Use existing Laravel services, database transactions, cache locks, and HTTP client; do not add packages.
- Prefer forward-compatible migrations over editing historical migrations.
- Treat missing Composer/autoload or external provider credentials as explicit verification blockers, not reasons to bypass tests.
- Keep changes in the repository that owns each file; do not merge nested Git histories.
