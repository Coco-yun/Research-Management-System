<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiResponse,Auth,Database,Scope,ApiSupport as S,FundBalances,ProjectLifecycle,ExpenseApproval};
final class DashboardController {
    private const APPROVAL_FROM = ' FROM approval_records ar LEFT JOIN projects p ON p.id=ar.project_id LEFT JOIN achievements ach ON ach.id=ar.achievement_id LEFT JOIN fund_expenses fe ON fe.id=ar.expense_id LEFT JOIN fund_budgets fb ON fb.id=fe.budget_id LEFT JOIN projects ep ON ep.id=fb.project_id';
    private static function count(string $sql,array $args=[]): int {return (int)S::one($sql,$args)['n'];}
    public function show(): void {
        $u=S::user(); $permissions=Auth::permissions($u['role']);
        $can=static fn(string $p):bool=>in_array($p,$permissions,true);
        if(!$can('dashboard.view'))ApiResponse::error('FORBIDDEN','当前账号无权查看工作台数据。',403);
        $uid=(int)$u['id']; [$scope,$args]=Scope::clause($u,'owner_id','department_id');
        $counts=['projects'=>0,'achievements'=>0]; $statuses=[];$recent=[];$decisions=[];
        $achievementStats=null;$funds=null;$approvalStats=null;$notifications=null;$todos=null;
        if($can('projects.view')){
            $counts['projects']=self::count("SELECT COUNT(*) AS n FROM projects WHERE $scope",$args);
            $statuses=S::all("SELECT status,COUNT(*) AS total FROM projects WHERE $scope GROUP BY status",$args);
            [$ps,$pa]=Scope::clause($u,'p.owner_id','p.department_id');
            $recent=S::all("SELECT p.id,p.code,p.name,p.status,p.created_at AS createdAt,u.real_name AS ownerName FROM projects p JOIN users u ON u.id=p.owner_id WHERE $ps ORDER BY p.created_at DESC,p.id DESC LIMIT 3",$pa);
        }
        if($can('achievements.view')){
            $rows=S::all("SELECT type,status,COUNT(*) AS total FROM achievements WHERE $scope GROUP BY type,status",$args);
            $achievementStats=AchievementReportsController::summarize($rows);$counts['achievements']=$achievementStats['total'];
        }
        if($can('funds.view')){
            [$fs,$fa]=Scope::clause($u,'p.owner_id','p.department_id');
            try{$funds=FundBalances::summarize(S::all(FundBalances::SELECT." WHERE ($fs)",$fa));}
            catch(\DomainException $e){$funds=['error'=>'STATE_CONFLICT'];}
        }
        if($can('approvals.view')){
            [$as,$aa]=Scope::approval($u);
            $decisions=S::all('SELECT ar.decision,COUNT(*) AS total'.self::APPROVAL_FROM." WHERE ($as) GROUP BY ar.decision",$aa);
            $pending=self::count('SELECT COUNT(*) AS n'.self::APPROVAL_FROM." WHERE ($as) AND ar.decision='pending'",$aa);
            $mine=self::count('SELECT COUNT(*) AS n'.self::APPROVAL_FROM." WHERE ($as) AND ar.decision='pending' AND (p.owner_id=? OR ach.owner_id=? OR fe.applicant_id=?)",[...$aa,$uid,$uid,$uid]);
            $assigned=$can('approvals.decide')?self::count('SELECT COUNT(*) AS n'.self::APPROVAL_FROM." WHERE ($as) AND ar.decision='pending' AND ar.reviewer_id=?",[...$aa,$uid]):0;
            $approvalStats=['visiblePending'=>$pending,'assignedPending'=>$assigned,'myPendingApplications'=>$mine];
        }
        if($can('notifications.view')){
            $r=S::one('SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END),0) AS unread FROM notifications WHERE user_id=?',[$uid]);
            $notifications=['total'=>(int)$r['total'],'unread'=>(int)$r['unread']];
        }
        if($can('todos.manage')){
            $today=date('Y-m-d');
            $r=S::one('SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN done=1 THEN 1 ELSE 0 END),0) AS completed,COALESCE(SUM(CASE WHEN done=0 AND date=? THEN 1 ELSE 0 END),0) AS today_pending,COALESCE(SUM(CASE WHEN done=0 AND date<? THEN 1 ELSE 0 END),0) AS overdue FROM todos WHERE user_id=?',[$today,$today,$uid]);
            $todos=['date'=>$today,'total'=>(int)$r['total'],'completed'=>(int)$r['completed'],'todayPending'=>(int)$r['today_pending'],'overdue'=>(int)$r['overdue']];
        }
        ApiResponse::success(['counts'=>$counts,'scope'=>$u['role'],'projectStatuses'=>$statuses,'approvalDecisions'=>$decisions,'recentProjects'=>$recent,'achievementStatistics'=>$achievementStats,'funds'=>$funds,'approvalStatistics'=>$approvalStats,'notificationStatistics'=>$notifications,'todoStatistics'=>$todos]);
    }
}
