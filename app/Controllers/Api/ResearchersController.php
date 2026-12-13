<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;

final class ResearchersController
{
    private const SELECT = "SELECT u.id, u.username, u.real_name AS realName, r.code AS role,
        u.department_id AS departmentId, d.name AS departmentName, u.active,
        COALESCE(rp.title, '—') AS title, COALESCE(rp.research_direction, '—') AS researchField
        FROM users u
        JOIN roles r ON r.id = u.role_id
        JOIN departments d ON d.id = u.department_id
        LEFT JOIN researcher_profiles rp ON rp.user_id = u.id";

    public static function index(): void
    {
        [$scope,$params]=Scope::clause(S::user(),"u.id","u.department_id");
        $where = ["r.code = 'researcher'",$scope];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(u.username LIKE ? OR u.real_name LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        if (S::intQuery('departmentId') > 0) {
            $where[] = 'u.department_id = ?';
            $params[] = S::intQuery('departmentId');
        }
        S::paginate(S::all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY u.id', $params));
    }

    public static function show(string $id): void
    {
        [$scope,$params]=Scope::clause(S::user(),'u.id','u.department_id');
        $row = S::one(self::SELECT . " WHERE u.id = ? AND r.code='researcher' AND ($scope)", [(int)$id,...$params]);
        if (!$row) S::notFound('人员不存在');
        ApiResponse::success($row);
    }

    // The person and every returned business record must independently satisfy scope.
    public static function portfolio(string $id): void
    {
        $u=S::user(); $uid=(int)$id;
        [$scope,$params]=Scope::clause($u,'u.id','u.department_id');
        $person=S::one(self::SELECT . " WHERE u.id=? AND r.code='researcher' AND ($scope)",[$uid,...$params]);
        if (!$person) S::notFound('人员不存在');
        $projects=null; $achievements=null;
        if (\App\Core\Auth::can($u,'projects.view')) {
            [$pScope,$pArgs]=Scope::clause($u,'p.owner_id','p.department_id');
            $projects=S::all("SELECT p.id,p.code,p.name,p.status,p.start_date AS startDate,p.end_date AS endDate,
                CASE WHEN p.owner_id=? THEN 'owner' ELSE 'member' END AS participation,
                pm.member_role AS memberRole FROM projects p
                LEFT JOIN project_members pm ON pm.project_id=p.id AND pm.user_id=?
                WHERE (p.owner_id=? OR pm.user_id IS NOT NULL) AND ($pScope)
                ORDER BY p.id DESC LIMIT 10001",[$uid,$uid,$uid,...$pArgs]);
        }
        if (\App\Core\Auth::can($u,'achievements.view')) {
            [$aScope,$aArgs]=Scope::clause($u,'a.owner_id','a.department_id');
            $achievements=S::all("SELECT a.id,a.title,a.type,a.status,a.publication_date AS publicationDate,
                CASE WHEN a.owner_id=? THEN 'owner' ELSE 'author' END AS participation,
                aa.author_order AS authorOrder FROM achievements a
                LEFT JOIN achievement_authors aa ON aa.achievement_id=a.id AND aa.user_id=?
                WHERE (a.owner_id=? OR aa.user_id IS NOT NULL) AND ($aScope)
                ORDER BY a.id DESC LIMIT 10001",[$uid,$uid,$uid,...$aArgs]);
        }
        if (count($projects??[])>10000 || count($achievements??[])>10000) ApiResponse::error('TOO_MANY_ROWS','档案记录过多，请联系管理员。',422);
        ApiResponse::success(['person'=>$person,'projects'=>$projects,'achievements'=>$achievements]);
    }

    public static function destroy(string $id): void
    {
        AdminController::deleteAccount($id,true);
    }
}
