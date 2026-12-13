<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/BudgetPolicy.php';
require dirname(__DIR__).'/app/Core/ExpensePolicy.php';
use App\Core\ExpensePolicy as E;
use App\Core\BudgetPolicy as B;
$n=0;
function check(bool $ok): void {global $n;if(!$ok)throw new RuntimeException('Failed check '.($n+1));++$n;}
function invalid(callable $f): void {try{$f();}catch(DomainException $e){check(true);return;}check(false);}
foreach(['draft','returned','submitted','approved','unknown'] as $s)check(E::editable($s)===in_array($s,['draft','returned'],true));
foreach(['draft','returned','submitted','approved','active','closing','closed','archived'] as $s)check(E::projectOpen($s)===in_array($s,['approved','active'],true));
foreach([null,1,[], '', '   ',"a\0b",str_repeat('字',4001)] as $s)invalid(fn()=>E::description($s));
check(E::description('  测试  ')==='测试');
foreach([[100,80,20,30,30],[100,0,0,0,0],[100,200,20,30,50],[100,80,60,30,-10],[50000000,50000000,0,1250000,48750000],[20000000,10000000,800000,0,9200000]] as [$b,$r,$s,$p,$v])check(E::available($b,$r,$s,$p)===$v);
invalid(fn()=>E::available(-1,0,0,0));invalid(fn()=>E::available(B::MAX_CENTS+1,0,0,0));
check(E::add(100,'20')===120);invalid(fn()=>E::add(B::MAX_CENTS,1));invalid(fn()=>E::add(0,0));invalid(fn()=>E::add(0,1.5));
$r=file_get_contents(dirname(__DIR__).'/routes/api.php');foreach(['POST /api/v1/funds/expenses','PATCH /api/v1/funds/expenses/{id}','POST /api/v1/funds/expenses/{id}/submit','DELETE /api/v1/funds/expenses/{id}'] as $k)check(str_contains($r,"'$k'"));
echo "PASS: $n expense policy and route text checks\n";
