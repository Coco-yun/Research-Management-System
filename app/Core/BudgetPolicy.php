<?php
declare(strict_types=1);
namespace App\Core;
final class BudgetPolicy {
    public const MAX_CENTS = 9007199254740991; // exact JSON/JavaScript integer
    public static function integer(mixed $v, int $min, string $field): int {
        if (!is_int($v) && !(is_string($v) && preg_match('/^(0|[1-9][0-9]*)$/D',$v))) throw new \DomainException($field);
        $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>self::MAX_CENTS]]);
        if($n===false) throw new \DomainException($field);
        return $n;
    }
    public static function category(mixed $v): string {
        if(!is_string($v)||!preg_match('//u',$v)) throw new \DomainException('category');
        $v=trim($v);
        if($v===''||preg_match('/^\s*$/u',$v)||preg_match('/[\x00-\x1F\x7F]/',$v)||preg_match_all('/./us',$v)>100) throw new \DomainException('category');
        return $v;
    }
    public static function canWrite(string $role,string $status): bool {
        return in_array($role,['admin','secretary'],true)&&in_array($status,['approved','active'],true);
    }
    public static function minimum(int $received,int $spent,int $pending): int {
        if(min($received,$spent,$pending)<0||$spent>self::MAX_CENTS-$pending) throw new \DomainException('amountCents');
        return max($received,$spent+$pending);
    }
}
