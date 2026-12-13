<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
$db=Database::connect();
echo 'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
$sql="SELECT b.id,b.project_id,b.category,b.amount_cents AS budget_cents,COALESCE(a.received,0) AS received_cents,COALESCE(e.spent,0) AS spent_cents,COALESCE(e.pending,0) AS pending_cents FROM fund_budgets b LEFT JOIN (SELECT budget_id,SUM(amount_cents) received FROM fund_allocations GROUP BY budget_id) a ON a.budget_id=b.id LEFT JOIN (SELECT budget_id,SUM(CASE WHEN status='approved' THEN amount_cents ELSE 0 END) spent,SUM(CASE WHEN status='submitted' THEN amount_cents ELSE 0 END) pending FROM fund_expenses GROUP BY budget_id) e ON e.budget_id=b.id ORDER BY b.id";
$rows=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);echo 'Budgets: '.count($rows).PHP_EOL;
foreach($rows as $r){$used=(int)$r['spent_cents']+(int)$r['pending_cents'];$r['available_cents']=min((int)$r['budget_cents'],(int)$r['received_cents'])-$used;$r['over_budget_or_received']=$r['available_cents']<0||(int)$r['received_cents']>(int)$r['budget_cents'];echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;}
foreach(['Expense status counts'=>"SELECT status,COUNT(*) total,SUM(amount_cents) amount_cents FROM fund_expenses GROUP BY status",'Pending expense review details'=>"SELECT ar.id,ar.expense_id,ar.reviewer_id,ar.stage,fe.status,fe.amount_cents,fe.applicant_id,p.department_id,u.department_id reviewer_department,r.code reviewer_role,u.active reviewer_active FROM approval_records ar JOIN fund_expenses fe ON fe.id=ar.expense_id JOIN fund_budgets b ON b.id=fe.budget_id JOIN projects p ON p.id=b.project_id JOIN users u ON u.id=ar.reviewer_id JOIN roles r ON r.id=u.role_id WHERE ar.decision='pending'",'Submitted expenses without exactly one pending review'=>"SELECT fe.id FROM fund_expenses fe WHERE fe.status='submitted' AND (SELECT COUNT(*) FROM approval_records ar WHERE ar.expense_id=fe.id AND ar.decision='pending')<>1"] as $label=>$q){$rs=$db->query($q)->fetchAll(PDO::FETCH_ASSOC);echo PHP_EOL.$label.': '.count($rs).PHP_EOL;foreach($rs as $r)echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;}
echo 'Read-only audit finished. No data modified.'.PHP_EOL;
