<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;
use App\Core\Workflow;

final class ProjectsController
{
    private const SELECT = "SELECT p.id, p.code, p.name, p.owner_id AS ownerId, u.real_name AS ownerName,
        p.department_id AS departmentId, d.name AS departmentName, p.status,
        p.start_date AS startDate, p.end_date AS endDate, p.description, p.created_at AS createdAt
        FROM projects p
        JOIN users u ON u.id = p.owner_id
        JOIN departments d ON d.id = p.department_id";

    public static function index(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'p.owner_id','p.department_id');
        $where = [$scope];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(p.code LIKE ? OR p.name LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        if (S::query('status', '') !== '') {
            $where[] = 'p.status = ?';
            $params[] = S::query('status');
        }
        if (S::intQuery('departmentId') > 0) {
            $where[] = 'p.department_id = ?';
            $params[] = S::intQuery('departmentId');
        }
        if (S::intQuery('ownerId') > 0) {
            $where[] = 'p.owner_id = ?';
            $params[] = S::intQuery('ownerId');
        }
        $sql = self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY p.id DESC';
        S::paginate(S::all($sql, $params));
    }

    public static function show(string $id): void
    {
        Scope::record('projects', (int)$id, S::user());
        $row = S::one(self::SELECT . ' WHERE p.id = ?', [(int)$id]);
        if (!$row) S::notFound('项目不存在');
        ApiResponse::success($row);
    }

