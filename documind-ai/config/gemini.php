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
];
