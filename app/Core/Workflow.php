<?php
declare(strict_types=1);
namespace App\Core;
final class Workflow {
    private static function lock(): string { return Database::connect()->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''; }
    private static function fail(string $message): void { $db=Database::connect(); if($db->inTransaction()) $db->rollBack(); ApiResponse::error('STATE_CONFLICT',$message,409); }
    private static function reviewer(string $role,int $dept,int $exclude): ?array {
        return ApiSupport::one('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.code=? AND u.id<>?'.($role==='secretary'?' AND u.department_id=?':'').' ORDER BY u.id LIMIT 1'.self::lock(), $role==='secretary'?[$role,$exclude,$dept]:[$role,$exclude]);
    }
    private static function notify(int $id,string $body): void { ApiSupport::insert('notifications',['user_id'=>$id,'body'=>$body,'created_at'=>date('Y-m-d H:i:s')]); }
    public static function submit(string $table,int $id,array $user): void {
        if(!in_array($table,['projects','achievements'],true)) throw new \InvalidArgumentException('Unsupported workflow target');
        $db=Database::connect(); $ownTransaction=!$db->inTransaction();
        if($ownTransaction) $db->beginTransaction();
        try {
            [$scope,$args]=Scope::clause($user,'owner_id','department_id');
            $row=ApiSupport::one("SELECT * FROM $table WHERE id=? AND ($scope)".self::lock(),[$id,...$args]);
            if(!$row || !in_array($row['status'],['draft','returned'],true)) self::fail('仅授权范围内的草稿或退回记录可提交。');
            $col=$table==='projects'?'project_id':'achievement_id';
            if(ApiSupport::one("SELECT id FROM approval_records WHERE $col=? AND decision='pending'".self::lock(),[$id])) self::fail('已有待处理审批。');
            $reviewer=self::reviewer('secretary',(int)$row['department_id'],(int)$row['owner_id']);
            if(!$reviewer) self::fail('所属院系没有可用科研秘书，请联系管理员。');
            ApiSupport::update($table,['status'=>'submitted'],$id);
            ApiSupport::insert('approval_records',[$col=>$id,'reviewer_id'=>$reviewer['id'],'stage'=>$table==='projects'?'院系初审':'成果审核','decision'=>'pending','comment'=>'','created_at'=>date('Y-m-d H:i:s')]);
            self::notify((int)$reviewer['id'],'收到新的科研审核申请：'.($row['name']??$row['title']));
            ApiSupport::log('提交科研审核',"$table/$id"); if($ownTransaction) $db->commit();
        } catch(\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    public static function decide(int $id,array $user,string $decision,string $comment): void {
        if(!in_array($decision,['approved','returned'],true) || ($decision==='returned' && trim($comment)==='')) ApiResponse::error('VALIDATION_ERROR','请选择通过或退回，退回必须填写意见。',422);
        if(!in_array($user['role'],['admin','secretary'],true)) ApiResponse::error('FORBIDDEN','无审批权限。',403);
        // Expense workflow uses the same lock order as budget and expense writers.
        $hint=ApiSupport::one('SELECT project_id,achievement_id,expense_id FROM approval_records WHERE id=?',[$id]);
        if($hint && $hint['expense_id']!==null) { ExpenseApproval::decide($id,$user,$decision,$comment); return; }
        $db=Database::connect(); $db->beginTransaction();
        try {
            // Match the submission/lifecycle lock order: target first, approval second.
            if(!$hint || ($hint['project_id']===null && $hint['achievement_id']===null)) self::fail('审批不存在或目标无效。');
            $table=$hint['project_id']!==null?'projects':'achievements';
            $col=$table==='projects'?'project_id':'achievement_id';
            $target=(int)$hint[$col];
            $row=ApiSupport::one("SELECT * FROM $table WHERE id=?".self::lock(),[$target]);
            $ar=ApiSupport::one("SELECT * FROM approval_records WHERE id=? AND $col=?".self::lock(),[$id,$target]);
            if(!$row || !$ar || $ar['expense_id']!==null || (int)$ar['reviewer_id']!==(int)$user['id'] || $ar['decision']!=='pending') self::fail('审批不存在、未分配给你或已处理。');
            if($table==='projects' && in_array($ar['stage'],[ProjectLifecycle::MID,ProjectLifecycle::CLOSE],true)) {
                if(!$row || !ProjectLifecycle::canReview($user,$row,$ar)) self::fail('项目状态或审核权限不符合要求。');
                if($decision==='approved' && $ar['stage']===ProjectLifecycle::CLOSE) {
                    try { ProjectFundGate::verify($target); } catch(\DomainException $e) { self::fail($e->getMessage()); }
                    $last=ApiSupport::one('SELECT percent FROM project_progress WHERE project_id=? ORDER BY id DESC LIMIT 1',[$target]);
                    $remaining=ApiSupport::one("SELECT COUNT(*) AS n FROM project_milestones WHERE project_id=? AND status<>'done'",[$target]);
                    if(!ProjectLifecycle::readyToClose($last?(int)$last['percent']:null,(int)$remaining['n'])) self::fail('结项条件已变化。');
                }
                if(!preg_match('//u',$comment) || preg_match_all('/./us',$comment)>4000) self::fail('审核意见格式错误或过长。');
                $saved=(string)$ar['comment']."\n审核意见：".$comment;
                $stmt=$db->prepare("UPDATE approval_records SET decision=?,comment=? WHERE id=? AND decision='pending'");
                $stmt->execute([$decision,$saved,$id]);
                if($stmt->rowCount()!==1) self::fail('审批已处理。');
                ApiSupport::update('projects',['status'=>ProjectLifecycle::nextStatus($ar['stage'],$decision)],$target);
                self::notify((int)$row['owner_id'],$row['name'].'：'.$ar['stage'].($decision==='approved'?'通过':'退回'));
                ApiSupport::log('处理项目生命周期审批',(string)$id); $db->commit(); return;
            }
            if(!$row || $row['status']!=='submitted' || (int)$row['owner_id']===(int)$user['id']) self::fail('业务状态不符或不能审批自己的申请。');
            $initial=$table==='projects' && $ar['stage']==='院系初审';
            $final=$table==='projects' && $ar['stage']==='管理员终审';
            $achievement=$table==='achievements' && $ar['stage']==='成果审核';
            if(!(($initial||$achievement) && $user['role']==='secretary' && (int)$row['department_id']===(int)$user['department_id']) && !($final && $user['role']==='admin')) self::fail('审批阶段与角色不匹配。');
            $next=null;
            if($initial && $decision==='approved') { $next=self::reviewer('admin',(int)$row['department_id'],(int)$row['owner_id']); if(!$next) self::fail('没有可用终审管理员。'); }
            $stmt=$db->prepare("UPDATE approval_records SET decision=?,comment=? WHERE id=? AND decision='pending'"); $stmt->execute([$decision,$comment,$id]);
            if($stmt->rowCount()!==1) self::fail('审批已处理。');
            if($next) { ApiSupport::insert('approval_records',['project_id'=>$target,'reviewer_id'=>$next['id'],'stage'=>'管理员终审','decision'=>'pending','comment'=>'','created_at'=>date('Y-m-d H:i:s')]); self::notify((int)$next['id'],'项目等待终审：'.$row['name']); }
            else ApiSupport::update($table,['status'=>$decision],$target);
            self::notify((int)$row['owner_id'],($row['name']??$row['title']).'：'.$ar['stage'].($decision==='approved'?'通过':'退回').' '.$comment);
            ApiSupport::log('处理审批',(string)$id); $db->commit();
        } catch(\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
