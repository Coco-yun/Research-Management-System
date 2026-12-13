<?php
declare(strict_types=1);
namespace App\Core;
final class ExpensePolicy {
    public static function description(mixed $v): string {
        if(!is_string($v)||!preg_match('//u',$v)||preg_match('/\x00/',$v)) throw new \DomainException('description');
        $v=trim($v); if($v===''||preg_match('/^\s*$/u',$v)||preg_match_all('/./us',$v)>4000) throw new \DomainException('description'); return $v;
    }
    public static function editable(string $status): bool {return in_array($status,['draft','returned'],true);}
    public static function projectOpen(string $status): bool {return in_array($status,['approved','active'],true);}
    public static function available(int $budget,int $received,int $spent,int $pending): int {
        foreach([$budget,$received,$spent,$pending] as $n) if($n<0||$n>BudgetPolicy::MAX_CENTS)throw new \DomainException('amountCents');
        return min($budget,$received)-$spent-$pending;
    }
    public static function add(int $a,mixed $b): int {
        $n=BudgetPolicy::integer($b,1,'amountCents'); if($a<0||$a>BudgetPolicy::MAX_CENTS-$n)throw new \DomainException('amountCents');return $a+$n;
    }
}
