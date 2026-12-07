<?php

$aiChatDriver = env('AI_CHAT_DRIVER', 'groq');
$aiChatModel = match ($aiChatDriver) {
    'groq' => 'openai/gpt-oss-20b',
    'ollama' => 'qwen3:4b',
    default => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
};
$aiChatBaseUrl = match ($aiChatDriver) {
    'groq' => 'https://api.groq.com/openai/v1',
    'ollama' => 'http://127.0.0.1:11434',
    default => env('ANTHROPIC_API_URL', 'https://api.anthropic.com'),
};

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'cloudinary' => [
        'base_url' => env('CLOUDINARY_API_BASE_URL', 'https://api.cloudinary.com'),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
    ],

    'anthropic' => [
        'driver' => env('AI_CHAT_DRIVER', 'anthropic'),
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
        'base_url' => env('ANTHROPIC_API_URL', 'https://api.anthropic.com'),
    ],

    'ai_chat' => [
        'enabled' => filter_var(env('AI_CHAT_ENABLED', true), FILTER_VALIDATE_BOOL),
        'driver' => $aiChatDriver,
        'key' => $aiChatDriver === 'groq' ? env('GROQ_API_KEY') : env('ANTHROPIC_API_KEY'),
        'model' => env('AI_CHAT_MODEL', $aiChatModel),
        'base_url' => env('AI_CHAT_BASE_URL', $aiChatBaseUrl),
        'timeout' => (int) env('AI_CHAT_TIMEOUT', 15),
        'max_completion_tokens' => (int) env('AI_CHAT_MAX_COMPLETION_TOKENS', 1536),
        'semantic_verification' => env('AI_CHAT_SEMANTIC_VERIFICATION', 'always'),
        'keep_alive' => env('AI_CHAT_KEEP_ALIVE', '30m'),
        'orchestration' => env('AI_CHAT_ORCHESTRATION', 'router'),
        'product_search_mode' => env('AI_PRODUCT_SEARCH_MODE', 'database'),
        'semantic_router_enabled' => filter_var(env('AI_SEMANTIC_ROUTER_ENABLED', false), FILTER_VALIDATE_BOOL),
        'semantic_router_min_confidence' => (float) env('AI_SEMANTIC_ROUTER_MIN_CONFIDENCE', 0.75),
        'vector_search_enabled' => filter_var(env('AI_VECTOR_SEARCH_ENABLED', false), FILTER_VALIDATE_BOOL),
        // Refuse questions that are not about the shop. Thresholds come from `chat:knowledge:calibrate`.
        'scope_gate_enabled' => filter_var(env('AI_SCOPE_GATE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'scope_dense_accept' => (float) env('AI_SCOPE_DENSE_ACCEPT', 0.865),
        'scope_dense_out' => (float) env('AI_SCOPE_DENSE_OUT', 0.83),
        'scope_dense_reject' => (float) env('AI_SCOPE_DENSE_REJECT', 0.846),
        'knowledge_generation_enabled' => filter_var(env('AI_KNOWLEDGE_GENERATION_ENABLED', false), FILTER_VALIDATE_BOOL),
        'query_expansion_enabled' => filter_var(env('AI_QUERY_EXPANSION_ENABLED', false), FILTER_VALIDATE_BOOL),
        'qdrant_url' => env('QDRANT_URL'),
        'qdrant_key' => env('QDRANT_API_KEY'),
        'qdrant_collection' => env('QDRANT_COLLECTION', 'farta_chat_knowledge'),
        'qdrant_inference_enabled' => filter_var(env('QDRANT_INFERENCE_ENABLED', false), FILTER_VALIDATE_BOOL),
        'qdrant_inference_model' => env('QDRANT_INFERENCE_MODEL', 'intfloat/multilingual-e5-small'),
        'prompt_version' => env('AI_CHAT_PROMPT_VERSION', 'grounded-commerce-v3'),
        'debug_log' => filter_var(env('AI_CHAT_DEBUG_LOG', false), FILTER_VALIDATE_BOOL),
    ],

    'sepay' => [
        'bank_code' => env('SEPAY_BANK_CODE'),
        'account_number' => env('SEPAY_ACCOUNT_NUMBER'),
        'account_holder' => env('SEPAY_ACCOUNT_HOLDER'),
        'webhook_secret' => env('SEPAY_WEBHOOK_SECRET'),
        'payment_prefix' => env('SEPAY_PAYMENT_PREFIX', 'FM'),
        'payment_ttl_minutes' => (int) env('SEPAY_PAYMENT_TTL_MINUTES', 30),
        'webhook_tolerance_seconds' => (int) env('SEPAY_WEBHOOK_TOLERANCE_SECONDS', 300),
        'qr_base_url' => env('SEPAY_QR_BASE_URL', 'https://vietqr.app/img'),
        // Full-access token: server side only.
        'api_token' => env('SEPAY_API_TOKEN'),
        'api_base_url' => env('SEPAY_API_BASE_URL', 'https://userapi.sepay.vn/v2'),
        'reconcile_apply' => (bool) env('SEPAY_RECONCILE_APPLY', false),
    ],

    'frontend' => [
        'url' => env('FRONTEND_URL', 'http://127.0.0.1:5173'),
    ],

    'analytics' => [
        'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),
        'token_ttl_minutes' => (int) env('ANALYTICS_TOKEN_TTL_MINUTES', 30),
        'allowed_origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ANALYTICS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://127.0.0.1:5173')))
        ))),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
        'required' => env('APP_ENV', 'production') === 'production'
            || filter_var(env('TURNSTILE_REQUIRED', false), FILTER_VALIDATE_BOOL),
        'guest_order_ttl_minutes' => (int) env('GUEST_ORDER_TTL_MINUTES', 120),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
