<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/BudgetPolicy.php';
use App\Core\BudgetPolicy as P;
$n=0; function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Check '.($n+1).' failed');++$n;}
function reject(callable $f):void{try{$f();}catch(DomainException $e){check(true);return;}check(false);}
foreach([0,1,100,'0','100',P::MAX_CENTS] as $v)check(P::integer($v,0,'amount')===(int)$v);
foreach([-1,1.5,true,false,null,[], '1.5','01','-1','1e3',' 1',P::MAX_CENTS+1] as $v)reject(fn()=>P::integer($v,0,'amount'));
reject(fn()=>P::integer(0,1,'id'));
foreach(['Equipment','设备费',str_repeat('中',100)] as $v)check(P::category($v)===$v);
foreach(['','  ',str_repeat('中',101),"a\nb",12,null] as $v)reject(fn()=>P::category($v));
foreach(['admin','secretary','researcher','other'] as $r)foreach(['draft','approved','active','closing','closed','archived','submitted','returned'] as $s)check(P::canWrite($r,$s)===(in_array($r,['admin','secretary'],true)&&in_array($s,['approved','active'],true)));
check(P::minimum(100,20,30)===100);check(P::minimum(40,20,30)===50);check(P::minimum(0,0,0)===0);reject(fn()=>P::minimum(0,-1,0));reject(fn()=>P::minimum(0,P::MAX_CENTS,1));
$r=file_get_contents(dirname(__DIR__).'/routes/api.php');foreach(['GET /api/v1/funds/budgets/{id}','POST /api/v1/funds/budgets','PATCH /api/v1/funds/budgets/{id}'] as $key)check(substr_count($r,"'$key'")===1);
echo "PASS: $n budget policy and route text checks\n";
