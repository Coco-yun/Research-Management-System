<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiRequest,ApiResponse,ApiSupport as S,Database,Scope,ProjectLifecycle as L,ProjectExecution as Rules};

final class ProjectLifecycleController
{
    private static function mutate(string $id,string $operation): void
    {
        $u=S::writeUser(); $in=ApiRequest::json();
        $pid=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($pid===false) ApiResponse::error('VALIDATION_ERROR','无效项目编号。',422);
        $db=Database::connect();
        try {
            $db->beginTransaction();
            [$scope,$args]=Scope::clause($u,'owner_id','department_id');
            $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $p=S::one("SELECT * FROM projects WHERE id=? AND ($scope)".$lock,[$pid,...$args]);
            if(!$p) throw new \DomainException('项目不存在或无访问权限。',404);
            $archive=$operation==='archive'; $reopen=$operation==='reopen-legacy';
            if(!($archive?L::canArchive($u,$p):($reopen?L::canReopenLegacy($u,$p):L::canSubmit($u,$p,$operation)))) throw new \DomainException('当前角色或项目状态不允许该操作。',409);
            if(S::one("SELECT id FROM approval_records WHERE project_id=? AND decision='pending'",[$pid])) throw new \DomainException('项目已有待处理审批。',409);
            if($reopen){
                $reason=Rules::text($in['reason']??null,4000);
                if(S::one("SELECT id FROM approval_records WHERE project_id=? AND stage='结项验收' AND decision='approved'",[$pid])) throw new \DomainException('已有通过的结项记录，请人工核对。',409);
                S::update('projects',['status'=>'active'],$pid);
                S::log('恢复历史结项项目',$pid.': '.$reason);
                $result=['id'=>$pid,'status'=>'active'];
            } elseif($archive){
                S::update('projects',['status'=>'archived'],$pid);
                $result=['id'=>$pid,'status'=>'archived'];
            } else {
                $report=Rules::text($in['report']??null,4000);
                if($operation===L::CLOSE){
                    \App\Core\ProjectFundGate::verify($pid);
                    $last=S::one('SELECT percent FROM project_progress WHERE project_id=? ORDER BY id DESC LIMIT 1',[$pid]);
                    $remaining=S::one("SELECT COUNT(*) AS n FROM project_milestones WHERE project_id=? AND status<>'done'",[$pid]);
                    if(!L::readyToClose($last?(int)$last['percent']:null,(int)$remaining['n'])) throw new \DomainException('结项要求最近进度为100%且全部里程碑完成。',409);
                }
                $role=$operation===L::MID?'secretary':'admin';
                $reviewer=S::one('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.code=? AND u.id<>?'.($role==='secretary'?' AND u.department_id=?':'').' ORDER BY u.id LIMIT 1',$role==='secretary'?[$role,$u['id'],$p['department_id']]:[$role,$u['id']]);
                if(!$reviewer) throw new \DomainException('没有符合条件的审核人。',409);
                $aid=S::insert('approval_records',['project_id'=>$pid,'reviewer_id'=>$reviewer['id'],'stage'=>$operation,'decision'=>'pending','comment'=>'申请报告：'.$report,'created_at'=>date('Y-m-d H:i:s')]);
                if($operation===L::CLOSE) S::update('projects',['status'=>'closing'],$pid);
                S::insert('notifications',['user_id'=>$reviewer['id'],'body'=>$p['name'].'：收到'.$operation.'申请','created_at'=>date('Y-m-d H:i:s')]);
                $result=['id'=>$pid,'approvalId'=>$aid,'status'=>$operation===L::CLOSE?'closing':'active'];
            }
            S::log('项目生命周期',$operation.'/project/'.$pid); $db->commit();
        } catch(\DomainException $e){
            if($db->inTransaction()) $db->rollBack();
            ApiResponse::error(match($e->getCode()){404=>'NOT_FOUND',422=>'VALIDATION_ERROR',default=>'STATE_CONFLICT'},$e->getMessage(),$e->getCode());
        } catch(\Throwable $e){if($db->inTransaction()) $db->rollBack();throw $e;}
        ApiResponse::success($result);
    }
    public static function midterm(string $id): void {self::mutate($id,L::MID);}
    public static function close(string $id): void {self::mutate($id,L::CLOSE);}
    public static function archive(string $id): void {self::mutate($id,'archive');}
    public static function reopenLegacy(string $id): void {self::mutate($id,'reopen-legacy');}
    public static function history(string $id): void
    {
        Scope::record('projects',(int)$id,S::user());
        ApiResponse::success(S::all('SELECT a.id,a.stage,a.decision,a.comment,a.reviewer_id AS reviewerId,u.real_name AS reviewerName,a.created_at AS createdAt FROM approval_records a JOIN users u ON u.id=a.reviewer_id WHERE a.project_id=? ORDER BY a.id',[(int)$id]));
    }
}
