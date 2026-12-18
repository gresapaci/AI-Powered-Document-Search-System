<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform administrators
    |--------------------------------------------------------------------------
    |
    | Comma-separated numeric IDs of EXISTING user accounts allowed to read and
    | manage the global feedback inbox. IDs are assigned by the database, are
    | immutable and cannot be chosen at registration or changed in a profile,
    | so (unlike an unverified email address) they cannot be claimed or
    | spoofed. This is deliberately separate from workspace roles: workspace
    | owners/admins are NOT platform administrators. Empty or invalid
    | entries are ignored; when nothing valid is configured nobody has access.
    |
    */

    'admin_user_ids' => array_values(array_unique(array_map(
        'intval',
        array_filter(
            array_map('trim', explode(',', (string) env('PLATFORM_ADMIN_USER_IDS', ''))),
            fn ($id) => ctype_digit($id) && (int) $id > 0
        )
    ))),

    /*
    |--------------------------------------------------------------------------
    | Notification recipient
    |--------------------------------------------------------------------------
    |
    | Where a short notification is sent for each new submission. Leave empty
    | to disable notifications; feedback is always stored regardless.
    |
    */

    'notification_email' => env('FEEDBACK_NOTIFICATION_EMAIL'),

    'categories' => [
        'general' => 'General Feedback',
        'bug' => 'Bug Report',
        'feature' => 'Feature Request',
        'ai_quality' => 'AI Answer Quality',
        'ux' => 'User Experience',
        'performance' => 'Performance',
        'other' => 'Other',
    ],

    'statuses' => ['new', 'reviewed', 'resolved'],

    'message_max' => 2000,
    'message_min' => 10,
];
