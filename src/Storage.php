<?php

declare(strict_types=1);

class Storage
{
    private \PDO $pdo;

    public function __construct(string $databasePath)
    {
        $dir = dirname($databasePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $this->pdo = new \PDO('sqlite:' . $databasePath);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS users (
            telegram_id INTEGER PRIMARY KEY,
            first_name TEXT,
            last_name TEXT,
            username TEXT,
            anon_code TEXT UNIQUE,
            active_target INTEGER,
            created_at TEXT
        )');

        $this->pdo->exec('CREATE TABLE IF NOT EXISTS blocks (
            owner_id INTEGER NOT NULL,
            blocked_id INTEGER NOT NULL,
            PRIMARY KEY (owner_id, blocked_id)
        )');
    }

    public function touchUser(array $from): array
    {
        $telegramId = (int) $from['id'];
        $existing = $this->getUser($telegramId);

        $anonCode = $existing['anon_code'] ?? $this->generateCode($telegramId);
        $stmt = $this->pdo->prepare('INSERT INTO users (telegram_id, first_name, last_name, username, anon_code, created_at)
            VALUES (:id, :first_name, :last_name, :username, :anon_code, :created_at)
            ON CONFLICT(telegram_id) DO UPDATE SET
                first_name = excluded.first_name,
                last_name = excluded.last_name,
                username = excluded.username,
                anon_code = excluded.anon_code');

        $stmt->execute([
            ':id' => $telegramId,
            ':first_name' => $from['first_name'] ?? '',
            ':last_name' => $from['last_name'] ?? '',
            ':username' => $from['username'] ?? '',
            ':anon_code' => $anonCode,
            ':created_at' => $existing['created_at'] ?? date(DATE_ATOM),
        ]);

        return $this->getUser($telegramId);
    }

    public function getUser(int $telegramId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE telegram_id = :id');
        $stmt->execute([':id' => $telegramId]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    public function setActiveTarget(int $telegramId, ?int $targetId): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET active_target = :target WHERE telegram_id = :id');
        $stmt->execute([
            ':target' => $targetId,
            ':id' => $telegramId,
        ]);
    }

    public function getActiveTarget(int $telegramId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT active_target FROM users WHERE telegram_id = :id');
        $stmt->execute([':id' => $telegramId]);
        $target = $stmt->fetchColumn();

        return $target !== false ? (int) $target : null;
    }

    public function block(int $ownerId, int $blockedId): void
    {
        $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO blocks (owner_id, blocked_id) VALUES (:owner, :blocked)');
        $stmt->execute([
            ':owner' => $ownerId,
            ':blocked' => $blockedId,
        ]);
    }

    public function unblock(int $ownerId, int $blockedId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM blocks WHERE owner_id = :owner AND blocked_id = :blocked');
        $stmt->execute([
            ':owner' => $ownerId,
            ':blocked' => $blockedId,
        ]);
    }

    public function isBlocked(int $ownerId, int $blockedId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM blocks WHERE owner_id = :owner AND blocked_id = :blocked');
        $stmt->execute([
            ':owner' => $ownerId,
            ':blocked' => $blockedId,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function blockedList(int $ownerId): array
    {
        $stmt = $this->pdo->prepare('SELECT blocked_id FROM blocks WHERE owner_id = :owner');
        $stmt->execute([':owner' => $ownerId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function findUserByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE anon_code = :code');
        $stmt->execute([':code' => $code]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    private function generateCode(int $telegramId): string
    {
        return substr(hash('sha256', (string) $telegramId), 0, 8);
    }
}
