<?php

return [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/login/google/callback'),
    'admins' => json_decode((string) env('GOOGLE_ADMIN_MAP', '{}'), true) ?: [],
];
