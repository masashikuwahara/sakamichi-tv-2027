<?php

declare(strict_types=1);

return [
    // STEP 4: add reviewed source-code-specific profiles in version-controlled code.
    // Example shape (not a real approval):
    // 'example_schedule' => ['source_type' => 'group_official',
    //     'hosts' => ['schedule.example.org'], 'collectors' => []],
    // Do not load arbitrary class names from request/DB or make DNS/HTTP requests here.
    'profiles' => [],
];
