<?php
declare(strict_types=1);
namespace App\Core;
final class Scope {
    public static function clause(array $u, string $owner, string $dept): array {
        return match ($u['role']) {
            'admin' => ['1=1', []],
            'secretary' => (int)($u['department_id']??0)>0 ? ["$dept = ?", [(int)$u['department_id']]] : ['1=0',[]],
            'researcher' => (int)($u['id']??0)>0 ? ["$owner = ?", [(int)$u['id']]] : ['1=0',[]],
            default => ['1=0', []]
        };
    }
    public static function record(string $table, int $id, array $u, bool $write = false): array {
        if(!in_array($table,['projects','achievements'],true)) throw new \InvalidArgumentException('Unsupported record table');
        [$sql,$args] = self::clause($u,'owner_id','department_id');
        $row = ApiSupport::one("SELECT * FROM $table WHERE id=? AND ($sql)", [$id,...$args]);
        if (!$row) ApiSupport::notFound();
        if ($write && !in_array($row['status'],['draft','returned'],true)) ApiResponse::error('STATE_CONFLICT','仅草稿或退回记录可编辑。',409);
        return $row;
    }
    public static function owner(array $u,int $id,int $dept): void {
        $row=ApiSupport::one('SELECT department_id FROM users WHERE id=? AND active=1',[$id]);
        if (!$row || (int)$row['department_id']!==$dept || ($u['role']==='researcher' && $id!==(int)$u['id']) || ($u['role']==='secretary' && $dept!==(int)$u['department_id']) || !in_array($u['role'],['admin','secretary','researcher'],true)) ApiResponse::error('FORBIDDEN','负责人或院系不在授权范围。',403);
    }
    public static function approval(array $u): array {
        // Compare actual integer columns, not COALESCE expressions: SQLite
        // does not inherit column affinity for COALESCE with PDO string bindings.
        $role = $u['role'] ?? '';
        if ($role === 'admin') return ['1=1', []];
        if ($role === 'secretary') {
            $id = (int)($u['department_id'] ?? 0);
            $columns = ['p.department_id', 'ach.department_id', 'ep.department_id'];
        } elseif ($role === 'researcher') {
            $id = (int)($u['id'] ?? 0);
            $columns = ['p.owner_id', 'ach.owner_id', 'fe.applicant_id'];
        } else return ['1=0', []];
        if ($id <= 0) return ['1=0', []];
        return ["((ar.project_id IS NOT NULL AND {$columns[0]} = ?) OR (ar.achievement_id IS NOT NULL AND {$columns[1]} = ?) OR (ar.expense_id IS NOT NULL AND {$columns[2]} = ?))", [$id,$id,$id]];
    }
}
