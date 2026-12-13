<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Controllers\Api\AchievementReportsController as C;
$count=0;
function check(bool $ok,string $label): void { global $count; if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);} ++$count; }
$r=C::summarize([]);
check($r['total']===0,'empty total');
check(count($r['byType'])===4,'all categories');
check(array_sum(array_column($r['byStatus'],'total'))===0,'empty statuses');
$r=C::summarize([['type'=>'paper','status'=>'approved','total'=>'2'],['type'=>'paper','status'=>'draft','total'=>1],['type'=>'legacy','status'=>'legacy','total'=>3]]);
check($r['total']===6,'total');
check(array_column($r['byType'],'total','type')['paper']===3,'type aggregate');
check(array_column($r['byType'],'total','type')['legacy']===3,'legacy type preserved');
check(array_column($r['byStatus'],'total','status')['approved']===2,'approved');
check(array_column($r['byStatus'],'total','status')['submitted']===0,'zero status');
check(array_column($r['byStatus'],'total','status')['legacy']===3,'legacy status');
check(array_sum(array_column($r['byType'],'total'))===$r['total'],'type reconciliation');
check(array_sum(array_column($r['byStatus'],'total'))===$r['total'],'status reconciliation');
$routes=require ROOT.'/routes/api.php';
foreach (['GET /api/v1/achievement-categories'=>'categories','GET /api/v1/achievement-statistics'=>'statistics'] as $route=>$method) check(($routes[$route]??null)===[C::class,$method] && is_callable($routes[$route]),'route '.$method);
echo "PASS: $count achievement report aggregation and route checks\n";
