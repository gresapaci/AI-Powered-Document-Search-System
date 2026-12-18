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

    // One bounded rewrite when an answer fails citation validation, and when a
    // comparison is not in the structured DIFFERENCE/SIMILARITY/MISSING form.
    // The rewrite goes through the same validation; nothing is relaxed.
    'citation_correction' => (bool) env('RAG_CITATION_CORRECTION', true),

    'comparison_correction' => (bool) env('RAG_COMPARISON_CORRECTION', true),

    'buffer_streaming_output' => env(
        'RAG_BUFFER_STREAMING_OUTPUT',
        false
    ),

];
