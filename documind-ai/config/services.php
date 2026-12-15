<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'ollama' => [
        'chat_model' => env('AI_PROVIDER', 'ollama') === 'gemini'
            ? env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite')
            : env('OLLAMA_CHAT_MODEL', 'qwen2.5:3b'),

        'chat_timeout' => (int) env(
            'OLLAMA_CHAT_TIMEOUT',
            180
        ),

        'top_k' => (int) env('RAG_TOP_K', 5),
        'base_url' => env(
            'OLLAMA_BASE_URL',
            'http://127.0.0.1:11434'
        ),

        'embedding_model' => env('AI_PROVIDER', 'ollama') === 'gemini'
            ? env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001')
            : env('OLLAMA_EMBEDDING_MODEL', 'mxbai-embed-large'),

        'embedding_dimensions' => (int) env(
            'OLLAMA_EMBEDDING_DIMENSIONS',
            1024
        ),

        'embedding_batch_size' => (int) env(
            'OLLAMA_EMBEDDING_BATCH_SIZE',
            4
        ),
    ],

];
