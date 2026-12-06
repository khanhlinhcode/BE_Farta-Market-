<?php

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

    'anthropic' => [
        'driver' => env('AI_CHAT_DRIVER', 'anthropic'),
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
        'base_url' => env('ANTHROPIC_API_URL', 'https://api.anthropic.com'),
    ],

    'ai_chat' => [
        'driver' => env('AI_CHAT_DRIVER', 'anthropic'),
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('AI_CHAT_MODEL', env('ANTHROPIC_MODEL', 'claude-sonnet-4-6')),
        'base_url' => env('AI_CHAT_BASE_URL', env('ANTHROPIC_API_URL', 'https://api.anthropic.com')),
        'timeout' => (int) env('AI_CHAT_TIMEOUT', 15),
        'keep_alive' => env('AI_CHAT_KEEP_ALIVE', '30m'),
        'knowledge_path' => env('AI_CHAT_KNOWLEDGE_PATH', 'docs/ai'),
        'rag_top_k' => (int) env('AI_CHAT_RAG_TOP_K', 5),
        'rag_min_confidence' => (float) env('AI_CHAT_RAG_MIN_CONFIDENCE', 0.25),
    ],

    'sepay' => [
        'bank_code' => env('SEPAY_BANK_CODE'),
        'account_number' => env('SEPAY_ACCOUNT_NUMBER'),
        'account_name' => env('SEPAY_ACCOUNT_NAME'),
        'qr_base_url' => env('SEPAY_QR_BASE_URL', 'https://vietqr.app/img'),
        'webhook_auth_mode' => env('SEPAY_WEBHOOK_AUTH_MODE', 'api_key'),
        'webhook_api_key' => env('SEPAY_WEBHOOK_API_KEY'),
        'webhook_allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SEPAY_WEBHOOK_ALLOWED_IPS', '')),
        ))),
        'webhook_timeout' => (int) env('SEPAY_WEBHOOK_TIMEOUT', 8),
        'frontend_url' => env('FRONTEND_URL'),
    ],

    'rag' => [
        'vector_enabled' => filter_var(env('RAG_VECTOR_ENABLED', false), FILTER_VALIDATE_BOOL),
        'qdrant_url' => env('RAG_QDRANT_URL', 'http://127.0.0.1:6333'),
        'qdrant_api_key' => env('RAG_QDRANT_API_KEY'),
        'qdrant_collection' => env('RAG_QDRANT_COLLECTION', 'farta_market_knowledge'),
        'qdrant_timeout' => (int) env('RAG_QDRANT_TIMEOUT', 3),
        'embedding_driver' => env('RAG_EMBEDDING_DRIVER', 'disabled'),
    ],

    'frontend' => [
        'url' => env('FRONTEND_URL', 'http://127.0.0.1:5173'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
