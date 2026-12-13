<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/PermissionPlan.php';
use App\Core\PermissionPlan as P;
$n=0;function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Check failed: '.($n+1));++$n;}
check(count(P::missing([]))===12);
check(P::missing(P::ADD)===[]);
check(!in_array('funds.budgets.manage',P::ADD['researcher'],true));
check(!in_array('funds.allocations.manage',P::ADD['researcher'],true));
check(!in_array('admin.manage',P::ADD['researcher'],true));
check(!in_array('approvals.decide',P::ADD['researcher'],true));
check(count(P::missing(['admin'=>P::ADD['admin']]))===9);
check(count(P::missing(['researcher'=>['projects.edit']]))===11);
check(count(array_unique(array_merge(...array_values(P::ADD))))===8);
check(P::missing(P::ADD+['custom'=>['other']])===[]);
echo "PASS: $n permission plan checks\n";
