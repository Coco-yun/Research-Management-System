<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/FundAudit.php';
use App\Core\FundAudit;
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "BLOCKED: pdo_sqlite required\n"; exit(2); }
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec(file_get_contents(dirname(__DIR__).'/database/sqlite/schema.sql'));
$db->exec('PRAGMA foreign_keys=OFF');
$db->exec(<<<'SQL'
INSERT INTO "approval_records" VALUES(1,NULL,NULL,1,1,'经费审批','pending',NULL,'2026-12-08 07:55:25');
INSERT INTO "departments" VALUES(1,'A');
INSERT INTO "departments" VALUES(2,'B');
INSERT INTO "fund_allocations" VALUES(1,1,800,'2026-01-01',NULL);
INSERT INTO "fund_budgets" VALUES(1,1,'equipment',1000);
INSERT INTO "fund_expenses" VALUES(1,1,2,500,'submitted',NULL,'2026-12-08 07:55:25');
INSERT INTO "projects" VALUES(1,'P','P',2,1,'active',NULL,NULL,NULL,'2026-12-08 07:55:25');
INSERT INTO "roles" VALUES(1,'secretary','S');
INSERT INTO "roles" VALUES(2,'researcher','R');
INSERT INTO "users" VALUES(1,'s','x','S',1,1,1);
INSERT INTO "users" VALUES(2,'r','x','R',2,1,1);
INSERT INTO "users" VALUES(3,'s2','x','S2',1,2,1);
SQL);
$db->exec('PRAGMA foreign_keys=ON');
$count=0; $queries=array_values(FundAudit::QUERIES);
function expectRows(PDO $db,string $sql,int $n): void { global $count; if(count($db->query($sql)->fetchAll())!==$n) throw new RuntimeException('Unexpected audit result: '.$sql); ++$count; }
foreach($queries as $i=>$q)expectRows($db,$q,$i===0?1:0);
foreach([["UPDATE approval_records SET reviewer_id=3",2],["UPDATE fund_expenses SET amount_cents=900",6],["UPDATE projects SET status='closed'",3],["UPDATE approval_records SET decision='returned'",1]] as [$sql,$i]) { $db->exec('SAVEPOINT t'); $db->exec($sql); expectRows($db,$queries[$i],1); $db->exec('ROLLBACK TO t'); $db->exec('RELEASE t'); }
echo "PASS: $count isolated fund audit SQL checks\n";
