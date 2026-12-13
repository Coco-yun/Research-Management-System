<?php
declare(strict_types=1);
namespace App\Core;
use App\Core\ApiSupport as S;
final class ExpenseApproval {
    public static function authorized(array $u,array $p,array $e,array $ar): bool {
        return ($u['role']??'')==='secretary' && (int)$u['id']===(int)$ar['reviewer_id']
            && (int)$u['department_id']===(int)$p['department_id'] && (int)$u['id']!==(int)$e['applicant_id']
            && $ar['stage']==='经费审批' && $ar['decision']==='pending' && $e['status']==='submitted'
            && (int)$ar['expense_id']===(int)$e['id'] && (int)$p['department_id']>0;
    }
    public static function validComment(string $decision,string $comment): bool {
        return in_array($decision,['approved','returned'],true) && preg_match('//u',$comment)===1
            && !str_contains($comment,"\0") && preg_match_all('/./us',$comment)<=4000
            && ($decision!=='returned'||!preg_match('/^\s*$/u',$comment));
    }
    public static function funded(int $budget,int $received,int $spent,int $pending): bool {
        return ExpensePolicy::available($budget,$received,$spent,$pending)>=0;
    }
    private static function fail(string $message,int $status=409): never {
        $db=Database::connect(); if($db->inTransaction())$db->rollBack();
        ApiResponse::error($status===422?'VALIDATION_ERROR':'STATE_CONFLICT',$message,$status); exit;
    }
    public static function decide(int $id,array $u,string $decision,string $comment): void {
        if(!self::validComment($decision,$comment))self::fail('审核意见无效。',422);
        $db=Database::connect(); $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $db->beginTransaction();
        try {
            // Nonlocking lookup provides immutable IDs only. Recheck every row after locking.
            $hint=S::one('SELECT ar.expense_id,fe.budget_id,fb.project_id FROM approval_records ar JOIN fund_expenses fe ON fe.id=ar.expense_id JOIN fund_budgets fb ON fb.id=fe.budget_id WHERE ar.id=?',[$id]);
            if(!$hint)self::fail('审批不存在或已变更。');
            $p=S::one('SELECT * FROM projects WHERE id=?'.$lock,[$hint['project_id']]);
            $b=S::one('SELECT * FROM fund_budgets WHERE id=? AND project_id=?'.$lock,[$hint['budget_id'],$hint['project_id']]);
            $e=S::one('SELECT * FROM fund_expenses WHERE id=? AND budget_id=?'.$lock,[$hint['expense_id'],$hint['budget_id']]);
            $ar=S::one('SELECT * FROM approval_records WHERE id=? AND expense_id=?'.$lock,[$id,$hint['expense_id']]);
            if(!$p||!$b||!$e||!$ar||!self::authorized($u,$p,$e,$ar))self::fail('审批状态或审核权限不符合要求。');
            $reviewer=S::one('SELECT u.active,u.department_id,r.code FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?'.$lock,[$u['id']]);
            if(!$reviewer||(int)$reviewer['active']!==1||$reviewer['code']!=='secretary'||(int)$reviewer['department_id']!==(int)$p['department_id'])self::fail('审核人权限已变化。');
            $reviews=S::all("SELECT id FROM approval_records WHERE expense_id=? AND decision='pending'".$lock,[$e['id']]);
            if(count($reviews)!==1||(int)$reviews[0]['id']!==$id)self::fail('待审批记录不唯一，请联系管理员。');
            // Return may release an invalid historical reservation; approval must be fully funded.
            if($decision==='approved') {
                $app=S::one('SELECT department_id FROM users WHERE id=?'.$lock,[$e['applicant_id']]);
                if(!$app||(int)$app['department_id']!==(int)$p['department_id'])self::fail('申请人院系不匹配。');
                if(!ExpensePolicy::projectOpen($p['status']))self::fail('项目状态不允许确认支出。');
                $received=$spent=$pending=0;
                foreach(S::all('SELECT amount_cents FROM fund_allocations WHERE budget_id=?'.$lock,[$b['id']]) as $r)$received=ExpensePolicy::add($received,$r['amount_cents']);
                foreach(S::all("SELECT amount_cents,status FROM fund_expenses WHERE budget_id=? AND status IN ('approved','submitted')".$lock,[$b['id']]) as $r){if($r['status']==='approved')$spent=ExpensePolicy::add($spent,$r['amount_cents']);else $pending=ExpensePolicy::add($pending,$r['amount_cents']);}
                if(!self::funded(BudgetPolicy::integer($b['amount_cents'],0,'amountCents'),$received,$spent,$pending))self::fail('预算或到账额度不足。');
            }
            $stmt=$db->prepare("UPDATE approval_records SET decision=?,comment=? WHERE id=? AND decision='pending'");$stmt->execute([$decision,$comment,$id]);if($stmt->rowCount()!==1)self::fail('审批已处理。');
            $stmt=$db->prepare("UPDATE fund_expenses SET status=? WHERE id=? AND status='submitted'");$stmt->execute([$decision,$e['id']]);if($stmt->rowCount()!==1)self::fail('支出状态已变化。');
            S::insert('notifications',['user_id'=>$e['applicant_id'],'body'=>'科研经费支出申请 '.$e['id'].'：'.($decision==='approved'?'审核通过':'审核退回').' '.$comment,'created_at'=>date('Y-m-d H:i:s')]);
            S::log('处理科研经费审批',(string)$id);$db->commit();
        }catch(\DomainException $ex){self::fail('经费金额异常，请联系管理员。');}
        catch(\Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
    }
}
