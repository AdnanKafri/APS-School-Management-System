<?php

return [
    'student_pages_enabled' => env('STUDENT_RESULTS_PAGES_ENABLED', false),
    // Explicit rollout only. Tables never auto-activate database control.
    'global_control_mode' => env('STUDENT_RESULTS_GLOBAL_MODE', 'legacy'),
    'blocked_title' => 'النتائج غير متاحة حالياً',
    'blocked_message' => 'العلامات قيد المعالجة حالياً. يرجى المحاولة مرة أخرى لاحقاً.',
];
