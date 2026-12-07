<?php
declare(strict_types=1);

// Account rules for the admin users page and the profile page.
// Throws DomainException with a message the page can show.
class UserService
{
    public const MIN_PASSWORD = 12;
    public const MAX_PASSWORD = 72;

    private PDO $pdo;
    private UserRepository $users;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->users = new UserRepository($pdo);
    }

    public function createUser(string $fullName, string $email, string $password, string $role, string $status): int
    {
        [$fullName, $email] = $this->checkDetails($fullName, $email);
        $this->checkRoleAndStatus($role, $status);
        $this->checkPasswordLength($password);
        if ($this->users->emailInUse($email)) {
            throw new DomainException('That email address is already registered.');
        }

        return $this->users->create($fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role, $status);
    }

    // $newPassword is optional. Leave it empty to keep the current password.
    public function updateUser(int $adminId, int $userId, string $fullName, string $email,
                               string $role, string $status, string $newPassword = ''): void
    {
        [$fullName, $email] = $this->checkDetails($fullName, $email);
        $this->checkRoleAndStatus($role, $status);
        if ($newPassword !== '') {
            $this->checkPasswordLength($newPassword);
        }
        $losesAdmin = $role !== 'admin' || $status !== 'active';

        $this->pdo->beginTransaction();
        try {
            $target = $this->users->findById($userId, true);
            if ($target === null) {
                throw new DomainException('The selected account no longer exists.');
            }
            if ($userId === $adminId && $losesAdmin) {
                throw new DomainException('You cannot remove your own administrator access or deactivate your own account.');
            }
            if ($target->isAdmin() && $target->isActive() && $losesAdmin && $this->users->countActiveAdmins() <= 1) {
                throw new DomainException('At least one active administrator must remain.');
            }
            if ($this->users->emailInUse($email, $userId)) {
                throw new DomainException('That email address is already registered.');
            }
            $this->users->update($userId, $fullName, $email, $role, $status);
            if ($newPassword !== '') {
                $this->users->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateProfile(int $userId, string $fullName, string $email): void
    {
        [$fullName, $email] = $this->checkDetails($fullName, $email);
        if ($this->users->emailInUse($email, $userId)) {
            throw new DomainException('That email address is already used by another account.');
        }
        $this->users->updateProfile($userId, $fullName, $email);
    }

    public function changePassword(int $userId, string $current, string $new, string $confirm): void
    {
        $hash = $this->users->findPasswordHash($userId);
        if ($hash === null || !password_verify($current, $hash)) {
            throw new DomainException('Your current password is incorrect.');
        }
        if ($new !== $confirm) {
            throw new DomainException('The new passwords do not match.');
        }
        $this->checkPasswordLength($new);
        if (password_verify($new, $hash)) {
            throw new DomainException('Choose a new password that is different from your current one.');
        }
        $this->users->updatePassword($userId, password_hash($new, PASSWORD_DEFAULT));
    }

    private function checkDetails(string $fullName, string $email): array
    {
        $fullName = trim($fullName);
        $email = trim($email);
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
            throw new DomainException('Name must contain 2 to 120 characters.');
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email address.');
        }

        return [$fullName, $email];
    }

    private function checkRoleAndStatus(string $role, string $status): void
    {
        if (!in_array($role, ['user', 'admin'], true) || !in_array($status, ['active', 'inactive'], true)) {
            throw new DomainException('Invalid role or account status.');
        }
    }

    // bcrypt only uses the first 72 bytes, so longer passwords are refused.
    private function checkPasswordLength(string $password): void
    {
        if (strlen($password) < self::MIN_PASSWORD || strlen($password) > self::MAX_PASSWORD) {
            throw new DomainException('Password must be ' . self::MIN_PASSWORD . ' to ' . self::MAX_PASSWORD . ' characters.');
        }
    }
}
