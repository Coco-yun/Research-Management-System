<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/AchievementManagement.php';
use App\Core\AchievementManagement as M;
$n=0;
function check(bool $ok,string $label): void { global $n; if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);} ++$n; }
function rejects(callable $fn,string $label): void { try{$fn();}catch(DomainException $e){check($e->getCode()===422,$label);return;}check(false,$label); }
$valid=['title'=>' 科研成果 ','type'=>'paper','ownerId'=>'3','departmentId'=>1];
check(M::fields($valid,true)===['title'=>'科研成果','type'=>'paper','owner_id'=>3,'department_id'=>1],'valid create');
foreach (M::TYPES as $t) check(M::fields(['type'=>$t],false)===['type'=>$t],'type '.$t);
foreach (['title','type','ownerId','departmentId'] as $f){$v=$valid;unset($v[$f]);rejects(fn()=>M::fields($v,true),'missing '.$f);}
foreach (['','   ',"\u{3000}",[],false,"\xff",str_repeat('研',256)] as $v) rejects(fn()=>M::fields(['title'=>$v],false),'invalid title');
foreach (['other','PAPER',[],null] as $v) rejects(fn()=>M::fields(['type'=>$v],false),'invalid type');
foreach ([0,-1,'0','1.5',true,1.5,[],null,'99999999999999999999999999'] as $v) rejects(fn()=>M::id($v,'ownerId'),'invalid id');
foreach ([null,'','2028-02-29','2026-12-07'] as $v) check(M::date($v)===($v===''?null:$v),'valid date');
foreach (['2026-02-29','2026-13-01','2026-1-01','0000-01-01',[],false] as $v) rejects(fn()=>M::date($v),'invalid date');
check(M::ids([3,'4',2],'authorIds')===[3,4,2],'ordered ids');
check(M::ids([],'projectIds')===[],'clear projects');
foreach ([[3,'3'],[0],['bad'],['id'=>3],null,range(1,101)] as $v) rejects(fn()=>M::ids($v,'authorIds'),'invalid relation list');
check(M::fields(['description'=>''],false)===['description'=>null],'empty description');
check(M::fields(['publicationDate'=>''],false)===['publication_date'=>null],'clear date');
check(M::fields(['status'=>'submitted'],false)===[],'status handled by controller');
rejects(fn()=>M::fields(['description'=>str_repeat('研',16001)],false),'description limit');
echo "PASS: $n achievement field and relation-input validation checks\n";
