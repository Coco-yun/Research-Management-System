<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\ProjectLifecycle as L;
use App\Controllers\Api\ProjectLifecycleController as C;
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);} $n++;}
$p=['owner_id'=>3,'department_id'=>2,'status'=>'active'];
$owner=['id'=>3,'role'=>'researcher','department_id'=>2];
$other=['id'=>4,'role'=>'researcher','department_id'=>2];
$sec=['id'=>5,'role'=>'secretary','department_id'=>2];
$foreign=['id'=>6,'role'=>'secretary','department_id'=>1];
$admin=['id'=>1,'role'=>'admin','department_id'=>1];
foreach([L::MID,L::CLOSE] as $stage){
 check(L::canSubmit($owner,$p,$stage),'owner submits');
 foreach([$other,$sec,$foreign,$admin] as $u) check(!L::canSubmit($u,$p,$stage),'non-owner denied');
 foreach(['draft','submitted','approved','closing','closed','archived','returned'] as $status) check(!L::canSubmit($owner,array_replace($p,['status'=>$status]),$stage),'wrong state '.$status);
}
$a=['reviewer_id'=>5,'stage'=>L::MID,'decision'=>'pending'];
check(L::canReview($sec,$p,$a),'mid secretary');
foreach([$owner,$other,$admin,$foreign] as $u) check(!L::canReview($u,$p,$a),'unassigned reviewer');
check(!L::canReview($foreign,$p,array_replace($a,['reviewer_id'=>6])),'foreign department');
check(!L::canReview(array_replace($sec,['id'=>3]),$p,array_replace($a,['reviewer_id'=>3])),'self review');
check(!L::canReview($sec,$p,array_replace($a,['decision'=>'approved'])),'repeat review');
$c=array_replace($p,['status'=>'closing']);$a=['reviewer_id'=>1,'stage'=>L::CLOSE,'decision'=>'pending'];
check(L::canReview($admin,$c,$a),'admin close');
check(!L::canReview($admin,$p,$a),'wrong status');
check(!L::canReview($sec,$c,array_replace($a,['reviewer_id'=>5])),'wrong role');
check(L::nextStatus(L::MID,'approved')==='active','mid pass');
check(L::nextStatus(L::MID,'returned')==='active','mid return');
check(L::nextStatus(L::CLOSE,'approved')==='closed','close pass');
check(L::nextStatus(L::CLOSE,'returned')==='active','close return');
check(L::readyToClose(100,0),'ready');foreach([[null,0],[99,0],[100,1],[101,0]] as [$v,$m]) check(!L::readyToClose($v,$m),'not ready');
check(L::canArchive($admin,array_replace($p,['status'=>'closed'])),'archive');
check(!L::canArchive($owner,array_replace($p,['status'=>'closed'])),'owner cannot archive');
check(!L::canArchive($admin,$c),'cannot archive closing');
check(L::canReopenLegacy($admin,$c),'legacy recovery');
check(!L::canReopenLegacy($owner,$c),'owner cannot recover');
check(!L::canReopenLegacy($admin,$p),'active cannot recover');
$routes=require dirname(__DIR__).'/routes/api.php';
foreach(['POST midterm'=>'midterm','POST close'=>'close','POST archive'=>'archive','POST reopen-legacy'=>'reopenLegacy','GET review-history'=>'history'] as $key=>$handler){[$method,$suffix]=explode(' ',$key);check(($routes[$method.' /api/v1/projects/{id}/'.$suffix]??null)===[C::class,$handler] && is_callable([C::class,$handler]),'route '.$suffix);}
echo "PASS: $n lifecycle policy and route checks\n";
