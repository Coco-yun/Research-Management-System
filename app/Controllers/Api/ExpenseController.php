<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiResponse,ApiRequest,ApiSupport as S,Scope,Database,BudgetPolicy as B,ExpensePolicy as E};
final class ExpenseController {
    private static function fail(string $code,string $msg,int $status): never {
        $db=Database::connect();if($db->inTransaction())$db->rollBack();ApiResponse::error($code,$msg,$status);exit;
    }
    private static function conflict(string $msg): never {self::fail('STATE_CONFLICT',$msg,409);}
    private static function write(?string $raw,string $op): void {
        $u=S::writeUser(); $db=Database::connect();
        if(!in_array($u['role'],['admin','secretary','researcher'],true))self::fail('FORBIDDEN','无支出申请权限。',403);
        $in=in_array($op,['store','update'],true)?ApiRequest::json():[];
        try {
            $id=$raw===null?null:B::integer($raw,1,'id');
            $db->beginTransaction();$lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $hint=$id===null?null:S::one('SELECT budget_id FROM fund_expenses WHERE id=?',[$id]);
            if($id!==null&&!$hint)self::fail('NOT_FOUND','支出申请不存在。',404);
            $bid=$id===null?B::integer($in['budgetId']??null,1,'budgetId'):(int)$hint['budget_id'];
            $bh=S::one('SELECT project_id FROM fund_budgets WHERE id=?',[$bid]);if(!$bh)self::fail('NOT_FOUND','预算不存在。',404);
            // All fund writers lock project, budget, then child rows, in that order.
            [$scope,$args]=Scope::clause($u,'owner_id','department_id');
            $p=S::one("SELECT * FROM projects WHERE id=? AND ($scope)".$lock,[(int)$bh['project_id'],...$args]);
            if(!$p)self::fail('NOT_FOUND','预算或支出申请不存在。',404);
            $b=S::one('SELECT * FROM fund_budgets WHERE id=? AND project_id=?'.$lock,[$bid,$p['id']]);if(!$b)self::fail('NOT_FOUND','预算不存在。',404);
            $old=$id===null?null:S::one('SELECT * FROM fund_expenses WHERE id=? AND budget_id=?'.$lock,[$id,$bid]);
            if($id!==null&&(!$old||($u['role']==='researcher'&&(int)$old['applicant_id']!==(int)$u['id'])))self::fail('NOT_FOUND','支出申请不存在。',404);
            if($old&&!E::editable($old['status']))self::conflict('仅草稿或退回申请可操作。');
            if($op==='delete'){
                if(S::one('SELECT id FROM approval_records WHERE expense_id=?'.$lock,[$id]))self::conflict('存在审批历史，不可删除。');
                S::delete('fund_expenses',$id);S::log('删除科研支出草稿',(string)$id);$db->commit();ApiResponse::success(['deleted'=>true]);return;
            }
            if(!E::projectOpen($p['status']))self::conflict('仅已批准或执行中的项目可登记或提交支出。');
            $applicant=$old?(int)$old['applicant_id']:B::integer($in['applicantId']??$u['id'],1,'applicantId');
            if(array_key_exists('budgetId',$in)&&B::integer($in['budgetId'],1,'budgetId')!==$bid)self::conflict('不可转移预算。');
            if(array_key_exists('applicantId',$in)&&B::integer($in['applicantId'],1,'applicantId')!==$applicant)self::conflict('不可变更申请人。');
            $a=S::one('SELECT id,department_id FROM users WHERE id=? AND active=1'.$lock,[$applicant]);
            if(!$a||(int)$a['department_id']!==(int)$p['department_id']||($u['role']==='researcher'&&$applicant!==(int)$u['id']))self::fail('FORBIDDEN','申请人不在授权范围。',403);
            $amount=B::integer($in['amountCents']??($old['amount_cents']??null),1,'amountCents');
            $desc=E::description($in['description']??($old['description']??null));
            $status=$old['status']??'draft';$requested=$op==='submit'?'submitted':($in['status']??$status);
            if(!in_array($requested,[$status,'submitted'],true))self::conflict('状态只能通过审批流程变更。');
            if($requested==='submitted'){
                $received=$spent=$pending=0;
                foreach(S::all('SELECT amount_cents FROM fund_allocations WHERE budget_id=?'.$lock,[$bid]) as $r)$received=E::add($received,$r['amount_cents']);
                foreach(S::all("SELECT amount_cents,status FROM fund_expenses WHERE budget_id=? AND status IN ('approved','submitted')".$lock,[$bid]) as $r){if($r['status']==='approved')$spent=E::add($spent,$r['amount_cents']);else $pending=E::add($pending,$r['amount_cents']);}
                if($amount>E::available(B::integer($b['amount_cents'],0,'amountCents'),$received,$spent,$pending))self::conflict('可申请余额不足。');
                if($id!==null&&S::one("SELECT id FROM approval_records WHERE expense_id=? AND decision='pending'".$lock,[$id]))self::conflict('已有待处理审批。');
                $reviewer=S::one("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.code='secretary' AND u.department_id=? AND u.id<>? ORDER BY u.id LIMIT 1".$lock,[$p['department_id'],$applicant]);
                if(!$reviewer)self::conflict('所属院系没有可用科研秘书。');
            }
            $data=['amount_cents'=>$amount,'description'=>$desc,'status'=>$requested];
            if($id===null)$id=S::insert('fund_expenses',$data+['budget_id'=>$bid,'applicant_id'=>$applicant]);else S::update('fund_expenses',$data,$id);
            if($requested==='submitted'){
                S::insert('approval_records',['expense_id'=>$id,'reviewer_id'=>$reviewer['id'],'stage'=>'经费审批','decision'=>'pending','comment'=>'','created_at'=>date('Y-m-d H:i:s')]);
                S::insert('notifications',['user_id'=>$reviewer['id'],'body'=>'收到新的科研经费支出申请：'.$id,'created_at'=>date('Y-m-d H:i:s')]);
            }
            S::log($requested==='submitted'?'提交科研支出审核':'保存科研支出',(string)$id);$db->commit();
        }catch(\DomainException $e){self::fail('VALIDATION_ERROR','支出字段无效：'.$e->getMessage(),422);}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        FundsController::expenseShow((string)$id);
    }
    public static function store(): void {self::write(null,'store');}
    public static function update(string $id): void {self::write($id,'update');}
    public static function submit(string $id): void {self::write($id,'submit');}
    public static function destroy(string $id): void {self::write($id,'delete');}
}
