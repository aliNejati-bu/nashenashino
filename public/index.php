<?php

declare(strict_types=1);

$bot = require __DIR__ . '/../bootstrap.php';

$input = file_get_contents('php://input');
if ($input === false) {
    http_response_code(400);
    echo 'No input received.';
    exit;
}

$bot->handle($input);

echo 'ok';
