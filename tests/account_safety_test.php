<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/AccountSafety.php';
use App\Core\AccountSafety as A;
$n=0;function check(bool $v):void{global $n;if(!$v)throw new RuntimeException('check '.($n+1));++$n;}
foreach([true,1,'1'] as $v)check(A::active($v)===1);
foreach([false,0,'0'] as $v)check(A::active($v)===0);
foreach(['false',null,[],2] as $v){try{A::active($v);check(false);}catch(DomainException $e){check(true);}}
check(A::text(' abc ','name')==='abc');
foreach(['',[],str_repeat('a',101),"a\0b"] as $v){try{A::text($v,'name');check(false);}catch(DomainException $e){check(true);}}
check(A::pagination('2','20')===[2,20]);check(A::pagination([],[])===[1,10]);check(A::pagination('999999999999999999999','99999999999999999999')===[1000000000,1000]);check(A::pagination(0,0)===[1,1]);
echo "PASS: $n account validation and pagination checks\n";
