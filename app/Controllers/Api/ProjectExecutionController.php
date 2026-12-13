<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiRequest;
use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Database;
use App\Core\ProjectExecution as Rules;
use App\Core\Scope;

final class ProjectExecutionController
{
    private static function id(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ((!is_string($value) && !is_int($value)) || $id === false) throw new \DomainException('无效编号。',422);
        return $id;
    }

    private static function fail(string $message, int $status = 409): never
    { throw new \DomainException($message,$status); }

    private static function mutate(string $id, string $operation, callable $fn): void
    {
        $user = S::writeUser();
        $input = ApiRequest::json();
        $db = Database::connect();
        try {
            $pid = self::id($id);
            $db->beginTransaction();
            [$scope,$args] = Scope::clause($user,'owner_id','department_id');
            $lock = $db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
            $p = S::one("SELECT * FROM projects WHERE id=? AND ($scope)".$lock,[$pid,...$args]);
            if (!$p) self::fail('项目不存在或无访问权限。',404);
            if (!Rules::allowed($user,$p,$operation)) self::fail('当前项目状态不允许此操作。');
            $result = $fn($db,$p,$user,$input);
            S::log('项目执行管理', $operation.'/project/'.$pid.'/'.json_encode($result,JSON_UNESCAPED_UNICODE));
            $db->commit();
        } catch (\DomainException $e) {
            if ($db->inTransaction()) $db->rollBack();
            ApiResponse::error(match($e->getCode()){404=>'NOT_FOUND',403=>'FORBIDDEN',422=>'VALIDATION_ERROR',default=>'STATE_CONFLICT'},$e->getMessage(),$e->getCode());
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        ApiResponse::success($result);
    }

    public static function start(string $id): void
    {
        self::mutate($id,'start',static function($db,$p) {
            S::update('projects',['status'=>'active'],(int)$p['id']);
            return ['id'=>(int)$p['id'],'status'=>'active'];
        });
    }

    public static function addMember(string $id): void
    {
        self::mutate($id,'member',static function($db,$p,$u,$in) {
            $uid = self::id($in['userId']??null);
            $role = Rules::memberRole($in['memberRole']??null);
            if ($uid === (int)$p['owner_id']) self::fail('项目负责人无需重复添加。');
            $target = S::one("SELECT u.department_id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.active=1 AND r.code='researcher'",[$uid]);
            if (!$target) self::fail('仅可添加启用中的科研人员。',422);
            if ($u['role']!=='admin' && (int)$target['department_id']!==(int)$p['department_id']) self::fail('跨院系新增成员需由管理员操作。',403);
            if (S::one('SELECT user_id FROM project_members WHERE project_id=? AND user_id=?',[$p['id'],$uid])) self::fail('成员已经存在。');
            $db->prepare('INSERT INTO project_members(project_id,user_id,member_role) VALUES(?,?,?)')->execute([$p['id'],$uid,$role]);
            return ['userId'=>$uid,'memberRole'=>$role];
        });
    }

    public static function updateMember(string $id,string $memberId): void
    {
        self::mutate($id,'member',static function($db,$p,$u,$in) use($memberId) {
            $uid = self::id($memberId); $role = Rules::memberRole($in['memberRole']??null);
            self::memberTarget($p,$u,$uid);
            $db->prepare('UPDATE project_members SET member_role=? WHERE project_id=? AND user_id=?')->execute([$role,$p['id'],$uid]);
            return ['userId'=>$uid,'memberRole'=>$role];
        });
    }

    private static function memberTarget(array $p,array $u,int $uid): void
    {
        if ($uid===(int)$p['owner_id']) self::fail('不能修改或删除项目负责人。');
        $row=S::one('SELECT u.department_id,pm.member_role FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? AND pm.user_id=?',[$p['id'],$uid]);
        if (!$row) self::fail('成员不存在。',404);
        if ($row['member_role']==='负责人') self::fail('历史负责人记录需要单独核对。');
        if ($u['role']!=='admin' && (int)$row['department_id']!==(int)$p['department_id']) self::fail('跨院系成员需由管理员处理。',403);
    }

    public static function removeMember(string $id,string $memberId): void
    {
        self::mutate($id,'member',static function($db,$p,$u) use($memberId) {
            $uid=self::id($memberId); self::memberTarget($p,$u,$uid);
            $db->prepare('DELETE FROM project_members WHERE project_id=? AND user_id=?')->execute([$p['id'],$uid]);
            return ['userId'=>$uid,'deleted'=>true];
        });
    }

    public static function addProgress(string $id): void
    {
        self::mutate($id,'progress',static function($db,$p,$u,$in) {
            $percent=Rules::percent($in['percent']??null);
            $content=Rules::text($in['content']??null,4000);
            $last=S::one('SELECT percent FROM project_progress WHERE project_id=? ORDER BY id DESC LIMIT 1',[$p['id']]);
            if ($last && $percent < (int)$last['percent']) self::fail('进度不得低于最近一次记录。');
            $pid=S::insert('project_progress',['project_id'=>$p['id'],'author_id'=>$u['id'],'content'=>$content,'percent'=>$percent,'created_at'=>date('Y-m-d H:i:s')]);
            return ['id'=>$pid,'percent'=>$percent];
        });
    }

    public static function addMilestone(string $id): void
    {
        self::mutate($id,'milestone',static function($db,$p,$u,$in) {
            $name=Rules::text($in['name']??null,255); $date=Rules::date($in['dueDate']??null);
            $mid=S::insert('project_milestones',['project_id'=>$p['id'],'name'=>$name,'due_date'=>$date,'status'=>'pending']);
            return ['id'=>$mid,'status'=>'pending'];
        });
    }

    public static function updateMilestone(string $id,string $milestoneId): void
    {
        self::mutate($id,'milestone',static function($db,$p,$u,$in) use($milestoneId) {
            $mid=self::id($milestoneId);
            $row=S::one('SELECT * FROM project_milestones WHERE id=? AND project_id=?',[$mid,$p['id']]);
            if (!$row) self::fail('里程碑不存在。',404);
            if ($row['status']!=='pending') self::fail('仅待完成里程碑可编辑。');
            $data=[];
            if (array_key_exists('name',$in)) $data['name']=Rules::text($in['name'],255);
            if (array_key_exists('dueDate',$in)) $data['due_date']=Rules::date($in['dueDate']);
            if (array_key_exists('status',$in)) {
                if (!in_array($in['status'],['pending','done'],true)) self::fail('里程碑状态无效。',422);
                $data['status']=$in['status'];
            }
            if (!$data) self::fail('没有可更新字段。',422);
            S::update('project_milestones',$data,$mid);
            return ['id'=>$mid,'status'=>$data['status']??$row['status']];
        });
    }

    public static function removeMilestone(string $id,string $milestoneId): void
    {
        self::mutate($id,'milestone',static function($db,$p) use($milestoneId) {
            $mid=self::id($milestoneId);
            $row=S::one('SELECT status FROM project_milestones WHERE id=? AND project_id=?',[$mid,$p['id']]);
            if (!$row) self::fail('里程碑不存在。',404);
            if ($row['status']!=='pending') self::fail('已完成里程碑不能删除。');
            S::delete('project_milestones',$mid);
            return ['id'=>$mid,'deleted'=>true];
        });
    }
}
