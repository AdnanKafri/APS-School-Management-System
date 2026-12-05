<?php

return [
    // Code/schema preparation does not activate the new policy.
    'enabled' => env('SCHOOL_AUTH_V2_ENABLED', false),
    'idle_minutes' => ['0'=>10080, '1'=>10080, '2'=>720, '8'=>720],
    'default_idle_minutes' => 120,
    'legacy_idle_minutes' => 120,
    'cookie' => 'aladham_remember_device',
];
