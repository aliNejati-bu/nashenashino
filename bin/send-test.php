<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/TelegramClient.php';

$configPath = __DIR__ . '/../config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "Config file not found. Copy config.example.php to config.php and set your bot token.\n");
    exit(1);
}

$config = require $configPath;

if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php bin/send-test.php <chat_id> [message]\n");
    exit(1);
}

$chatId = (int) $argv[1];
$message = $argv[2] ?? 'Test message from Nashenashino bot at ' . date(DATE_ATOM);

$client = new TelegramClient($config['bot_token']);
$ok = $client->sendMessage($chatId, $message);

if ($ok) {
    fwrite(STDOUT, "Message sent to {$chatId}.\n");
    exit(0);
}

fwrite(STDERR, "Failed to send message. Check token, chat_id, or network.\n");
exit(1);
