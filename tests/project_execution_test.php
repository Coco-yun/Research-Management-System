<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\ProjectExecution as R;
use App\Controllers\Api\ProjectExecutionController as C;
$count=0;
function check(bool $condition,string $label): void { global $count; if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);} $count++; }
function rejects(callable $fn,string $label): void { try{$fn();}catch(DomainException $e){check($e->getCode()===422,$label);return;}check(false,$label); }
$p=['owner_id'=>3,'department_id'=>1,'status'=>'active'];
$admin=['id'=>1,'role'=>'admin','department_id'=>2];
$sec=['id'=>2,'role'=>'secretary','department_id'=>1];
$otherSec=['id'=>6,'role'=>'secretary','department_id'=>2];
$owner=['id'=>3,'role'=>'researcher','department_id'=>1];
$other=['id'=>4,'role'=>'researcher','department_id'=>2];
foreach(['member','progress','milestone'] as $op){
    foreach([$admin,$sec,$owner] as $u) check(R::allowed($u,$p,$op),$op.' authorized '.$u['role']);
    foreach([$otherSec,$other,['id'=>0,'role'=>'admin'],['id'=>9,'role'=>'unknown']] as $u) check(!R::allowed($u,$p,$op),$op.' unauthorized');
    foreach(['submitted','closing','archived'] as $status) check(!R::allowed($admin,array_replace($p,['status'=>$status]),$op),$op.' locked '.$status);
}
check(R::allowed($owner,array_replace($p,['status'=>'draft']),'member'),'draft members');
check(!R::allowed($owner,array_replace($p,['status'=>'draft']),'progress'),'draft progress forbidden');
check(R::allowed($owner,array_replace($p,['status'=>'approved']),'start'),'approved start');
check(!R::allowed($owner,$p,'start'),'cannot start twice');
check(!R::allowed($other,array_replace($p,['status'=>'approved']),'start'),'other cannot start');
foreach([0,100,65] as $value) check(R::percent($value)===$value,'percent '.$value);
foreach([-1,101,'50',5.5,null,true] as $value) rejects(fn()=>R::percent($value),'invalid percent');
check(R::date('2028-02-29')==='2028-02-29','valid leap date');
check(R::date(null)===null,'optional date');
foreach(['2026-02-29','2026-13-01','2026-1-1','0000-01-01',[]] as $value) rejects(fn()=>R::date($value),'invalid date');
check(R::text(' 科研 ',2)==='科研','unicode length');
foreach(['', '   ', '科研项目', [], "\xff"] as $value) rejects(fn()=>R::text($value,2),'invalid text');
check(R::memberRole('参与人')==='参与人','existing member role');
rejects(fn()=>R::memberRole('负责人'),'owner role protected');
$routes=require ROOT.'/routes/api.php';
$expected=['POST /api/v1/projects/{id}/start'=>'start','POST /api/v1/projects/{id}/members'=>'addMember','PATCH /api/v1/projects/{id}/members/{memberId}'=>'updateMember','DELETE /api/v1/projects/{id}/members/{memberId}'=>'removeMember','POST /api/v1/projects/{id}/progress'=>'addProgress','POST /api/v1/projects/{id}/milestones'=>'addMilestone','PATCH /api/v1/projects/{id}/milestones/{milestoneId}'=>'updateMilestone','DELETE /api/v1/projects/{id}/milestones/{milestoneId}'=>'removeMilestone'];
foreach($expected as $route=>$method) check(($routes[$route]??null)===[C::class,$method] && is_callable($routes[$route]),'route '.$method);
foreach(['members','progress','milestones'] as $suffix) check(is_callable($routes['GET /api/v1/projects/{id}/'.$suffix]??null),'existing GET '.$suffix);
echo "PASS: $count project execution policy, validation and route checks\n";
