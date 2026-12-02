<?php

return [
    'enabled' => (bool) env('DEMO_ENABLED', false),
    'email' => env('DEMO_EMAIL', 'demo@mvmood.es'),
    'token_hours' => (int) env('DEMO_TOKEN_HOURS', 8),
];
