<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\Scope;
$cases = [
    ['admin',1,1,['1=1',[]]],
    ['secretary',2,4,['department_id = ?',[4]]],
    ['researcher',3,2,['owner_id = ?',[3]]],
    ['unknown',0,0,['1=0',[]]],
    ['secretary',2,0,['1=0',[]]],
    ['researcher',0,2,['1=0',[]]],
];
foreach ($cases as [$role,$id,$department,$expected]) {
    $actual=Scope::clause(['role'=>$role,'id'=>$id,'department_id'=>$department],'owner_id','department_id');
    if($actual!==$expected){fwrite(STDERR,"FAIL $role\n");exit(1);}
}
echo "PASS: ".count($cases)." scope rule cases\n";
