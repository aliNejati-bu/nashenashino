<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/TelegramClient.php';

$configPath = __DIR__ . '/../config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "Config file not found. Copy config.example.php to config.php and set your bot token.\n");
    exit(1);
}

$config = require $configPath;

$usage = "Usage:\n" .
    "  php bin/set-webhook.php <webhook_url> [secret_token]\n" .
    "  php bin/set-webhook.php --delete\n";

if (!isset($argv[1])) {
    fwrite(STDERR, $usage);
    exit(1);
}

$client = new TelegramClient($config['bot_token']);

if ($argv[1] === '--delete') {
    $ok = $client->deleteWebhook();
    if ($ok) {
        fwrite(STDOUT, "Webhook deleted (pending updates dropped).\n");
        exit(0);
    }

    fwrite(STDERR, "Failed to delete webhook. Check token or network.\n");
    exit(1);
}

$webhookUrl = $argv[1];
$options = [];

if (isset($argv[2])) {
    $options['secret_token'] = $argv[2];
}

$ok = $client->setWebhook($webhookUrl, $options);

if ($ok) {
    fwrite(STDOUT, "Webhook set to {$webhookUrl}.\n");
    exit(0);
}

fwrite(STDERR, "Failed to set webhook. Check URL, token, or network.\n");
exit(1);
