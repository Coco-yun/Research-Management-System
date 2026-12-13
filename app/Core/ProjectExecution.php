<?php
declare(strict_types=1);
namespace App\Core;

/** Rules for project execution; existing project visibility is unchanged. */
final class ProjectExecution
{
    public static function allowed(array $user, array $project, string $operation): bool
    {
        $id = (int)($user['id'] ?? 0);
        $dept = (int)($user['department_id'] ?? 0);
        $authorized = $id > 0 && match ($user['role'] ?? '') {
            'admin' => true,
            'secretary' => $dept > 0 && $dept === (int)$project['department_id'],
            'researcher' => $id === (int)$project['owner_id'],
            default => false,
        };
        $states = match ($operation) {
            'member' => ['draft','returned','approved','active'],
            'progress','milestone' => ['approved','active'],
            'start' => ['approved'],
            default => [],
        };
        return $authorized && in_array($project['status'], $states, true);
    }

    public static function percent(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > 100) throw new \DomainException('进度必须是0至100的整数。', 422);
        return $value;
    }

    public static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || !preg_match('//u', $value)) throw new \DomainException('文本格式无效。',422);
        $value = trim($value);
        if ($value === '' || preg_match_all('/./us', $value) > $max) throw new \DomainException('文本不能为空或超过长度限制。',422);
        return $value;
    }

    public static function date(mixed $value): ?string
    {
        if ($value === null) return null;
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $m) || (int)$m[1] < 1000 || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) throw new \DomainException('日期必须为有效的 YYYY-MM-DD。',422);
        return $value;
    }

    public static function memberRole(mixed $value): string
    {
        if (!in_array($value,['参与人','核心成员','协作成员'],true)) throw new \DomainException('成员角色无效；负责人由项目资料决定。',422);
        return $value;
    }
}
