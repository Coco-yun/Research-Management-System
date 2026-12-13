<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiResponse,ApiRequest,ApiSupport as S,Scope,Database,BudgetPolicy as P};
final class BudgetController {
    private const SELECT = 'SELECT fb.id,fb.project_id AS projectId,p.name AS projectName,fb.category,fb.amount_cents AS amountCents FROM fund_budgets fb JOIN projects p ON p.id=fb.project_id';
    private static function fail(string $code,string $message,int $status): never {
        $db=Database::connect(); if($db->inTransaction())$db->rollBack(); ApiResponse::error($code,$message,$status); exit;
    }
    private static function id(mixed $v): int { return P::integer($v,1,'id'); }
    public static function show(string $id): void {
        $u=S::user(); [$scope,$args]=Scope::clause($u,'p.owner_id','p.department_id');
        try {$n=self::id($id);}catch(\DomainException $e){self::fail('VALIDATION_ERROR','预算编号无效。',422);}
        $row=S::one(self::SELECT." WHERE fb.id=? AND ($scope)",[$n,...$args]);
        if(!$row) S::notFound('预算不存在');
        ApiResponse::success($row);
    }
    private static function write(?string $id): void {
        $u=S::writeUser();
        if(!in_array($u['role'],['admin','secretary'],true))self::fail('FORBIDDEN','仅管理员或科研秘书可管理预算。',403);
        $in=ApiRequest::json(); $db=Database::connect();
        try {
            $bid=$id===null?null:self::id($id);
            $db->beginTransaction();
            $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            [$scope,$args]=Scope::clause($u,'owner_id','department_id');
            if($bid===null){$pid=P::integer($in['projectId']??null,1,'projectId');}
            else {
                // Resolve immutable project ID before taking locks, then re-read budget under lock.
                $old=S::one('SELECT project_id FROM fund_budgets WHERE id=?',[$bid]);
                if(!$old)self::fail('NOT_FOUND','预算不存在。',404);
                $pid=(int)$old['project_id'];
            }
            $project=S::one("SELECT id,status FROM projects WHERE id=? AND ($scope)".$lock,[$pid,...$args]);
            if(!$project)self::fail('NOT_FOUND','项目不存在或不在授权范围。',404);
            if(!P::canWrite($u['role'],$project['status']))self::fail('STATE_CONFLICT','仅已批准或执行中的项目可管理预算。',409);
            if($bid===null){
                $category=P::category($in['category']??null); $amount=P::integer($in['amountCents']??null,0,'amountCents');
                if(S::one('SELECT id FROM fund_budgets WHERE project_id=? AND category=?'.$lock,[$pid,$category]))self::fail('STATE_CONFLICT','该项目已存在相同预算类别。',409);
                $bid=S::insert('fund_budgets',['project_id'=>$pid,'category'=>$category,'amount_cents'=>$amount]);
                S::log('登记科研预算',(string)$bid);
            }else{
                $old=S::one('SELECT * FROM fund_budgets WHERE id=? AND project_id=?'.$lock,[$bid,$pid]);
                if(!$old)self::fail('NOT_FOUND','预算不存在。',404);
                if(array_key_exists('projectId',$in)&&P::integer($in['projectId'],1,'projectId')!==$pid)self::fail('STATE_CONFLICT','预算不可转移项目。',409);
                if(array_key_exists('category',$in)&&P::category($in['category'])!==$old['category'])self::fail('STATE_CONFLICT','预算类别不可变更。',409);
                $amount=P::integer($in['amountCents']??null,0,'amountCents');
                // Current locking reads avoid a stale MySQL repeatable-read snapshot.
                $received=0;$spent=0;$pending=0;
                foreach(S::all('SELECT amount_cents FROM fund_allocations WHERE budget_id=?'.$lock,[$bid]) as $r){$received+=P::integer($r['amount_cents'],1,'amountCents'); if($received>P::MAX_CENTS)throw new \DomainException('amountCents');}
                foreach(S::all("SELECT amount_cents,status FROM fund_expenses WHERE budget_id=? AND status IN ('approved','submitted')".$lock,[$bid]) as $r){$n=P::integer($r['amount_cents'],1,'amountCents'); if($r['status']==='approved')$spent+=$n;else $pending+=$n;if(max($spent,$pending)>P::MAX_CENTS)throw new \DomainException('amountCents');}
                if($amount<P::minimum($received,$spent,$pending))self::fail('STATE_CONFLICT','预算不得低于已到账或已批准与待审核支出合计。',409);
                S::update('fund_budgets',['amount_cents'=>$amount],$bid); S::log('调整科研预算',(string)$bid);
            }
            $db->commit();
        }catch(\DomainException $e){self::fail('VALIDATION_ERROR','预算字段无效：'.$e->getMessage(),422);}
        catch(\PDOException $e){if($db->inTransaction())$db->rollBack();if(str_starts_with((string)$e->getCode(),'23'))self::fail('STATE_CONFLICT','预算类别重复或关联记录冲突。',409);throw $e;}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        self::show((string)$bid);
    }
    public static function store(): void {self::write(null);}
    public static function update(string $id): void {self::write($id);}
}
