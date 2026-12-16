<?php

return [
    'provider' => env('AI_PROVIDER', 'ollama'),
    'api_key' => env('GEMINI_API_KEY'),

    'base_url' => env(
        'GEMINI_BASE_URL',
        'https://generativelanguage.googleapis.com/v1beta'
    ),

    'chat_model' => env(
        'GEMINI_CHAT_MODEL',
        'gemini-3.5-flash-lite'
    ),

    'embedding_model' => env(
        'GEMINI_EMBEDDING_MODEL',
        'gemini-embedding-001'
    ),

    'embedding_dimensions' => 1024,

    'timeout' => 120,

    /*
     * Document indexing. The free tier of gemini-embedding-001 allows 100
     * requests and 30,000 input tokens a minute and 1,000 requests a day. The
     * defaults stay well below the per-minute limits so that search queries,
     * which are not throttled, still have room. items_per_day caps indexing
     * only (0 disables the cap) and resets at midnight Pacific time.
     */
    'embedding' => [
        'batch_size' => (int) env('GEMINI_EMBEDDING_BATCH_SIZE', 20),
        'items_per_minute' => (int) env('GEMINI_EMBEDDING_ITEMS_PER_MINUTE', 60),
        'tokens_per_minute' => (int) env('GEMINI_EMBEDDING_TOKENS_PER_MINUTE', 20000),
        'items_per_day' => (int) env('GEMINI_EMBEDDING_ITEMS_PER_DAY', 800),
        'batches_per_job' => (int) env('GEMINI_EMBEDDING_BATCHES_PER_JOB', 5),
        'max_retries' => (int) env('GEMINI_EMBEDDING_MAX_RETRIES', 8),
        'backoff_base' => (int) env('GEMINI_EMBEDDING_BACKOFF_SECONDS', 15),
        'backoff_max' => (int) env('GEMINI_EMBEDDING_BACKOFF_MAX_SECONDS', 600),
        'request_timeout' => 60,
    ],
];
