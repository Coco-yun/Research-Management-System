<?php
declare(strict_types=1);
namespace App\Core;
use App\Core\ApiSupport as S;

/** Reuses attachments (exactly one project or achievement FK). No schema migration. */
final class ArchiveStore
{
    private static function spec(string $kind): array
    {
        return match($kind){'projects'=>['projects','project_id','name'],'achievements'=>['achievements','achievement_id','title'],default=>throw new \InvalidArgumentException('Invalid document target')};
    }
    private static function permit(array $user,string $kind,bool $write=false): void
    {
        self::spec($kind);
        if (!Auth::can($user,$kind.'.view')||($write&&!Auth::can($user,$kind.'.edit'))) throw new \DomainException('当前账号缺少资料访问权限。',403);
    }
    private static function parent(array $user,string $kind,int $id,bool $lock=false): array
    {
        [$table]=self::spec($kind);[$scope,$args]=Scope::clause($user,'owner_id','department_id');
        $suffix=$lock&&Database::connect()->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $parent=S::one("SELECT id,owner_id,department_id,status FROM $table WHERE id=? AND ($scope)".$suffix,[$id,...$args]);
        if (!$parent) throw new \DomainException('关联业务记录不存在或无访问权限。',404);
        if ($lock&&!DocumentPolicy::editable($user,$parent,$kind)) throw new \DomainException('当前业务状态不允许修改资料。',409);
        return $parent;
    }
    private static function row(string $kind,int $target,int $id): array
    {
        [, $fk]=self::spec($kind);
        $row=S::one("SELECT id,original_name,storage_key FROM attachments WHERE id=? AND $fk=?",[$id,$target]);
        if (!$row) throw new \DomainException('附件不存在。',404);
        return $row;
    }
    private static function log(array $u,string $action,string $kind,int $target,int $id):void
    {
        S::insert('operation_logs',['user_id'=>(int)$u['id'],'action'=>$action,'detail'=>"$kind/$target/attachments/$id",'created_at'=>date('Y-m-d H:i:s')]);
    }
    public static function listing(array $user,string $kind,array $query,string $root):array
    {
        self::permit($user,$kind);[$table,$fk,$label]=self::spec($kind);
        [$scope,$args]=Scope::clause($user,'t.owner_id','t.department_id');$where=[$scope];
        if (isset($query['targetId'])&&$query['targetId']!=='') {
            if ((!is_string($query['targetId'])&&!is_int($query['targetId']))||!RouteAccess::validId((string)$query['targetId'])) throw new \DomainException('关联编号无效。',422);
            $target=(int)$query['targetId'];self::parent($user,$kind,$target);$where[]='t.id=?';$args[]=$target;
        }
        if (isset($query['keyword'])&&$query['keyword']!=='') {
            if (!is_string($query['keyword'])||strlen($query['keyword'])>240||!preg_match('//u',$query['keyword'])) throw new \DomainException('搜索词无效。',422);
            $where[]="(a.original_name LIKE ? OR t.$label LIKE ?)";$args[]='%'.$query['keyword'].'%';$args[]='%'.$query['keyword'].'%';
        }
        if (isset($query['category'])&&$query['category']!=='') {
            $category=DocumentPolicy::category($kind,$query['category']);$where[]='a.storage_key LIKE ?';$args[]="b11b-$category-%";
        }
        [$page,$size]=AccountSafety::pagination($query['page']??1,$query['pageSize']??20);$size=min($size,100);
        $from=" FROM attachments a JOIN $table t ON t.id=a.$fk JOIN users u ON u.id=a.uploader_id WHERE ".implode(' AND ',$where);
        $total=(int)(S::one('SELECT COUNT(*) AS n'.$from,$args)['n']??0);$offset=($page-1)*$size;
        $rows=$offset<$total?S::all("SELECT a.id,a.original_name AS fileName,a.storage_key,a.created_at AS uploadedAt,u.real_name AS uploaderName,t.id AS targetId,t.$label AS targetName,t.owner_id,t.department_id,t.status".$from." ORDER BY a.id DESC LIMIT $size OFFSET $offset",$args):[];
        try{$dir=DocumentPolicy::directory($root);}catch(\DomainException){$dir=null;}
        $write=Auth::can($user,$kind.'.edit');
        foreach($rows as &$r){
            $category=DocumentPolicy::categoryOf($r['storage_key']);$managed=$category!==null&&in_array($category,DocumentPolicy::CATEGORIES[$kind],true);
            $path=$managed?DocumentPolicy::path($dir,$r['storage_key']):null;
            $r['category']=$managed?$category:'legacy';$r['managed']=$managed;$r['available']=$path!==null&&is_file($path)&&is_readable($path);
            $r['canDelete']=$managed&&$write&&DocumentPolicy::editable($user,$r,$kind);
            unset($r['storage_key'],$r['owner_id'],$r['department_id']);
        }unset($r);
        return ['rows'=>$rows,'meta'=>['page'=>$page,'pageSize'=>$size,'total'=>$total]];
    }
    /** The controller verifies is_uploaded_file; the callback is move_uploaded_file in production. */
    public static function store(array $user,string $kind,int $target,string $tmp,mixed $filename,mixed $category,string $root,callable $move):array
    {
        self::permit($user,$kind,true);$parent=self::parent($user,$kind,$target);
        if (!DocumentPolicy::editable($user,$parent,$kind)) throw new \DomainException('当前业务状态不允许修改资料。',409);
        $category=DocumentPolicy::category($kind,$category);$name=DocumentPolicy::validateFile($tmp,$filename);
        $dir=DocumentPolicy::directory($root,true);$key='b11b-'.$category.'-'.bin2hex(random_bytes(32));
        $path=DocumentPolicy::path($dir,$key);if ($path===null||file_exists($path)) throw new \RuntimeException('Unexpected storage collision');
        $db=Database::connect();[, $fk]=self::spec($kind);$attempted=false;$committing=false;
        try{
            $db->beginTransaction();self::parent($user,$kind,$target,true);
            $count=(int)(S::one("SELECT COUNT(*) AS n FROM attachments WHERE $fk=?",[$target])['n']??0);
            if ($count>=DocumentPolicy::MAX_FILES) throw new \DomainException('该业务记录附件数量已达上限（50）。',409);
            $attempted=true;
            if (!$move($tmp,$path)||!is_file($path)||is_link($path)) throw new \DomainException('无法保存上传文件。',503);
            @chmod($path,0600);
            $id=S::insert('attachments',['project_id'=>$kind==='projects'?$target:null,'achievement_id'=>$kind==='achievements'?$target:null,'uploader_id'=>(int)$user['id'],'original_name'=>$name,'storage_key'=>$key,'created_at'=>date('Y-m-d H:i:s')]);
            self::log($user,'上传科研资料',$kind,$target,$id);$committing=true;$db->commit();
            return ['id'=>$id,'fileName'=>$name,'category'=>$category];
        }catch(\Throwable $e){
            $safe=!$committing;
            if ($db->inTransaction()) {$db->rollBack();$safe=true;}
            // If a database commit result is unknown, retain the bytes rather than orphan a committed row.
            if ($attempted&&$safe&&is_file($path)&&!@unlink($path)) error_log('[archive] orphan file after rolled-back upload: '.$key);
            throw $e;
        }
    }
    public static function download(array $user,string $kind,int $target,int $id,string $root):array
    {
        self::permit($user,$kind);self::parent($user,$kind,$target);$row=self::row($kind,$target,$id);
        if (!in_array(DocumentPolicy::categoryOf($row['storage_key']),DocumentPolicy::CATEGORIES[$kind],true)) throw new \DomainException('历史附件尚未接管，不能直接下载。',409);
        $path=DocumentPolicy::path(DocumentPolicy::directory($root),$row['storage_key']);
        if ($path===null||!is_file($path)||!is_readable($path)) throw new \DomainException('文件缺失或不可读取，请联系管理员。',404);
        return ['path'=>$path,'name'=>DocumentPolicy::filename($row['original_name'])];
    }
    public static function remove(array $user,string $kind,int $target,int $id,string $root):array
    {
        self::permit($user,$kind,true);$db=Database::connect();$key=null;$path=null;
        try{
            $db->beginTransaction();self::parent($user,$kind,$target,true);$row=self::row($kind,$target,$id);$key=$row['storage_key'];
            if (!in_array(DocumentPolicy::categoryOf($key),DocumentPolicy::CATEGORIES[$kind],true)) throw new \DomainException('历史附件需要单独核对，不能在此删除。',409);
            $dir=DocumentPolicy::directory($root);$path=DocumentPolicy::path($dir,$key);
            if ($dir!==null&&$path===null) throw new \DomainException('附件存储路径异常，已停止删除。',409);
            [, $fk]=self::spec($kind);$stmt=$db->prepare("DELETE FROM attachments WHERE id=? AND $fk=?");$stmt->execute([$id,$target]);
            if ($stmt->rowCount()!==1) throw new \DomainException('附件记录已发生变化。',409);
            self::log($user,'删除科研资料',$kind,$target,$id);$db->commit();
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        // Remove file only after the metadata deletion has committed. A failed unlink is an orphan, not a broken reference.
        $removed=$path===null||!file_exists($path)||@unlink($path);
        if (!$removed) error_log('[archive] orphan file after committed deletion: '.$key);
        return ['deleted'=>true,'fileRemoved'=>$removed];
    }
}
