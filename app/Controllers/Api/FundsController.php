<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;

final class FundsController
{
    public static function summary(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'p.owner_id','p.department_id');
        try {
            $rows=S::all(\App\Core\FundBalances::SELECT . " WHERE ($scope)", $params);
            ApiResponse::success(\App\Core\FundBalances::summarize($rows));
        } catch (\DomainException $e) {
            ApiResponse::error('STATE_CONFLICT','经费汇总金额异常，请联系管理员。',409);
        }
    }

    public static function budgets(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'p.owner_id','p.department_id');
        S::paginate(S::all(
            "SELECT fb.id, fb.project_id AS projectId, p.name AS projectName,
             fb.category, fb.amount_cents AS amountCents
             FROM fund_budgets fb JOIN projects p ON p.id = fb.project_id WHERE $scope ORDER BY fb.id", $params
        ));
    }

    public static function allocations(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'p.owner_id','p.department_id');
        S::paginate(S::all(
            "SELECT fa.id, fa.budget_id AS budgetId, fa.amount_cents AS amountCents,
             fa.received_date AS receivedDate, fa.note
             FROM fund_allocations fa JOIN fund_budgets fb ON fb.id=fa.budget_id JOIN projects p ON p.id=fb.project_id WHERE $scope ORDER BY fa.id", $params
        ));
    }

    public static function expenses(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'fe.applicant_id','p.department_id');
        $where = [$scope];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(fe.description LIKE ? OR p.name LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        if (S::query('status', '') !== '') {
            $where[] = 'fe.status = ?';
            $params[] = S::query('status');
        }
        S::paginate(S::all(
            "SELECT fe.id, fe.budget_id AS budgetId, fb.project_id AS projectId, p.name AS projectName,
             fb.category, fe.applicant_id AS applicantId, u.real_name AS applicantName,
             fe.amount_cents AS amountCents, fe.status, fe.description, fe.created_at AS createdAt
             FROM fund_expenses fe
             JOIN fund_budgets fb ON fb.id = fe.budget_id
             JOIN projects p ON p.id = fb.project_id
             JOIN users u ON u.id = fe.applicant_id
             WHERE " . implode(' AND ', $where) . ' ORDER BY fe.id DESC',
            $params
        ));
    }

    public static function expenseShow(string $id): void
    {
        [$scope,$params] = Scope::clause(S::user(),'fe.applicant_id','p.department_id');
        $row = S::one(
            "SELECT fe.id, fe.budget_id AS budgetId, fb.project_id AS projectId, p.name AS projectName,
             fb.category, fe.applicant_id AS applicantId, u.real_name AS applicantName,
             fe.amount_cents AS amountCents, fe.status, fe.description, fe.created_at AS createdAt
             FROM fund_expenses fe
             JOIN fund_budgets fb ON fb.id = fe.budget_id
             JOIN projects p ON p.id = fb.project_id
             JOIN users u ON u.id = fe.applicant_id
             WHERE fe.id = ? AND ($scope)",
            [(int)$id,...$params]
        );
        if (!$row) S::notFound('支出申请不存在');
        ApiResponse::success($row);
    }
}
