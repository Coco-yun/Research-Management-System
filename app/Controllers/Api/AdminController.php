<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiRequest;
use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use PDOException;

final class AdminController
{
    private const USER_SELECT = "SELECT u.id, u.username, u.real_name AS realName, r.code AS role,
        u.department_id AS departmentId, d.name AS departmentName, u.active,
        COALESCE(rp.title, '—') AS title, COALESCE(rp.research_direction, '—') AS researchField
        FROM users u
        JOIN roles r ON r.id = u.role_id
        JOIN departments d ON d.id = u.department_id
        LEFT JOIN researcher_profiles rp ON rp.user_id = u.id";

    private static function departmentCode(int $id, string $name): string
    {
        $map = [1 => 'CS', 2 => 'MSE', 3 => 'EM'];
        return $map[$id] ?? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)) ?: 'DEP';
    }

    public static function users(): void
    {
        S::admin();
        $where = ['1=1'];
        $params = [];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(u.username LIKE ? OR u.real_name LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        if (S::query('role', '') !== '') {
            $where[] = 'r.code = ?';
            $params[] = S::query('role');
        }
        S::paginate(S::all(self::USER_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY u.id', $params));
    }

    public static function userShow(string $id): void
    {
        S::admin();
        $row = S::one(self::USER_SELECT . ' WHERE u.id = ?', [(int)$id]);
        if (!$row) S::notFound('用户不存在');
        ApiResponse::success($row);
    }

    public static function userStore(): void
    {
        $actor=S::admin(true); $input=ApiRequest::json();
        \App\Core\AccountSafety::mutate($actor, function($db,$lock) use($input) {
            $data=\App\Core\AccountSafety::fields($input,true);
            $password=$input['password']??null;
            if(!is_string($password)||!\App\Core\LoginGuard::validPassword($password)) throw new \DomainException('初始密码需为12至72字节。',422);
            $data['password']=password_hash($password,PASSWORD_DEFAULT);
            $id=S::insert('users',$data+['active'=>1]);
            S::insert('researcher_profiles',['user_id'=>$id,'title'=>'—','research_direction'=>'—']);
            S::log('新增用户',(string)$id);
            return $id;
        }, $id);
        self::userShow((string)$id);
    }

    public static function userUpdate(string $id): void
    {
        $actor=S::admin(true); $input=ApiRequest::json();
        \App\Core\AccountSafety::mutate($actor,function($db,$lock) use($id,$actor,$input) {
            $old=\App\Core\AccountSafety::target((int)$id,$lock);
            $data=\App\Core\AccountSafety::fields($input,false);
            if(!$data) throw new \DomainException('没有可更新的字段。',422);
            \App\Core\AccountSafety::protect($actor,$old,$data,false,$lock);
            S::update('users',$data,(int)$id); S::log('更新用户',$id);
        },$unused);
        self::userShow($id);
    }

    public static function resetUserPassword(string $id): void
    {
        $actor = S::admin(true);
        $input = ApiRequest::json();
        $password = $input['password'] ?? null;
        if (!is_string($password) || !\App\Core\LoginGuard::validPassword($password)) {
            ApiResponse::error('VALIDATION_ERROR', '密码需为12至72字节。', 422);
        }
        $db = \App\Core\Database::connect();
        $db->beginTransaction();
        try {
            $target = S::one('SELECT id FROM users WHERE id = ?', [(int)$id]);
            if (!$target) { $db->rollBack(); S::notFound('用户不存在'); }
            S::update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], (int)$id);
            S::insert('operation_logs', ['user_id'=>(int)$actor['id'], 'action'=>'管理员重置密码', 'detail'=>(string)(int)$id, 'created_at'=>date('Y-m-d H:i:s')]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        if ((int)$actor['id'] === (int)$id) $_SESSION = [];
        ApiResponse::success(['reset' => true]);
    }

    public static function userDestroy(string $id): void
    {
        self::deleteAccount($id,false);
    }
    public static function deleteAccount(string $id,bool $researcherOnly): void
    {
        $actor=S::admin(true);
        \App\Core\AccountSafety::mutate($actor,function($db,$lock) use($id,$actor,$researcherOnly) {
            $old=\App\Core\AccountSafety::target((int)$id,$lock);
            if($researcherOnly && $old['role']!=='researcher') throw new \DomainException('科研人员不存在。',404);
            \App\Core\AccountSafety::protect($actor,$old,[],true,$lock);
            $db->prepare('DELETE FROM researcher_profiles WHERE user_id=?')->execute([(int)$id]);
            $db->prepare('DELETE FROM users WHERE id=?')->execute([(int)$id]);
            S::log('删除用户',$id);
        },$unused);
        ApiResponse::success(['deleted'=>true]);
    }

    public static function departments(): void
    {
        S::user();
        $rows = S::all('SELECT id, name FROM departments ORDER BY id');
        foreach ($rows as &$row) {
            $row['code'] = self::departmentCode((int)$row['id'], (string)$row['name']);
        }
        unset($row);
        S::paginate($rows);
    }

    public static function departmentShow(string $id): void
    {
        S::user();
        $row = S::one('SELECT id, name FROM departments WHERE id = ?', [(int)$id]);
        if (!$row) S::notFound('院系不存在');
        $row['code'] = self::departmentCode((int)$row['id'], (string)$row['name']);
        ApiResponse::success($row);
    }

    public static function roles(): void
    {
        S::admin();
        S::paginate(S::all(
            "SELECT r.id, r.code, r.name, COALESCE(GROUP_CONCAT(p.code), '') AS permissions
             FROM roles r
             LEFT JOIN role_permissions rp ON rp.role_id = r.id
             LEFT JOIN permissions p ON p.id = rp.permission_id
             GROUP BY r.id, r.code, r.name ORDER BY r.id"
        ));
    }

    public static function logs(): void
    {
        S::admin();
        $where = ['1=1'];
        $params = [];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(u.username LIKE ? OR l.action LIKE ? OR l.detail LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
            $params[] = $keyword;
        }
        S::paginate(S::all(
            "SELECT l.id, COALESCE(u.username, 'system') AS username, l.action, l.detail AS target,
             l.created_at AS createdAt
             FROM operation_logs l LEFT JOIN users u ON u.id = l.user_id
             WHERE " . implode(' AND ', $where) . ' ORDER BY l.id DESC',
            $params
        ));
    }
}
