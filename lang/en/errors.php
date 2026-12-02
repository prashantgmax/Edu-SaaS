<?php

return [

    'error_code' => 'Error :code',

    'http_401' => ['title' => 'Login required', 'message' => 'Please log in to continue.'],
    'http_403' => ['title' => 'Access denied', 'message' => 'You do not have permission to view this page.'],
    'http_404' => ['title' => 'Page not found', 'message' => 'The page you are looking for does not exist or has been moved.'],
    'http_405' => ['title' => 'Not allowed', 'message' => 'This action is not allowed.'],
    'http_419' => ['title' => 'Session expired', 'message' => 'Your session has expired. Please refresh the page and try again.'],
    'http_429' => ['title' => 'Too many requests', 'message' => 'Too many requests. Please wait a moment and try again.'],
    'http_500' => ['title' => 'Something went wrong', 'message' => 'An unexpected error occurred. Please try again later.'],
    'http_503' => ['title' => 'Service unavailable', 'message' => 'The service is temporarily unavailable. Please try again shortly.'],

];
