<?php
declare(strict_types=1);
namespace App\Core;
final class FundBalances {
    // Aggregate children separately so multiple allocations and expenses cannot multiply amounts.
    public const SELECT = "SELECT fb.id,fb.amount_cents AS budget_cents,COALESCE(a.received,0) AS received_cents,COALESCE(e.spent,0) AS spent_cents,COALESCE(e.pending,0) AS pending_cents FROM fund_budgets fb JOIN projects p ON p.id=fb.project_id LEFT JOIN (SELECT budget_id,SUM(amount_cents) AS received FROM fund_allocations GROUP BY budget_id) a ON a.budget_id=fb.id LEFT JOIN (SELECT budget_id,SUM(CASE WHEN status='approved' THEN amount_cents ELSE 0 END) AS spent,SUM(CASE WHEN status='submitted' THEN amount_cents ELSE 0 END) AS pending FROM fund_expenses GROUP BY budget_id) e ON e.budget_id=fb.id";
    private static function sum(int $a,int $b): int {
        if($a<0||$b<0||$a>BudgetPolicy::MAX_CENTS-$b)throw new \DomainException('summary amount overflow');
        return $a+$b;
    }
    public static function summarize(array $rows): array {
        $out=array_fill_keys(['budgetCents','receivedCents','spentCents','pendingCents','balanceCents','availableCents','deficitCents','overReceivedCents','anomalyCount'],0);
        foreach($rows as $r){
            $b=BudgetPolicy::integer($r['budget_cents'],0,'budget');
            $a=BudgetPolicy::integer($r['received_cents'],0,'received');
            $s=BudgetPolicy::integer($r['spent_cents'],0,'spent');
            $p=BudgetPolicy::integer($r['pending_cents'],0,'pending');
            $net=ExpensePolicy::available($b,$a,$s,$p);
            $excess=max(0,$a-$b);
            foreach(['budgetCents'=>$b,'receivedCents'=>$a,'spentCents'=>$s,'pendingCents'=>$p,'availableCents'=>max(0,$net),'deficitCents'=>max(0,-$net),'overReceivedCents'=>$excess] as $k=>$v)$out[$k]=self::sum($out[$k],$v);
            if($net<0||$excess>0)++$out['anomalyCount'];
        }
        $out['balanceCents']=$out['receivedCents']-$out['spentCents'];
        return $out;
    }
}
