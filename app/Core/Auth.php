<?php
declare(strict_types=1);
namespace App\Core;

final class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $now = time();
        if (empty($_SESSION['credential_stamp']) || $now - (int)($_SESSION['last_seen'] ?? 0) >= 1800 || $now - (int)($_SESSION['issued_at'] ?? 0) >= 28800) {
            $_SESSION = [];
            return null;
        }
        $sql = 'SELECT u.password, u.id, u.username, u.real_name, u.department_id, r.code AS role '
             . 'FROM users u JOIN roles r ON r.id = u.role_id '
             . 'WHERE u.id = ? AND u.active = 1';
        $stmt = Database::connect()->prepare($sql);
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row || !hash_equals((string)$_SESSION['credential_stamp'], hash('sha256', (string)$row['password']))) {
            $_SESSION = [];
            return null;
        }
        unset($row['password']);
        $_SESSION['last_seen'] = $now;
        return $row;
    }

    public static function permissions(string $role): array
    {
        $sql = 'SELECT p.code FROM role_permissions rp '
             . 'JOIN roles r ON r.id = rp.role_id '
             . 'JOIN permissions p ON p.id = rp.permission_id '
             . 'WHERE r.code = ? ORDER BY p.code';
        $stmt = Database::connect()->prepare($sql);
        $stmt->execute([$role]);
        return array_column($stmt->fetchAll(), 'code');
    }

    public static function can(array $user, string $permission): bool
    {
        return in_array($permission, self::permissions((string)$user['role']), true);
    }
}
