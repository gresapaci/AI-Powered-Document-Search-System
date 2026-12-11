<?php

return [

    'filter_suspicious_context' => env(
        'RAG_FILTER_SUSPICIOUS_CONTEXT',
        true
    ),

    'require_citations' => env(
        'RAG_REQUIRE_CITATIONS',
        true
    ),

    'buffer_streaming_output' => env(
        'RAG_BUFFER_STREAMING_OUTPUT',
        false
    ),

];
