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
    'base_url' => env(
        'OLLAMA_BASE_URL',
        'http://127.0.0.1:11434'
    ),

    'embedding_model' => env(
        'OLLAMA_EMBEDDING_MODEL',
        'mxbai-embed-large'
    ),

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
