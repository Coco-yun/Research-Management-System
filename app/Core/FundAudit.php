<?php
declare(strict_types=1);
namespace App\Core;
final class FundAudit {
 public const QUERIES = [
        'Pending expense reviews (informational)' => "SELECT id,expense_id,reviewer_id FROM approval_records WHERE expense_id IS NOT NULL AND decision='pending'",
        'Submitted expenses without exactly one pending review' => "SELECT fe.id FROM fund_expenses fe WHERE fe.status='submitted' AND (SELECT COUNT(*) FROM approval_records ar WHERE ar.expense_id=fe.id AND ar.decision='pending')<>1",
        'Invalid pending expense reviews' => "SELECT ar.id,fe.id AS expense_id,ar.reviewer_id FROM approval_records ar JOIN fund_expenses fe ON fe.id=ar.expense_id JOIN fund_budgets b ON b.id=fe.budget_id JOIN projects p ON p.id=b.project_id JOIN users u ON u.id=ar.reviewer_id JOIN roles r ON r.id=u.role_id WHERE ar.decision='pending' AND (fe.status<>'submitted' OR ar.stage<>'经费审批' OR r.code<>'secretary' OR u.active<>1 OR u.department_id<>p.department_id OR u.id=fe.applicant_id)",
        'Pending expenses blocked from approval by project or applicant' => "SELECT fe.id,p.status AS project_status,u.department_id AS applicant_department,p.department_id FROM fund_expenses fe JOIN fund_budgets b ON b.id=fe.budget_id JOIN projects p ON p.id=b.project_id JOIN users u ON u.id=fe.applicant_id WHERE fe.status='submitted' AND (p.status NOT IN ('approved','active') OR u.department_id<>p.department_id)",
        'Unknown expense statuses' => "SELECT id,status FROM fund_expenses WHERE status NOT IN ('draft','submitted','returned','approved')",
        'Invalid monetary rows' => "SELECT 'budget' AS kind,id FROM fund_budgets WHERE amount_cents<0 UNION ALL SELECT 'allocation',id FROM fund_allocations WHERE amount_cents<=0 UNION ALL SELECT 'expense',id FROM fund_expenses WHERE amount_cents<=0",
        'Budget funding anomalies' => "SELECT x.* FROM (SELECT b.id,b.amount_cents AS budget_cents,COALESCE(a.received,0) AS received_cents,COALESCE(e.used_cents,0) AS used_cents FROM fund_budgets b LEFT JOIN (SELECT budget_id,SUM(amount_cents) AS received FROM fund_allocations GROUP BY budget_id) a ON a.budget_id=b.id LEFT JOIN (SELECT budget_id,SUM(amount_cents) AS used_cents FROM fund_expenses WHERE status IN ('submitted','approved') GROUP BY budget_id) e ON e.budget_id=b.id) x WHERE x.received_cents>x.budget_cents OR x.used_cents>x.budget_cents OR x.used_cents>x.received_cents",
        'Completed expenses without matching review (historical informational)' => "SELECT fe.id,fe.status FROM fund_expenses fe WHERE fe.status IN ('approved','returned') AND NOT EXISTS (SELECT 1 FROM approval_records ar WHERE ar.expense_id=fe.id AND ar.decision=fe.status AND ar.stage='经费审批')",
 ];
}