    public static function store(): void
    {
        $user = S::writeUser();
        $input = \App\Core\ApiRequest::json();
        $fields = [];
        foreach (['code', 'name', 'ownerId', 'departmentId'] as $key) {
            if (empty($input[$key])) $fields[$key] = '请填写' . $key;
        }
        if ($fields) ApiResponse::error('VALIDATION_ERROR', '项目信息不完整。', 422, $fields);
        Scope::owner($user,(int)$input['ownerId'],(int)$input['departmentId']);
        $requested = $input['status'] ?? 'draft';
        if (!in_array($requested,['draft','submitted'],true)) ApiResponse::error('STATE_CONFLICT','新建记录只能保存草稿或提交审核。',409);
        $db=\App\Core\Database::connect();
        $db->beginTransaction();
        try {
        $id = S::insert('projects', [
            'code' => trim((string)$input['code']),
            'name' => trim((string)$input['name']),
            'owner_id' => (int)$input['ownerId'],
            'department_id' => (int)$input['departmentId'],
            'status' => 'draft',
            'start_date' => ($input['startDate'] ?? null) ?: null,
            'end_date' => ($input['endDate'] ?? null) ?: null,
            'description' => $input['description'] ?? null,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        S::log('新建项目', (string)$input['name']);
        if ($requested==='submitted') Workflow::submit('projects',$id,$user);
        $db->commit();
        } catch (\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
        self::show((string)$id);
    }

    public static function update(string $id): void
    {
        $user = S::writeUser();
        $input = \App\Core\ApiRequest::json();
        $data = [];
        $map = [
            'code' => 'code', 'name' => 'name', 'ownerId' => 'owner_id',
            'departmentId' => 'department_id', 
            'startDate' => 'start_date', 'endDate' => 'end_date', 'description' => 'description'
        ];
        foreach ($map as $api => $column) {
            if (array_key_exists($api, $input)) $data[$column] = in_array($column,['start_date','end_date','publication_date'],true) && $input[$api] === '' ? null : $input[$api];
        }
        if (!$data) ApiResponse::error('VALIDATION_ERROR', '没有可更新的字段。', 422);
        $db=\App\Core\Database::connect(); $db->beginTransaction();
        try {
            $old=self::lockedDraft($id,$user,$db);
            $owner=(int)($data['owner_id']??$old['owner_id']); $dept=(int)($data['department_id']??$old['department_id']);
            Scope::owner($user,$owner,$dept);
            if (($owner!==(int)$old['owner_id'] || $dept!==(int)$old['department_id']) && self::referenced((int)$id,$db)) {
                $db->rollBack(); ApiResponse::error('STATE_CONFLICT','项目已有关联业务，不可变更归属。',409);
            }
            $requested=$input['status']??$old['status'];
            if ($requested!==$old['status'] && $requested!=='submitted') { $db->rollBack(); ApiResponse::error('STATE_CONFLICT','状态只能通过审核流程变更。',409); }
            S::update('projects',$data,(int)$id);
            S::log('更新项目',(string)($input['name']??$id));
            if($requested==='submitted') Workflow::submit('projects',(int)$id,$user);
            $db->commit();
        } catch (\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
        self::show($id);
    }

    public static function submit(string $id): void
    {
        Workflow::submit('projects',(int)$id,S::writeUser());
        self::show($id);
    }

    private static function lockedDraft(string $id,array $user,\PDO $db): array {
        [$scope,$args]=Scope::clause($user,'owner_id','department_id');
        $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $row=S::one("SELECT * FROM projects WHERE id=? AND ($scope)".$lock,[(int)$id,...$args]);
        if(!$row){$db->rollBack();S::notFound();}
        if(!in_array($row['status'],['draft','returned'],true)){$db->rollBack();ApiResponse::error('STATE_CONFLICT','仅草稿或退回记录可操作。',409);}
        return $row;
    }
    private static function referenced(int $id,\PDO $db): bool {
        $lock=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        foreach(['project_members','project_progress','project_milestones','project_achievements','fund_budgets','approval_records','attachments'] as $table)
            if(S::one("SELECT project_id FROM $table WHERE project_id=? LIMIT 1".$lock,[$id]))return true;
        return false;
    }
    public static function destroy(string $id): void {
        $user=S::writeUser(); $db=\App\Core\Database::connect(); $db->beginTransaction();
        try {
            self::lockedDraft($id,$user,$db);
            if(self::referenced((int)$id,$db)){$db->rollBack();ApiResponse::error('DELETE_BLOCKED','记录已被其他业务引用，不能删除。',409);}
            S::delete('projects',(int)$id);S::log('删除项目',$id);$db->commit();
        } catch(\PDOException $e){if($db->inTransaction())$db->rollBack();if(str_starts_with((string)$e->getCode(),'23'))ApiResponse::error('DELETE_BLOCKED','记录已被其他业务引用，不能删除。',409);throw $e;}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        ApiResponse::success(['deleted'=>true]);
    }

    public static function members(string $id): void
    {
        Scope::record('projects', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT pm.user_id AS id, pm.user_id AS userId, u.real_name AS userName, pm.member_role AS memberRole, u.department_id AS departmentId
             FROM project_members pm JOIN users u ON u.id = pm.user_id WHERE pm.project_id = ? ORDER BY pm.user_id",
            [(int)$id]
        ));
    }

    public static function progress(string $id): void
    {
        Scope::record('projects', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT pp.id, pp.project_id AS projectId, pp.author_id AS authorId, u.real_name AS authorName,
             pp.content, pp.percent, pp.created_at AS createdAt
             FROM project_progress pp JOIN users u ON u.id = pp.author_id
             WHERE pp.project_id = ? ORDER BY pp.id",
            [(int)$id]
        ));
    }

    public static function milestones(string $id): void
    {
        Scope::record('projects', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT id, project_id AS projectId, name, due_date AS dueDate, status
             FROM project_milestones WHERE project_id = ? ORDER BY id",
            [(int)$id]
        ));
    }

    // Read-only schedule: actual project dates, last recorded progress and milestone due dates.
    public static function gantt(string $id): void
    {
        $p = Scope::record('projects', (int)$id, S::user());
        $progress = S::one('SELECT percent, created_at AS recordedAt FROM project_progress WHERE project_id=? ORDER BY id DESC LIMIT 1', [(int)$id]);
        $milestones = S::all('SELECT id,name,due_date AS dueDate,status FROM project_milestones WHERE project_id=? ORDER BY due_date,id', [(int)$id]);
        ApiResponse::success([
            'id'=>(int)$id, 'name'=>$p['name'], 'status'=>$p['status'],
            'startDate'=>$p['start_date'], 'endDate'=>$p['end_date'],
            'progressPercent'=>$progress===null?null:(int)$progress['percent'],
            'progressRecordedAt'=>$progress['recordedAt']??null, 'milestones'=>$milestones
        ]);
    }

    public static function attachments(string $id): void
    {
        Scope::record('projects', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT a.id, a.original_name AS fileName, u.real_name AS uploaderName, a.created_at AS uploadedAt
             FROM attachments a JOIN users u ON u.id = a.uploader_id
             WHERE a.project_id = ? ORDER BY a.id",
            [(int)$id]
        ));
    }
}
