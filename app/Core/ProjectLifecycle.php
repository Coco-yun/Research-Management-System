<?php
declare(strict_types=1);
namespace App\Core;

final class ProjectLifecycle
{
    public const MID = '中期检查';
    public const CLOSE = '结项验收';

    public static function canSubmit(array $u, array $p, string $stage): bool
    {
        return (int)($u['id']??0)>0 && ($u['role']??'')==='researcher'
            && (int)$u['id']===(int)$p['owner_id']
            && ($stage===self::MID && $p['status']==='active'
                || $stage===self::CLOSE && $p['status']==='active');
    }
    public static function canReview(array $u,array $p,array $a): bool
    {
        if ((int)($u['id']??0)<=0 || (int)$u['id']!==(int)$a['reviewer_id'] || (int)$u['id']===(int)$p['owner_id'] || $a['decision']!=='pending') return false;
        return match($a['stage']) {
            self::MID => $p['status']==='active' && $u['role']==='secretary' && (int)$u['department_id']===(int)$p['department_id'],
            self::CLOSE => $p['status']==='closing' && $u['role']==='admin',
            default => false,
        };
    }
    public static function canArchive(array $u,array $p): bool
    { return (int)($u['id']??0)>0 && ($u['role']??'')==='admin' && $p['status']==='closed'; }
    public static function canReopenLegacy(array $u,array $p): bool
    { return (int)($u['id']??0)>0 && ($u['role']??'')==='admin' && $p['status']==='closing'; }
    public static function nextStatus(string $stage,string $decision): string
    {
        if(!in_array($decision,['approved','returned'],true)) throw new \DomainException('审批结果无效。',422);
        return match($stage) { self::MID=>'active', self::CLOSE=>$decision==='approved'?'closed':'active', default=>throw new \DomainException('审批阶段无效。',422) };
    }
    public static function readyToClose(?int $percent,int $unfinished): bool
    { return $percent===100 && $unfinished===0; }
}
