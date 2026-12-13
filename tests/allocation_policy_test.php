<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/BudgetPolicy.php';require dirname(__DIR__).'/app/Core/AllocationPolicy.php';
use App\Core\{AllocationPolicy as A,BudgetPolicy as B};
$n=0;function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Check '.($n+1).' failed');++$n;}
function reject(callable $f):void{try{$f();}catch(DomainException $e){check(true);return;}check(false);}
foreach(['2024-02-29','2026-12-08','1000-01-01','9999-12-31'] as $v)check(A::date($v)===$v);
foreach(['2025-02-29','2026-04-31','2026-1-01','0000-01-01','2026-13-01','',null,42,[]] as $v)reject(fn()=>A::date($v));
foreach([null,'','  '] as $v)check(A::note($v)===null);check(A::note(' 到账 ') === '到账');check(A::note(str_repeat('中',4000))===str_repeat('中',4000));
foreach([str_repeat('中',4001),"a\0b",12,[],"\xff"] as $v)reject(fn()=>A::note($v));
foreach([[100,0,100,true],[100,99,1,true],[100,99,2,false],[100,100,1,false],[100,101,1,false],[0,0,1,false],[100,0,0,false],[100,0,-1,false],[B::MAX_CENTS,B::MAX_CENTS-1,1,true]] as [$b,$r,$a,$ok])check(A::canReceive($b,$r,$a)===$ok);
check(A::remaining(100,50)===50);check(A::remaining(100,101)===0);reject(fn()=>A::remaining(-1,0));reject(fn()=>A::remaining(0,-1));reject(fn()=>A::remaining(B::MAX_CENTS+1,0));
$r=file_get_contents(dirname(__DIR__).'/routes/api.php');foreach(['GET /api/v1/funds/allocations','GET /api/v1/funds/allocations/{id}','POST /api/v1/funds/allocations','POST /api/v1/funds/budgets'] as $key)check(substr_count($r,"'$key'")===1);
echo "PASS: $n allocation policy and route text checks\n";
