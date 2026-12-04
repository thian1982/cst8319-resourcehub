<?php
declare(strict_types=1);

class UserRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // With $lockRow = true the row stays locked until the transaction ends.
    public function findById(int $userId, bool $lockRow = false): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_id, full_name, email, role, account_status, created_at FROM users WHERE user_id = :id LIMIT 1'
            . ($lockRow ? ' FOR UPDATE' : '')
        );

        $stmt->execute(['id' => $userId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? User::fromRow($row) : null;
    }

    // Includes the password hash, so only the login code should call this.
    public function findByEmailForLogin(string $email): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_id, full_name, email, password_hash, role, account_status FROM users WHERE email = :email LIMIT 1'
        );

        $stmt->execute(['email' => $email]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? User::fromRow($row) : null;
    }

    public function findPasswordHash(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();

        return $hash === false ? null : (string) $hash;
    }

    /** @return User[] */
    public function findAll(): array
    {
        $rows = $this->pdo->query(
            'SELECT user_id, full_name, email, role, account_status, created_at FROM users ORDER BY user_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map([User::class, 'fromRow'], $rows);
    }

    public function countAll(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND account_status = 'active'"
        )->fetchColumn();
    }

    public function emailInUse(string $email, int $exceptUserId = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email AND user_id <> :id LIMIT 1');
        $stmt->execute(['email' => $email, 'id' => $exceptUserId]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $fullName, string $email, string $passwordHash, string $role, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, account_status)
             VALUES (:name, :email, :hash, :role, :status)'
        );
        $stmt->execute([
            'name' => $fullName, 'email' => $email, 'hash' => $passwordHash, 'role' => $role, 'status' => $status,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $userId, string $fullName, string $email, string $role, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET full_name = :name, email = :email, role = :role, account_status = :status
             WHERE user_id = :id'
        );
        $stmt->execute(['name' => $fullName, 'email' => $email, 'role' => $role, 'status' => $status, 'id' => $userId]);
    }

    public function updateProfile(int $userId, string $fullName, string $email): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET full_name = :name, email = :email WHERE user_id = :id');
        $stmt->execute(['name' => $fullName, 'email' => $email, 'id' => $userId]);
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :id');
        $stmt->execute(['hash' => $passwordHash, 'id' => $userId]);
    }
}
