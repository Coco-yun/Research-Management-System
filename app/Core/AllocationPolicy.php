<?php
declare(strict_types=1);
namespace App\Core;
final class AllocationPolicy {
    public static function date(mixed $v): string {
        if(!is_string($v)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m)||(int)$m[1]<1000||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new \DomainException('receivedDate');
        return $v;
    }
    public static function note(mixed $v): ?string {
        if($v===null)return null;
        if(!is_string($v)||!preg_match('//u',$v)||preg_match_all('/./us',$v)>4000||str_contains($v,"\0"))throw new \DomainException('note');
        $v=trim($v);return $v===''?null:$v;
    }
    public static function remaining(int $budget,int $received): int {
        if(min($budget,$received)<0||max($budget,$received)>BudgetPolicy::MAX_CENTS)throw new \DomainException('amountCents');
        return max(0,$budget-$received);
    }
    public static function canReceive(int $budget,int $received,int $amount): bool {
        return $amount>0 && $amount<=self::remaining($budget,$received);
    }
}
