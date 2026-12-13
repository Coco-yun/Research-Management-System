<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\ApiSupport as S;
use App\Core\Scope;
use App\Core\Workflow;
use App\Core\AchievementManagement as M;
use App\Core\Database;
use App\Core\ApiRequest;

final class AchievementsController
{
    private const SELECT = "SELECT a.id, a.title, a.type, a.owner_id AS ownerId, u.real_name AS ownerName,
        a.department_id AS departmentId, d.name AS departmentName, a.status,
        a.publication_date AS publicationDate, a.description, a.publication_date AS createdAt
        FROM achievements a
        JOIN users u ON u.id = a.owner_id
        JOIN departments d ON d.id = a.department_id";

    public static function index(): void
    {
        [$scope,$params] = Scope::clause(S::user(),'a.owner_id','a.department_id');
        $where = [$scope];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = 'a.title LIKE ?';
            $params[] = $keyword;
        }
        if (S::query('type', '') !== '') {
            $where[] = 'a.type = ?';
            $params[] = S::query('type');
        }
        if (S::query('status', '') !== '') {
            $where[] = 'a.status = ?';
            $params[] = S::query('status');
        }
        S::paginate(S::all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC', $params));
    }

    public static function show(string $id): void
    {
        Scope::record('achievements', (int)$id, S::user());
        $row = S::one(self::SELECT . ' WHERE a.id = ?', [(int)$id]);
        if (!$row) S::notFound('成果不存在');
        $row['authorIds']=array_map('intval',array_column(S::all('SELECT user_id FROM achievement_authors WHERE achievement_id=? ORDER BY author_order',[(int)$id]),'user_id'));
        [$scope,$args]=Scope::clause(S::user(),'p.owner_id','p.department_id');
        $row['projectIds']=array_map('intval',array_column(S::all("SELECT p.id FROM projects p JOIN project_achievements pa ON pa.project_id=p.id WHERE pa.achievement_id=? AND ($scope) ORDER BY p.id",[(int)$id,...$args]),'id'));
        ApiResponse::success($row);
    }

    private static function invalid(\DomainException $e): never
    {
        ApiResponse::error('VALIDATION_ERROR','成果字段或关联信息无效。',422,[$e->getMessage()=>'请检查字段值或关联权限。']);
        exit;
    }

