<?php

return [
    'chromium_binary' => env('RPP_CHROMIUM_BINARY'),
    'journal_required' => (bool) env('RPP_JOURNAL_REQUIRED', false),
    'share_minutes' => (int) env('RPP_SHARE_MINUTES', 60),
];
