<?php
declare(strict_types=1);
namespace App\Core;
final class ProjectFundGate {
    // Caller must hold the project row lock in the current transaction.
    public static function verify(int $project): void {
        $db=Database::connect();
        if(!$db->inTransaction()) throw new \LogicException('Project transaction required');
        $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        try {
            foreach(ApiSupport::all('SELECT id,amount_cents FROM fund_budgets WHERE project_id=? ORDER BY id'.$lock,[$project]) as $b){
                $budget=BudgetPolicy::integer($b['amount_cents'],0,'budget');
                $received=$spent=$pending=0;
                foreach(ApiSupport::all('SELECT amount_cents FROM fund_allocations WHERE budget_id=?'.$lock,[$b['id']]) as $a)$received=ExpensePolicy::add($received,$a['amount_cents']);
                foreach(ApiSupport::all("SELECT amount_cents,status FROM fund_expenses WHERE budget_id=? AND status IN ('approved','submitted')".$lock,[$b['id']]) as $e){
                    if($e['status']==='submitted')$pending=ExpensePolicy::add($pending,$e['amount_cents']);else $spent=ExpensePolicy::add($spent,$e['amount_cents']);
                }
                if($pending>0)throw new \DomainException('存在待审批经费支出，请先处理。',409);
                if($received>$budget||$spent>min($budget,$received))throw new \DomainException('项目经费存在资金异常，请先核对。',409);
            }
        }catch(\DomainException $e){throw new \DomainException($e->getCode()===409?$e->getMessage():'项目经费金额异常，请先核对。',409);}
    }
}
