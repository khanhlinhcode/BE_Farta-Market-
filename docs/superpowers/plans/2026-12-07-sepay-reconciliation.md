# SePay reconciliation and review queue Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** No incoming transfer is lost, and every mismatched one has an admin who closes it.

**Architecture:** One ingest service used by both the webhook and a polling command, writing to `payment_transactions` (PR #34). Review and manual refunds are columns on the same row.

**Tech Stack:** Laravel, Pest, MySQL (SQLite in tests), Laravel `Http`, SePay API v2.

**Spec:** report "Đối soát SePay và chatbot RAG" (payment section).

## Global Constraints

- Depends on PR #34 being merged.
- SePay API: `GET {base}/transactions`, base `https://userapi.sepay.vn/v2`, Bearer token, `per_page=100`, at least 400 ms between requests, 3 req/s limit.
- Row fields: `id` (UUID), `transaction_date`, `account_number`, `amount_in`, `transaction_content`, `reference_number`, `code`, `transfer_type`; paging `meta.pagination.has_more`.
- The webhook `id` (integer) and API `id` (UUID) have no documented mapping. Never store one in the other's column.
- Never log the `Authorization` header. The token has full access: server side only.
- Underpayment tolerance 0. Only a clean match confirms an order automatically.
- Update the freeze hash after changes under `app/`, `config/`, `routes/`, `database/migrations/`.

## Before coding (user)

- [ ] Say whether the receiving account is personal, household business or enterprise, and which bank. (SePay's refund API covers only enabled VietinBank enterprise accounts, so this plan refunds manually.)
- [ ] Set up SePay Test Mode: webhook secret on Northflank, auto-retry on, alerts on.
- [ ] Make one small transfer and compare webhook `referenceCode` / `transactionDate` with the API row's `reference_number` / `transaction_date`. This confirms the match key and the timezone (assumed `Asia/Ho_Chi_Minh`). Tasks 1-2 can be built without it; do not turn on `--apply` without it.

## Review Focus

- A webhook replayed after the poller already stored the same transfer → one row, not two.
- Two real transfers with equal amount and empty reference → two rows.
- Paid on time but discovered after expiry while the order is still pending → confirmed, not "late".
- API token revoked (401) → command fails loudly, cursor does not move.
- Two admins resolving the same row → the second gets 409.

---

### Task 1: Columns for matching

**Files:**
- Create: `database/migrations/2026_12_08_000001_add_matching_columns_to_payment_transactions.php`
- Modify: `app/Models/PaymentTransaction.php`, `app/Http/Controllers/PaymentController.php` (`webhook`)
- Test: `tests/Feature/PaymentTransactionLogTest.php`

**Interfaces:**
- Produces: `provider_transaction_id` becomes nullable; new `sepay_uuid` (string 36, nullable, unique), `reference_code` (string 100, nullable), `bank_at` (timestamp, nullable); non-unique index `(account_number, amount, reference_code)`.

- [ ] **Failing test** `the webhook stores the bank reference and time`: payload with `referenceCode: 'FT123'`, `transactionDate: '2026-12-07 10:00:00'`; assert `reference_code === 'FT123'` and `bank_at` equals 10:00 Asia/Ho_Chi_Minh. Second case: unparseable date → 200 and `bank_at` null.
- [ ] Run → FAIL. Implement (both fields `nullable|string`; a bad value must never reject the webhook).
- [ ] Suite passes, commit `feat(payment): store bank reference and time`.

### Task 2: One ingest service

**Files:**
- Create: `app/Services/SepayTransferIngest.php`
- Modify: `app/Http/Controllers/PaymentController.php` (move matching and `rejectTransfer` logic out)
- Test: `tests/Feature/SepayTransferIngestTest.php`

**Interfaces:**
- Produces: `ingest(array $transfer): PaymentTransaction`. Keys: `provider_transaction_id: ?string`, `sepay_uuid: ?string`, `account_number: string`, `amount: int`, `content: ?string`, `code: ?string`, `reference_code: ?string`, `bank_at: ?Carbon`. Outcome strings are PR #34's. The controller maps outcome to today's HTTP status and message.

Row lookup order: same `sepay_uuid` or `provider_transaction_id`; else a row missing the incoming id kind with equal account, amount and non-empty `reference_code`; else insert. More than one candidate → insert and set outcome `needs_review`. Wrap find-or-insert in a cache lock keyed on account + amount + reference.

`orders.payment_transaction_id` gets the webhook id, or the UUID when there is none.

Expiry is judged by `bank_at ?? now()` against `payment_expires_at`. A cancelled order is never reopened.

- [ ] **Failing tests:** `a replayed webhook attaches to the polled row`; `a polled row attaches to the webhook row`; `identical transfers without a reference stay separate`; `an on-time transfer discovered late confirms a still-pending order`; `a transfer after cancellation is order_not_payable`.
- [ ] Run → FAIL. Implement. All PR #34 and `PaymentTest.php` tests stay green.
- [ ] Commit `refactor(payment): single ingest path for SePay transfers`.

### Task 3: `payments:reconcile`

**Files:**
- Create: `app/Console/Commands/ReconcileSepayTransfers.php`
- Modify: `config/services.php` (`sepay.api_token`, `sepay.api_base_url`, `sepay.reconcile_apply` default `false`), `routes/console.php`, `.env.example`, `STAGING_DEPLOY.md`
- Test: `tests/Feature/ReconcileSepayTransfersTest.php`

**Interfaces:**
- Consumes: `SepayTransferIngest::ingest()`.
- Produces: `payments:reconcile {--from=} {--to=} {--apply}`. Without `--apply` and with `reconcile_apply` false it writes nothing and prints the transfers it has no row for. Default window starts at `min(now-2h, last_success-30m)`; `last_success` (cache) moves only when every page was stored.

- [ ] **Failing tests** with `Http::fake`: `report mode lists a missing transfer and writes nothing`; `apply confirms the order for a transfer the webhook never sent`; `apply twice creates one row`; `it reads every page`; `a 401 or 500 exits non-zero and keeps the cursor`; `without a token it does nothing and exits zero`.
- [ ] Run → FAIL. Implement with `Http::withToken()->retry()`, `transfer_type=in`, `transaction_date_sort=asc`.
- [ ] Schedule every ten minutes `withoutOverlapping`, plus a daily 72-hour run.
- [ ] Commit `feat(payment): reconcile SePay transfers`.

### Task 4: Review queue API

**Files:**
- Create: `database/migrations/2026_12_08_000002_add_review_columns_to_payment_transactions.php`, `app/Http/Controllers/AdminPaymentTransactionController.php`
- Modify: `routes/api.php`, `app/Http/Middleware/AdminCapabilityMiddleware.php` (add `payments.review` to `ALL` only), `app/Services/OrderStatusService.php`
- Test: `tests/Feature/AdminPaymentReviewTest.php`

**Interfaces:**
- Produces: columns `needs_review` (bool, index), `resolution`, `resolution_note`, `refund_amount`, `refund_reference`, `resolved_by`, `resolved_at`. `GET /api/admin/payment-transactions?open=1` (paginated). `POST /api/admin/payment-transactions/{id}/resolve` with `resolution: refunded|dismissed|handled`, `note` required, and for `refunded`: `refund_amount` (1..amount) and `refund_reference`.

- [ ] **Failing tests:** `every rejected transfer opens a review`; `cancelling a paid order reopens its transfer for review`; `staff cannot list or resolve`; `a refund above the received amount is rejected`; `resolving twice returns 409`; `the webhook answers 200 success for a stored rejection` (all outcomes except `wrong_account`, which stays 422).
- [ ] Run → FAIL. Implement; `resolve` uses `lockForUpdate`.
- [ ] Update `PaymentTest.php` and `PaymentTransactionLogTest.php` status expectations to the new 200 behaviour.
- [ ] Commit `feat(payment): admin review queue and manual refund record`.

## Deploy

Back up MySQL, deploy, `php artisan migrate`. Run reconcile in report mode until it shows no false "missing" rows, then set `reconcile_apply`.

## Not in this plan

Admin screen (storefront repo, plan after Task 4's API is merged), SePay refund API, automatic reopening of late orders, separate refund state machine (add when more than one person issues refunds).