    public static function store(): void
    {
        $user=S::writeUser(); $input=ApiRequest::json();
        $requested=$input['status'] ?? 'draft';
        if (!in_array($requested,['draft','submitted'],true)) ApiResponse::error('STATE_CONFLICT','新建记录只能保存草稿或提交审核。',409);
        $db=Database::connect(); $db->beginTransaction();
        try {
            $data=M::fields($input,true);
            Scope::owner($user,$data['owner_id'],$data['department_id']);
            $id=S::insert('achievements',$data+['status'=>'draft']);
            M::relations($db,$id,$input,$user,$data['owner_id'],true);
            S::log('登记成果',(string)$id);
            if ($requested==='submitted') Workflow::submit('achievements',$id,$user);
            $db->commit();
        } catch (\DomainException $e) { if($db->inTransaction()) $db->rollBack(); self::invalid($e); }
          catch (\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
        self::show((string)$id);
    }

    public static function update(string $id): void
    {
        $user=S::writeUser(); $input=ApiRequest::json();
        $db=Database::connect(); $db->beginTransaction();
        try {
            [$scope,$args]=Scope::clause($user,'owner_id','department_id');
            $old=S::one("SELECT * FROM achievements WHERE id=? AND ($scope)".M::lock($db),[(int)$id,...$args]);
            if (!$old) { $db->rollBack(); S::notFound(); }
            if (!in_array($old['status'],['draft','returned'],true)) { $db->rollBack(); ApiResponse::error('STATE_CONFLICT','仅草稿或退回记录可编辑。',409); }
            // An unchanged legacy type may be echoed by the existing frontend.
            if (array_key_exists('type',$input) && $input['type']===$old['type']) unset($input['type']);
            $data=M::fields($input,false);
            $owner=(int)($data['owner_id']??$old['owner_id']);
            $dept=(int)($data['department_id']??$old['department_id']);
            Scope::owner($user,$owner,$dept);
            if (($owner!==(int)$old['owner_id'] || $dept!==(int)$old['department_id']) && S::one('SELECT project_id FROM project_achievements WHERE achievement_id=?'.M::lock($db),[(int)$id])) {
                $db->rollBack(); ApiResponse::error('STATE_CONFLICT','有关联项目的成果不可变更归属，请联系管理员核对。',409);
            }
            $requested=$input['status']??$old['status'];
            if ($requested!==$old['status'] && $requested!=='submitted') { $db->rollBack(); ApiResponse::error('STATE_CONFLICT','状态只能通过审核流程变更。',409); }
            if (!$data && !array_key_exists('authorIds',$input) && !array_key_exists('projectIds',$input) && !array_key_exists('status',$input)) { $db->rollBack(); ApiResponse::error('VALIDATION_ERROR','没有可更新的字段。',422); }
            if ($data) S::update('achievements',$data,(int)$id);
            M::relations($db,(int)$id,$input,$user,$owner,false);
            S::log('更新成果',$id);
            if ($requested==='submitted') Workflow::submit('achievements',(int)$id,$user);
            $db->commit();
        } catch (\DomainException $e) { if($db->inTransaction()) $db->rollBack(); self::invalid($e); }
          catch (\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
        self::show($id);
    }

    public static function submit(string $id): void
    {
        Workflow::submit('achievements',(int)$id,S::writeUser());
        self::show($id);
    }

    public static function destroy(string $id): void
    {
        $user=S::writeUser(); $db=Database::connect(); $db->beginTransaction();
        try {
            [$scope,$args]=Scope::clause($user,'owner_id','department_id');
            $row=S::one("SELECT * FROM achievements WHERE id=? AND ($scope)".M::lock($db),[(int)$id,...$args]);
            if (!$row) { $db->rollBack(); S::notFound(); }
            if (!in_array($row['status'],['draft','returned'],true)) { $db->rollBack(); ApiResponse::error('STATE_CONFLICT','仅草稿或退回记录可删除。',409); }
            // Preserve review history, attachments and project links; only owned author rows may cascade manually.
            foreach (['approval_records','attachments','project_achievements'] as $table) {
                if (S::one("SELECT achievement_id FROM $table WHERE achievement_id=?",[(int)$id])) {
                    $db->rollBack(); ApiResponse::error('DELETE_BLOCKED','记录已被其他业务引用，不能删除。',409);
                }
            }
            $db->prepare('DELETE FROM achievement_authors WHERE achievement_id=?')->execute([(int)$id]);
            $stmt=$db->prepare('DELETE FROM achievements WHERE id=?'); $stmt->execute([(int)$id]);
            if ($stmt->rowCount()!==1) throw new \RuntimeException('Achievement changed');
            S::log('删除成果',$id); $db->commit();
        } catch (\PDOException $e) { if($db->inTransaction()) $db->rollBack(); if(str_starts_with((string)$e->getCode(),'23')) ApiResponse::error('DELETE_BLOCKED','记录已被其他业务引用，不能删除。',409); throw $e; }
          catch (\Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
        ApiResponse::success(['deleted'=>true]);
    }

    public static function authors(string $id): void
    {
        Scope::record('achievements', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT aa.user_id AS id, aa.achievement_id AS achievementId, aa.user_id AS userId,
             u.real_name AS userName, aa.author_order AS authorOrder
             FROM achievement_authors aa JOIN users u ON u.id = aa.user_id
             WHERE aa.achievement_id = ? ORDER BY aa.author_order",
            [(int)$id]
        ));
    }

    public static function attachments(string $id): void
    {
        Scope::record('achievements', (int)$id, S::user());
        ApiResponse::success(S::all(
            "SELECT a.id, a.original_name AS fileName, u.real_name AS uploaderName, a.created_at AS uploadedAt
             FROM attachments a JOIN users u ON u.id = a.uploader_id
             WHERE a.achievement_id = ? ORDER BY a.id",
            [(int)$id]
        ));
    }
}
