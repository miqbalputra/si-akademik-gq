<?php

return [
    'slots' => max(1, min(16, (int) env('EXPORT_HTTP_SLOTS', 2))),
    'wait_ms' => max(0, min(5000, (int) env('EXPORT_HTTP_WAIT_MS', 2000))),
];
