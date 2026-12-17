<?php

return [
    'base_url' => rtrim((string) env('SMART_ONLINE_SCHOOL_URL', 'http://localhost/Smart-online-school/public'), '/'),
    'api_key' => (string) env('SMART_ONLINE_SCHOOL_API_KEY', ''),
];
