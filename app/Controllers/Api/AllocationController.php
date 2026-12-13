<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiResponse,ApiRequest,ApiSupport as S,Scope,Database,BudgetPolicy as B,AllocationPolicy as A};
final class AllocationController {
    private const SELECT='SELECT fa.id,fa.budget_id AS budgetId,fa.amount_cents AS amountCents,fa.received_date AS receivedDate,fa.note FROM fund_allocations fa JOIN fund_budgets fb ON fb.id=fa.budget_id JOIN projects p ON p.id=fb.project_id';
    private static function fail(string $code,string $message,int $status): never {
        $db=Database::connect();if($db->inTransaction())$db->rollBack();ApiResponse::error($code,$message,$status);exit;
    }
    public static function show(string $id): void {
        $u=S::user();[$scope,$args]=Scope::clause($u,'p.owner_id','p.department_id');
        try{$n=B::integer($id,1,'id');}catch(\DomainException $e){self::fail('VALIDATION_ERROR','到账编号无效。',422);}
        $row=S::one(self::SELECT." WHERE fa.id=? AND ($scope)",[$n,...$args]);
        if(!$row)S::notFound('到账记录不存在');ApiResponse::success($row);
    }
    public static function store(): void {
        $u=S::writeUser();if(!in_array($u['role'],['admin','secretary'],true))self::fail('FORBIDDEN','仅管理员或科研秘书可登记到账。',403);
        $in=ApiRequest::json();$db=Database::connect();
        try {
            $bid=B::integer($in['budgetId']??null,1,'budgetId');$amount=B::integer($in['amountCents']??null,1,'amountCents');
            $date=A::date($in['receivedDate']??null);$note=A::note($in['note']??null);
            $hasBody=array_key_exists('requestId',$in);$hasHeader=array_key_exists('HTTP_IDEMPOTENCY_KEY',$_SERVER);
            $bodyKey=$hasBody?$in['requestId']:null;$headerKey=$hasHeader?$_SERVER['HTTP_IDEMPOTENCY_KEY']:null;
            if($hasBody&&$hasHeader&&$bodyKey!==$headerKey)throw new \DomainException('requestId');
            $key=$hasHeader?$headerKey:$bodyKey;$keyHash=null;$payloadHash=null;
            if($hasBody||$hasHeader){if(!is_string($key)||!preg_match('/^[A-Za-z0-9._:-]{1,128}$/D',$key))throw new \DomainException('requestId');$keyHash=hash('sha256',$key);$payloadHash=hash('sha256',json_encode([$amount,$date,$note],JSON_THROW_ON_ERROR));}
            $db->beginTransaction();$lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            // Same lock order as BudgetController: project, budget, child rows.
            $old=S::one('SELECT project_id FROM fund_budgets WHERE id=?',[$bid]);if(!$old)self::fail('NOT_FOUND','预算不存在。',404);
            $pid=(int)$old['project_id'];[$scope,$args]=Scope::clause($u,'owner_id','department_id');
            $p=S::one("SELECT id,status FROM projects WHERE id=? AND ($scope)".$lock,[$pid,...$args]);if(!$p)self::fail('NOT_FOUND','预算不存在。',404);
            $b=S::one('SELECT amount_cents FROM fund_budgets WHERE id=? AND project_id=?'.$lock,[$bid,$pid]);if(!$b)self::fail('NOT_FOUND','预算不存在。',404);
            if($keyHash!==null){$existing=S::one('SELECT payload_hash,allocation_id FROM fund_allocation_requests WHERE user_id=? AND budget_id=? AND key_hash=?'.$lock,[(int)$u['id'],$bid,$keyHash]);
                if($existing){if(!hash_equals($existing['payload_hash'],$payloadHash))self::fail('STATE_CONFLICT','请求编号已用于不同的到账内容。',409);$id=(int)$existing['allocation_id'];$db->commit();self::show((string)$id);return;}}
            if(!B::canWrite($u['role'],$p['status']))self::fail('STATE_CONFLICT','仅已批准或执行中的项目可登记到账。',409);
            $budget=B::integer($b['amount_cents'],0,'amountCents');$received=0;
            foreach(S::all('SELECT amount_cents FROM fund_allocations WHERE budget_id=?'.$lock,[$bid]) as $r){$n=B::integer($r['amount_cents'],1,'amountCents');if($n>B::MAX_CENTS-$received)throw new \DomainException('amountCents');$received+=$n;}
            if(!A::canReceive($budget,$received,$amount))self::fail('STATE_CONFLICT','累计到账金额不能超过预算。',409);
            $id=S::insert('fund_allocations',['budget_id'=>$bid,'amount_cents'=>$amount,'received_date'=>$date,'note'=>$note]);
            if($keyHash!==null)$db->prepare('INSERT INTO fund_allocation_requests(user_id,budget_id,key_hash,payload_hash,allocation_id) VALUES(?,?,?,?,?)')->execute([(int)$u['id'],$bid,$keyHash,$payloadHash,$id]);
            S::log('登记科研经费到账',(string)$id);$db->commit();
        }catch(\DomainException $e){self::fail('VALIDATION_ERROR','到账字段无效：'.$e->getMessage(),422);}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        self::show((string)$id);
    }
}
