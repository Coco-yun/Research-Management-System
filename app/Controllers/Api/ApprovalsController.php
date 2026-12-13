<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;
use App\Core\Workflow;

final class ApprovalsController
{
    private const SELECT = "SELECT ar.id,
        CASE WHEN ar.project_id IS NOT NULL THEN 'project'
             WHEN ar.achievement_id IS NOT NULL THEN 'achievement'
             ELSE 'expense' END AS targetType,
        COALESCE(ar.project_id, ar.achievement_id, ar.expense_id) AS targetId,
        COALESCE(p.name, ach.title, fe.description) AS targetTitle,
        COALESCE(owner.real_name, applicant.real_name) AS subjectName,
        ar.stage, ar.decision, ar.comment,
        ar.reviewer_id AS reviewerId, reviewer.real_name AS reviewerName,
        ar.created_at AS createdAt
        FROM approval_records ar
        LEFT JOIN projects p ON p.id = ar.project_id
        LEFT JOIN achievements ach ON ach.id = ar.achievement_id
        LEFT JOIN fund_expenses fe ON fe.id = ar.expense_id
        LEFT JOIN fund_budgets fb ON fb.id=fe.budget_id
        LEFT JOIN projects ep ON ep.id=fb.project_id
        LEFT JOIN users owner ON owner.id = COALESCE(p.owner_id, ach.owner_id)
        LEFT JOIN users applicant ON applicant.id = fe.applicant_id
        LEFT JOIN users reviewer ON reviewer.id = ar.reviewer_id";

    public static function index(): void
    {
        [$scope,$params]=Scope::approval(S::user());
        $where=[$scope];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(COALESCE(p.name, ach.title, fe.description) LIKE ? OR COALESCE(owner.real_name, applicant.real_name) LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        if (S::query('decision', '') !== '') {
            $where[] = 'ar.decision = ?';
            $params[] = S::query('decision');
        }
        S::paginate(S::all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ar.id DESC', $params));
    }

    public static function show(string $id): void
    {
        [$scope,$params]=Scope::approval(S::user());
        $row = S::one(self::SELECT . " WHERE ar.id = ? AND ($scope)", [(int)$id,...$params]);
        if (!$row) S::notFound('审批记录不存在');
        ApiResponse::success($row);
    }

    public static function decision(string $id): void
    {
        $user = S::writeUser();
        $input = \App\Core\ApiRequest::json();
        Workflow::decide((int)$id,$user,(string)($input['decision']??''),(string)($input['comment']??''));
        self::show($id);
    }
}
