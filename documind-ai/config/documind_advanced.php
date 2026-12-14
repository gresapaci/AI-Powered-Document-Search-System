<?php

return [
    'chat_models' => [
        'qwen2.5:1.5b',
        'qwen2.5:3b',
        'qwen2.5:7b',
    ],

    'default_model' => 'qwen2.5:3b',

    'summary_max_chunks' => 120,

    'converter_url' => env('DOCUMIND_CONVERTER_URL'),

    'converter_token' => env('DOCUMIND_CONVERTER_TOKEN'),
];
