<?php
declare(strict_types=1);
namespace App\Core;

use DomainException;
use PDO;

final class AchievementManagement
{
    // Existing types from DemoSeeder; preserve historical values on unrelated edits.
    public const TYPES = ['paper', 'patent', 'software', 'award'];

    private static function fail(string $field): never
    {
        throw new DomainException($field, 422);
    }

    public static function text(mixed $value, int $max, string $field, bool $optional = false): ?string
    {
        if ($optional && $value === null) return null;
        if (!is_string($value) || !preg_match('//u', $value)) self::fail($field);
        $value = trim($value);
        if (preg_match('/^\s*$/u', $value)) {
            if ($optional) return null;
            self::fail($field);
        }
        if (preg_match_all('/./us', $value) > $max) self::fail($field);
        return $value;
    }

    public static function id(mixed $value, string $field): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value))) self::fail($field);
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) self::fail($field);
        return $id;
    }

    public static function date(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) || (int)$m[1]<1000 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) self::fail('publicationDate');
        return $value;
    }

    public static function ids(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value)>100) self::fail($field);
        $out=[];
        foreach ($value as $v) {
            $id=self::id($v,$field);
            if (in_array($id,$out,true)) self::fail($field);
            $out[]=$id;
        }
        return $out;
    }

    public static function fields(array $input, bool $create): array
    {
        $data=[];
        foreach (['title','type','ownerId','departmentId','publicationDate','description'] as $field) {
            if (!array_key_exists($field,$input)) {
                if ($create && in_array($field,['title','type','ownerId','departmentId'],true)) self::fail($field);
                continue;
            }
            $v=$input[$field];
            switch ($field) {
                case 'title': $data['title']=self::text($v,255,$field); break;
                case 'type':
                    $type=self::text($v,50,$field);
                    if (!in_array($type,self::TYPES,true)) self::fail($field);
                    $data['type']=$type; break;
                case 'ownerId': $data['owner_id']=self::id($v,$field); break;
                case 'departmentId': $data['department_id']=self::id($v,$field); break;
                case 'publicationDate': $data['publication_date']=self::date($v); break;
                case 'description':
                    $data['description']=self::text($v,16000,$field,true); break;
            }
        }
        return $data;
    }

    public static function lock(PDO $db): string
    {
        return $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
    }

    public static function relations(PDO $db, int $id, array $input, array $user, int $owner, bool $create): void
    {
        if ($create || array_key_exists('authorIds',$input)) {
            $authors=array_key_exists('authorIds',$input)?self::ids($input['authorIds'],'authorIds'):[$owner];
            if (!in_array($owner,$authors,true)) self::fail('authorIds');
            foreach ($authors as $author) {
                if (!ApiSupport::one('SELECT id FROM users WHERE id=? AND active=1'.self::lock($db),[$author])) self::fail('authorIds');
            }
            $db->prepare('DELETE FROM achievement_authors WHERE achievement_id=?')->execute([$id]);
            foreach ($authors as $i=>$author) ApiSupport::insert('achievement_authors',['achievement_id'=>$id,'user_id'=>$author,'author_order'=>$i+1]);
        } elseif (array_key_exists('ownerId',$input)) {
            $existing=ApiSupport::all('SELECT user_id FROM achievement_authors WHERE achievement_id=?',[$id]);
            if ($existing && !in_array($owner,array_map('intval',array_column($existing,'user_id')),true)) self::fail('authorIds');
        }
        if (array_key_exists('projectIds',$input)) {
            $projects=self::ids($input['projectIds'],'projectIds');
            [$scope,$args]=Scope::clause($user,'owner_id','department_id');
            // Existing inaccessible links must not be silently removed by a scoped actor.
            $existing=ApiSupport::all('SELECT project_id FROM project_achievements WHERE achievement_id=?',[$id]);
            $previous=array_map('intval',array_column($existing,'project_id'));
            $all=array_unique([...$projects,...$previous]); sort($all,SORT_NUMERIC);
            foreach ($all as $project) {
                $row=ApiSupport::one("SELECT id,status FROM projects WHERE id=? AND ($scope)".self::lock($db),[$project,...$args]);
                if (!$row) self::fail('projectIds');
                $changed=in_array($project,$previous,true)!==in_array($project,$projects,true);
                if ($changed && in_array($row['status'],['closing','closed','archived'],true)) self::fail('projectIds');
            }
            foreach(array_diff($previous,$projects) as $project) $db->prepare('DELETE FROM project_achievements WHERE achievement_id=? AND project_id=?')->execute([$id,$project]);
            foreach(array_diff($projects,$previous) as $project) ApiSupport::insert('project_achievements',['project_id'=>$project,'achievement_id'=>$id]);
        }
    }
}
