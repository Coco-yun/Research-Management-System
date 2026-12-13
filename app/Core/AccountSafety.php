<?php
declare(strict_types=1);
namespace App\Core;
use App\Core\ApiSupport as S;
final class AccountSafety {
    public static function text(mixed $v,string $field): string {
        if(!is_string($v)||!preg_match('//u',$v))throw new \DomainException($field.' 格式无效。',422);
        $v=trim($v); if(preg_match('/^\s*$/u',$v)||preg_match('/[\x00-\x1f\x7f]/',$v)||preg_match_all('/./us',$v)>100)throw new \DomainException($field.' 格式无效。',422);
        return $v;
    }
    public static function active(mixed $v): int {
        if(in_array($v,[true,1,'1'],true))return 1;
        if(in_array($v,[false,0,'0'],true))return 0;
        throw new \DomainException('启用状态无效。',422);
    }
    public static function pagination(mixed $p,mixed $s): array {
        $parse=static function($v,$default,$max){if(!is_int($v)&&(!is_string($v)||!preg_match('/^[0-9]+$/D',$v)))return $default;return max(1,min($max,(int)$v));};
        return [$parse($p,1,1000000000),$parse($s,10,1000)];
    }
    public static function fields(array $in,bool $create): array {
        $out=[];
        foreach(['username'=>'username','realName'=>'real_name'] as $k=>$col){if(array_key_exists($k,$in)||$create)$out[$col]=self::text($in[$k]??null,$k);}
        if(array_key_exists('role',$in)||$create){$role=$in['role']??null;if(!in_array($role,['admin','secretary','researcher'],true))throw new \DomainException('角色无效。',422);$r=S::one('SELECT id FROM roles WHERE code=?',[$role]);if(!$r)throw new \DomainException('角色不存在。',422);$out['role_id']=(int)$r['id'];}
        if(array_key_exists('departmentId',$in)||$create){$v=$in['departmentId']??($create?1:null);if((!is_int($v)&&!is_string($v))||!RouteAccess::validId((string)$v)||!S::one('SELECT id FROM departments WHERE id=?',[$v]))throw new \DomainException('院系无效。',422);$out['department_id']=(int)$v;}
        if(array_key_exists('active',$in))$out['active']=self::active($in['active']);
        return $out;
    }
    public static function target(int $id,string $lock): array {
        $row=S::one('SELECT u.*,r.code AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?'.$lock,[$id]);if(!$row)throw new \DomainException('用户不存在。',404);return $row;
    }
    public static function protect(array $actor,array $old,array $data,bool $delete,string $lock): void {
        $id=(int)$old['id']; $dept=(int)$old['department_id']; $role=(int)$old['role_id'];
        $move=isset($data['department_id'])&&$data['department_id']!==$dept;
        $change=isset($data['role_id'])&&$data['role_id']!==$role;
        $disable=isset($data['active'])&&$data['active']===0;
        if(!($move||$change||$disable||$delete))return;
        if($id===(int)$actor['id'])throw new \DomainException('不能停用、删除或变更当前管理员角色及院系。',403);
        if(S::one("SELECT id FROM approval_records WHERE reviewer_id=? AND decision='pending'".$lock,[$id]))throw new \DomainException('存在待处理审批，不能变更账号权限或院系。',409);
        if($move||$change){foreach(['projects'=>'owner_id','achievements'=>'owner_id','fund_expenses'=>'applicant_id'] as $t=>$c)if(S::one("SELECT id FROM $t WHERE $c=?".$lock,[$id]))throw new \DomainException('存在业务归属记录，需先进行人工核对。',409);}
        if((int)$old['active']===1 && in_array($old['role'],['admin','secretary'],true) && ($change||$disable||$delete||($move&&$old['role']==='secretary'))){
            $sql='SELECT id FROM users WHERE role_id=? AND active=1 AND id<>?';$args=[$role,$id];if($old['role']==='secretary'){$sql.=' AND department_id=?';$args[]=$dept;}
            if(!S::one($sql.$lock,$args))throw new \DomainException('不能移除最后一名有效管理员或院系科研秘书。',409);
        }
    }
    public static function mutate(array $actor,callable $fn,mixed &$result): void {
        $db=Database::connect();$lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        try{$db->beginTransaction();
            // Serialize account changes using a stable role row; recheck caller under lock.
            if(!S::one("SELECT id FROM roles WHERE code='admin'".$lock))throw new \DomainException('管理员角色不存在。',409);
            $fresh=self::target((int)$actor['id'],$lock);if($fresh['role']!=='admin'||(int)$fresh['active']!==1||!Auth::can($actor,'admin.manage'))throw new \DomainException('管理员权限已变化。',403);
            $result=$fn($db,$lock);$db->commit();
        }catch(\DomainException $e){if($db->inTransaction())$db->rollBack();ApiResponse::error(match($e->getCode()){403=>'FORBIDDEN',404=>'NOT_FOUND',422=>'VALIDATION_ERROR',default=>'STATE_CONFLICT'},$e->getMessage(),$e->getCode());}
        catch(\PDOException $e){if($db->inTransaction())$db->rollBack();if(str_starts_with((string)$e->getCode(),'23'))ApiResponse::error('STATE_CONFLICT','账号重复或业务记录仍被引用。',409);throw $e;}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
