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
];
