<?php

declare(strict_types=1);

class TelegramClient
{
    private string $token;
    private string $apiUrl;

    public function __construct(string $token)
    {
        $this->token = $token;
        $this->apiUrl = "https://api.telegram.org/bot{$token}";
    }

    public function sendMessage(int $chatId, string $text, array $options = []): bool
    {
        $payload = array_merge([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'Markdown',
        ], $options);

        $response = $this->post('sendMessage', $payload);

        return ($response['ok'] ?? false) === true;
    }

    public function setWebhook(string $url, array $options = []): bool
    {
        $payload = array_merge(['url' => $url], $options);

        $response = $this->post('setWebhook', $payload);

        return ($response['ok'] ?? false) === true;
    }

    public function deleteWebhook(): bool
    {
        $response = $this->post('deleteWebhook', ['drop_pending_updates' => true]);

        return ($response['ok'] ?? false) === true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function post(string $method, array $payload): ?array
    {
        $url = $this->apiUrl . '/' . $method;
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            error_log('Telegram API error: ' . $error);
            return null;
        }

        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            error_log('Telegram API invalid response: ' . $response);
            return null;
        }

        if (($decoded['ok'] ?? false) !== true) {
            error_log('Telegram API responded with an error: ' . $response);
        }

        return $decoded;
    }
}
