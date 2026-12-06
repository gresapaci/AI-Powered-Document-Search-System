<?php

return [

    'hnsw' => [

        'ef_search' => (int) env(
            'VECTOR_HNSW_EF_SEARCH',
            100
        ),

        'iterative_scan' => env(
            'VECTOR_HNSW_ITERATIVE_SCAN',
            'strict_order'
        ),

        'max_scan_tuples' => (int) env(
            'VECTOR_HNSW_MAX_SCAN_TUPLES',
            20000
        ),

    ],

    'exact_fallback' => env(
        'VECTOR_EXACT_FALLBACK',
        true
    ),

];
