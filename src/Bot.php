<?php

declare(strict_types=1);

class Bot
{
    private TelegramClient $client;
    private Storage $storage;
    private string $botUsername;

    public function __construct(TelegramClient $client, Storage $storage, string $botUsername)
    {
        $this->client = $client;
        $this->storage = $storage;
        $this->botUsername = $botUsername;
    }

    public function handle(string $input): void
    {
        $update = json_decode($input, true);
        if (!isset($update['message'])) {
            return;
        }

        $message = $update['message'];
        $from = $message['from'];
        $user = $this->storage->touchUser($from);
        $text = trim($message['text'] ?? '');

        if ($text === '') {
            $this->client->sendMessage((int) $message['chat']['id'], "📭 فقط پیام متنی پشتیبانی می‌شود.");
            return;
        }

        if (str_starts_with($text, '/')) {
            $this->handleCommand($user, $text);
            return;
        }

        $this->handleAnonymousMessage($user, $text);
    }

    private function handleCommand(array $user, string $text): void
    {
        $chatId = (int) $user['telegram_id'];
        [$command, $argument] = array_pad(explode(' ', $text, 2), 2, null);
        $argument = $argument ? trim($argument) : null;

        switch ($command) {
            case '/start':
                $this->storage->touchUser($user);
                $target = $argument !== null ? (int) $argument : null;
                if ($target) {
                    $this->storage->setActiveTarget($chatId, $target);
                    $this->client->sendMessage($chatId, "✅ آماده دریافت پیام شما برای کاربر {$target} هستم. پیام را ارسال کنید.");
                } else {
                    $this->sendWelcome($user);
                }
                break;
            case '/mylink':
                $this->sendMyLink($user);
                break;
            case '/info':
                $this->client->sendMessage($chatId, $this->infoText());
                break;
            case '/rules':
                $this->client->sendMessage($chatId, $this->rulesText());
                break;
            case '/blocklist':
                $this->sendBlockedList($user);
                break;
            case '/block':
                $this->blockSender($user, $argument);
                break;
            case '/unblock':
                $this->unblockSender($user, $argument);
                break;
            case '/stop':
                $this->storage->setActiveTarget($chatId, null);
                $this->client->sendMessage($chatId, "⏹️ ارسال پیام متوقف شد. برای شروع دوباره لینک جدید بفرستید یا /mylink.");
                break;
            default:
                $this->client->sendMessage($chatId, "❔ دستور ناشناخته است. از /info استفاده کنید.");
        }
    }

    private function handleAnonymousMessage(array $sender, string $text): void
    {
        $chatId = (int) $sender['telegram_id'];
        $targetId = $this->storage->getActiveTarget($chatId);

        if (!$targetId) {
            $this->client->sendMessage($chatId, "برای ارسال پیام ناشناس ابتدا لینک فرد را باز کنید یا /mylink را برای ساخت لینک خود بگیرید.");
            return;
        }

        $target = $this->storage->getUser($targetId);
        if (!$target) {
            $this->client->sendMessage($chatId, "کاربر مورد نظر هنوز هرگز ربات را شروع نکرده است.");
            return;
        }

        if ($this->storage->isBlocked($targetId, $chatId)) {
            $this->client->sendMessage($chatId, "⛔ این کاربر پیام‌های شما را مسدود کرده است.");
            return;
        }

        $this->client->sendMessage($targetId, $this->formatIncomingMessage($sender, $text));
        $this->client->sendMessage($chatId, "📨 پیام شما ناشناس ارسال شد.");
    }

    private function formatIncomingMessage(array $sender, string $text): string
    {
        $code = $sender['anon_code'];
        return "یک پیام ناشناس دریافت کردید:\n\n{$text}\n\nبرای بلاک کردن این فرستنده، دستور زیر را ارسال کنید:\n/block {$code}";
    }

    private function sendWelcome(array $user): void
    {
        $link = $this->buildStartLink((int) $user['telegram_id']);
        $message = <<<TXT
سلام! 👋
من یک ربات پیام ناشناس هستم.
- برای ساخت لینک اختصاصی: /mylink
- قوانین استفاده: /rules
- اطلاعات بیشتر: /info

لینک شما:
{$link}
TXT;

        $this->client->sendMessage((int) $user['telegram_id'], $message);
    }

    private function sendMyLink(array $user): void
    {
        $link = $this->buildStartLink((int) $user['telegram_id']);
        $this->client->sendMessage((int) $user['telegram_id'], "🔗 لینک شما:\n{$link}\n\nاین لینک را برای دریافت پیام ناشناس ارسال کنید.");
    }

    private function sendBlockedList(array $user): void
    {
        $blocked = $this->storage->blockedList((int) $user['telegram_id']);
        if (empty($blocked)) {
            $this->client->sendMessage((int) $user['telegram_id'], "لیست بلاک خالی است.");
            return;
        }

        $lines = array_map(fn (int $id) => "- {$id}", $blocked);
        $text = "کاربران بلاک شده:\n" . implode("\n", $lines);
        $this->client->sendMessage((int) $user['telegram_id'], $text);
    }

    private function blockSender(array $user, ?string $code): void
    {
        $chatId = (int) $user['telegram_id'];
        if (!$code) {
            $this->client->sendMessage($chatId, "کد فرستنده را بعد از /block وارد کنید.");
            return;
        }

        $sender = $this->storage->findUserByCode($code);
        if (!$sender) {
            $this->client->sendMessage($chatId, "کد وارد شده معتبر نیست.");
            return;
        }

        $this->storage->block($chatId, (int) $sender['telegram_id']);
        $this->client->sendMessage($chatId, "🚫 فرستنده مسدود شد.");
    }

    private function unblockSender(array $user, ?string $code): void
    {
        $chatId = (int) $user['telegram_id'];
        if (!$code) {
            $this->client->sendMessage($chatId, "کد فرستنده را بعد از /unblock وارد کنید.");
            return;
        }

        $sender = $this->storage->findUserByCode($code);
        if (!$sender) {
            $this->client->sendMessage($chatId, "کد وارد شده معتبر نیست.");
            return;
        }

        $this->storage->unblock($chatId, (int) $sender['telegram_id']);
        $this->client->sendMessage($chatId, "✅ محدودیت برداشته شد.");
    }

    private function buildStartLink(int $userId): string
    {
        return "https://t.me/{$this->botUsername}?start={$userId}";
    }

    private function infoText(): string
    {
        return "- برای ارسال پیام ناشناس، لینک فرد را باز کنید و پیام خود را بفرستید.\n- لینک اختصاصی خود را با /mylink دریافت کنید.\n- برای بلاک کردن یک فرستنده، از کد موجود در پیام دریافتی همراه با /block استفاده کنید.";
    }

    private function rulesText(): string
    {
        return "قوانین ساده استفاده:\n1) ارسال پیام توهین‌آمیز ممنوع است.\n2) در صورت دریافت پیام نامناسب می‌توانید فرستنده را بلاک کنید.\n3) ربات هیچ اطلاعات هویتی از فرستنده نمایش نمی‌دهد.";
    }
}
