<?php
declare(strict_types=1);
namespace App\Core;

final class ApiSupport
{
    public static function user(): array
    {
        $user = Auth::user();
        if (!$user) {
            ApiResponse::error('UNAUTHENTICATED', '请先登录。', 401);
        }
        return $user;
    }

    public static function writeUser(): array
    {
        ApiRequest::requireCsrf();
        return self::user();
    }

    public static function admin(bool $write = false): array
    {
        $user = $write ? self::writeUser() : self::user();
        if ($user['role'] !== 'admin') {
            ApiResponse::error('FORBIDDEN', '仅管理员可以执行此操作。', 403);
        }
        return $user;
    }

    public static function query(string $key, $default = '')
    {
        return $_GET[$key] ?? $default;
    }

    public static function intQuery(string $key, int $default = 0): int
    {
        return (int)self::query($key, $default);
    }

    public static function keyword(): string
    {
        return '%' . trim((string)self::query('keyword', '')) . '%';
    }

    public static function all(string $sql, array $params = []): array
    {
        $stmt = Database::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = Database::connect()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function insert(string $table, array $data): int
    {
        $db = Database::connect();
        $columns = array_keys($data);
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $columns) . ') VALUES (' . $placeholders . ')';
        $stmt = $db->prepare($sql);
        $stmt->execute(array_values($data));
        return (int)$db->lastInsertId();
    }

    public static function update(string $table, array $data, int $id): void
    {
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = $column . '=?';
        }
        $params = array_values($data);
        $params[] = $id;
        $stmt = Database::connect()->prepare('UPDATE ' . $table . ' SET ' . implode(',', $sets) . ' WHERE id=?');
        $stmt->execute($params);
    }

    public static function delete(string $table, int $id): void
    {
        $stmt = Database::connect()->prepare('DELETE FROM ' . $table . ' WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function log(string $action, string $target): void
    {
        $user = self::user();
        self::insert('operation_logs', [
            'user_id' => (int)$user['id'],
            'action' => $action,
            'detail' => $target,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    public static function paginate(array $rows): void
    {
        [$page,$size] = AccountSafety::pagination(self::query('page',1),self::query('pageSize',10));
        $total = count($rows);
        $slice = $page > (int)ceil($total / $size) ? [] : array_slice($rows, ($page - 1) * $size, $size);
        ApiResponse::success($slice, 200, ['page' => $page, 'pageSize' => $size, 'total' => $total]);
    }

    public static function notFound(string $message = '记录不存在'): void
    {
        ApiResponse::error('NOT_FOUND', $message, 404);
    }
}
