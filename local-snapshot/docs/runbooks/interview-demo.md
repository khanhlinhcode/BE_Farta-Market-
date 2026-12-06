# Farta Market Interview Demo Runbook

This runbook starts the Laravel API and React storefront from this repository. Run backend commands from the repository root and storefront commands from `Farta_Market/`.

## Prerequisites

- PHP 8.2+ and Composer.
- Node.js 22+ and npm.
- SQLite for the local/demo database, or a configured MySQL database.
- Optional: Ollama with the configured model, or an Anthropic API key.
- Optional: payment-provider test credentials. Payment callbacks are not faked.

## Backend setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

For a local SQLite database, set these values in `.env` before migrating:

```dotenv
APP_ENV=local
DB_CONNECTION=sqlite
DB_DATABASE=/absolute/path/to/database/database.sqlite
SEED_ADMIN_ENABLED=true
SEED_ADMIN_NAME="Local Admin"
SEED_ADMIN_EMAIL=admin@example.test
SEED_ADMIN_PASSWORD=replace-with-at-least-12-characters
```

Do not commit `.env` or the seeded password.

## Storefront setup

Run these commands from `Farta_Market/`:

```bash
npm ci
cp .env.example .env
npm run dev
```

The default local API is `http://127.0.0.1:8000/api`. Keep `127.0.0.1` consistent between the backend, storefront, and Sanctum configuration.

## AI options

### Ollama

```dotenv
AI_CHAT_DRIVER=ollama
AI_CHAT_MODEL=qwen3:4b
AI_CHAT_BASE_URL=http://127.0.0.1:11434
AI_CHAT_TIMEOUT=60
AI_CHAT_KEEP_ALIVE=30m
```

```bash
ollama pull qwen3:4b
ollama serve
```

### Anthropic

```dotenv
AI_CHAT_DRIVER=anthropic
AI_CHAT_MODEL=claude-sonnet-4-6
AI_CHAT_BASE_URL=https://api.anthropic.com
ANTHROPIC_API_KEY=replace-locally
```

The provider key stays in the backend environment and is never placed in a `VITE_` variable.

### Provider offline

The catalog path still answers product/price/stock questions from the database. Non-catalog AI answers show a recoverable unavailable state when the configured provider or model cannot be reached.

## Demo sequence

1. Open the storefront and browse the catalog.
2. Register or log in as a customer.
3. Ask chat for a product price or stock count; verify the answer reflects the catalog.
4. Ask chat a checkout or store-policy question; verify the answer is grounded in the curated knowledge document when AI is configured.
5. Ask chat to add a product, then explicitly confirm the product-card action.
6. Open the cart and complete a COD checkout.
7. Open order history and show the created order.
8. Log out and verify the customer cart ownership is cleared.
9. If admin credentials are configured locally, call the admin login/dashboard API separately. The admin portal is a separate application.

## Payment scope

COD is the reliable local demo path. The SePay VietQR UI is present, but the current Laravel payment controller is still VNPay-oriented; SePay is **not complete** until the SePay create/status/webhook contract, authenticated webhook, 15-minute reservation, and replay tests are implemented. Do not claim a real payment success without a provider test callback.

SePay requires a configured bank account, webhook URL, authentication/API key (or the exact provider-approved alternative), TLS, and provider test delivery. Missing values must keep the feature visibly unavailable rather than silently falling back or marking an order paid from a browser redirect. Qdrant and embeddings are optional; catalog chat, COD, and lexical FAQ fallback must remain available if those services are offline.

Before presenting online payment as complete, verify the frontend request/status endpoints against the backend route list and run provider-specific tests for valid, duplicate, wrong-amount, wrong-reference, outgoing, expired, and late callbacks. Do not fake a callback or mark an order paid from a browser redirect.

## Verification commands

From the repository root:

```bash
php artisan test
composer audit
```

From `Farta_Market/`:

```bash
npm test
npm run build
npm run test:e2e
```

The Playwright launcher uses isolated test data. Set `BACKEND_DIR` when the backend is not at the expected relative path.
