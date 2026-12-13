<?php
declare(strict_types=1);
namespace App\Core;
final class PermissionPlan {
    public const ADD = [
        'admin'=>['funds.budgets.manage','funds.allocations.manage','funds.expenses.manage'],
        'secretary'=>['funds.budgets.manage','funds.allocations.manage','funds.expenses.manage'],
        'researcher'=>['projects.edit','achievements.edit','announcements.view','notifications.view','todos.manage','funds.expenses.manage'],
    ];
    public static function missing(array $existing): array {
        $out=[];
        foreach(self::ADD as $role=>$codes) foreach($codes as $code) if(!in_array($code,$existing[$role]??[],true)) $out[]=[$role,$code];
        return $out;
    }
}
