<?php

declare(strict_types=1);

require_once __DIR__ . '/src/TelegramClient.php';
require_once __DIR__ . '/src/Storage.php';
require_once __DIR__ . '/src/Bot.php';

$configPath = __DIR__ . '/config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    echo "Config file not found. Copy config.example.php to config.php and update the values.";
    exit;
}

$config = require $configPath;

$client = new TelegramClient($config['bot_token']);
$storage = new Storage($config['storage_path']);

return new Bot($client, $storage, $config['bot_username']);
