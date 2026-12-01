<?php

// A slow response on an isolated PHP worker exercises Windows server isolation.
if (getenv('APP_ENV') !== 'testing' || ! str_contains(getenv('DB_DATABASE') ?: '', 'whatsapp-inbox-20261007')) {
    http_response_code(403);
    exit;
}
if (($_SERVER['REQUEST_URI'] ?? '') === '/qa/slow-chatbot') {
    usleep(4000000);
    header('Content-Type: application/json');
    echo '{"finished":true}';
    return;
}
require __DIR__.'/../backend-laravel/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
