<?php

return [
    'chat_models' => env('AI_PROVIDER', 'ollama') === 'gemini'
    ? [
        env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
    ]
    : [
        'qwen2.5:1.5b',
        'qwen2.5:3b',
        'qwen2.5:7b',
    ],

    'default_model' => env('AI_PROVIDER', 'ollama') === 'gemini'
        ? env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite')
        : 'qwen2.5:3b',

    // Documents with more chunks than this cannot be summarized.
    'summary_max_chunks' => (int) env('DOCUMIND_SUMMARY_MAX_CHUNKS', 120),

    'converter_url' => env('DOCUMIND_CONVERTER_URL'),

    'converter_token' => env('DOCUMIND_CONVERTER_TOKEN'),
];
