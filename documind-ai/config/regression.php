<?php

return [

    'retrieval' => [

        'mean_precision' => [
            'direction' => 'higher',
            'tolerance' => 0.03,
        ],

        'mean_recall' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
        ],

        'mrr' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
        ],

        'mean_f1' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
        ],

        'hit_rate' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
        ],

    ],

    'answers' => [

        'mean_citation_validity' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'mean_citation_coverage' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'mean_citation_relevance' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'mean_expected_source_coverage' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'mean_answer_similarity' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'answers_with_valid_citations' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'abstention_accuracy' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
        ],

        'unanswerable_accuracy' => [
            'direction' => 'higher',
            'tolerance' => 0.05,
            'nullable' => true,
        ],

        'error_count' => [
            'direction' => 'lower',
            'tolerance' => 0,
            'maximum' => 0,
        ],

        'citation_error_count' => [
            'direction' => 'lower',
            'tolerance' => 0,
        ],

    ],

    'latency' => [

        'relative_tolerance' => 0.25,

    ],

];
