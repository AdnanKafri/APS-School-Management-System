<?php

return [
    'enabled' => env('LESSON_CONTENT_BULK_ENABLED', false),
    'create_missing_enabled' => env('LESSON_CONTENT_BULK_CREATE_MISSING_ENABLED', false),
    'push_enabled' => env('LESSON_CONTENT_BULK_PUSH_ENABLED', true),
    // Provisional isolated acceptance limits. Operational activation needs separate approval.
    'max_destinations' => 20,
    'max_copy_bytes' => 8 * 1024 * 1024 * 1024,
    'reserve_bytes' => 512 * 1024 * 1024,
    'max_held_bytes' => 12 * 1024 * 1024 * 1024,
    'max_held_operations' => 32,
    'max_teacher_operations' => 4,
    'review_seconds' => 900,
    'copy_seconds' => 120,
];
