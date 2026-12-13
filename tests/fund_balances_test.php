<?php
declare(strict_types=1);
use App\Core\{BudgetPolicy,ExpensePolicy,FundBalances as F};
foreach(['BudgetPolicy','ExpensePolicy','FundBalances'] as $f)require dirname(__DIR__).'/app/Core/'.$f.'.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);++$n;}
function row($b,$a,$s,$p):array{return ['budget_cents'=>$b,'received_cents'=>$a,'spent_cents'=>$s,'pending_cents'=>$p];}
function summary(...$r):array{return F::summarize($r);}
$x=summary(row(50000000,'50000000','0','1250000'),row(20000000,'10000000','800000','0'),row(80000000,'0','0','0'));
foreach(['budgetCents'=>150000000,'receivedCents'=>60000000,'spentCents'=>800000,'pendingCents'=>1250000,'balanceCents'=>59200000,'availableCents'=>57950000,'deficitCents'=>0,'overReceivedCents'=>0,'anomalyCount'=>0] as $k=>$v)check($x[$k]===$v,$k);
foreach(summary() as $k=>$v)check($v===0,'empty '.$k);
$before=summary(row(100,100,20,30));$approved=summary(row(100,100,50,0));$returned=summary(row(100,100,20,0));
check($before['availableCents']===50,'reserved');check($approved['availableCents']===50,'approval no double debit');check($returned['availableCents']===80,'return releases');check($approved['balanceCents']===50,'book balance');
$x=summary(row(100,200,10,0),row(100,20,30,20));check($x['availableCents']===90,'no cross budget netting');check($x['deficitCents']===30,'deficit');check($x['overReceivedCents']===100,'over receipt');check($x['anomalyCount']===2,'anomalies');
check(summary(row(100,0,0,0))['availableCents']===0,'no receipts');check(summary(row(100,100,100,0))['availableCents']===0,'fully spent');
foreach([row(-1,0,0,0),row(1,'1.5',0,0),row(1,0,-1,0),row(1,0,0,1.5),row(1,0,0,null)] as $r){$bad=false;try{summary($r);}catch(DomainException $e){$bad=true;}check($bad,'invalid amount');}
$max=BudgetPolicy::MAX_CENTS;check(summary(row($max,$max,0,0))['availableCents']===$max,'max safe');$bad=false;try{summary(row($max,0,0,0),row(1,0,0,0));}catch(DomainException $e){$bad=true;}check($bad,'total overflow');
// Test actual SQL with a private in-memory database when PDO SQLite is available.
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
 $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $db->exec("CREATE TABLE projects(id INTEGER PRIMARY KEY,owner_id INTEGER,department_id INTEGER);CREATE TABLE fund_budgets(id INTEGER PRIMARY KEY,project_id INTEGER,amount_cents INTEGER);CREATE TABLE fund_allocations(budget_id INTEGER,amount_cents INTEGER);CREATE TABLE fund_expenses(budget_id INTEGER,amount_cents INTEGER,status TEXT);INSERT INTO projects VALUES(1,3,1),(2,4,2);INSERT INTO fund_budgets VALUES(1,1,100),(2,2,200);INSERT INTO fund_allocations VALUES(1,30),(1,40),(2,200);INSERT INTO fund_expenses VALUES(1,10,'approved'),(1,20,'submitted'),(1,90,'draft'),(1,90,'returned');");
 $stmt=$db->prepare(F::SELECT.' WHERE p.owner_id=?');$stmt->execute([3]);$x=F::summarize($stmt->fetchAll(PDO::FETCH_ASSOC));check($x['receivedCents']===70,'SQL no multiplied receipts');check($x['spentCents']===10,'SQL approved');check($x['pendingCents']===20,'SQL pending');check($x['availableCents']===40,'SQL scoped available');check($x['budgetCents']===100,'SQL scope');
 echo "PASS: $n fund balance checks (including 5 SQLite SQL checks)\n";
}else{echo "PASS: $n fund balance policy checks; SQLite SQL checks skipped (driver unavailable)\n";}
