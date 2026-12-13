<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\AchievementManagement as M;
use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;

final class AchievementReportsController
{
    public static function categories(): void
    {
        S::user();
        $labels = ['paper'=>'论文','patent'=>'专利','software'=>'软件著作权','award'=>'科研奖励'];
        ApiResponse::success(array_map(static fn(string $type): array => ['type'=>$type,'label'=>$labels[$type]??$type], M::TYPES));
    }

    public static function statistics(): void
    {
        $user = S::user();
        [$scope,$params] = Scope::clause($user,'a.owner_id','a.department_id');
        $where = [$scope];
        $year = S::query('year','');
        if ($year !== '') {
            if (!is_string($year) || !preg_match('/^[1-9][0-9]{3}$/D',$year) || (int)$year >= 9999) {
                ApiResponse::error('VALIDATION_ERROR','年份格式无效。',422,['year'=>'请输入1000至9998之间的四位年份。']);
                return;
            }
            $where[] = 'a.publication_date >= ? AND a.publication_date < ?';
            $params[] = $year.'-01-01';
            $params[] = ((int)$year+1).'-01-01';
        }
        // One query gives consistent totals and both breakdowns; no cross-scope records.
        $rows = S::all('SELECT a.type,a.status,COUNT(*) AS total FROM achievements a WHERE '.implode(' AND ',$where).' GROUP BY a.type,a.status ORDER BY a.type,a.status',$params);
        ApiResponse::success(self::summarize($rows) + ['year'=>$year === '' ? null : (int)$year]);
    }

    public static function summarize(array $rows): array
    {
        $types = array_fill_keys(M::TYPES,0);
        $statuses = array_fill_keys(['draft','submitted','returned','approved'],0);
        $total = 0;
        foreach ($rows as $row) {
            $n = (int)$row['total'];
            $type = (string)$row['type']; $status = (string)$row['status'];
            $types[$type] = ($types[$type]??0)+$n;
            $statuses[$status] = ($statuses[$status]??0)+$n;
            $total += $n;
        }
        $byType=[]; $byStatus=[];
        foreach ($types as $key=>$n) $byType[]=['type'=>(string)$key,'total'=>$n];
        foreach ($statuses as $key=>$n) $byStatus[]=['status'=>(string)$key,'total'=>$n];
        return ['total'=>$total,'byType'=>$byType,'byStatus'=>$byStatus];
    }
}
